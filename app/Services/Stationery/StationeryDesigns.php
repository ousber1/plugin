<?php
declare(strict_types=1);

namespace App\Services\Stationery;

use App\Core\AuditLog;
use App\Core\Auth;
use App\Core\Database;
use App\Core\Settings;
use App\Core\DocumentNumber;
use App\Services\Serial\SerialFormat;
use App\Services\Serial\SerialSeries;

/**
 * Créations de papeterie : un document conçu pour un client (profil de marque), à partir d'un modèle.
 * Mise en page enregistrée avec verrou optimiste ; versions figées (BAT) avec PDF et empreinte SHA-256.
 * Une fois commandée, la création est verrouillée : la production imprime exactement la version approuvée.
 */
final class StationeryDesigns
{
    public const EDITABLE = ['draft', 'design', 'waiting_info', 'waiting_approval', 'approved'];

    private static function db(): Database
    {
        return Database::instance();
    }

    public static function dir(): string
    {
        $d = BASE_PATH . '/storage/stationery' . (defined('HOC_TESTING') ? '/tests' : '') . '/files';
        if (!is_dir($d)) {
            @mkdir($d, 0775, true);
        }
        $root = dirname($d);
        if (!is_file($root . '/.htaccess')) {
            @file_put_contents($root . '/.htaccess', "Require all denied\nDeny from all\n");
            @file_put_contents($root . '/index.html', '');
        }
        return $d;
    }

