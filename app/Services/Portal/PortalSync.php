<?php
declare(strict_types=1);

namespace App\Services\Portal;

use App\Core\Logger;

/**
 * Synchronisation du suivi en ligne avec les modules du POS :
 * production (statuts de l'OF), BAT (envoi / décision du client), livraisons.
 * Chaque appel est protégé : une erreur du portail ne bloque jamais le POS.
 */
final class PortalSync
{
    private const PRODUCTION_MAP = [
        'design' => 'design', 'production' => 'production', 'finishing' => 'production', 'quality_control' => 'quality_control',
        'ready' => 'ready', 'delivery' => 'out_for_delivery', 'completed' => 'completed',
    ];
    private const BLOCKING = ['production', 'finishing', 'quality_control', 'ready', 'delivery', 'completed'];

    private static function requestsFor(string $col, int $id): array
    {
        if (!Portal::tablesExist() || $id <= 0) {
            return [];
        }
        return Portal::db()->fetchAll("SELECT * FROM portal_order_requests WHERE {$col} = ? AND status NOT IN ('completed','cancelled')", [$id]);
    }

    /** Après un changement de statut d'un ordre de production. */
    public static function production(int $poId, string $status): void
    {
        try {
            if (!isset(self::PRODUCTION_MAP[$status])) {
                return;
            }
            foreach (self::requestsFor('production_order_id', $poId) as $r) {
                $to = self::PRODUCTION_MAP[$status];
                // Retrait au magasin : « prêt » ; livraison : l'OF « en livraison » devient « en cours de livraison »
                if ($to === 'ready' && $r['delivery_mode'] !== 'pickup') {
                    $msg = t('op.msg.ready_delivery');
                } elseif ($to === 'ready') {
                    $addr = trim((string) setting('business_address', '') . ' ' . (string) setting('business_city', ''));
                    $msg = t('op.msg.ready_pickup') . ($addr !== '' ? ' ' . $addr : '');
                } else {
                    $msg = null;
                }
                PortalOrders::setStatus((int) $r['id'], $to, 'system', 'OF : ' . $status, $msg);
            }
        } catch (\Throwable $e) {
            Logger::error('Portail : synchronisation production ' . $poId . ' : ' . $e->getMessage());
        }
    }

    /**
     * Garde-fou de fabrication : une demande en ligne qui exige un BAT ne passe pas en fabrication
     * sans épreuve approuvée (ou dérogation du responsable) sur la version en cours.
     */
    public static function assertProductionAllowed(int $poId, string $to): void
    {
        if (!in_array($to, self::BLOCKING, true) || !Portal::tablesExist()) {
            return;
        }
        $db = Portal::db();
        $r = $db->fetch("SELECT id, number, requires_proof, sales_order_id FROM portal_order_requests WHERE production_order_id = ? AND requires_proof = 1 AND status <> 'cancelled' LIMIT 1", [$poId]);
        if (!$r) {
            return;
        }
        $ok = $db->fetchColumn("SELECT COUNT(*) FROM client_proofs WHERE deleted_at IS NULL AND status <> 'cancelled' AND (production_order_id = ? OR sales_order_id = ?)
            AND current_version_id IS NOT NULL AND (approved_version_id = current_version_id OR override_version_id = current_version_id)", [$poId, (int) $r['sales_order_id']]);
        if (!(int) $ok) {
            throw new \DomainException(t('op.err.proof_required', ['n' => $r['number']]));
        }
    }

    /** Épreuve envoyée au client / décision du client. $event = sent | approved | changes_requested | rejected */
    public static function proof(int $proofId, string $event): void
    {
        try {
            if (!Portal::tablesExist()) {
                return;
            }
            $p = Portal::db()->fetch('SELECT production_order_id, sales_order_id FROM client_proofs WHERE id = ?', [$proofId]);
            if (!$p) {
                return;
            }
            $rows = array_merge(self::requestsFor('production_order_id', (int) $p['production_order_id']), self::requestsFor('sales_order_id', (int) $p['sales_order_id']));
            $seen = [];
            foreach ($rows as $r) {
                if (isset($seen[$r['id']])) {
                    continue;
                }
                $seen[$r['id']] = true;
                match ($event) {
                    'sent' => PortalOrders::setStatus((int) $r['id'], 'proof_sent', 'system', 'BAT envoyé', null),
                    'approved' => PortalOrders::setStatus((int) $r['id'], 'approved_production', 'system', 'BAT approuvé par le client', null),
                    'changes_requested', 'rejected' => PortalOrders::setStatus((int) $r['id'], 'design', 'system', 'BAT : ' . $event, t('op.msg.proof_changes'), false),
                    default => null,
                };
                // L'avis « maquette à valider » est relancé pour chaque nouvel envoi (nouvelle version)
                if ($event === 'sent') {
                    PortalNotifier::event((int) $r['id'], 'proof_ready', [], 'p' . $proofId . ':' . time());
                }
            }
        } catch (\Throwable $e) {
            Logger::error('Portail : synchronisation BAT ' . $proofId . ' : ' . $e->getMessage());
        }
    }

    /** Bon de livraison parti / livré. */
    public static function delivery(int $deliveryId, string $event): void
    {
        try {
            if (!Portal::tablesExist()) {
                return;
            }
            $dn = Portal::db()->fetch('SELECT * FROM deliveries WHERE id = ?', [$deliveryId]);
            if (!$dn) {
                return;
            }
            $rows = array_merge(self::requestsFor('sales_order_id', (int) $dn['sales_order_id']), self::requestsFor('production_order_id', (int) $dn['production_order_id']));
            foreach (array_unique(array_map(static fn($r) => (int) $r['id'], $rows)) as $rid) {
                Portal::db()->query('UPDATE portal_order_requests SET delivery_id = ?, delivery_status = ? WHERE id = ?', [$deliveryId, $event === 'delivered' ? 'delivered' : 'shipped', $rid]);
                if ($event === 'shipped') {
                    PortalOrders::setStatus($rid, 'out_for_delivery', 'system', 'BL ' . $dn['number'], t('op.msg.track_delivery', ['url' => \App\Services\TrackingService::url((string) $dn['tracking_token'])]));
                } else {
                    PortalOrders::setStatus($rid, 'completed', 'system', 'BL ' . $dn['number'] . ' livré', null);
                }
            }
        } catch (\Throwable $e) {
            Logger::error('Portail : synchronisation livraison ' . $deliveryId . ' : ' . $e->getMessage());
        }
    }
}
