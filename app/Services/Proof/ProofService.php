<?php
declare(strict_types=1);

namespace App\Services\Proof;

use App\Core\AuditLog;
use App\Core\Auth;
use App\Core\Database;
use App\Core\DocumentNumber;
use App\Core\Settings;
use App\Services\NotificationService;

/**
 * Épreuves clients (BAT) : création depuis une commande, versions immuables, commentaires et annotations,
 * décisions du client, demandes de modification, dérogation du responsable et blocage de la production.
 *
 * Règle métier : un ordre de production lié à une épreuve ne passe pas en fabrication tant que le client
 * n'a pas approuvé la version EN COURS (même identifiant de version, empreinte vérifiée), sauf dérogation
 * motivée d'un responsable, enregistrée de façon permanente.
 */
final class ProofService
{
    public const STATUSES = ['draft', 'proof_generated', 'sent', 'viewed', 'under_review', 'changes_requested', 'revision_in_progress', 'resubmitted', 'approved', 'rejected', 'expired', 'cancelled'];
    public const STATUS_TONE = [
        'draft' => 'secondary', 'proof_generated' => 'info', 'sent' => 'primary', 'viewed' => 'primary', 'under_review' => 'warning',
        'changes_requested' => 'warning', 'revision_in_progress' => 'info', 'resubmitted' => 'primary', 'approved' => 'success',
        'rejected' => 'danger', 'expired' => 'dark', 'cancelled' => 'secondary',
    ];
    /** Statuts où le client peut agir (le lien est « en attente du client »). */
    public const WAITING = ['sent', 'viewed', 'under_review', 'resubmitted'];
    /** Statuts encore ouverts (relances, échéance). */
    public const OPEN = ['draft', 'proof_generated', 'sent', 'viewed', 'under_review', 'changes_requested', 'revision_in_progress', 'resubmitted'];
    public const CATEGORIES = ['large_format', 'dtf', 'stickers', 'business_cards', 'flyers', 'banners', 'signage', 'packaging', 'wall_art', 'sublimation', 'custom_design'];
    /** Statuts de production qui exigent un BAT approuvé. */
    public const BLOCKING_FROM = ['production', 'finishing', 'quality_control', 'ready', 'delivery', 'completed'];
    public const MAX_FILES = 30;

    private static function db(): Database
    {
        return Database::instance();
    }

    /* ================================================================== Lecture */

