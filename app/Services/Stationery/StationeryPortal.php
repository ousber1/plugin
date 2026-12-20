<?php
declare(strict_types=1);

namespace App\Services\Stationery;

use App\Core\AuditLog;
use App\Core\Database;
use App\Core\DocumentNumber;
use App\Core\Settings;
use App\Services\BonDesigner\BonAssets;
use App\Services\NotificationService;

/**
 * Portail B2B papeterie : le client connecté à l'espace client commande à partir de ses modèles,
 * demande une création sur mesure ou recommande en un clic. Chaque lecture est filtrée par customer_id
 * (isolation stricte) ; les demandes sont transformées en créations par l'équipe.
 */
final class StationeryPortal
{
    public const KINDS = ['template', 'custom', 'reorder'];
    public const REORDERABLE = ['approved', 'ready', 'printing', 'finishing', 'quality_control', 'ready_delivery', 'delivered'];

    private static function db(): Database
    {
        return Database::instance();
    }

    public static function enabled(): bool
    {
        return (bool) Settings::get('st_portal_enabled', true) && StationeryWorkflow::tablesExist();
    }

    /** Droits du client (ligne générale ; par défaut tout est permis). */
    public static function permissions(int $customerId): array
    {
        $r = self::db()->fetch('SELECT can_order, can_custom, can_reorder FROM stationery_customer_permissions WHERE customer_id = ? AND template_id IS NULL', [$customerId]);
        return ['can_order' => $r ? (bool) $r['can_order'] : true, 'can_custom' => $r ? (bool) $r['can_custom'] : true, 'can_reorder' => $r ? (bool) $r['can_reorder'] : true];
    }

    public static function setPermissions(int $customerId, array $in, ?int $userId): void
    {
        $db = self::db();
        if (!$db->fetchColumn('SELECT id FROM customers WHERE id = ? AND deleted_at IS NULL', [$customerId])) {
            throw new \DomainException(t('st.err.customer_required'));
        }
        $row = ['can_order' => !empty($in['can_order']) ? 1 : 0, 'can_custom' => !empty($in['can_custom']) ? 1 : 0, 'can_reorder' => !empty($in['can_reorder']) ? 1 : 0];
        $id = $db->fetchColumn('SELECT id FROM stationery_customer_permissions WHERE customer_id = ? AND template_id IS NULL', [$customerId]);
        if ($id) {
            $db->update('stationery_customer_permissions', $row, 'id = :id', ['id' => $id]);
        } else {
            $db->insert('stationery_customer_permissions', $row + ['customer_id' => $customerId, 'created_by' => $userId]);
        }
        // Modèles masqués individuellement
        $db->query('DELETE FROM stationery_customer_permissions WHERE customer_id = ? AND template_id IS NOT NULL', [$customerId]);
        foreach (array_unique(array_map('intval', (array) ($in['hidden_templates'] ?? []))) as $tid) {
            if ($tid > 0 && $db->fetchColumn('SELECT id FROM stationery_templates WHERE id = ?', [$tid])) {
                $db->insert('stationery_customer_permissions', ['customer_id' => $customerId, 'template_id' => $tid, 'can_order' => 0, 'can_custom' => 0, 'can_reorder' => 0, 'created_by' => $userId]);
            }
        }
        AuditLog::log('update', 'stationery', 'customer', $customerId, 'Droits du portail papeterie modifiés');
    }

    public static function hiddenTemplates(int $customerId): array
    {
        return array_map('intval', array_column(self::db()->fetchAll('SELECT template_id FROM stationery_customer_permissions WHERE customer_id = ? AND template_id IS NOT NULL AND can_order = 0', [$customerId]), 'template_id'));
    }

    /** Modèles visibles par le client (publics + les siens, moins ceux masqués ; médicaux seulement si profil vérifié). */
    public static function templates(int $customerId): array
    {
        $hidden = self::hiddenTemplates($customerId);
        return array_values(array_filter(StationeryTemplates::forPortal($customerId), static fn($t) => !in_array((int) $t['id'], $hidden, true)));
    }

    public static function template(int $customerId, int $templateId): array
    {
        foreach (self::templates($customerId) as $t) {
            if ((int) $t['id'] === $templateId) {
                return StationeryTemplates::get($templateId);
            }
        }
        throw new \DomainException(t('st.err.not_found'));
    }

