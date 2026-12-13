<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Lang;
use App\Core\Paginator;
use App\Core\Request;
use App\Core\Session;
use App\Core\Settings;
use App\Services\Ai\AiDesign;
use App\Services\Ai\AiException;
use App\Services\Ai\AiJobs;
use App\Services\Ai\AiPrompts;
use App\Services\Ai\AiProviders;

/**
 * Assistant de design IA : pages de travail, projets, fichiers, tâches d'IA, éditeur, modèles,
 * validation client, production, utilisation & coûts, fournisseurs.
 */
final class AiController extends Controller
{
    /* ================================================================== Pages */

    public function home(): void
    {
        $db = $this->db;
        $this->view('ai/home', [
            'title' => t('ai.title'),
            'recent' => $db->fetchAll('SELECT p.*, c.full_name, c.company_name FROM ai_design_projects p LEFT JOIN customers c ON c.id = p.customer_id
                WHERE p.deleted_at IS NULL ORDER BY COALESCE(p.updated_at, p.created_at) DESC LIMIT 8'),
            'pending' => (int) $db->fetchColumn("SELECT COUNT(*) FROM ai_design_projects WHERE deleted_at IS NULL AND status IN ('sent','changes')"),
            'budget' => $this->budget(),
            'caps' => AiProviders::capabilities(),
            'breadcrumbs' => [[t('ai.title'), null]],
        ]);
    }

    /** Pages d'outil (générateur, retouche, identité, réseaux sociaux, photo produit, rédaction). */
    public function tool(string $tool): void
    {
        $kinds = ['generator' => 'generator', 'image-editor' => 'image', 'branding' => 'branding', 'social' => 'social', 'product' => 'product', 'copywriter' => 'copy'];
        if (!isset($kinds[$tool])) {
            http_response_code(404);
            exit;
        }
        $project = null;
        $pid = Request::int('project');
        if ($pid) {
            try {
                $project = AiDesign::find($pid);
            } catch (\DomainException $e) {
                $this->fail($e->getMessage(), 'ai');
            }
        }
        $this->view('ai/tool', [
            'title' => t('ai.menu.' . $tool), 'tool' => $tool, 'kind' => $kinds[$tool], 'project' => $project,
            'boot' => $this->boot($project, ['tool' => $tool, 'kind' => $kinds[$tool], 'asset' => Request::int('asset') ?: null]),
            'scripts' => array_merge([asset('js/ai/common.js')], $tool === 'branding' ? ['https://cdn.jsdelivr.net/npm/imagetracerjs@1.2.6/imagetracer_v1.2.6.js'] : [], [asset('js/ai/studio.js')]),
            'breadcrumbs' => [[t('ai.title'), 'ai'], [t('ai.menu.' . $tool), null]],
        ]);
    }

    /** Données communes passées au JavaScript des outils et de l'éditeur. */
    private function boot(?array $p, array $extra = []): array
    {
        return $extra + [
            'project' => $p ? $this->projectView($p) : null,
            'assets' => $p ? AiDesign::assets((int) $p['id']) : [],
            'caps' => AiProviders::capabilities(),
            'can' => ['generate' => Auth::can('ai.generate'), 'approve' => Auth::can('ai.approve'), 'override' => Auth::can('ai.override'), 'manage' => Auth::can('ai.manage')],
            'formats' => AiDesign::FORMATS, 'categories' => AiDesign::CATEGORIES, 'styles' => AiDesign::STYLES,
            'copy' => ['types' => AiPrompts::COPY_TYPES, 'tones' => AiPrompts::TONES, 'platforms' => AiPrompts::PLATFORMS, 'languages' => AiPrompts::LANGUAGES],
            'rate' => AiJobs::rate(), 'minDpi' => (int) Settings::get('ai_min_dpi', 250), 'watermark' => (string) Settings::get('ai_watermark', 'APERÇU'),
            'company' => ['name' => (string) Settings::get('business_name', 'HO CREATIVE'), 'phone' => (string) Settings::get('business_phone', ''), 'website' => (string) Settings::get('business_website', '')],
            'locale' => Lang::locale(), 'dir' => Lang::dir(), 'i18n' => Lang::prefixed('ai.'),
            'urls' => ['base' => url('ai'), 'jobs' => url('ai/jobs'), 'projects' => url('ai/projects'), 'csrf' => \App\Core\Csrf::token()],
        ];
    }

    private function projectView(array $p): array
    {
        return ['id' => (int) $p['id'], 'number' => $p['number'], 'title' => $p['title'], 'kind' => $p['kind'], 'category' => $p['category'], 'status' => $p['status'],
            'unit' => $p['unit'], 'width' => (float) $p['width'], 'height' => (float) $p['height'], 'dpi' => (int) $p['dpi'], 'bleed' => (float) $p['bleed_mm'],
            'safe' => (float) $p['safe_mm'], 'color_mode' => $p['color_mode'], 'brief' => AiDesign::brief($p), 'scene' => $p['scene'], 'scene_version' => (int) $p['scene_version'],
            'locked' => (bool) $p['locked_at'], 'main_asset_id' => $p['main_asset_id'] ? (int) $p['main_asset_id'] : null,
            'customer_id' => $p['customer_id'] ? (int) $p['customer_id'] : null, 'customer' => AiDesign::customerName($p['customer_id'] ? (int) $p['customer_id'] : null),
            'url' => url('ai/projects/' . $p['id']), 'editor' => url('ai/projects/' . $p['id'] . '/editor')];
    }

    public function projects(): void
    {
        $kind = Request::string('kind');
        $status = Request::string('status');
        $q = Request::string('q');
        $w = ['p.deleted_at IS NULL'];
        $prm = [];
        if (in_array($kind, AiDesign::KINDS, true)) { $w[] = 'p.kind = :k'; $prm['k'] = $kind; }
        if (in_array($status, AiDesign::STATUSES, true)) { $w[] = 'p.status = :s'; $prm['s'] = $status; }
        if ($q !== '') {
            $w[] = '(p.number LIKE :q1 OR p.title LIKE :q2 OR c.full_name LIKE :q3 OR c.company_name LIKE :q4)';
            $prm += ['q1' => "%{$q}%", 'q2' => "%{$q}%", 'q3' => "%{$q}%", 'q4' => "%{$q}%"];
        }
        $from = 'FROM ai_design_projects p LEFT JOIN customers c ON c.id = p.customer_id LEFT JOIN production_orders po ON po.id = p.production_order_id WHERE ' . implode(' AND ', $w);
        $pg = Paginator::fromRequest((int) $this->db->fetchColumn('SELECT COUNT(*) ' . $from, $prm));
        $this->view('ai/projects', [
            'title' => t('ai.menu.projects'), 'kind' => $kind, 'status' => $status, 'q' => $q, 'p' => $pg,
            'rows' => $this->db->fetchAll('SELECT p.*, c.full_name, c.company_name, po.number AS po_number,
                (SELECT COALESCE(SUM(cost_mad), 0) FROM ai_usage_logs u WHERE u.project_id = p.id) AS ai_cost,
                (SELECT COUNT(*) FROM ai_design_versions v WHERE v.project_id = p.id) AS versions ' . $from
                . " ORDER BY COALESCE(p.updated_at, p.created_at) DESC LIMIT {$pg->limit()} OFFSET {$pg->offset()}", $prm),
            'breadcrumbs' => [[t('ai.title'), 'ai'], [t('ai.menu.projects'), null]],
        ]);
    }

    public function show(int $id): void
    {
        $p = $this->project($id);
        $assets = AiDesign::assets($id);
        $checks = [];
        foreach ($assets as $a) {
            if (in_array($a['kind'], ['generated', 'edited', 'upload', 'export', 'vector'], true)) {
                $row = AiDesign::asset($a['id']);
                $checks[$a['id']] = AiDesign::printCheck($p, $row);
            }
        }
        $this->view('ai/show', [
            'title' => $p['number'] . ' — ' . $p['title'], 'p' => $p, 'assets' => $assets, 'checks' => $checks,
            'versions' => AiDesign::versions($id), 'approvals' => AiDesign::approvals($id), 'costs' => AiDesign::costs($id),
            'customer' => $p['customer_id'] ? $this->db->fetch('SELECT id, full_name, company_name, phone, whatsapp, is_walk_in FROM customers WHERE id = ?', [$p['customer_id']]) : null,
            'po' => $p['production_order_id'] ? $this->db->fetch('SELECT id, number, title, status FROM production_orders WHERE id = ?', [$p['production_order_id']]) : null,
            'sale' => $p['sale_id'] ? $this->db->fetch('SELECT id, number FROM sales WHERE id = ?', [$p['sale_id']]) : null,
            'designOrder' => $p['design_order_id'] ? $this->db->fetch('SELECT id, number, status FROM design_orders WHERE id = ?', [$p['design_order_id']]) : null,
            'jobs' => $this->db->fetchAll('SELECT j.id, j.operation, j.model, j.status, j.error, j.created_at, u.full_name FROM ai_generation_jobs j LEFT JOIN users u ON u.id = j.user_id
                WHERE j.project_id = ? ORDER BY j.id DESC LIMIT 20', [$id]),
            'shareUrl' => $p['share_token'] ? url('a/' . $p['share_token']) : null,
            'boot' => $this->boot($p),
            'scripts' => [asset('js/ai/common.js')],
            'breadcrumbs' => [[t('ai.title'), 'ai'], [t('ai.menu.projects'), 'ai/projects'], [$p['number'], null]],
        ]);
    }

    public function editorHome(): void
    {
        $this->view('ai/editor_home', [
            'title' => t('ai.menu.editor'),
            'rows' => $this->db->fetchAll("SELECT p.*, c.full_name, c.company_name FROM ai_design_projects p LEFT JOIN customers c ON c.id = p.customer_id
                WHERE p.deleted_at IS NULL AND p.scene IS NOT NULL ORDER BY COALESCE(p.updated_at, p.created_at) DESC LIMIT 24"),
            'formats' => AiDesign::FORMATS,
            'breadcrumbs' => [[t('ai.title'), 'ai'], [t('ai.menu.editor'), null]],
        ]);
    }

    public function editor(int $id): void
    {
        $p = $this->project($id);
        $this->view('ai/editor', [
            'title' => $p['number'] . ' — ' . t('ai.menu.editor'), 'p' => $p,
            'boot' => $this->boot($p, ['versions' => AiDesign::versions($id)]),
            'scripts' => ['https://cdn.jsdelivr.net/npm/fabric@5.3.0/dist/fabric.min.js', asset('js/nesting/export.js'), asset('js/ai/common.js'), asset('js/ai/editor.js')],
            'breadcrumbs' => [[t('ai.title'), 'ai'], [$p['number'], 'ai/projects/' . $id], [t('ai.menu.editor'), null]],
        ], 'app');
    }

    public function templates(): void
    {
        $cat = Request::string('category');
        $q = Request::string('q');
        $fmt = Request::string('size');
        $w = ['deleted_at IS NULL'];
        $prm = [];
        if (in_array($cat, AiDesign::CATEGORIES, true)) { $w[] = 'category = :c'; $prm['c'] = $cat; }
        if ($q !== '') { $w[] = '(name LIKE :q1 OR tags LIKE :q2)'; $prm += ['q1' => "%{$q}%", 'q2' => "%{$q}%"]; }
        if (preg_match('/^(\d+)x(\d+)$/', $fmt, $m)) { $w[] = 'ROUND(width) = :w AND ROUND(height) = :h'; $prm += ['w' => (int) $m[1], 'h' => (int) $m[2]]; }
        if (Request::get('fav')) { $w[] = 'is_favorite = 1'; }
        if (Request::get('company')) { $w[] = 'is_company = 1'; }
        $this->view('ai/templates', [
            'title' => t('ai.menu.templates'), 'cat' => $cat, 'q' => $q, 'size' => $fmt,
            'rows' => $this->db->fetchAll('SELECT id, name, category, unit, width, height, thumb_path, tags, is_company, is_favorite, uses, created_at FROM ai_design_templates WHERE '
                . implode(' AND ', $w) . ' ORDER BY is_favorite DESC, is_company DESC, uses DESC, name LIMIT 200', $prm),
            'sizes' => $this->db->fetchAll('SELECT DISTINCT unit, ROUND(width) AS w, ROUND(height) AS h FROM ai_design_templates WHERE deleted_at IS NULL ORDER BY unit, w, h'),
            'breadcrumbs' => [[t('ai.title'), 'ai'], [t('ai.menu.templates'), null]],
        ]);
    }

    public function approvals(): void
    {
        $this->view('ai/approvals', [
            'title' => t('ai.menu.approvals'),
            'rows' => $this->db->fetchAll("SELECT p.*, c.full_name, c.company_name, c.phone, c.whatsapp,
                (SELECT MAX(version_no) FROM ai_design_versions v WHERE v.project_id = p.id) AS last_version,
                (SELECT MAX(created_at) FROM ai_design_approvals a WHERE a.project_id = p.id) AS last_event,
                (SELECT customer_comment FROM ai_design_versions v WHERE v.project_id = p.id AND v.status = 'changes_requested' ORDER BY v.version_no DESC LIMIT 1) AS last_comment
                FROM ai_design_projects p LEFT JOIN customers c ON c.id = p.customer_id
                WHERE p.deleted_at IS NULL AND (p.status IN ('sent','changes','approved') OR EXISTS (SELECT 1 FROM ai_design_versions v WHERE v.project_id = p.id))
                ORDER BY FIELD(p.status, 'changes', 'sent', 'approved', 'in_progress', 'production', 'draft', 'cancelled'), last_event DESC LIMIT 200"),
            'events' => $this->db->fetchAll('SELECT a.*, p.number, p.title, v.version_no, u.full_name AS user_name FROM ai_design_approvals a JOIN ai_design_projects p ON p.id = a.project_id
                LEFT JOIN ai_design_versions v ON v.id = a.version_id LEFT JOIN users u ON u.id = a.user_id ORDER BY a.id DESC LIMIT 30'),
            'breadcrumbs' => [[t('ai.title'), 'ai'], [t('ai.menu.approvals'), null]],
        ]);
    }

    public function usage(): void
    {
        [$from, $to] = $this->period();
        $prm = ['f' => $from . ' 00:00:00', 't' => $to . ' 23:59:59'];
        $w = 'l.created_at BETWEEN :f AND :t';
        $db = $this->db;
        $group = static fn (string $col, string $join = '') => $db->fetchAll("SELECT {$col} AS k, COUNT(*) AS calls, SUM(l.success) AS ok, SUM(l.images) AS images,
            COALESCE(SUM(l.input_tokens), 0) AS tin, COALESCE(SUM(l.output_tokens), 0) AS tout, SUM(l.est_cost_usd) AS est, SUM(l.actual_cost_usd) AS actual, SUM(l.cost_mad) AS mad
            FROM ai_usage_logs l {$join} WHERE {$w} GROUP BY k ORDER BY mad DESC LIMIT 50", $prm);
        $rows = [
            'provider' => $group("CONCAT(l.provider_code, ' · ', l.model)"),
            'operation' => $group('l.operation'),
            'user' => $group("COALESCE(u.full_name, '—')", 'LEFT JOIN users u ON u.id = l.user_id'),
            'customer' => $group("COALESCE(c.company_name, c.full_name, '—')", 'LEFT JOIN customers c ON c.id = l.customer_id'),
            'project' => $group("COALESCE(CONCAT(p.number, ' — ', p.title), '—')", 'LEFT JOIN ai_design_projects p ON p.id = l.project_id'),
            'day' => $group('DATE(l.created_at)'),
        ];
        $totals = $db->fetch("SELECT COUNT(*) AS calls, COALESCE(SUM(success),0) AS ok, COALESCE(SUM(images),0) AS images, COALESCE(SUM(cost_mad),0) AS mad,
            COALESCE(SUM(est_cost_usd),0) AS est, COALESCE(SUM(actual_cost_usd),0) AS actual, SUM(actual_cost_usd IS NOT NULL) AS with_actual FROM ai_usage_logs l WHERE {$w}", $prm);
        if (Request::get('export') === 'csv') {
            $this->authorize('data.export');
            $list = $db->fetchAll("SELECT l.created_at, l.provider_code, l.model, l.operation, l.success, l.error_code, l.images, l.image_size, l.input_tokens, l.output_tokens, l.units,
                l.est_cost_usd, l.actual_cost_usd, l.cost_mad, u.full_name AS user_name, COALESCE(c.company_name, c.full_name) AS customer, p.number AS project
                FROM ai_usage_logs l LEFT JOIN users u ON u.id = l.user_id LEFT JOIN customers c ON c.id = l.customer_id LEFT JOIN ai_design_projects p ON p.id = l.project_id
                WHERE {$w} ORDER BY l.id", $prm);
            header('Content-Type: text/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename="utilisation-ia-' . $from . '-' . $to . '.csv"');
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Date', 'Fournisseur', 'Modèle', 'Opération', 'Réussi', 'Erreur', 'Images', 'Taille', 'Jetons entrée', 'Jetons sortie', 'Unités', 'Coût estimé USD', 'Coût réel USD', 'Coût MAD', 'Employé', 'Client', 'Projet'], ';');
            foreach ($list as $r) {
                fputcsv($out, array_values($r), ';');
            }
            exit;
        }
        $this->view('ai/usage', [
            'title' => t('ai.menu.usage'), 'from' => $from, 'to' => $to, 'rows' => $rows, 'totals' => $totals, 'budget' => $this->budget(),
            'recent' => $db->fetchAll('SELECT l.*, u.full_name AS user_name, p.number AS project FROM ai_usage_logs l LEFT JOIN users u ON u.id = l.user_id
                LEFT JOIN ai_design_projects p ON p.id = l.project_id ORDER BY l.id DESC LIMIT 25'),
            'settings' => ['ai_usd_rate' => Settings::get('ai_usd_rate', 10), 'ai_daily_budget_mad' => Settings::get('ai_daily_budget_mad', 100),
                'ai_monthly_budget_mad' => Settings::get('ai_monthly_budget_mad', 1500), 'ai_user_daily_jobs' => Settings::get('ai_user_daily_jobs', 60),
                'ai_margin_pct' => Settings::get('ai_margin_pct', 100), 'ai_customer_price_mad' => Settings::get('ai_customer_price_mad', 0),
                'ai_retention_days' => Settings::get('ai_retention_days', 90), 'ai_max_upload_mb' => Settings::get('ai_max_upload_mb', 25),
                'ai_min_dpi' => Settings::get('ai_min_dpi', 250), 'ai_watermark' => Settings::get('ai_watermark', 'APERÇU')],
            'breadcrumbs' => [[t('ai.title'), 'ai'], [t('ai.menu.usage'), null]],
        ]);
    }

    private function period(): array
    {
        $from = Request::string('from');
        $to = Request::string('to');
        $from = preg_match('/^\d{4}-\d{2}-\d{2}$/', $from) ? $from : date('Y-m-01');
        $to = preg_match('/^\d{4}-\d{2}-\d{2}$/', $to) ? $to : date('Y-m-d');
        return $from > $to ? [$to, $from] : [$from, $to];
    }

    private function budget(): array
    {
        $db = $this->db;
        return ['day' => (float) $db->fetchColumn('SELECT COALESCE(SUM(cost_mad),0) FROM ai_usage_logs WHERE created_at >= CURDATE()'),
            'month' => (float) $db->fetchColumn("SELECT COALESCE(SUM(cost_mad),0) FROM ai_usage_logs WHERE created_at >= DATE_FORMAT(CURDATE(), '%Y-%m-01')"),
            'day_limit' => (float) Settings::get('ai_daily_budget_mad', 100), 'month_limit' => (float) Settings::get('ai_monthly_budget_mad', 1500)];
    }

    public function saveBudgets(): void
    {
        $fields = ['ai_usd_rate' => [0.01, 1000, 'decimal'], 'ai_daily_budget_mad' => [0, 1e7, 'decimal'], 'ai_monthly_budget_mad' => [0, 1e8, 'decimal'],
            'ai_user_daily_jobs' => [0, 100000, 'int'], 'ai_margin_pct' => [0, 10000, 'decimal'], 'ai_customer_price_mad' => [0, 1e6, 'decimal'],
            'ai_retention_days' => [7, 3650, 'int'], 'ai_max_upload_mb' => [1, 512, 'int'], 'ai_min_dpi' => [36, 1200, 'int']];
        foreach ($fields as $k => [$min, $max, $type]) {
            $v = $type === 'int' ? Request::int($k) : Request::decimal($k);
            Settings::set($k, (string) max($min, min($max, $v)), 'ai', $type);
        }
        Settings::set('ai_watermark', mb_substr(Request::string('ai_watermark'), 0, 60), 'ai', 'string');
        \App\Core\AuditLog::log('update', 'ai', null, null, 'Budgets et réglages IA modifiés');
        Session::flash('success', t('ai.msg.saved'));
        $this->redirect('ai/usage');
    }

    public function providers(): void
    {
        $this->view('ai/providers', [
            'title' => t('ai.menu.providers'), 'providers' => AiProviders::all(), 'operations' => AiProviders::OPERATIONS, 'costModes' => AiProviders::COST_MODES,
            'breadcrumbs' => [[t('ai.title'), 'ai'], [t('ai.menu.providers'), null]],
        ]);
    }

    public function providerSave(int $id): void
    {
        try {
            AiProviders::save($id, $_POST);
        } catch (\DomainException | AiException $e) {
            $this->fail($e->getMessage(), 'ai/providers');
        }
        Session::flash('success', t('ai.msg.saved'));
        $this->redirect('ai/providers');
    }

    public function providerTest(int $id): void
    {
        try {
            $r = AiProviders::test($id);
        } catch (\DomainException $e) {
            $this->json(['success' => false, 'message' => $e->getMessage()], 404);
        }
        $this->json(['success' => $r['ok'], 'message' => $r['message'], 'latency_ms' => $r['latency_ms']]);
    }

    public function modelSave(int $id = 0): void
    {
        try {
            AiProviders::saveModel($id ?: null, $_POST);
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'ai/providers');
        }
        Session::flash('success', t('ai.msg.saved'));
        $this->redirect('ai/providers');
    }

    public function modelDelete(int $id): void
    {
        AiProviders::deleteModel($id);
        Session::flash('success', t('ai.msg.deleted'));
        $this->redirect('ai/providers');
    }

    public function locale(): void
    {
        try {
            Lang::save((int) Auth::id(), Request::string('locale'));
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'ai');
        }
        $back = Request::string('back');
        $this->redirect(preg_match('#^ai(/[a-z0-9/_-]*)?$#', $back) ? $back : 'ai');
    }

    /* ================================================================== Projets */

    public function store(): void
    {
        try {
            $in = $_POST ?: (Request::isAjax() ? Request::json() : []);
            $id = AiDesign::create($in + ['kind' => 'design']);
        } catch (\DomainException $e) {
            if (Request::isAjax()) {
                $this->json(['success' => false, 'message' => $e->getMessage()], 422);
            }
            $this->fail($e->getMessage(), Request::string('back') === 'editor' ? 'ai/editor' : 'ai/projects');
        }
        if (Request::isAjax()) {
            $this->json(['success' => true, 'project' => $this->projectView(AiDesign::find($id))]);
        }
        $this->redirect(Request::string('open') === 'editor' ? 'ai/projects/' . $id . '/editor' : 'ai/projects/' . $id);
    }

    public function fromOrder(string $source, int $id): void
    {
        $back = ['production' => 'production/', 'sale' => 'sales/', 'design' => 'design/'][$source] ?? 'ai/';
        try {
            $pid = AiDesign::fromOrder($source, $id, Request::string('kind') ?: 'design');
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), $back . $id);
        }
        Session::flash('success', t('ai.msg.from_order'));
        $tool = Request::string('tool');
        $this->redirect(in_array($tool, ['generator', 'social', 'product', 'branding', 'image-editor', 'copywriter'], true) ? 'ai/' . $tool : 'ai/projects/' . $pid . '/editor', $tool ? ['project' => $pid] : []);
    }

    public function settings(int $id): void
    {
        $this->project($id);
        try {
            AiDesign::updateSettings($id, Request::isAjax() && !$_POST ? Request::json() : $_POST);
        } catch (\DomainException $e) {
            if (Request::isAjax()) {
                $this->json(['success' => false, 'message' => $e->getMessage()], 422);
            }
            $this->fail($e->getMessage(), 'ai/projects/' . $id);
        }
        if (Request::isAjax()) {
            $this->json(['success' => true, 'project' => $this->projectView(AiDesign::find($id))]);
        }
        Session::flash('success', t('ai.msg.saved'));
        $this->redirect('ai/projects/' . $id);
    }

    public function scene(int $id): void
    {
        $this->project($id);
        $in = Request::json();
        try {
            $v = AiDesign::saveScene($id, (string) ($in['scene'] ?? ''), (int) ($in['version'] ?? -1));
        } catch (\DomainException $e) {
            $this->json(['success' => false, 'message' => $e->getMessage()], str_contains($e->getMessage(), 'Rechargez') ? 409 : 422);
        }
        $this->json(['success' => true, 'version' => $v]);
    }

    public function duplicate(int $id): void
    {
        $this->project($id);
        $new = AiDesign::duplicate($id);
        Session::flash('success', t('ai.msg.duplicated'));
        $this->redirect('ai/projects/' . $new);
    }

    public function delete(int $id): void
    {
        $this->project($id);
        try {
            AiDesign::delete($id);
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'ai/projects/' . $id);
        }
        Session::flash('success', t('ai.msg.deleted'));
        $this->redirect('ai/projects');
    }

    /* ================================================================== Fichiers */

    public function upload(int $id): void
    {
        $this->project($id);
        $kind = Request::string('kind');
        try {
            $aid = AiDesign::upload($id, 'file', in_array($kind, ['upload', 'reference', 'logo', 'edited', 'vector', 'export', 'render'], true) ? $kind : 'upload', [
                'label' => Request::string('label') ?: null, 'parent_id' => Request::int('parent_id') ?: null, 'operation' => Request::string('operation') ?: null,
            ]);
        } catch (\DomainException | \RuntimeException $e) {
            $this->json(['success' => false, 'message' => $e->getMessage()], 422);
        }
        $p = AiDesign::find($id);
        $a = AiDesign::asset($aid);
        $this->json(['success' => true, 'asset' => AiDesign::assetView($a), 'check' => AiDesign::printCheck($p, $a)]);
    }

    public function file(int $assetId): void
    {
        $a = AiDesign::asset($assetId);
        $p = $a ? $this->db->fetch('SELECT id FROM ai_design_projects WHERE id = ? AND deleted_at IS NULL', [$a['project_id']]) : null;
        $path = $a && $p && AiDesign::safeRel($a['file_path']) ? BASE_PATH . '/storage/uploads/' . $a['file_path'] : '';
        if (!$path || !is_file($path)) {
            http_response_code(404);
            exit(t('ai.err.file'));
        }
        self::sendFile($path, $a['mime'], ($a['label'] ?: 'image') . '.' . pathinfo($path, PATHINFO_EXTENSION), (bool) Request::get('download'));
    }

    public static function sendFile(string $path, string $mime, string $name, bool $download): never
    {
        $name = preg_replace('/[^\p{L}\p{N}._\- ]/u', '_', $name) ?: 'fichier';
        header('Content-Type: ' . $mime);
        header('Content-Length: ' . filesize($path));
        header('Content-Disposition: ' . ($download ? 'attachment' : 'inline') . '; filename="' . rawurlencode($name) . '"; filename*=UTF-8\'\'' . rawurlencode($name));
        header('X-Content-Type-Options: nosniff');
        header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; sandbox");
        header('Cache-Control: private, max-age=86400');
        readfile($path);
        exit;
    }

    public function favorite(int $assetId): void
    {
        $this->assetOr404($assetId);
        $this->json(['success' => true, 'favorite' => AiDesign::toggleFavorite($assetId)]);
    }

    public function deleteAsset(int $assetId): void
    {
        $this->assetOr404($assetId);
        try {
            AiDesign::deleteAsset($assetId);
        } catch (\DomainException $e) {
            $this->json(['success' => false, 'message' => $e->getMessage()], 422);
        }
        $this->json(['success' => true]);
    }

    public function setMain(int $id): void
    {
        $this->project($id);
        try {
            AiDesign::setMain($id, Request::int('asset_id'));
        } catch (\DomainException $e) {
            $this->json(['success' => false, 'message' => $e->getMessage()], 422);
        }
        $this->json(['success' => true]);
    }

    public function check(int $id): void
    {
        $p = $this->project($id);
        $a = AiDesign::asset(Request::int('asset'));
        if (!$a || (int) $a['project_id'] !== $id) {
            $this->json(['success' => false, 'message' => t('ai.err.file')], 404);
        }
        $this->json(['success' => true] + AiDesign::printCheck($p, $a));
    }

    private function assetOr404(int $assetId): array
    {
        $a = AiDesign::asset($assetId);
        if (!$a || !$this->db->fetchColumn('SELECT id FROM ai_design_projects WHERE id = ? AND deleted_at IS NULL', [$a['project_id']])) {
            $this->json(['success' => false, 'message' => t('ai.err.file')], 404);
        }
        return $a;
    }

    /* ================================================================== Tâches d'IA */

    /** Crée une tâche (et un projet si besoin). Le navigateur l'exécute ensuite via run(). */
    public function dispatch(): void
    {
        $in = $_POST ? $_POST : Request::json();
        if (!empty($in['params']) && is_string($in['params'])) {
            $in['params'] = json_decode($in['params'], true) ?: [];
        }
        if (!empty($in['input_asset_ids']) && is_string($in['input_asset_ids'])) {
            $in['input_asset_ids'] = array_filter(array_map('intval', explode(',', $in['input_asset_ids'])));
        }
        try {
            $pid = (int) ($in['project_id'] ?? 0);
            if (!$pid && ($in['operation'] ?? '') !== 'text') {
                $pid = AiDesign::create(['kind' => in_array($in['kind'] ?? '', AiDesign::KINDS, true) ? $in['kind'] : 'generator', 'title' => $in['title'] ?? '',
                    'customer_id' => $in['customer_id'] ?? null, 'category' => $in['category'] ?? null] + (is_array($in['dims'] ?? null) ? $in['dims'] : []));
            } elseif ($pid) {
                $this->project($pid);
            }
            $schema = match ($in['schema'] ?? '') { 'copy' => AiPrompts::copySchema(), 'brand' => AiPrompts::brandSchema(), default => null };
            $mask = !empty($_FILES['mask']['tmp_name']) ? AiDesign::storeMask('mask') : null;
            $job = AiJobs::dispatch([
                'operation' => (string) ($in['operation'] ?? ''), 'project_id' => $pid ?: null, 'model_id' => (int) ($in['model_id'] ?? 0) ?: null,
                'prompt' => (string) ($in['prompt'] ?? ''), 'params' => is_array($in['params'] ?? null) ? array_intersect_key($in['params'], array_flip(['n', 'size', 'quality', 'background', 'scale'])) : [],
                'input_asset_ids' => (array) ($in['input_asset_ids'] ?? []), 'mask_path' => $mask, 'schema' => $schema,
                'system' => $schema ? AiPrompts::copySystem() : null, 'max_tokens' => $schema === null ? 2000 : 6000,
                'asset_kind' => in_array($in['asset_kind'] ?? '', ['generated', 'edited', 'logo', 'vector'], true) ? $in['asset_kind'] : null,
                'label' => isset($in['label']) ? mb_substr((string) $in['label'], 0, 120) : null,
            ]);
        } catch (AiException | \DomainException | \RuntimeException $e) {
            $this->json(['success' => false, 'message' => $e->getMessage(), 'code' => $e instanceof AiException ? $e->errorCode : 'invalid'], 422);
        }
        $this->json(['success' => true, 'job' => $job, 'project_id' => $pid ?: null,
            'project' => $pid ? $this->projectView(AiDesign::find($pid)) : null, 'run' => url('ai/jobs/' . $job . '/run'), 'poll' => url('ai/jobs/' . $job)]);
    }

    /** Exécution détachée : la session est libérée, la connexion fermée si possible (FastCGI). */
    public function run(int $jobId): void
    {
        $job = AiJobs::find($jobId);
        if (!$job || ((int) $job['user_id'] !== (int) Auth::id() && !Auth::can('ai.manage'))) {
            $this->json(['success' => false, 'message' => t('ai.err.job')], 404);
        }
        session_write_close();
        ignore_user_abort(true);
        @set_time_limit(300);
        if (function_exists('fastcgi_finish_request')) {
            http_response_code(202);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success' => true, 'started' => true]);
            fastcgi_finish_request();
            AiJobs::run($jobId);
            exit;
        }
        $done = AiJobs::run($jobId);
        $this->json(['success' => true, 'job' => AiJobs::view($done)]);
    }

    public function job(int $jobId): void
    {
        $job = AiJobs::find($jobId);
        if (!$job || ((int) $job['user_id'] !== (int) Auth::id() && !Auth::can('ai.manage'))) {
            $this->json(['success' => false, 'message' => t('ai.err.job')], 404);
        }
        $this->json(['success' => true, 'job' => AiJobs::view($job)]);
    }

    /** Aperçu de la demande générée (modifiable avant envoi). */
    public function prompt(): void
    {
        $in = Request::json();
        $type = (string) ($in['type'] ?? '');
        $b = is_array($in['brief'] ?? null) ? $in['brief'] : [];
        $text = match ($type) {
            'design' => AiPrompts::design($b),
            'edit' => AiPrompts::edit((string) ($b['preset'] ?? ''), (string) ($b['extra'] ?? '')),
            'product' => AiPrompts::productScene((string) ($b['scene'] ?? ''), (string) ($b['style'] ?? ''), (string) ($b['lighting'] ?? '')),
            'logo' => AiPrompts::logo($b),
            'copy' => AiPrompts::copy($b),
            'brand' => AiPrompts::brand($b),
            default => '',
        };
        $this->json(['success' => true, 'prompt' => $text]);
    }

    /* ================================================================== Versions, validation, production */

    public function versionStore(int $id): void
    {
        $this->project($id);
        try {
            $vid = AiDesign::createVersion($id, 'preview', Request::string('note'));
        } catch (\DomainException | \RuntimeException $e) {
            $this->json(['success' => false, 'message' => $e->getMessage()], 422);
        }
        $v = AiDesign::version($id, $vid);
        $this->json(['success' => true, 'version' => ['id' => $vid, 'no' => (int) $v['version_no']]]);
    }

    public function send(int $id): void
    {
        $p = $this->project($id);
        $channel = Request::string('channel') === 'whatsapp' ? 'whatsapp' : 'link';
        $phone = Request::string('phone');
        if ($channel === 'whatsapp' && !preg_match('/^\+?[0-9 ().\-]{6,20}$/', $phone)) {
            $this->fail(t('ai.err.phone'), 'ai/projects/' . $id);
        }
        try {
            $url = AiDesign::send($id, Request::int('version_id'), $channel, $phone);
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'ai/projects/' . $id);
        }
        if ($channel === 'whatsapp') {
            $msg = trim(mb_substr(Request::string('message'), 0, 1500));
            header('Location: ' . whatsapp_link($phone, ($msg !== '' ? $msg . "\n\n" : '') . $url), true, 302);
            exit;
        }
        Session::flash('success', t('ai.msg.link_ready', ['url' => $url]));
        $this->redirect('ai/projects/' . $id);
    }

    public function decision(int $id): void
    {
        $this->project($id);
        try {
            AiDesign::decide($id, Request::int('version_id'), Request::string('decision'), Request::string('name'), Request::string('comment'), 'internal');
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'ai/projects/' . $id);
        }
        Session::flash('success', t('ai.msg.decision_saved'));
        $this->redirect('ai/projects/' . $id);
    }

    public function unlock(int $id): void
    {
        $this->project($id);
        try {
            AiDesign::unlock($id, Request::string('reason'));
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'ai/projects/' . $id);
        }
        Session::flash('success', t('ai.msg.unlocked'));
        $this->redirect('ai/projects/' . $id);
    }

    public function production(int $id): void
    {
        $this->project($id);
        try {
            $fid = AiDesign::toProduction($id, 'file', (bool) Request::post('override'), Request::string('reason'));
        } catch (\DomainException | \RuntimeException $e) {
            $this->json(['success' => false, 'message' => $e->getMessage()], 422);
        }
        $this->json(['success' => true, 'production_file_id' => $fid, 'message' => t('ai.msg.production')]);
    }

    /* ================================================================== Modèles */

    public function templateStore(int $id): void
    {
        $this->project($id);
        try {
            $tid = AiDesign::saveTemplate($id, $_POST, 'thumb');
        } catch (\DomainException | \RuntimeException $e) {
            $this->json(['success' => false, 'message' => $e->getMessage()], 422);
        }
        $this->json(['success' => true, 'template_id' => $tid, 'message' => t('ai.msg.template_saved')]);
    }

    public function templateUse(int $tid): void
    {
        try {
            $pid = AiDesign::useTemplate($tid, $_POST);
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'ai/templates');
        }
        $this->redirect('ai/projects/' . $pid . '/editor');
    }