    public static function find(int $id): ?array
    {
        $d = self::db()->fetch("SELECT d.*, COALESCE(NULLIF(c.company_name, ''), c.full_name) AS customer_name, c.code AS customer_code, c.phone AS customer_phone,
                c.email AS customer_email, t.name AS type_name, t.name_ar AS type_name_ar, t.code AS type_code, s.name AS template_name,
                p.label AS profile_label, u.full_name AS assignee_name, q.number AS quotation_number, so.number AS sales_order_number,
                po.number AS production_number, po.status AS production_status, cp.number AS proof_number, cp.status AS proof_status,
                n.name AS numbering_name
            FROM stationery_designs d JOIN customers c ON c.id = d.customer_id JOIN stationery_document_types t ON t.id = d.document_type_id
            LEFT JOIN stationery_templates s ON s.id = d.template_id LEFT JOIN stationery_customer_profiles p ON p.id = d.profile_id
            LEFT JOIN users u ON u.id = d.assigned_to LEFT JOIN quotations q ON q.id = d.quotation_id LEFT JOIN sales_orders so ON so.id = d.sales_order_id
            LEFT JOIN production_orders po ON po.id = d.production_order_id LEFT JOIN client_proofs cp ON cp.id = d.proof_id
            LEFT JOIN stationery_numbering_series n ON n.id = d.numbering_id
            WHERE d.id = ? AND d.deleted_at IS NULL", [$id]);
        if (!$d) {
            return null;
        }
        $d['layout'] = json_decode((string) $d['layout'], true) ?: StationeryLayout::blank(210, 297);
        $d['finishing'] = $d['finishing'] ? (json_decode((string) $d['finishing'], true) ?: []) : [];
        $d['type'] = StationeryCatalog::type((int) $d['document_type_id']);
        $d['profile'] = $d['profile_id'] ? StationeryProfiles::find((int) $d['profile_id']) : null;
        return $d;
    }

    public static function get(int $id): array
    {
        return self::find($id) ?? throw new \DomainException(t('st.err.design_not_found'));
    }

    public static function search(array $f, int $limit, int $offset): array
    {
        $w = ['d.deleted_at IS NULL'];
        $p = [];
        if (($q = trim((string) ($f['q'] ?? ''))) !== '') {
            $w[] = '(d.number LIKE ? OR d.title LIKE ? OR c.full_name LIKE ? OR c.company_name LIKE ?)';
            array_push($p, ...array_fill(0, 4, '%' . $q . '%'));
        }
        if (in_array($f['status'] ?? '', StationeryCatalog::STATUSES, true)) {
            $w[] = 'd.status = ?';
            $p[] = $f['status'];
        } elseif (($f['status'] ?? '') === 'active') {
            $w[] = "d.status NOT IN ('delivered','cancelled')";
        } elseif (($f['status'] ?? '') === 'production') {
            $w[] = "d.status IN ('ready','printing','finishing','quality_control','ready_delivery')";
        }
        foreach (['customer' => 'd.customer_id', 'type' => 'd.document_type_id', 'assignee' => 'd.assigned_to'] as $k => $col) {
            if ((int) ($f[$k] ?? 0) > 0) {
                $w[] = "{$col} = ?";
                $p[] = (int) $f[$k];
            }
        }
        $where = implode(' AND ', $w);
        return [
            'rows' => self::db()->fetchAll("SELECT d.id, d.number, d.title, d.status, d.quantity, d.price_ht, d.total_cost, d.deadline, d.updated_at, d.created_at,
                    d.production_order_id, d.sales_order_id, d.proof_id, COALESCE(NULLIF(c.company_name, ''), c.full_name) AS customer_name, t.name AS type_name,
                    t.code AS type_code, u.full_name AS assignee_name, d.layout
                FROM stationery_designs d JOIN customers c ON c.id = d.customer_id JOIN stationery_document_types t ON t.id = d.document_type_id
                LEFT JOIN users u ON u.id = d.assigned_to WHERE {$where} ORDER BY FIELD(d.status, 'cancelled', 'delivered'), d.deadline IS NULL, d.deadline, d.id DESC
                LIMIT {$limit} OFFSET {$offset}", $p),
            'total' => (int) self::db()->fetchColumn("SELECT COUNT(*) FROM stationery_designs d JOIN customers c ON c.id = d.customer_id WHERE {$where}", $p),
        ];
    }

    /**
     * Nouvelle création. $in : customer_id, profile_id, template_id | document_type_id, title, quantity, deadline
     */
    public static function create(array $in, ?int $portalRequestId = null): int
    {
        $db = self::db();
        $customer = (int) ($in['customer_id'] ?? 0);
        if (!$customer || !$db->fetchColumn('SELECT id FROM customers WHERE id = ? AND deleted_at IS NULL', [$customer])) {
            throw new \DomainException(t('st.err.customer_required'));
        }
        $profile = (int) ($in['profile_id'] ?? 0) ?: null;
        if ($profile && !$db->fetchColumn('SELECT id FROM stationery_customer_profiles WHERE id = ? AND customer_id = ? AND deleted_at IS NULL', [$profile, $customer])) {
            throw new \DomainException(t('st.err.profile_mismatch'));
        }
        $profile ??= ((int) $db->fetchColumn('SELECT id FROM stationery_customer_profiles WHERE customer_id = ? AND deleted_at IS NULL ORDER BY is_default DESC, id LIMIT 1', [$customer]) ?: null);
        $tpl = (int) ($in['template_id'] ?? 0) ? StationeryTemplates::get((int) $in['template_id']) : null;
        if ($tpl && $tpl['customer_id'] && (int) $tpl['customer_id'] !== $customer) {
            throw new \DomainException(t('st.err.template_other_customer'));
        }
        $type = StationeryCatalog::type($tpl ? (int) $tpl['document_type_id'] : (int) ($in['document_type_id'] ?? 0));
        $prof = $profile ? StationeryProfiles::find($profile) : null;
        // Documents médicaux : réservés aux professionnels de santé vérifiés
        if ((int) $type['is_medical'] && (bool) Settings::get('st_require_medical_verification', true) && !StationeryProfiles::medicalVerified($prof)) {
            throw new \DomainException(t('st.err.medical_required'));
        }
        $layout = $tpl ? $tpl['layout'] : StationeryStarters::layout($type);
        if ($prof) {
            $layout = StationeryLayout::applyFont($layout, (string) $prof['font_family']);
        }
        if (!empty($in['fields']) && is_array($in['fields'])) {
            foreach ($in['fields'] as $k => $v) {
                if (isset($layout['fields'][$k])) {
                    $layout['fields'][$k]['default'] = mb_substr(trim((string) $v), 0, 500);
                }
            }
        }
        $layout = StationeryLayout::normalize($layout);
        $qty = max(1, min(1000000, (int) ($in['quantity'] ?? $type['default_qty'])));
        $title = mb_substr(trim((string) ($in['title'] ?? '')), 0, 190) ?: $type['name'] . ($prof ? ' — ' . $prof['company_name'] : '');
        $deadline = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($in['deadline'] ?? '')) ? $in['deadline'] : null;
        $numbering = (int) ($in['numbering_id'] ?? 0) ?: null;
        if (!$numbering && (int) $type['is_numbered']) {
            // Série existante de ce client pour ce type (la numérotation continue d'une commande à l'autre)
            $numbering = (int) $db->fetchColumn('SELECT id FROM stationery_numbering_series WHERE customer_id = ? AND (document_type_id = ? OR document_type_id IS NULL)
                AND is_active = 1 ORDER BY document_type_id IS NULL, id LIMIT 1', [$customer, $type['id']]) ?: null;
        }
        $paper = (int) ($in['paper_id'] ?? 0) ?: ((int) Settings::get('st_default_paper_id', 1) ?: null);
        if ($paper && !$db->fetchColumn('SELECT id FROM imposition_papers WHERE id = ?', [$paper])) {
            $paper = null;
        }
        $id = $db->transaction(static function (Database $db) use ($customer, $profile, $tpl, $type, $layout, $qty, $title, $deadline, $numbering, $paper, $portalRequestId, $in): int {
            $id = (int) $db->insert('stationery_designs', [
                'number' => DocumentNumber::next('stationery_design'), 'customer_id' => $customer, 'profile_id' => $profile, 'template_id' => $tpl['id'] ?? null,
                'document_type_id' => (int) $type['id'], 'title' => $title, 'status' => 'draft', 'layout' => json_encode($layout, JSON_UNESCAPED_UNICODE),
                'quantity' => $qty, 'paper_id' => $paper, 'numbering_id' => $numbering, 'deadline' => $deadline, 'portal_request_id' => $portalRequestId,
                'reorder_of_id' => (int) ($in['reorder_of_id'] ?? 0) ?: null,
                'instructions' => mb_substr(trim((string) ($in['instructions'] ?? '')), 0, 4000) ?: null, 'assigned_to' => (int) ($in['assigned_to'] ?? 0) ?: null,
                'created_by' => Auth::id(),
            ]);
            if ((int) $type['is_carnet']) {
                StationeryCarnet::init($id, max(1, $qty <= 1000 ? $qty : 10));
            }
            return $id;
        });
        if ($tpl) {
            StationeryTemplates::touch((int) $tpl['id']);
        }
        StationeryNumbering::log($id, 'design', $id, 'created', 'Création ' . $title . ($tpl ? ' (modèle « ' . $tpl['name'] . ' »)' : ''));
        AuditLog::log('create', 'stationery', 'stationery_design', $id, 'Création papeterie : ' . $title);
        return $id;
    }

    /** Enregistre la mise en page (studio). $expected : révision lue ; un conflit est refusé. */
    public static function saveLayout(int $id, array $layout, ?int $expected): int
    {
        $layout = StationeryLayout::normalize($layout);
        $json = json_encode($layout, JSON_UNESCAPED_UNICODE);
        $res = self::db()->transaction(static function (Database $db) use ($id, $json, $expected): array {
            $d = $db->fetch('SELECT id, status, version, layout FROM stationery_designs WHERE id = ? AND deleted_at IS NULL FOR UPDATE', [$id]) ?? throw new \DomainException(t('st.err.design_not_found'));
            if (!in_array($d['status'], self::EDITABLE, true)) {
                throw new \DomainException(t('st.err.locked'));
            }
            if ($expected !== null && $expected !== (int) $d['version']) {
                throw new \DomainException(t('st.err.conflict'));
            }
            if ($d['layout'] === $json) {
                return [(int) $d['version'], false];
            }
            $upd = ['layout' => $json, 'version' => (int) $d['version'] + 1];
            // Modifier une création envoyée ou approuvée la renvoie en conception : il faudra un nouveau BAT
            if (in_array($d['status'], ['waiting_approval', 'approved'], true)) {
                $upd['status'] = 'design';
                $upd['approved_version_id'] = null;
                $upd['approved_at'] = null;
            } elseif ($d['status'] === 'draft') {
                $upd['status'] = 'design';
                $upd['design_started_at'] = date('Y-m-d H:i:s');
            }
            $db->update('stationery_designs', $upd, 'id = :id', ['id' => $id]);
            return [(int) $upd['version'], $d['status'] === 'approved' || $d['status'] === 'waiting_approval'];
        });
        if ($res[1]) {
            StationeryNumbering::log($id, 'design', $id, 'reopened', 'Création modifiée après envoi du BAT : nouvel accord requis');
        }
        return $res[0];
    }

    public static function update(int $id, array $in): void
    {
        $d = self::get($id);
        $locked = !in_array($d['status'], self::EDITABLE, true);
        $row = ['title' => mb_substr(trim((string) ($in['title'] ?? $d['title'])), 0, 190) ?: $d['title']];
        if (array_key_exists('deadline', $in)) {
            $row['deadline'] = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $in['deadline']) ? $in['deadline'] : null;
        }
        if (array_key_exists('instructions', $in)) {
            $row['instructions'] = mb_substr(trim((string) $in['instructions']), 0, 4000) ?: null;
        }
        if (array_key_exists('assigned_to', $in)) {
            $u = (int) $in['assigned_to'] ?: null;
            $row['assigned_to'] = $u && self::db()->fetchColumn('SELECT id FROM users WHERE id = ? AND is_active = 1', [$u]) ? $u : null;
        }
        if (!$locked) {
            $has = static fn(string $k): bool => array_key_exists($k, $in);
            if ($has('quantity')) {
                $row['quantity'] = max(1, min(1000000, (int) $in['quantity']));
            }
            if ($has('paper_id')) {
                $paper = (int) $in['paper_id'] ?: null;
                $row['paper_id'] = $paper && self::db()->fetchColumn('SELECT id FROM imposition_papers WHERE id = ?', [$paper]) ? $paper : null;
            }
            if ($has('machine_id')) {
                $machine = (int) $in['machine_id'] ?: null;
                $row['machine_id'] = $machine && self::db()->fetchColumn('SELECT id FROM machines WHERE id = ? AND deleted_at IS NULL', [$machine]) ? $machine : null;
            }
            if ($has('numbering_id')) {
                $num = (int) $in['numbering_id'] ?: null;
                if ($num && !self::db()->fetchColumn('SELECT id FROM stationery_numbering_series WHERE id = ? AND (customer_id IS NULL OR customer_id = ?)', [$num, $d['customer_id']])) {
                    throw new \DomainException(t('st.err.series_other_customer'));
                }
                if ($num !== ($d['numbering_id'] ? (int) $d['numbering_id'] : null) && StationeryNumbering::activeForDesign($id)) {
                    throw new \DomainException(t('st.err.series_locked'));
                }
                $row['numbering_id'] = $num;
            }
            if ($has('profile_id')) {
                $prof = (int) $in['profile_id'] ?: null;
                if ($prof && !self::db()->fetchColumn('SELECT id FROM stationery_customer_profiles WHERE id = ? AND customer_id = ? AND deleted_at IS NULL', [$prof, $d['customer_id']])) {
                    throw new \DomainException(t('st.err.profile_mismatch'));
                }
                if ((int) $d['type']['is_medical'] && !StationeryProfiles::medicalVerified($prof ? StationeryProfiles::find($prof) : null)) {
                    throw new \DomainException(t('st.err.medical_required'));
                }
                $row['profile_id'] = $prof;
            }
            if ($has('finishing')) {
                $row['finishing'] = json_encode(array_slice(array_values(array_filter(array_map('strval', (array) $in['finishing']), static fn($v) => in_array($v,
                    ['lamination_matte', 'lamination_gloss', 'rounded_corners', 'folding', 'drilling', 'varnish', 'stamping'], true))), 0, 10));
            }
        }
        self::db()->update('stationery_designs', $row, 'id = :id', ['id' => $id]);
        StationeryNumbering::log($id, 'design', $id, 'updated', 'Fiche modifiée');
    }

    /** Valeurs des champs dynamiques d'une création. */
    public static function values(array $d): array
    {
        $customer = self::db()->fetch('SELECT * FROM customers WHERE id = ?', [$d['customer_id']]);
        // Sans profil de marque : coordonnées de la fiche client POS
        $v = StationeryProfiles::values($d['profile'] ?? StationeryProfiles::fromCustomer((int) $d['customer_id']), $customer);
        foreach ($d['layout']['fields'] ?? [] as $k => $f) {
            $v[$k] = (string) ($f['default'] ?? '');
        }
        $v['date'] = date('d/m/Y');
        $v['_logo'] = !empty(StationeryProfiles::company($d['profile'] ?? null)['logo_path']);
        return $v;
    }

    /** Numéro d'exemple pour un BAT : premier numéro réservé, sinon prochain numéro de la série. */
    public static function sampleNumber(array $d): string
    {
        $r = StationeryNumbering::activeForDesign((int) $d['id']);
        if ($r) {
            return (string) $r['first_code'];
        }
        if ($d['numbering_id']) {
            $n = StationeryNumbering::find((int) $d['numbering_id']);
            if ($n) {
                return SerialFormat::format(SerialSeries::config($n), (int) $n['next_number']);
            }
        }
        return (int) $d['type']['is_numbered'] ? '000001' : '';
    }

    /**
     * PDF d'une création.
     * $mode : proof (un jeu d'exemple, teinte papier simulée, légende BAT) | print (tous les numéros réservés et exemplaires) | sample (aperçu)
     */
    public static function pdf(array $d, string $mode = 'proof', ?array $layout = null, ?string $caption = null): array
    {
        $layout ??= $d['layout'];
        $spec = (int) $d['type']['is_carnet'] ? StationeryCarnet::spec((int) $d['id']) : null;
        $copies = StationeryCarnet::printCopies($spec);
        $values = self::values($d);
        $records = [['number' => self::sampleNumber($d)]];
        if ($mode === 'print' && ((int) $d['type']['is_numbered'] || $spec)) {
            $r = StationeryNumbering::activeForDesign((int) $d['id']) ?? throw new \DomainException(t('st.err.reserve_first'));
            $records = array_map(static fn($c) => ['number' => $c], StationeryNumbering::codes($r));
        } elseif ($mode === 'print' && !(int) $d['type']['is_numbered']) {
            // Document non numéroté : un exemplaire maître (la quantité est imprimée sur machine)
            $records = [['number' => '']];
        }
        $res = StationeryRenderer::document($layout, ['title' => self::fileName($d, $mode === 'print' ? 'print' : 'proof'), 'company' => StationeryProfiles::company($d['profile'] ?? null),
            'values' => $values, 'records' => $records, 'copies' => $copies, 'marks' => true,
            'proof' => $mode === 'print' ? null : ($caption ?? ('BAT ' . $d['number'] . ' — ' . date('d/m/Y H:i')))]);
        return $res;
    }

    /** Nom normalisé : HO-[CLIENT]-[DOCUMENT]-[COMMANDE]-[VERSION].pdf */
    public static function fileName(array $d, string $kind = 'print', ?int $version = null): string
    {
        $slug = static fn(string $s, int $max) => mb_substr(trim((string) preg_replace('/[^A-Za-z0-9]+/', '-', strtoupper(iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $s) ?: $s)), '-'), 0, $max) ?: 'X';
        $order = $d['sales_order_number'] ?? null ?: $d['number'];
        $v = $version ?? (int) ($d['version'] ?? 1);
        return 'HO-' . $slug((string) $d['customer_name'], 24) . '-' . $slug((string) $d['type_name'], 24) . '-' . $slug((string) $order, 24) . '-V' . $v
            . ($kind === 'print' ? '' : '-' . strtoupper($kind)) . '.pdf';
    }