    public static function find(int $id): ?array
    {
        return self::db()->fetch('SELECT p.*, c.full_name AS customer_name, c.company_name, c.phone AS customer_phone, c.whatsapp AS customer_whatsapp,
                c.email AS customer_email, po.number AS production_number, po.status AS production_status, po.assigned_to AS production_assignee,
                so.number AS sales_order_number, d.full_name AS designer_name, u.full_name AS creator_name, ob.full_name AS override_name
            FROM client_proofs p JOIN customers c ON c.id = p.customer_id
            LEFT JOIN production_orders po ON po.id = p.production_order_id
            LEFT JOIN sales_orders so ON so.id = p.sales_order_id
            LEFT JOIN users d ON d.id = p.designer_id
            LEFT JOIN users u ON u.id = p.created_by
            LEFT JOIN users ob ON ob.id = p.override_by
            WHERE p.id = ? AND p.deleted_at IS NULL', [$id]) ?: null;
    }

    public static function get(int $id): array
    {
        return self::find($id) ?? throw new \DomainException(t('cp.err.not_found'));
    }

    public static function customerLabel(array $p): string
    {
        return trim((string) ($p['company_name'] ?: $p['customer_name']));
    }

    public static function versions(int $proofId): array
    {
        return self::db()->fetchAll('SELECT v.*, u.full_name AS author, (SELECT COUNT(*) FROM client_proof_files f WHERE f.version_id = v.id) AS file_count
            FROM client_proof_versions v LEFT JOIN users u ON u.id = v.created_by WHERE v.proof_id = ? ORDER BY v.version_no DESC', [$proofId]);
    }

    public static function version(int $proofId, int $versionId): array
    {
        $v = self::db()->fetch('SELECT * FROM client_proof_versions WHERE id = ? AND proof_id = ?', [$versionId, $proofId]);
        return $v ?: throw new \DomainException(t('cp.err.version_not_found'));
    }

    public static function draftVersion(int $proofId): ?array
    {
        return self::db()->fetch("SELECT * FROM client_proof_versions WHERE proof_id = ? AND status = 'draft' ORDER BY version_no DESC LIMIT 1", [$proofId]) ?: null;
    }

    public static function files(int $versionId): array
    {
        return self::db()->fetchAll('SELECT * FROM client_proof_files WHERE version_id = ? ORDER BY sort_order, id', [$versionId]);
    }

    public static function fileByKey(int $proofId, string $key): ?array
    {
        if (!preg_match('/^[a-f0-9]{24}$/', $key)) {
            return null;
        }
        return self::db()->fetch('SELECT * FROM client_proof_files WHERE public_key = ? AND proof_id = ?', [$key, $proofId]) ?: null;
    }

    public static function comments(int $proofId, ?int $versionId = null, bool $includeInternal = true): array
    {
        $sql = 'SELECT c.*, u.full_name AS user_name, a.kind AS a_kind, a.file_id AS a_file_id, a.page_no AS a_page, a.x AS a_x, a.y AS a_y, a.w AS a_w, a.h AS a_h,
                a.color AS a_color, a.status AS a_status, v.version_no
            FROM client_proof_comments c JOIN client_proof_versions v ON v.id = c.version_id
            LEFT JOIN users u ON u.id = c.user_id LEFT JOIN client_proof_annotations a ON a.id = c.annotation_id WHERE c.proof_id = ?';
        $p = [$proofId];
        if ($versionId !== null) {
            $sql .= ' AND c.version_id = ?';
            $p[] = $versionId;
        }
        if (!$includeInternal) {
            $sql .= ' AND c.is_internal = 0';
        }
        return self::db()->fetchAll($sql . ' ORDER BY c.created_at, c.id', $p);
    }

    public static function annotations(int $versionId): array
    {
        return self::db()->fetchAll('SELECT a.*, c.id AS comment_id, c.body FROM client_proof_annotations a
            LEFT JOIN client_proof_comments c ON c.annotation_id = a.id AND c.parent_id IS NULL WHERE a.version_id = ? ORDER BY a.id', [$versionId]);
    }

    public static function approvals(int $proofId): array
    {
        return self::db()->fetchAll('SELECT a.*, v.version_no, u.full_name AS recorded_name FROM client_proof_approvals a
            JOIN client_proof_versions v ON v.id = a.version_id LEFT JOIN users u ON u.id = a.recorded_by WHERE a.proof_id = ? ORDER BY a.id DESC', [$proofId]);
    }

    public static function approval(int $id): array
    {
        $a = self::db()->fetch('SELECT a.*, v.version_no, v.label AS version_label FROM client_proof_approvals a JOIN client_proof_versions v ON v.id = a.version_id WHERE a.id = ?', [$id]);
        return $a ?: throw new \DomainException(t('cp.err.not_found'));
    }

    public static function revisions(int $proofId): array
    {
        return self::db()->fetchAll('SELECT r.*, fv.version_no AS from_no, tv.version_no AS to_no, u.full_name AS assignee FROM client_proof_revisions r
            JOIN client_proof_versions fv ON fv.id = r.from_version_id LEFT JOIN client_proof_versions tv ON tv.id = r.to_version_id
            LEFT JOIN users u ON u.id = r.assigned_to WHERE r.proof_id = ? ORDER BY r.id DESC', [$proofId]);
    }

    /* ================================================================== Création / modification */

    /** Valeurs par défaut d'une épreuve créée depuis un ordre de production ou un bon de commande. */
    public static function defaults(?int $productionOrderId, ?int $salesOrderId): array
    {
        $d = ['customer_id' => null, 'production_order_id' => null, 'sales_order_id' => null, 'title' => '', 'deadline' => null, 'designer_id' => null, 'category' => 'custom_design'];
        if ($productionOrderId) {
            $o = self::db()->fetch('SELECT id, customer_id, sales_order_id, title, deadline, assigned_to FROM production_orders WHERE id = ? AND deleted_at IS NULL', [$productionOrderId]);
            if (!$o) {
                throw new \DomainException(t('cp.err.production_not_found'));
            }
            $d = array_merge($d, ['customer_id' => (int) $o['customer_id'], 'production_order_id' => (int) $o['id'], 'sales_order_id' => $o['sales_order_id'] ? (int) $o['sales_order_id'] : null,
                'title' => (string) $o['title'], 'designer_id' => $o['assigned_to'] ? (int) $o['assigned_to'] : null]);
            $dz = self::db()->fetchColumn('SELECT designer_id FROM design_orders WHERE production_order_id = ? AND deleted_at IS NULL AND designer_id IS NOT NULL ORDER BY id DESC LIMIT 1', [$productionOrderId]);
            if ($dz) {
                $d['designer_id'] = (int) $dz;
            }
        } elseif ($salesOrderId) {
            $so = self::db()->fetch('SELECT id, number, customer_id, due_date FROM sales_orders WHERE id = ? AND deleted_at IS NULL', [$salesOrderId]);
            if (!$so) {
                throw new \DomainException(t('cp.err.order_not_found'));
            }
            $d = array_merge($d, ['customer_id' => (int) $so['customer_id'], 'sales_order_id' => (int) $so['id'], 'title' => t('cp.order_title', ['n' => $so['number']])]);
        }
        $d['category'] = self::guessCategory((string) $d['title']);
        return $d;
    }

    public static function guessCategory(string $title): string
    {
        $t = mb_strtolower($title);
        $map = ['dtf' => 'dtf', 'sticker' => 'stickers', 'autocollant' => 'stickers', 'étiquette' => 'stickers', 'carte de visite' => 'business_cards', 'flyer' => 'flyers',
            'banderole' => 'banners', 'bâche' => 'banners', 'roll' => 'banners', 'enseigne' => 'signage', 'panneau' => 'signage', 'emballage' => 'packaging', 'boîte' => 'packaging',
            'tableau' => 'wall_art', 'toile' => 'wall_art', 'mug' => 'sublimation', 'sublimation' => 'sublimation', 'grand format' => 'large_format', 'vinyle' => 'large_format'];
        foreach ($map as $k => $v) {
            if (str_contains($t, $k)) {
                return $v;
            }
        }
        return 'custom_design';
    }

    /** Nettoie et contrôle les champs d'une épreuve. */
    private static function clean(array $in, ?array $current = null): array
    {
        $db = self::db();
        $out = [];
        $title = trim((string) ($in['title'] ?? ($current['title'] ?? '')));
        if ($title === '') {
            throw new \DomainException(t('cp.err.title_required'));
        }
        $out['title'] = mb_substr($title, 0, 190);
        $cat = (string) ($in['category'] ?? ($current['category'] ?? 'custom_design'));
        $out['category'] = in_array($cat, self::CATEGORIES, true) ? $cat : 'custom_design';
        $deadline = trim((string) ($in['deadline'] ?? ''));
        if ($deadline !== '') {
            $ts = strtotime(str_replace('T', ' ', $deadline));
            if ($ts === false) {
                throw new \DomainException(t('cp.err.bad_deadline'));
            }
            $out['deadline'] = date('Y-m-d H:i:00', $ts);
        } else {
            $out['deadline'] = null;
        }
        $out['instructions'] = mb_substr(trim((string) ($in['instructions'] ?? '')), 0, 4000) ?: null;
        $out['internal_notes'] = mb_substr(trim((string) ($in['internal_notes'] ?? '')), 0, 4000) ?: null;
        $out['allow_download'] = !empty($in['allow_download']) ? 1 : 0;
        $out['require_otp'] = !empty($in['require_otp']) ? 1 : 0;
        $out['lang'] = ($in['lang'] ?? 'fr') === 'ar' ? 'ar' : 'fr';
        $designer = (int) ($in['designer_id'] ?? 0);
        $out['designer_id'] = $designer && $db->fetchColumn('SELECT id FROM users WHERE id = ? AND is_active = 1', [$designer]) ? $designer : null;
        return $out;
    }

    /**
     * Crée une épreuve (version 1 en brouillon). $in : customer_id, production_order_id, sales_order_id, title, category, deadline…
     */
    public static function create(array $in): int
    {
        $db = self::db();
        $po = (int) ($in['production_order_id'] ?? 0) ?: null;
        $so = (int) ($in['sales_order_id'] ?? 0) ?: null;
        $customer = (int) ($in['customer_id'] ?? 0);
        if ($po) {
            $row = $db->fetch('SELECT customer_id, sales_order_id FROM production_orders WHERE id = ? AND deleted_at IS NULL', [$po]) ?: throw new \DomainException(t('cp.err.production_not_found'));
            // L'épreuve appartient toujours au client de la commande (aucun mélange possible)
            $customer = (int) $row['customer_id'];
            $so ??= $row['sales_order_id'] ? (int) $row['sales_order_id'] : null;
        }
        if ($so) {
            $row = $db->fetch('SELECT customer_id FROM sales_orders WHERE id = ? AND deleted_at IS NULL', [$so]) ?: throw new \DomainException(t('cp.err.order_not_found'));
            if ($customer && $customer !== (int) $row['customer_id']) {
                throw new \DomainException(t('cp.err.customer_mismatch'));
            }
            $customer = (int) $row['customer_id'];
        }
        if (!$customer || !$db->fetchColumn('SELECT id FROM customers WHERE id = ? AND deleted_at IS NULL', [$customer])) {
            throw new \DomainException(t('cp.err.customer_required'));
        }
        $data = self::clean($in);
        if (!isset($in['require_otp'])) {
            $data['require_otp'] = (bool) Settings::get('proof_otp_default', false) ? 1 : 0;
        }
        if (!isset($in['allow_download'])) {
            $data['allow_download'] = (bool) Settings::get('proof_download_default', false) ? 1 : 0;
        }
        $id = $db->transaction(static function (Database $db) use ($data, $customer, $po, $so): int {
            $id = $db->insert('client_proofs', $data + [
                'number' => DocumentNumber::next('client_proof'), 'customer_id' => $customer, 'production_order_id' => $po, 'sales_order_id' => $so,
                'status' => 'draft', 'created_by' => Auth::id(),
            ]);
            $db->insert('client_proof_versions', ['proof_id' => $id, 'version_no' => 1, 'label' => t('cp.version_initial'), 'status' => 'draft', 'created_by' => Auth::id()]);
            return $id;
        });
        $p = self::get($id);
        ProofAudit::log($id, 'created', 'Épreuve ' . $p['number'] . ' créée pour ' . self::customerLabel($p)
            . ($p['production_number'] ? ' (ordre ' . $p['production_number'] . ')' : '') . ($p['sales_order_number'] ? ' (commande ' . $p['sales_order_number'] . ')' : ''));
        AuditLog::log('create', 'proofs', 'client_proof', $id, 'BAT ' . $p['number'] . ' créé');
        return $id;
    }

    public static function update(int $id, array $in): void
    {
        $p = self::get($id);
        if ($p['status'] === 'cancelled') {
            throw new \DomainException(t('cp.err.cancelled'));
        }
        $data = self::clean($in, $p);
        self::db()->update('client_proofs', $data, 'id = :id', ['id' => $id]);
        $changed = [];
        foreach ($data as $k => $v) {
            if ((string) $p[$k] !== (string) $v) {
                $changed[] = $k;
            }
        }
        if ($changed) {
            ProofAudit::log($id, 'updated', 'Champs modifiés : ' . implode(', ', $changed));
            // Échéance déplacée : les relances liées à l'échéance sont recalculées
            if (in_array('deadline', $changed, true) && $p['current_version_id'] && in_array($p['status'], self::WAITING, true)) {
                ProofNotifier::schedule($id, (int) $p['current_version_id'], true);
            }
        }
    }

    /* ================================================================== Fichiers et versions */

    /** Version brouillon de travail ; la crée si nécessaire (nouvelle version après envoi). */
    public static function ensureDraft(int $proofId): array
    {
        $p = self::get($proofId);
        if (in_array($p['status'], ['cancelled'], true)) {
            throw new \DomainException(t('cp.err.cancelled'));
        }
        $d = self::draftVersion($proofId);
        if ($d) {
            return $d;
        }
        $db = self::db();
        $no = (int) $db->fetchColumn('SELECT COALESCE(MAX(version_no), 0) + 1 FROM client_proof_versions WHERE proof_id = ?', [$proofId]);
        $vid = $db->insert('client_proof_versions', ['proof_id' => $proofId, 'version_no' => $no, 'label' => t('cp.version_n', ['n' => $no]), 'status' => 'draft', 'created_by' => Auth::id()]);
        ProofAudit::log($proofId, 'version_draft', 'Version ' . $no . ' ouverte (brouillon)', $vid);
        // Le designer travaille sur la révision demandée
        if ($p['status'] === 'changes_requested') {
            self::startRevision($proofId);
        }
        return self::version($proofId, $vid);
    }

    /**
     * Ajoute un fichier à la version brouillon. Le fichier local est déplacé (upload) ou copié (fichier d'ordre).
     */
    public static function addFile(int $proofId, string $tmp, string $originalName, bool $move = true, ?int $sourceProductionFileId = null): int
    {
        $type = ProofFiles::detect($tmp, $originalName);
        $draft = self::ensureDraft($proofId);
        $db = self::db();
        if ((int) $db->fetchColumn('SELECT COUNT(*) FROM client_proof_files WHERE version_id = ?', [$draft['id']]) >= self::MAX_FILES) {
            throw new \DomainException(t('cp.err.too_many_files', ['n' => self::MAX_FILES]));
        }
        $rel = ProofFiles::newRelative($type);
        $dest = ProofFiles::dir() . '/' . $rel;
        $ok = $move ? (is_uploaded_file($tmp) ? move_uploaded_file($tmp, $dest) : rename($tmp, $dest)) : copy($tmp, $dest);
        if (!$ok) {
            throw new \DomainException(t('cp.err.store_failed'));
        }
        @chmod($dest, 0640);
        $meta = ProofFiles::inspect($dest, $type);
        $name = mb_substr(preg_replace('/[\x00-\x1f\/\\\\]+/u', '_', basename($originalName)) ?: 'fichier.' . $type, 0, 255);
        $fid = $db->insert('client_proof_files', [
            'proof_id' => $proofId, 'version_id' => $draft['id'], 'public_key' => bin2hex(random_bytes(12)), 'original_name' => $name, 'stored_path' => $rel,
            'file_type' => $type, 'mime' => ProofFiles::MIME[$type], 'size_bytes' => (int) filesize($dest), 'sha256' => (string) hash_file('sha256', $dest),
            'width_px' => $meta['width_px'], 'height_px' => $meta['height_px'], 'page_count' => $meta['page_count'], 'thumb_path' => ProofFiles::serverThumb($dest, $type),
            'source_production_file_id' => $sourceProductionFileId,
            'sort_order' => (int) $db->fetchColumn('SELECT COALESCE(MAX(sort_order), 0) + 1 FROM client_proof_files WHERE version_id = ?', [$draft['id']]),
            'uploaded_by' => Auth::id(),
        ]);
        ProofAudit::log($proofId, 'file_added', $name . ' (' . strtoupper($type) . ', ' . number_format(filesize($dest) / 1048576, 2) . ' Mo, SHA-256 ' . substr((string) hash_file('sha256', $dest), 0, 16) . '…)', (int) $draft['id']);
        return $fid;
    }

    /** Crée une épreuve à partir d'un fichier déjà joint à l'ordre de production. */
    public static function addProductionFile(int $proofId, int $productionFileId): int
    {
        $p = self::get($proofId);
        $f = self::db()->fetch('SELECT * FROM production_files WHERE id = ?', [$productionFileId]);
        if (!$f || !$p['production_order_id'] || (int) $f['production_order_id'] !== (int) $p['production_order_id']) {
            throw new \DomainException(t('cp.err.attachment_not_found'));
        }
        $src = BASE_PATH . '/storage/uploads/' . $f['stored_name'];
        if (!preg_match('#^(production|design)/\d+/[a-f0-9]{32}\.[a-z]{2,4}$#', (string) $f['stored_name']) || !is_file($src)) {
            throw new \DomainException(t('cp.err.attachment_missing'));
        }
        return self::addFile($proofId, $src, (string) $f['original_name'], false, $productionFileId);
    }

    public static function removeFile(int $proofId, int $fileId): void
    {
        $db = self::db();
        $f = $db->fetch('SELECT f.*, v.status AS v_status FROM client_proof_files f JOIN client_proof_versions v ON v.id = f.version_id WHERE f.id = ? AND f.proof_id = ?', [$fileId, $proofId]);
        if (!$f) {
            throw new \DomainException(t('cp.err.file_not_found'));
        }
        // Une version envoyée est verrouillée : ses fichiers ne peuvent ni disparaître ni changer
        if ($f['v_status'] !== 'draft') {
            throw new \DomainException(t('cp.err.version_locked'));
        }
        $db->delete('client_proof_files', 'id = :id', ['id' => $fileId]);
        foreach ([$f['stored_path'], $f['thumb_path']] as $rel) {
            if ($rel) {
                try {
                    @unlink(ProofFiles::path((string) $rel));
                } catch (\DomainException) {
                }
            }
        }
        ProofAudit::log($proofId, 'file_removed', (string) $f['original_name'], (int) $f['version_id']);
    }

    public static function moveFile(int $proofId, int $fileId, int $dir): void
    {
        $db = self::db();
        $f = $db->fetch('SELECT f.*, v.status AS v_status FROM client_proof_files f JOIN client_proof_versions v ON v.id = f.version_id WHERE f.id = ? AND f.proof_id = ?', [$fileId, $proofId]);
        if (!$f || $f['v_status'] !== 'draft') {
            throw new \DomainException(t('cp.err.version_locked'));
        }
        $files = self::files((int) $f['version_id']);
        $ids = array_map('intval', array_column($files, 'id'));
        $i = array_search($fileId, $ids, true);
        $j = $i + ($dir < 0 ? -1 : 1);
        if ($i === false || !isset($ids[$j])) {
            return;
        }
        [$ids[$i], $ids[$j]] = [$ids[$j], $ids[$i]];
        foreach ($ids as $k => $id) {
            $db->update('client_proof_files', ['sort_order' => $k + 1], 'id = :id', ['id' => $id]);
        }
    }

    /** Vignette calculée par le navigateur (PDF / TIFF / SVG). */
    public static function saveThumb(int $proofId, int $fileId, string $dataUrl): void
    {
        $f = self::db()->fetch('SELECT id, thumb_path FROM client_proof_files WHERE id = ? AND proof_id = ?', [$fileId, $proofId]);
        if (!$f) {
            throw new \DomainException(t('cp.err.file_not_found'));
        }
        if ($f['thumb_path']) {
            return; // une vignette existe déjà : jamais remplacée
        }
        $rel = ProofFiles::saveThumbFromDataUrl($dataUrl);
        self::db()->update('client_proof_files', ['thumb_path' => $rel], 'id = :id', ['id' => $fileId]);
    }

    /**
     * Publie la version brouillon : empreinte calculée, fichiers verrouillés, version précédente remplacée.
     * Si l'épreuve était déjà approuvée, un motif est obligatoire et l'accord ne vaut plus pour la nouvelle version.
     */
    public static function publish(int $proofId, string $note = '', string $reason = ''): int
    {
        $p = self::get($proofId);
        if (in_array($p['status'], ['cancelled'], true)) {
            throw new \DomainException(t('cp.err.cancelled'));
        }
        $draft = self::draftVersion($proofId) ?? throw new \DomainException(t('cp.err.no_draft'));
        $files = self::files((int) $draft['id']);
        if (!$files) {
            throw new \DomainException(t('cp.err.no_files'));
        }
        $wasApproved = $p['status'] === 'approved';
        if ($wasApproved && mb_strlen(trim($reason)) < 5) {
            throw new \DomainException(t('cp.err.reason_replace_approved'));
        }
        $db = self::db();
        $checksum = ProofFiles::versionChecksum($files);
        $db->transaction(static function (Database $db) use ($p, $draft, $checksum, $note, $proofId): void {
            $lock = $db->fetch('SELECT status, current_version_id, sent_at FROM client_proofs WHERE id = ? FOR UPDATE', [$proofId]);
            if ($p['current_version_id']) {
                $db->query("UPDATE client_proof_versions SET status = 'superseded' WHERE proof_id = ? AND status IN ('current','rejected') AND id <> ?", [$proofId, $draft['id']]);
            }
            $db->update('client_proof_versions', ['status' => 'current', 'checksum' => $checksum, 'locked_at' => date('Y-m-d H:i:s'),
                'note' => mb_substr(trim($note), 0, 4000) ?: $draft['note']], 'id = :id', ['id' => $draft['id']]);
            // Jamais envoyé au client : la nouvelle version reste une épreuve à envoyer
            $first = $lock['sent_at'] === null;
            $db->update('client_proofs', [
                'current_version_id' => $draft['id'], 'status' => $first ? 'proof_generated' : 'resubmitted', 'closed_at' => null,
                // L'accord et la dérogation portaient sur l'ancienne version : ils ne s'appliquent pas à la nouvelle
                'approved_version_id' => null, 'approved_at' => null,
            ], 'id = :id', ['id' => $proofId]);
            $db->query("UPDATE client_proof_revisions SET status = 'done', to_version_id = ?, completed_at = NOW() WHERE proof_id = ? AND status IN ('open','in_progress')", [$draft['id'], $proofId]);
        });
        ProofNotifier::cancelReminders($proofId, null, 'nouvelle version');
        ProofAudit::log($proofId, 'version_published', 'Version ' . $draft['version_no'] . ' publiée — ' . count($files) . ' fichier(s), empreinte SHA-256 ' . $checksum
            . ($wasApproved ? ' — remplace une version approuvée. Motif : ' . trim($reason) : ''), (int) $draft['id']);
        if ($wasApproved) {
            AuditLog::log('update', 'proofs', 'client_proof', $proofId, 'BAT ' . $p['number'] . ' : version approuvée remplacée par V' . $draft['version_no'] . ' (' . trim($reason) . ')');
        }
        return (int) $draft['id'];
    }

    /**
     * Envoie le lien au client (WhatsApp / e-mail selon la configuration) et lance les relances.
     * Retourne ['url' => lien, 'channels' => [canal => résultat]].
     */
    public static function send(int $proofId, bool $notify = true): array
    {
        $p = self::get($proofId);
        if (!$p['current_version_id']) {
            throw new \DomainException(t('cp.err.publish_first'));
        }
        if (!in_array($p['status'], ['proof_generated', 'sent', 'viewed', 'under_review', 'resubmitted', 'expired', 'revision_in_progress'], true)) {
            throw new \DomainException(t('cp.err.cannot_send', ['s' => t('cp.status.' . $p['status'])]));
        }
        if ($p['status'] === 'revision_in_progress') {
            throw new \DomainException(t('cp.err.revision_open'));
        }
        $db = self::db();
        $url = ProofPortal::activeUrl($proofId) ?? ProofPortal::createLink($proofId);
        $v = self::version($proofId, (int) $p['current_version_id']);
        $to = match ($p['status']) {
            'proof_generated', 'expired' => 'sent',
            default => $p['status'],
        };
        $db->update('client_proofs', ['status' => $to, 'sent_at' => $p['sent_at'] ?? date('Y-m-d H:i:s'), 'closed_at' => null], 'id = :id', ['id' => $proofId]);
        if ($v['sent_at'] === null) {
            $db->update('client_proof_versions', ['sent_at' => date('Y-m-d H:i:s')], 'id = :id', ['id' => $v['id']]);
        }
        ProofAudit::log($proofId, 'sent', 'Version ' . $v['version_no'] . ' envoyée au client', (int) $v['id']);
        $channels = [];
        if ($notify) {
            $event = (int) $v['version_no'] > 1 ? 'new_version' : 'ready';
            $channels = ProofNotifier::customer($proofId, $event, (int) $v['id']);
        }
        ProofNotifier::schedule($proofId, (int) $v['id']);
        \App\Services\Portal\PortalSync::proof($proofId, 'sent');
        return ['url' => $url, 'channels' => $channels];
    }

    /* ================================================================== Activité du client */

    /** Première consultation de la version par le client. */
    public static function markViewed(int $proofId, int $versionId): void
    {
        $db = self::db();
        $p = self::get($proofId);
        $db->update('client_proofs', ['last_viewed_at' => date('Y-m-d H:i:s'), 'first_viewed_at' => $p['first_viewed_at'] ?? date('Y-m-d H:i:s')], 'id = :id', ['id' => $proofId]);
        if (in_array($p['status'], ['sent', 'resubmitted'], true)) {
            $db->update('client_proofs', ['status' => 'viewed'], 'id = :id', ['id' => $proofId]);
            $v = self::version($proofId, $versionId);
            ProofAudit::log($proofId, 'viewed', 'Version ' . $v['version_no'] . ' consultée par le client', $versionId, 'customer');
            NotificationService::create('proof_viewed', t('cp.n.viewed', ['n' => $p['number']]), self::customerLabel($p) . ' — ' . $p['title'], 'proofs/' . $proofId, 'info',
                $p['created_by'] ? (int) $p['created_by'] : null, null, 'proof_viewed:' . $versionId, 'client_proof', $proofId);
        }
    }

    /**
     * Commentaire (client ou équipe), éventuellement épinglé sur l'œuvre (annotation).
     * $ann : file_id (interne), page, kind, x, y, w, h, color — coordonnées normalisées 0..1.
     */
    public static function addComment(int $proofId, int $versionId, string $body, string $authorType, ?string $authorName, ?int $parentId = null, ?array $ann = null, bool $internal = false): int
    {
        $p = self::get($proofId);
        $v = self::version($proofId, $versionId);
        $body = trim(preg_replace('/[\x00-\x08\x0b\x0c\x0e-\x1f]/u', '', $body) ?? '');
        if ($body === '') {
            throw new \DomainException(t('cp.err.comment_empty'));
        }
        if (mb_strlen($body) > 3000) {
            throw new \DomainException(t('cp.err.comment_long'));
        }
        if ($authorType === 'customer') {
            if (!in_array($p['status'], self::WAITING, true)) {
                throw new \DomainException(t('cp.err.closed_for_review'));
            }
            if ((int) $p['current_version_id'] !== $versionId) {
                throw new \DomainException(t('cp.err.outdated_version'));
            }
            $internal = false;
            $n = (int) self::db()->fetchColumn("SELECT COUNT(*) FROM client_proof_comments WHERE version_id = ? AND author_type = 'customer'", [$versionId]);
            if ($n >= 300) {
                throw new \DomainException(t('cp.err.too_many_comments'));
            }
        }
        $db = self::db();
        if ($parentId) {
            $parent = $db->fetch('SELECT id, version_id, is_internal, parent_id FROM client_proof_comments WHERE id = ? AND proof_id = ?', [$parentId, $proofId]);
            if (!$parent || ($authorType === 'customer' && (int) $parent['is_internal'] === 1)) {
                throw new \DomainException(t('cp.err.comment_not_found'));
            }
            $parentId = $parent['parent_id'] ? (int) $parent['parent_id'] : (int) $parent['id'];
            $versionId = (int) $parent['version_id'];
            $ann = null;
        }
        $id = $db->transaction(static function (Database $db) use ($proofId, $versionId, $body, $authorType, $authorName, $parentId, $ann, $internal): int {
            $annId = null;
            if ($ann) {
                $f = $db->fetch('SELECT id, page_count FROM client_proof_files WHERE id = ? AND version_id = ?', [(int) ($ann['file_id'] ?? 0), $versionId]);
                if (!$f) {
                    throw new \DomainException(t('cp.err.file_not_found'));
                }
                $kind = in_array($ann['kind'] ?? 'pin', ['pin', 'rect', 'highlight', 'arrow'], true) ? $ann['kind'] : 'pin';
                $c = static fn($v) => round(max(0, min(1, (float) $v)), 5);
                $page = max(1, min(max(1, (int) ($f['page_count'] ?? 1)), (int) ($ann['page'] ?? 1)));
                $w = $kind === 'pin' ? null : round(max(-1, min(1, (float) ($ann['w'] ?? 0))), 5);
                $h = $kind === 'pin' ? null : round(max(-1, min(1, (float) ($ann['h'] ?? 0))), 5);
                $color = preg_match('/^#[0-9a-fA-F]{6}$/', (string) ($ann['color'] ?? '')) ? (string) $ann['color'] : ($kind === 'highlight' ? '#facc15' : '#e11d48');
                $annId = $db->insert('client_proof_annotations', ['proof_id' => $proofId, 'version_id' => $versionId, 'file_id' => $f['id'], 'page_no' => $page, 'kind' => $kind,
                    'x' => $c($ann['x'] ?? 0), 'y' => $c($ann['y'] ?? 0), 'w' => $w, 'h' => $h, 'color' => $color, 'author_type' => $authorType === 'customer' ? 'customer' : 'staff',
                    'author_name' => $authorName !== null ? mb_substr($authorName, 0, 120) : null, 'user_id' => $authorType === 'staff' ? Auth::id() : null]);
            }
            return $db->insert('client_proof_comments', ['proof_id' => $proofId, 'version_id' => $versionId, 'parent_id' => $parentId, 'annotation_id' => $annId,
                'author_type' => $authorType, 'author_name' => $authorName !== null ? mb_substr(trim($authorName), 0, 120) ?: null : null,
                'user_id' => $authorType === 'staff' ? Auth::id() : null, 'body' => $body, 'is_internal' => $internal ? 1 : 0]);
        });
        if ($authorType === 'customer') {
            if (in_array($p['status'], ['sent', 'viewed', 'resubmitted'], true)) {
                $db->update('client_proofs', ['status' => 'under_review'], 'id = :id', ['id' => $proofId]);
            }
            ProofAudit::log($proofId, $ann ? 'annotation' : 'comment', ($ann ? '[' . ($ann['kind'] ?? 'pin') . '] ' : '') . mb_substr($body, 0, 500), $versionId, 'customer', $authorName);
        } else {
            ProofAudit::log($proofId, $internal ? 'internal_note' : 'staff_comment', mb_substr($body, 0, 500), $versionId);
        }
        return $id;
    }

    public static function resolveComment(int $proofId, int $commentId, bool $resolved): void
    {
        $db = self::db();
        $c = $db->fetch('SELECT * FROM client_proof_comments WHERE id = ? AND proof_id = ?', [$commentId, $proofId]) ?: throw new \DomainException(t('cp.err.comment_not_found'));
        $db->update('client_proof_comments', ['status' => $resolved ? 'resolved' : 'open', 'resolved_by' => $resolved ? Auth::id() : null, 'resolved_at' => $resolved ? date('Y-m-d H:i:s') : null],
            'id = :id', ['id' => $commentId]);
        if ($c['annotation_id']) {
            $db->update('client_proof_annotations', ['status' => $resolved ? 'resolved' : 'open'], 'id = :id', ['id' => $c['annotation_id']]);
        }
        ProofAudit::log($proofId, $resolved ? 'comment_resolved' : 'comment_reopened', '#' . $commentId . ' ' . mb_substr((string) $c['body'], 0, 120), (int) $c['version_id']);
    }

    /* ================================================================== Décisions */

    public static function statement(string $lang): string
    {
        $fr = 'J\'ai examiné cette maquette et je l\'approuve pour la production. Je confirme que le contenu affiché, l\'orthographe, les dimensions, les couleurs et les autres informations fournies sont corrects dans la mesure où ils apparaissent sur l\'épreuve.';
        $s = trim((string) Settings::get($lang === 'ar' ? 'proof_statement_ar' : 'proof_statement_fr', ''));
        return $s !== '' ? $s : ($lang === 'ar' ? trim((string) Settings::get('proof_statement_fr', $fr)) ?: $fr : $fr);
    }

    /**
     * Décision sur la version en cours : approved | changes_requested | rejected.
     * $d : name, contact, comment, confirm (bool), lang, statement_shown (texte affiché au client),
     *      method (portal | portal_otp | staff_recorded), token_id, ip, user_agent.
     */
    public static function decide(int $proofId, int $versionId, string $decision, array $d): int
    {
        if (!in_array($decision, ['approved', 'changes_requested', 'rejected'], true)) {
            throw new \DomainException(t('cp.err.bad_decision'));
        }
        $method = in_array($d['method'] ?? 'portal', ['portal', 'portal_otp', 'staff_recorded'], true) ? $d['method'] : 'portal';
        $name = mb_substr(trim((string) ($d['name'] ?? '')), 0, 120);
        if (mb_strlen($name) < 2) {
            throw new \DomainException(t('cp.err.name_required'));
        }
        $comment = mb_substr(trim((string) ($d['comment'] ?? '')), 0, 4000);
        if ($decision !== 'approved' && $comment === '' && empty($d['has_annotations'])) {
            throw new \DomainException(t('cp.err.explain_changes'));
        }
        $lang = ($d['lang'] ?? 'fr') === 'ar' ? 'ar' : 'fr';
        $statement = null;
        if ($decision === 'approved') {
            if (empty($d['confirm'])) {
                throw new \DomainException(t('cp.err.confirm_required'));
            }
            $statement = self::statement($lang);
            // Le texte accepté doit être celui affiché (aucune déclaration modifiée entre l'affichage et l'envoi)
            if (isset($d['statement_shown']) && !hash_equals(hash('sha256', $statement), hash('sha256', trim((string) $d['statement_shown'])))) {
                throw new \DomainException(t('cp.err.statement_changed'));
            }
        }
        $db = self::db();
        $p = self::get($proofId);
        $result = $db->transaction(static function (Database $db) use ($proofId, $versionId, $decision, $d, $method, $name, $comment, $lang, $statement): array {
            $p = $db->fetch('SELECT * FROM client_proofs WHERE id = ? AND deleted_at IS NULL FOR UPDATE', [$proofId]) ?: throw new \DomainException(t('cp.err.not_found'));
            $allowed = $method === 'staff_recorded' ? array_merge(self::WAITING, ['proof_generated']) : self::WAITING;
            if (!in_array($p['status'], $allowed, true)) {
                throw new \DomainException(t('cp.err.closed_for_review'));
            }
            // Jamais d'accord sur une version dépassée (le client avait une page ancienne ouverte, par exemple)
            if ((int) $p['current_version_id'] !== $versionId) {
                throw new \DomainException(t('cp.err.outdated_version'));
            }
            $v = $db->fetch('SELECT * FROM client_proof_versions WHERE id = ? FOR UPDATE', [$versionId]);
            if (!$v || $v['status'] !== 'current' || $v['checksum'] === null) {
                throw new \DomainException(t('cp.err.outdated_version'));
            }
            // Intégrité : les fichiers affichés sont bien ceux publiés (empreintes recalculées sur disque)
            $problems = ProofFiles::verify($v, self::files($versionId));
            if ($problems) {
                throw new \DomainException(t('cp.err.integrity') . ' ' . implode(' ; ', $problems));
            }
            $prev = $db->fetchColumn('SELECT record_hash FROM client_proof_approvals ORDER BY id DESC LIMIT 1') ?: '';
            $row = [
                'proof_id' => $proofId, 'version_id' => $versionId, 'decision' => $decision,
                'certificate_no' => $decision === 'approved' ? DocumentNumber::next('proof_certificate') : null,
                'reviewer_name' => $name, 'reviewer_contact' => mb_substr(trim((string) ($d['contact'] ?? '')), 0, 190) ?: null,
                'statement_text' => $statement, 'statement_lang' => $statement !== null ? $lang : null, 'checksum' => $v['checksum'], 'method' => $method,
                'token_id' => isset($d['token_id']) ? (int) $d['token_id'] : null,
                'ip_address' => (bool) Settings::get('proof_store_ip', true) ? (($d['ip'] ?? null) ?: null) : null,
                'user_agent' => isset($d['user_agent']) ? mb_substr((string) $d['user_agent'], 0, 255) : null,
                'comment' => $comment !== '' ? $comment : null, 'recorded_by' => $method === 'staff_recorded' ? Auth::id() : null,
                'created_at' => date('Y-m-d H:i:s'),
            ];
            $row['record_hash'] = self::approvalHash($row, (string) $prev);
            $aid = $db->insert('client_proof_approvals', $row);
            $now = date('Y-m-d H:i:s');
            if ($decision === 'approved') {
                $db->update('client_proof_versions', ['status' => 'approved'], 'id = :id', ['id' => $versionId]);
                $db->update('client_proofs', ['status' => 'approved', 'approved_version_id' => $versionId, 'approved_at' => $now, 'closed_at' => $now], 'id = :id', ['id' => $proofId]);
            } elseif ($decision === 'rejected') {
                $db->update('client_proof_versions', ['status' => 'rejected'], 'id = :id', ['id' => $versionId]);
                $db->update('client_proofs', ['status' => 'rejected', 'closed_at' => $now], 'id = :id', ['id' => $proofId]);
            } else {
                $db->update('client_proofs', ['status' => 'changes_requested'], 'id = :id', ['id' => $proofId]);
                $assignee = $p['designer_id'] ?: $db->fetchColumn('SELECT assigned_to FROM production_orders WHERE id = ?', [(int) $p['production_order_id']]);
                $db->insert('client_proof_revisions', ['proof_id' => $proofId, 'from_version_id' => $versionId, 'approval_id' => $aid, 'summary' => $comment !== '' ? $comment : null,
                    'assigned_to' => $assignee ?: null, 'status' => 'open']);
            }
            return ['id' => $aid, 'version_no' => (int) $v['version_no'], 'checksum' => $v['checksum'], 'certificate_no' => $row['certificate_no']];
        });
        $actor = $method === 'staff_recorded' ? 'staff' : 'customer';
        ProofAudit::log($proofId, 'decision_' . $decision, 'Version ' . $result['version_no'] . ' — ' . $name . ' — méthode ' . $method . ' — SHA-256 ' . $result['checksum']
            . ($result['certificate_no'] ? ' — certificat ' . $result['certificate_no'] : '') . ($comment !== '' ? ' — « ' . mb_substr($comment, 0, 300) . ' »' : ''), $versionId, $actor, $actor === 'customer' ? $name : null);
        AuditLog::log('decision', 'proofs', 'client_proof', $proofId, 'BAT ' . $p['number'] . ' V' . $result['version_no'] . ' : ' . $decision . ' (' . $name . ', ' . $method . ')');
        if ($decision !== 'changes_requested') {
            ProofNotifier::cancelReminders($proofId, null, $decision);
        }
        ProofNotifier::afterDecision($proofId, $versionId, $decision, $name, $comment);
        \App\Services\Portal\PortalSync::proof($proofId, $decision);
        // Papeterie : l'accord verrouille la version de la création liée
        \App\Services\Stationery\StationeryWorkflow::onProofDecision($proofId, $decision);
        // Cartes NFC : la carte liée suit le BAT (accord / modification / refus)
        \App\Services\Nfc\NfcDesigns::onProofDecision($proofId);
        return $result['id'];
    }

    public static function approvalHash(array $r, string $prev): string
    {
        return hash('sha256', implode('|', [$prev, $r['proof_id'], $r['version_id'], $r['decision'], $r['certificate_no'] ?? '', $r['reviewer_name'], $r['reviewer_contact'] ?? '',
            $r['statement_text'] ?? '', $r['checksum'], $r['method'], $r['ip_address'] ?? '', $r['comment'] ?? '', $r['created_at']]));
    }

    /** Vérifie la chaîne d'empreintes des décisions (toutes épreuves). */
    public static function verifyApprovalChain(): array
    {
        $prev = '';
        $n = 0;
        foreach (self::db()->fetchAll('SELECT * FROM client_proof_approvals ORDER BY id') as $r) {
            $n++;
            if (!hash_equals((string) $r['record_hash'], self::approvalHash($r, $prev))) {
                return ['ok' => false, 'count' => $n, 'broken_at' => (int) $r['id']];
            }
            $prev = (string) $r['record_hash'];
        }
        return ['ok' => true, 'count' => $n, 'broken_at' => null];
    }

    public static function startRevision(int $proofId): void
    {
        $p = self::get($proofId);
        if (!in_array($p['status'], ['changes_requested', 'rejected'], true)) {
            return;
        }
        $db = self::db();
        $db->update('client_proofs', ['status' => 'revision_in_progress', 'closed_at' => null], 'id = :id', ['id' => $proofId]);
        $db->query("UPDATE client_proof_revisions SET status = 'in_progress', started_at = NOW(), assigned_to = COALESCE(assigned_to, ?) WHERE proof_id = ? AND status = 'open'", [Auth::id(), $proofId]);
        if ($p['status'] === 'rejected' && !$db->fetchColumn("SELECT id FROM client_proof_revisions WHERE proof_id = ? AND status = 'in_progress'", [$proofId])) {
            $db->insert('client_proof_revisions', ['proof_id' => $proofId, 'from_version_id' => (int) $p['current_version_id'], 'summary' => t('cp.revision_after_reject'),
                'assigned_to' => Auth::id(), 'status' => 'in_progress', 'started_at' => date('Y-m-d H:i:s')]);
        }
        ProofAudit::log($proofId, 'revision_started', 'Révision en cours', $p['current_version_id'] ? (int) $p['current_version_id'] : null);
    }

    /** Dérogation : autorise la production de la version en cours sans accord du client. */
    public static function override(int $proofId, string $reason): void
    {
        if (!Auth::can('proofs.override')) {
            throw new \DomainException(t('cp.err.override_forbidden'));
        }
        $reason = trim($reason);
        if (mb_strlen($reason) < 10) {
            throw new \DomainException(t('cp.err.override_reason'));
        }
        $p = self::get($proofId);
        if (!$p['current_version_id']) {
            throw new \DomainException(t('cp.err.publish_first'));
        }
        if ($p['status'] === 'cancelled') {
            throw new \DomainException(t('cp.err.cancelled'));
        }
        self::db()->update('client_proofs', ['override_version_id' => $p['current_version_id'], 'override_by' => Auth::id(), 'override_at' => date('Y-m-d H:i:s'),
            'override_reason' => mb_substr($reason, 0, 500)], 'id = :id', ['id' => $proofId]);
        $v = self::version($proofId, (int) $p['current_version_id']);
        ProofAudit::log($proofId, 'override', 'Dérogation de production pour la version ' . $v['version_no'] . ' (statut client : ' . $p['status'] . '). Motif : ' . $reason, (int) $v['id']);
        AuditLog::log('override', 'proofs', 'client_proof', $proofId, 'BAT ' . $p['number'] . ' : production autorisée sans accord client — ' . $reason);
        NotificationService::create('proof_override', t('cp.n.override', ['n' => $p['number']]), $reason, 'proofs/' . $proofId, 'warning', null, null, null, 'client_proof', $proofId);
    }

    public static function revokeOverride(int $proofId): void
    {
        $p = self::get($proofId);
        if (!$p['override_version_id']) {
            return;
        }
        self::db()->update('client_proofs', ['override_version_id' => null], 'id = :id', ['id' => $proofId]);
        ProofAudit::log($proofId, 'override_revoked', 'Dérogation retirée (motif initial : ' . $p['override_reason'] . ')', (int) $p['override_version_id']);
    }

    public static function cancel(int $proofId, string $reason): void
    {
        $p = self::get($proofId);
        if ($p['status'] === 'cancelled') {
            return;
        }
        if (trim($reason) === '') {
            throw new \DomainException(t('cp.err.reason_required'));
        }
        self::db()->update('client_proofs', ['status' => 'cancelled', 'closed_at' => date('Y-m-d H:i:s')], 'id = :id', ['id' => $proofId]);
        ProofPortal::revokeAll($proofId);
        ProofNotifier::cancelReminders($proofId, null, 'annulé');
        ProofAudit::log($proofId, 'cancelled', mb_substr(trim($reason), 0, 500));
        AuditLog::log('cancel', 'proofs', 'client_proof', $proofId, 'BAT ' . $p['number'] . ' annulé : ' . trim($reason));
    }

    /** Épreuve expirée (échéance dépassée) : lien coupé, relances arrêtées. */
    public static function expire(int $proofId, string $why): void
    {
        $p = self::get($proofId);
        if (!in_array($p['status'], self::WAITING, true)) {
            return;
        }
        self::db()->update('client_proofs', ['status' => 'expired', 'closed_at' => date('Y-m-d H:i:s')], 'id = :id', ['id' => $proofId]);
        ProofPortal::revokeAll($proofId);
        ProofNotifier::cancelReminders($proofId, null, 'expiré');
        ProofAudit::log($proofId, 'expired', $why, $p['current_version_id'] ? (int) $p['current_version_id'] : null, 'system');
        NotificationService::create('proof_expired', t('cp.n.expired', ['n' => $p['number']]), self::customerLabel($p) . ' — ' . $p['title'], 'proofs/' . $proofId, 'warning',
            $p['created_by'] ? (int) $p['created_by'] : null, null, 'proof_expired:' . $proofId, 'client_proof', $proofId);
    }

    /* ================================================================== Production */

    /** L'épreuve autorise-t-elle la fabrication ? (accord de la version en cours ou dérogation sur cette version) */
    public static function clears(array $p): bool
    {
        if (!$p['current_version_id']) {
            return false;
        }
        $approved = $p['status'] === 'approved' && (int) $p['approved_version_id'] === (int) $p['current_version_id'];
        $override = $p['override_version_id'] !== null && (int) $p['override_version_id'] === (int) $p['current_version_id'];
        return $approved || $override;
    }

    /** Épreuves liées à un ordre de production qui bloquent la fabrication. */
    public static function blockingProofs(int $productionOrderId): array
    {
        if (!self::tablesExist()) {
            return [];
        }
        $rows = self::db()->fetchAll("SELECT id, number, title, status, current_version_id, approved_version_id, override_version_id FROM client_proofs
            WHERE production_order_id = ? AND deleted_at IS NULL AND status <> 'cancelled'", [$productionOrderId]);
        return array_values(array_filter($rows, static fn($p) => !self::clears($p)));
    }

    public static function linked(string $column, int $id): array
    {
        if (!self::tablesExist() || !in_array($column, ['production_order_id', 'sales_order_id', 'customer_id'], true)) {
            return [];
        }
        return self::db()->fetchAll("SELECT p.id, p.number, p.title, p.status, p.current_version_id, p.approved_version_id, p.override_version_id, p.deadline,
                v.version_no FROM client_proofs p LEFT JOIN client_proof_versions v ON v.id = p.current_version_id
            WHERE p.{$column} = ? AND p.deleted_at IS NULL ORDER BY p.id DESC LIMIT 20", [$id]);
    }

    /**
     * Appelé par ProductionService::setStatus : pas de fabrication tant que l'épreuve liée n'est pas approuvée.
     * @throws \DomainException
     */
    public static function assertProductionAllowed(int $productionOrderId, string $to): void
    {
        if (!in_array($to, self::BLOCKING_FROM, true) || !self::tablesExist()) {
            return;
        }
        if ((bool) Settings::get('proof_block_production', true)) {
            $block = self::blockingProofs($productionOrderId);
            if ($block) {
                $list = implode(', ', array_map(static fn($p) => $p['number'] . ' (' . t('cp.status.' . $p['status']) . ')', $block));
                throw new \DomainException(t('cp.err.production_blocked', ['list' => $list]));
            }
        }
        if ((bool) Settings::get('proof_require_for_production', false)) {
            $ok = array_filter(self::db()->fetchAll("SELECT status, current_version_id, approved_version_id, override_version_id FROM client_proofs
                WHERE production_order_id = ? AND deleted_at IS NULL AND status <> 'cancelled'", [$productionOrderId]), static fn($p) => self::clears($p));
            if (!$ok) {
                throw new \DomainException(t('cp.err.production_requires'));
            }
        }
    }

    private static function tablesExist(): bool
    {
        static $ok = null;
        return $ok ??= (bool) self::db()->fetchColumn("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'client_proofs'");
    }

    /* ================================================================== Tableau de bord / listes */

    public static function stats(): array
    {
        $out = array_fill_keys(self::STATUSES, 0);
        foreach (self::db()->fetchAll('SELECT status, COUNT(*) n FROM client_proofs WHERE deleted_at IS NULL GROUP BY status') as $r) {
            $out[$r['status']] = (int) $r['n'];
        }
        $out['total'] = array_sum($out);
        $out['waiting'] = $out['sent'] + $out['resubmitted'];
        $out['viewed_pending'] = $out['viewed'] + $out['under_review'];
        $out['overdue'] = (int) self::db()->fetchColumn("SELECT COUNT(*) FROM client_proofs WHERE deleted_at IS NULL AND deadline < NOW() AND status IN ('" . implode("','", self::OPEN) . "')");
        $out['avg_hours'] = (float) self::db()->fetchColumn("SELECT AVG(TIMESTAMPDIFF(MINUTE, p.sent_at, p.approved_at)) / 60 FROM client_proofs p WHERE p.approved_at IS NOT NULL AND p.sent_at IS NOT NULL AND p.deleted_at IS NULL");
        return $out;
    }

    /** Filtres : q, status (ou groupe waiting|revisions), customer_id, user_id, category, from, to, deadline (overdue|today|week) */
    public static function search(array $f, int $limit, int $offset, bool $count = false): array|int
    {
        $w = ['p.deleted_at IS NULL'];
        $a = [];
        $status = (string) ($f['status'] ?? '');
        $groups = ['waiting' => self::WAITING, 'revisions' => ['changes_requested', 'revision_in_progress'], 'open' => self::OPEN];
        if (isset($groups[$status])) {
            $w[] = "p.status IN ('" . implode("','", $groups[$status]) . "')";
        } elseif (in_array($status, self::STATUSES, true)) {
            $w[] = 'p.status = ?';
            $a[] = $status;
        }
        if (($q = trim((string) ($f['q'] ?? ''))) !== '') {
            $w[] = '(p.number LIKE ? OR p.title LIKE ? OR c.full_name LIKE ? OR c.company_name LIKE ? OR po.number LIKE ? OR so.number LIKE ?)';
            array_push($a, ...array_fill(0, 6, '%' . $q . '%'));
        }
        if (!empty($f['customer_id'])) {
            $w[] = 'p.customer_id = ?';
            $a[] = (int) $f['customer_id'];
        }
        if (!empty($f['user_id'])) {
            $w[] = '(p.created_by = ? OR p.designer_id = ?)';
            array_push($a, (int) $f['user_id'], (int) $f['user_id']);
        }
        if (in_array($f['category'] ?? '', self::CATEGORIES, true)) {
            $w[] = 'p.category = ?';
            $a[] = $f['category'];
        }
        if (!empty($f['from']) && strtotime((string) $f['from'])) {
            $w[] = 'p.created_at >= ?';
            $a[] = date('Y-m-d 00:00:00', strtotime((string) $f['from']));
        }
        if (!empty($f['to']) && strtotime((string) $f['to'])) {
            $w[] = 'p.created_at <= ?';
            $a[] = date('Y-m-d 23:59:59', strtotime((string) $f['to']));
        }
        $open = "p.status IN ('" . implode("','", self::OPEN) . "')";
        match ($f['deadline'] ?? '') {
            'overdue' => $w[] = "p.deadline < NOW() AND $open",
            'today' => $w[] = "DATE(p.deadline) = CURDATE() AND $open",
            'week' => $w[] = "p.deadline BETWEEN NOW() AND NOW() + INTERVAL 7 DAY AND $open",
            default => null,
        };
        $from = ' FROM client_proofs p JOIN customers c ON c.id = p.customer_id LEFT JOIN production_orders po ON po.id = p.production_order_id
            LEFT JOIN sales_orders so ON so.id = p.sales_order_id LEFT JOIN client_proof_versions v ON v.id = p.current_version_id
            LEFT JOIN users d ON d.id = p.designer_id WHERE ' . implode(' AND ', $w);
        if ($count) {
            return (int) self::db()->fetchColumn('SELECT COUNT(*)' . $from, $a);
        }
        return self::db()->fetchAll('SELECT p.*, c.full_name AS customer_name, c.company_name, po.number AS production_number, so.number AS sales_order_number,
                v.version_no, d.full_name AS designer_name,
                (SELECT f.id FROM client_proof_files f WHERE f.version_id = COALESCE(p.current_version_id, (SELECT MAX(v2.id) FROM client_proof_versions v2 WHERE v2.proof_id = p.id))
                    AND f.thumb_path IS NOT NULL ORDER BY f.sort_order, f.id LIMIT 1) AS thumb_id,
                (SELECT COUNT(*) FROM client_proof_comments cc WHERE cc.proof_id = p.id AND cc.author_type = \'customer\' AND cc.status = \'open\') AS open_comments'
            . $from . ' ORDER BY FIELD(p.status, \'changes_requested\', \'under_review\', \'viewed\', \'sent\', \'resubmitted\', \'revision_in_progress\', \'proof_generated\', \'draft\'), p.updated_at DESC, p.id DESC LIMIT ' . (int) $limit . ' OFFSET ' . (int) $offset, $a);
    }

    /** Historique (frise) : journal d'audit + décisions, du plus récent au plus ancien. */
    public static function timeline(int $proofId): array
    {
        return array_reverse(ProofAudit::rows($proofId));
    }
}