    public function templateAction(int $tid, string $action): void
    {
        try {
            AiDesign::template($tid);
            match ($action) {
                'duplicate' => AiDesign::duplicateTemplate($tid),
                'favorite' => $this->db->query('UPDATE ai_design_templates SET is_favorite = 1 - is_favorite WHERE id = ?', [$tid]),
                'company' => $this->db->query('UPDATE ai_design_templates SET is_company = 1 - is_company WHERE id = ?', [$tid]),
                'delete' => $this->db->update('ai_design_templates', ['deleted_at' => date('Y-m-d H:i:s')], 'id = :id', ['id' => $tid]),
                'rename' => $this->db->update('ai_design_templates', ['name' => mb_substr(Request::string('name') ?: 'Modèle', 0, 160),
                    'category' => in_array(Request::string('category'), AiDesign::CATEGORIES, true) ? Request::string('category') : 'other',
                    'tags' => mb_substr(Request::string('tags'), 0, 255) ?: null], 'id = :id', ['id' => $tid]),
                default => throw new \DomainException('Action inconnue.'),
            };
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'ai/templates');
        }
        Session::flash('success', t('ai.msg.saved'));
        $this->redirect('ai/templates', array_filter(['category' => Request::string('category_filter')]));
    }

    public function templateThumb(int $tid): void
    {
        $t = $this->db->fetch('SELECT thumb_path FROM ai_design_templates WHERE id = ? AND deleted_at IS NULL', [$tid]);
        $rel = $t['thumb_path'] ?? null;
        if (!$rel || !preg_match('#^ai/templates/[a-f0-9]{32}\.(png|jpg)$#', $rel) || !is_file(BASE_PATH . '/storage/uploads/' . $rel)) {
            http_response_code(404);
            exit;
        }
        self::sendFile(BASE_PATH . '/storage/uploads/' . $rel, str_ends_with($rel, 'png') ? 'image/png' : 'image/jpeg', 'modele.png', false);
    }

    /* ================================================================== */

    private function project(int $id): array
    {
        try {
            return AiDesign::find($id);
        } catch (\DomainException $e) {
            if (Request::isAjax()) {
                $this->json(['success' => false, 'message' => $e->getMessage()], 404);
            }
            $this->fail($e->getMessage(), 'ai/projects');
        }
    }
}