    /** Fige la mise en page courante : version, PDF de BAT, empreinte, contrôle avant impression. */
    public static function snapshot(int $id, string $note = ''): array
    {
        $d = self::get($id);
        $values = self::values($d);
        $no = (int) self::db()->fetchColumn('SELECT COALESCE(MAX(version_no), 0) + 1 FROM stationery_design_versions WHERE design_id = ?', [$id]);
        $pdf = self::pdf($d, 'proof', null, 'BAT ' . $d['number'] . ' V' . $no . ' — ' . date('d/m/Y H:i'));
        $pf = StationeryPreflight::check($d, $d['layout'], $values, $d['profile'], $pdf['warnings']);
        $name = bin2hex(random_bytes(12)) . '.pdf';
        file_put_contents(self::dir() . '/' . $name, $pdf['pdf']);
        $spec = (int) $d['type']['is_carnet'] ? StationeryCarnet::spec($id) : null;
        $vid = (int) self::db()->insert('stationery_design_versions', ['design_id' => $id, 'version_no' => $no, 'layout' => json_encode($d['layout'], JSON_UNESCAPED_UNICODE),
            'specs' => json_encode(['quantity' => (int) $d['quantity'], 'paper_id' => $d['paper_id'], 'finishing' => $d['finishing'], 'carnet' => $spec ? array_diff_key($spec, ['calc' => 1]) : null,
                'page' => $d['layout']['page']], JSON_UNESCAPED_UNICODE),
            'pdf_path' => $name, 'checksum' => hash('sha256', $pdf['pdf']), 'preflight' => json_encode($pf, JSON_UNESCAPED_UNICODE), 'note' => mb_substr($note, 0, 255) ?: null,
            'created_by' => Auth::id()]);
        return ['id' => $vid, 'version_no' => $no, 'path' => self::dir() . '/' . $name, 'preflight' => $pf, 'pages' => $pdf['pages']];
    }