    /** Créations du client (lecture seule côté portail). */
    public static function designs(int $customerId, int $limit = 100): array
    {
        return self::db()->fetchAll("SELECT d.id, d.number, d.title, d.status, d.quantity, d.price_ht, d.proof_id, d.created_at, d.approved_at, d.delivered_at,
                t.name AS type_name, t.name_ar AS type_name_ar, so.number AS sales_order_number
            FROM stationery_designs d JOIN stationery_document_types t ON t.id = d.document_type_id
            LEFT JOIN sales_orders so ON so.id = d.sales_order_id
            WHERE d.customer_id = ? AND d.status <> 'cancelled' ORDER BY d.id DESC LIMIT " . max(1, min(500, $limit)), [$customerId]);
    }

    public static function design(int $customerId, int $id): array
    {
        $d = StationeryDesigns::find($id);
        if (!$d || (int) $d['customer_id'] !== $customerId) {
            throw new \DomainException(t('st.err.not_found'));
        }
        return $d;
    }

    public static function requests(int $customerId): array
    {
        return self::db()->fetchAll('SELECT r.*, tp.name AS template_name, dt.name AS type_name, d.number AS design_number, d.status AS design_status
            FROM stationery_portal_requests r LEFT JOIN stationery_templates tp ON tp.id = r.template_id
            LEFT JOIN stationery_document_types dt ON dt.id = r.document_type_id LEFT JOIN stationery_designs d ON d.id = r.design_id
            WHERE r.customer_id = ? ORDER BY r.id DESC LIMIT 200', [$customerId]);
    }

    /** Demandes pour l'équipe. */
    public static function inbox(?string $status = null): array
    {
        $where = $status && in_array($status, ['submitted', 'in_design', 'converted', 'cancelled'], true) ? 'WHERE r.status = ?' : '';
        return self::db()->fetchAll("SELECT r.*, COALESCE(NULLIF(c.company_name, ''), c.full_name) AS customer_name, tp.name AS template_name, dt.name AS type_name, d.number AS design_number
            FROM stationery_portal_requests r JOIN customers c ON c.id = r.customer_id LEFT JOIN stationery_templates tp ON tp.id = r.template_id
            LEFT JOIN stationery_document_types dt ON dt.id = r.document_type_id LEFT JOIN stationery_designs d ON d.id = r.design_id
            {$where} ORDER BY r.status = 'submitted' DESC, r.id DESC LIMIT 300", $where ? [$status] : []);
    }

    public static function request(int $id): array
    {
        $r = self::db()->fetch('SELECT r.*, COALESCE(NULLIF(c.company_name, \'\'), c.full_name) AS customer_name FROM stationery_portal_requests r JOIN customers c ON c.id = r.customer_id WHERE r.id = ?', [$id]);
        if (!$r) {
            throw new \DomainException(t('st.err.not_found'));
        }
        $r['fields'] = json_decode((string) ($r['fields'] ?? '[]'), true) ?: [];
        return $r;
    }

    /**
     * Demande du client. $in : kind, template_id | document_type_id | design_id, quantity, fields[], notes, profile_id
     * $logo : ['tmp' => …, 'size' => …] facultatif (création sur mesure).
     */
    public static function submit(array $pc, array $in, ?array $logo = null): array
    {
        $customer = (int) $pc['customer_id'];
        $kind = in_array($in['kind'] ?? '', self::KINDS, true) ? $in['kind'] : 'template';
        $perm = self::permissions($customer);
        if (($kind === 'template' && !$perm['can_order']) || ($kind === 'custom' && !$perm['can_custom']) || ($kind === 'reorder' && !$perm['can_reorder'])) {
            throw new \DomainException(t('st.err.portal_forbidden'));
        }
        $db = self::db();
        $qty = max(1, min(1000000, (int) ($in['quantity'] ?? 0)));
        $row = ['customer_id' => $customer, 'portal_customer_id' => (int) ($pc['id'] ?? 0) ?: null, 'kind' => $kind, 'quantity' => $qty,
            'notes' => mb_substr(trim((string) ($in['notes'] ?? '')), 0, 2000) ?: null];
        $profile = (int) ($in['profile_id'] ?? 0);
        if ($profile && !$db->fetchColumn('SELECT id FROM stationery_customer_profiles WHERE id = ? AND customer_id = ? AND deleted_at IS NULL', [$profile, $customer])) {
            throw new \DomainException(t('st.err.profile_mismatch'));
        }
        $row['profile_id'] = $profile ?: null;
        $label = '';
        if ($kind === 'template') {
            $tpl = self::template($customer, (int) ($in['template_id'] ?? 0));
            $row['template_id'] = (int) $tpl['id'];
            $row['document_type_id'] = (int) $tpl['document_type_id'];
            $fields = [];
            foreach ($tpl['layout']['fields'] ?? [] as $k => $f) {
                if (!empty($f['portal']) && isset($in['fields'][$k])) {
                    $fields[$k] = mb_substr(trim((string) $in['fields'][$k]), 0, 500);
                }
            }
            $row['fields'] = json_encode($fields, JSON_UNESCAPED_UNICODE);
            $label = $tpl['name'];
        } elseif ($kind === 'custom') {
            $type = StationeryCatalog::type((int) ($in['document_type_id'] ?? 0));
            if ((int) $type['is_medical'] && !self::hasVerifiedMedical($customer)) {
                throw new \DomainException(t('st.err.medical_required'));
            }
            $row['document_type_id'] = (int) $type['id'];
            if ($row['notes'] === null) {
                throw new \DomainException(t('st.err.notes_required'));
            }
            $label = $type['name'];
        } else {
            $d = self::design($customer, (int) ($in['design_id'] ?? 0));
            if (!in_array($d['status'], self::REORDERABLE, true) || !$d['approved_version_id']) {
                throw new \DomainException(t('st.err.reorder_not_allowed'));
            }
            $row['design_id'] = (int) $d['id'];
            $row['document_type_id'] = (int) $d['document_type_id'];
            $row['template_id'] = $d['template_id'];
            $label = $d['title'];
        }
        if ($logo && is_file($logo['tmp'])) {
            $row['logo'] = BonAssets::store($logo['tmp'], (int) $logo['size']);
        }
        [$id, $row['number']] = $db->transaction(static function (Database $db) use ($row): array {
            $row['number'] = DocumentNumber::next('stationery_request');
            return [(int) $db->insert('stationery_portal_requests', $row), $row['number']];
        });
        StationeryNumbering::log($row['design_id'] ?? null, 'portal_request', $id, 'submitted', $row['number'] . ' — ' . $kind . ' — ' . $label . ' × ' . $qty);
        NotificationService::create('stationery_request', 'Papeterie : nouvelle demande ' . $row['number'], $label . ' × ' . $qty,
            url('stationery/portal/requests/' . $id), 'info', null, null, 'st_req_' . $id, 'stationery_request', $id);
        return ['id' => $id, 'number' => $row['number']];
    }

    private static function hasVerifiedMedical(int $customerId): bool
    {
        foreach (StationeryProfiles::forCustomer($customerId) as $p) {
            if (StationeryProfiles::medicalVerified($p)) {
                return true;
            }
        }
        return false;
    }

    /** Transforme une demande en création (équipe). */
    public static function convert(int $requestId): int
    {
        $r = self::request($requestId);
        if ($r['status'] !== 'submitted') {
            throw new \DomainException(t('st.err.request_done'));
        }
        if ($r['kind'] === 'reorder') {
            $designId = StationeryDesigns::reorder((int) $r['design_id'], (int) $r['quantity']);
        } else {
            $in = ['customer_id' => (int) $r['customer_id'], 'profile_id' => $r['profile_id'], 'quantity' => (int) $r['quantity'],
                'instructions' => trim(($r['notes'] ?? '') . ($r['logo'] ? "\nLogo fourni par le client (portail)." : ''))];
            if ($r['template_id']) {
                $in['template_id'] = (int) $r['template_id'];
                $in['fields'] = $r['fields'];
            } else {
                $in['document_type_id'] = (int) $r['document_type_id'];
            }
            $designId = StationeryDesigns::create($in, $requestId);
            // Logo transmis : appliqué au profil s'il n'en a pas
            if ($r['logo']) {
                $d = StationeryDesigns::get($designId);
                if ($d['profile_id'] && empty($d['profile']['logo'])) {
                    self::db()->update('stationery_customer_profiles', ['logo' => $r['logo']], 'id = :id', ['id' => $d['profile_id']]);
                }
            }
        }
        self::db()->update('stationery_portal_requests', ['status' => 'in_design', 'design_id' => $designId], 'id = :id', ['id' => $requestId]);
        self::db()->update('stationery_designs', ['portal_request_id' => $requestId], 'id = :id', ['id' => $designId]);
        StationeryNumbering::log($designId, 'portal_request', $requestId, 'converted', $r['number'] . ' → création');
        AuditLog::log('update', 'stationery', 'stationery_request', $requestId, 'Demande ' . $r['number'] . ' transformée en création');
        return $designId;
    }

    public static function cancel(int $requestId, ?int $customerId = null): void
    {
        $r = self::request($requestId);
        if ($customerId !== null && (int) $r['customer_id'] !== $customerId) {
            throw new \DomainException(t('st.err.not_found'));
        }
        if ($r['status'] !== 'submitted') {
            throw new \DomainException(t('st.err.request_done'));
        }
        self::db()->update('stationery_portal_requests', ['status' => 'cancelled'], 'id = :id', ['id' => $requestId]);
        StationeryNumbering::log(null, 'portal_request', $requestId, 'cancelled', $r['number']);
    }

    /** Ouvre le BAT d'une création du client : nouveau lien sécurisé (les précédents sont révoqués). */
    public static function proofLink(int $customerId, int $designId): string
    {
        $d = self::design($customerId, $designId);
        if (!$d['proof_id'] || $d['status'] !== 'waiting_approval') {
            throw new \DomainException(t('st.err.no_proof'));
        }
        return \App\Services\Proof\ProofPortal::createLink((int) $d['proof_id']);
    }
}
