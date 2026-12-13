<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;

/**
 * Suivi public des commandes par QR code (fiche A5 de production, bon de livraison).
 * Le jeton (128 bits) ne donne accès qu'à l'avancement : aucun prix, aucun document.
 */
final class TrackingService
{
    /** Étapes visibles par le client et libellés destinés au client. */
    public const CUSTOMER_STEPS = [
        'order'             => ['Commande reçue', 'Nous avons bien reçu votre commande.'],
        'design'            => ['Conception', 'Votre commande est en cours de conception graphique.'],
        'design_validation' => ['Validation de la maquette', 'Une maquette attend votre validation.'],
        'production'        => ['Fabrication', 'Votre commande est en cours de fabrication.'],
        'finishing'         => ['Finition', 'Votre commande est en finition.'],
        'quality_control'   => ['Contrôle qualité', 'Votre commande passe le contrôle qualité.'],
        'ready'             => ['Prête', 'Votre commande est prête. Vous pouvez venir la récupérer.'],
        'delivery'          => ['En livraison', 'Votre commande est en cours de livraison.'],
        'completed'         => ['Terminée', 'Votre commande est terminée. Merci pour votre confiance.'],
    ];

    /** Jeton de suivi d'un ordre de production (créé au premier besoin). */
    public static function productionToken(int $id): string
    {
        $db = Database::instance();
        $token = $db->fetchColumn('SELECT tracking_token FROM production_orders WHERE id = ?', [$id]);
        if ($token) {
            return (string) $token;
        }
        $token = bin2hex(random_bytes(16));
        $db->query('UPDATE production_orders SET tracking_token = ? WHERE id = ? AND tracking_token IS NULL', [$token, $id]);
        return (string) $db->fetchColumn('SELECT tracking_token FROM production_orders WHERE id = ?', [$id]);
    }

    public static function url(string $token): string
    {
        return url('t/' . $token);
    }

    public static function productionUrl(int $id): string
    {
        return self::url(self::productionToken($id));
    }

    /** ['type' => 'production'|'delivery', 'row' => …] ou null. */
    public static function resolve(string $token): ?array
    {
        if (!preg_match('/^[a-f0-9]{32}$/', $token)) {
            return null;
        }
        $db = Database::instance();
        $po = $db->fetch('SELECT * FROM production_orders WHERE tracking_token = ? AND deleted_at IS NULL', [$token]);
        if ($po) {
            return ['type' => 'production', 'row' => $po];
        }
        $dn = $db->fetch('SELECT * FROM deliveries WHERE tracking_token = ?', [$token]);
        return $dn ? ['type' => 'delivery', 'row' => $dn] : null;
    }

    /**
     * Étapes de l'ordre pour le client : [code, libellé, état done|current|todo, date].
     * Les étapes de design ne sont montrées que si l'ordre y est passé.
     */
    public static function timeline(array $po): array
    {
        $db = Database::instance();
        $dates = [];
        foreach ($db->fetchAll('SELECT to_status, MAX(created_at) AS at FROM production_status_history WHERE production_order_id = ? GROUP BY to_status', [$po['id']]) as $h) {
            $dates[$h['to_status']] = $h['at'];
        }
        $dates['order'] ??= $po['created_at'];
        $flow = ProductionService::FLOW;
        $cur = array_search($po['status'], $flow, true);
        $out = [];
        foreach ($flow as $i => $code) {
            if (in_array($code, ['design', 'design_validation', 'finishing', 'quality_control'], true) && !isset($dates[$code]) && $po['status'] !== $code) {
                continue;
            }
            $state = $po['status'] === 'cancelled' ? ($i === 0 ? 'done' : 'todo')
                : ($cur === false ? 'todo' : ($i < $cur ? 'done' : ($i === $cur ? ($code === 'completed' ? 'done' : 'current') : 'todo')));
            $out[] = [$code, self::CUSTOMER_STEPS[$code][0], $state, $state === 'todo' ? null : ($dates[$code] ?? null)];
        }
        return $out;
    }

    /** Pourcentage d'avancement (pour la barre de progression). */
    public static function progress(array $po): int
    {
        if ($po['status'] === 'cancelled') {
            return 0;
        }
        $flow = ProductionService::FLOW;
        $i = array_search($po['status'], $flow, true);
        return $i === false ? 0 : (int) round($i / (count($flow) - 1) * 100);
    }
}