    public static function versions(int $id): array
    {
        return self::db()->fetchAll('SELECT v.id, v.version_no, v.status, v.checksum, v.note, v.created_at, v.preflight, v.proof_version_id, u.full_name
            FROM stationery_design_versions v LEFT JOIN users u ON u.id = v.created_by WHERE v.design_id = ? ORDER BY v.version_no DESC', [$id]);
    }

    public static function version(int $id, int $versionId): array
    {
        $v = self::db()->fetch('SELECT * FROM stationery_design_versions WHERE id = ? AND design_id = ?', [$versionId, $id]) ?? throw new \DomainException(t('st.err.not_found'));
        $v['layout'] = json_decode((string) $v['layout'], true);
        return $v;
    }

    public static function setStatus(int $id, string $to, string $note = ''): void
    {
        $d = self::get($id);
        if (!in_array($to, StationeryCatalog::TRANSITIONS[$d['status']] ?? [], true)) {
            throw new \DomainException(t('st.err.transition', ['from' => t('st.status.' . $d['status']), 'to' => t('st.status.' . $to)]));
        }
        if (in_array($to, StationeryCatalog::PRODUCTION_STAGES, true) || in_array($to, ['ready_delivery', 'delivered'], true)) {
            StationeryWorkflow::production($d, $to, $note);
            return;
        }
        if ($to === 'cancelled' && $d['production_order_id']) {
            throw new \DomainException(t('st.err.cancel_ordered'));
        }
        self::db()->update('stationery_designs', ['status' => $to], 'id = :id', ['id' => $id]);
        if ($to === 'cancelled') {
            foreach (self::db()->fetchAll("SELECT id FROM stationery_numbering_reservations WHERE design_id = ? AND status = 'reserved'", [$id]) as $r) {
                StationeryNumbering::cancel((int) $r['id'], 'Création annulée' . ($note !== '' ? ' : ' . $note : ''));
            }
        }
        StationeryNumbering::log($id, 'design', $id, 'status', t('st.status.' . $d['status']) . ' → ' . t('st.status.' . $to) . ($note !== '' ? ' — ' . $note : ''));
        if ($to === 'waiting_info') {
            \App\Services\NotificationService::create('stationery_status', $d['number'] . ' : ' . t('st.status.waiting_info'), $d['title'], 'stationery/designs/' . $id, 'warning');
        }
    }

    public static function duplicate(int $id): int
    {
        $d = self::get($id);
        $new = self::create(['customer_id' => $d['customer_id'], 'profile_id' => $d['profile_id'], 'document_type_id' => $d['document_type_id'],
            'title' => mb_substr($d['title'] . ' (copie)', 0, 190), 'quantity' => $d['quantity'], 'paper_id' => $d['paper_id'], 'numbering_id' => $d['numbering_id']]);
        self::db()->update('stationery_designs', ['layout' => json_encode($d['layout'], JSON_UNESCAPED_UNICODE), 'template_id' => $d['template_id']], 'id = :id', ['id' => $new]);
        if ((int) $d['type']['is_carnet'] && ($spec = StationeryCarnet::spec($id))) {
            StationeryCarnet::save($new, $spec + ['copies' => $spec['copies']]);
        }
        return $new;
    }

    /**
     * Recommande en un clic : nouvelle création identique à la version approuvée d'une commande passée.
     * Le contenu n'a pas changé : l'accord précédent est repris (tracé), la numérotation continuera la série.
     */
    public static function reorder(int $id, ?int $quantity = null): int
    {
        $d = self::get($id);
        if (!$d['approved_version_id']) {
            throw new \DomainException(t('st.err.reorder_unapproved'));
        }
        $v = self::version($id, (int) $d['approved_version_id']);
        $new = self::create(['customer_id' => $d['customer_id'], 'profile_id' => $d['profile_id'], 'document_type_id' => $d['document_type_id'],
            'title' => $d['title'], 'quantity' => $quantity ?: $d['quantity'], 'paper_id' => $d['paper_id'], 'numbering_id' => $d['numbering_id'], 'reorder_of_id' => $id]);
        $db = self::db();
        $db->update('stationery_designs', ['layout' => json_encode($v['layout'], JSON_UNESCAPED_UNICODE), 'template_id' => $d['template_id'], 'machine_id' => $d['machine_id'],
            'finishing' => json_encode($d['finishing'])], 'id = :id', ['id' => $new]);
        if ((int) $d['type']['is_carnet'] && ($spec = StationeryCarnet::spec($id))) {
            $spec['books'] = $quantity ?: $spec['books'];
            StationeryCarnet::save($new, $spec);
        }
        $snap = self::snapshot($new, 'Recommande de ' . $d['number'] . ' V' . $v['version_no'] . ' (accord repris, empreinte ' . substr((string) $v['checksum'], 0, 12) . '…)');
        $db->update('stationery_design_versions', ['status' => 'approved'], 'id = :id', ['id' => $snap['id']]);
        $db->update('stationery_designs', ['status' => 'approved', 'approved_version_id' => $snap['id'], 'approved_at' => date('Y-m-d H:i:s')], 'id = :id', ['id' => $new]);
        StationeryNumbering::log($new, 'design', $new, 'reorder', 'Recommande de ' . $d['number'] . ' : version approuvée V' . $v['version_no'] . ' reprise sans modification');
        StationeryNumbering::log($id, 'design', $id, 'reordered', 'Recommandé → nouvelle création');
        return $new;
    }

    public static function delete(int $id): void
    {
        $d = self::get($id);
        if ($d['production_order_id'] || $d['sales_order_id']) {
            throw new \DomainException(t('st.err.delete_ordered'));
        }
        if (self::db()->fetchColumn("SELECT id FROM stationery_numbering_reservations WHERE design_id = ? AND status = 'printed'", [$id])) {
            throw new \DomainException(t('st.err.delete_ordered'));
        }
        foreach (self::db()->fetchAll("SELECT id FROM stationery_numbering_reservations WHERE design_id = ? AND status = 'reserved'", [$id]) as $r) {
            StationeryNumbering::cancel((int) $r['id'], 'Création supprimée');
        }
        self::db()->update('stationery_designs', ['deleted_at' => date('Y-m-d H:i:s')], 'id = :id', ['id' => $id]);
        AuditLog::log('delete', 'stationery', 'stationery_design', $id, 'Création ' . $d['number'] . ' supprimée');
    }

    public static function checklist(int $id): array
    {
        $rows = self::db()->fetchAll('SELECT c.item_key, c.checked_at, u.full_name FROM stationery_production_checklists c LEFT JOIN users u ON u.id = c.checked_by WHERE c.design_id = ?', [$id]);
        return array_column($rows, null, 'item_key');
    }

    public static function toggleCheck(int $id, string $key, bool $on): void
    {
        if (!in_array($key, StationeryCatalog::CHECKLIST, true)) {
            throw new \DomainException(t('st.err.not_found'));
        }
        self::get($id);
        if ($on) {
            self::db()->query('INSERT IGNORE INTO stationery_production_checklists (design_id, item_key, checked_by) VALUES (?, ?, ?)', [$id, $key, Auth::id()]);
        } else {
            self::db()->query('DELETE FROM stationery_production_checklists WHERE design_id = ? AND item_key = ?', [$id, $key]);
        }
        StationeryNumbering::log($id, 'design', $id, 'checklist', t('st.check.' . $key) . ($on ? ' ✓' : ' ✗'));
    }

    public static function activity(int $id, int $limit = 80): array
    {
        return self::db()->fetchAll('SELECT a.*, u.full_name FROM stationery_activity_logs a LEFT JOIN users u ON u.id = a.user_id WHERE a.design_id = ? ORDER BY a.id DESC LIMIT ' . $limit, [$id]);
    }
}
