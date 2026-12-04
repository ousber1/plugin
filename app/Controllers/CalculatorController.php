<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\AuditLog;
use App\Core\Controller;
use App\Core\Paginator;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Services\CostCalculator;
use App\Services\CustomerService;
use App\Services\QuotationService;

/**
 * Calculateurs de coût de revient (bâche, vinyle, DTF, sublimation, laser, Konica Minolta),
 * estimations enregistrées, transformation en devis, paramètres de coûts.
 */
final class CalculatorController extends Controller
{
    /** Champs spécifiques de chaque calculateur : [clé, libellé, type, options]. */
    public const FIELDS = [
        'bache' => [
            ['width', 'Largeur (cm)', 'number', ['required' => true, 'col' => 4]],
            ['height', 'Hauteur (cm)', 'number', ['required' => true, 'col' => 4]],
            ['quantity', 'Quantité', 'number', ['default' => 1, 'col' => 4]],
            ['price_m2', 'Prix bâche (DH/m²)', 'number', ['param' => 'banner_price_m2', 'col' => 6, 'help' => 'Vide = matière choisie ou paramètre']],
            ['eyelet_count', 'Œillets par pièce', 'number', ['col' => 6, 'help' => 'Vide = calcul selon l\'espacement']],
            ['hem', 'Ourlets / soudure', 'check', ['default' => 1]],
            ['eyelets', 'Œillets', 'check', ['default' => 1]],
            ['installation', 'Pose sur site', 'check', []],
        ],
        'vinyle' => [
            ['width', 'Largeur (cm)', 'number', ['required' => true, 'col' => 4]],
            ['height', 'Hauteur (cm)', 'number', ['required' => true, 'col' => 4]],
            ['quantity', 'Quantité', 'number', ['default' => 1, 'col' => 4]],
            ['price_m2', 'Prix vinyle (DH/m²)', 'number', ['param' => 'vinyl_price_m2', 'col' => 6, 'help' => 'Vide = matière choisie ou paramètre']],
            ['printed', 'Imprimé', 'check', ['default' => 1]],
            ['lamination', 'Lamination', 'check', []],
            ['cutting', 'Découpe + échenillage', 'check', []],
            ['installation', 'Pose sur site', 'check', []],
        ],
        'dtf' => [
            ['length_m', 'Longueur de film imprimée (m)', 'number', ['required' => true, 'col' => 4, 'step' => '0.01']],
            ['quantity', 'Pièces à presser', 'number', ['default' => 1, 'col' => 4]],
            ['garment_cost', 'Coût du textile (DH/pièce)', 'number', ['col' => 4, 'help' => '0 si fourni par le client']],
            ['film_price_ml', 'Prix film (DH/ml)', 'number', ['param' => 'film_price_ml', 'col' => 6, 'help' => 'Vide = matière choisie ou paramètre']],
        ],
        'sublimation' => [
            ['quantity', 'Quantité', 'number', ['default' => 1, 'col' => 4]],
            ['blank_cost', 'Support vierge (DH/pièce)', 'number', ['col' => 4, 'help' => 'Vide = coût de la matière choisie']],
            ['sheets_per_unit', 'Feuilles par pièce', 'number', ['default' => 1, 'col' => 4, 'step' => '0.25']],
            ['press_minutes', 'Temps de presse (min/pièce)', 'number', ['param' => 'press_minutes_unit', 'col' => 6]],
        ],
        'laser' => [
            ['quantity', 'Quantité', 'number', ['default' => 1, 'col' => 4]],
            ['cut_minutes', 'Découpe (min/pièce)', 'number', ['col' => 4, 'step' => '0.1']],
            ['engrave_minutes', 'Gravure (min/pièce)', 'number', ['col' => 4, 'step' => '0.1']],
            ['material_qty', 'Matière utilisée (total)', 'number', ['col' => 4, 'step' => '0.001', 'help' => 'Dans l\'unité de la matière (plaque, m²…)']],
            ['material_price', 'Prix matière (DH/unité)', 'number', ['col' => 4, 'help' => 'Vide = coût de la matière choisie']],
            ['setup_minutes', 'Préparation (min)', 'number', ['param' => 'setup_minutes', 'col' => 4]],
        ],
        'konica' => [
            ['pages', 'Pages par document', 'number', ['default' => 1, 'col' => 4]],
            ['copies', 'Exemplaires', 'number', ['default' => 1, 'col' => 4]],
            ['format', 'Format', 'select', ['options' => ['A4' => 'A4', 'A3' => 'A3'], 'col' => 4]],
            ['color', 'Impression', 'select', ['options' => ['color' => 'Couleur', 'bw' => 'Noir et blanc'], 'col' => 6]],
            ['paper_price', 'Prix feuille (DH)', 'number', ['col' => 6, 'step' => '0.001', 'help' => 'Vide = papier choisi ou paramètre']],
            ['duplex', 'Recto verso', 'check', []],
            ['lamination', 'Plastification', 'check', []],
            ['binding', 'Reliure', 'check', []],
            ['finishing', 'Coupe / pliage', 'check', []],
        ],
    ];

    /** Types de matières proposés par calculateur. */
    private const MATERIAL_TYPES = [
        'bache' => ['banner'], 'vinyle' => ['vinyl'], 'dtf' => ['dtf_film'], 'sublimation' => ['sublimation_blank', 'textile'],
        'laser' => ['mdf', 'acrylic', 'other'], 'konica' => ['paper'],
    ];

    public function index(): void
    {
        $this->view('calculator/index', [
            'title' => 'Calculateurs de coûts',
            'recent' => $this->db->fetchAll(
                'SELECT ce.*, COALESCE(NULLIF(c.company_name, \'\'), c.full_name) AS customer_name FROM cost_estimates ce
                   LEFT JOIN customers c ON c.id = ce.customer_id ORDER BY ce.id DESC LIMIT 8'
            ),
            'missing' => $this->db->fetchAll("SELECT calculator, COUNT(*) AS n FROM cost_parameters WHERE value <= 0 AND material_id IS NULL GROUP BY calculator"),
        ]);
    }

    public function show(string $slug): void
    {
        if (!isset(CostCalculator::CALCULATORS[$slug])) {
            $this->fail('Calculateur introuvable.', 'calculator');
        }
        $copy = null;
        if ($from = Request::int('from')) {
            $copy = $this->db->fetch('SELECT * FROM cost_estimates WHERE id = ? AND calculator = ?', [$from, $slug]);
        }
        $types = self::MATERIAL_TYPES[$slug];
        $in = implode(',', array_fill(0, count($types), '?'));
        $this->view('calculator/form', [
            'title' => 'Calculateur ' . CostCalculator::CALCULATORS[$slug][0], 'slug' => $slug,
            'fields' => self::FIELDS[$slug], 'params' => CostCalculator::params($slug),
            'machines' => $slug === 'konica' || $slug === 'sublimation' ? [] : CostCalculator::machines($slug),
            'materials' => $this->db->fetchAll(
                "SELECT m.id, m.code, m.name, m.unit_cost, u.symbol FROM materials m JOIN units u ON u.id = m.unit_id
                  WHERE m.deleted_at IS NULL AND m.is_active = 1 AND m.material_type IN ({$in}) ORDER BY m.name",
                $types
            ),
            'inputs' => $copy ? (json_decode((string) $copy['inputs'], true) ?: []) : [],
            'copy' => $copy,
            'customer' => $copy && $copy['customer_id'] ? $this->db->fetch('SELECT id, code, full_name, company_name FROM customers WHERE id = ?', [$copy['customer_id']]) : null,
            'breadcrumbs' => [['Calculateurs', 'calculator'], [CostCalculator::CALCULATORS[$slug][0], null]],
            'scripts' => [asset('js/calculator.js')],
        ]);
    }

    /** Calcul en direct (JSON). */
    public function compute(string $slug): void
    {
        try {
            $r = CostCalculator::compute($slug, Request::json());
        } catch (\DomainException $e) {
            // Saisie incomplète pendant la frappe : réponse normale, message affiché dans le formulaire
            Response::json(['success' => false, 'message' => $e->getMessage()]);
        }
        Response::json(['success' => true, 'result' => $r]);
    }

    /** Enregistre l'estimation (et crée éventuellement le devis). */
    public function save(string $slug): void
    {
        $data = Request::json();
        $title = mb_substr(trim((string) ($data['title'] ?? '')), 0, 190);
        if ($title === '') {
            Response::json(['success' => false, 'message' => 'Donnez un titre à l\'estimation (ex. Bâche façade 300×100).'], 422);
        }
        try {
            $r = CostCalculator::compute($slug, $data);
        } catch (\DomainException $e) {
            Response::json(['success' => false, 'message' => $e->getMessage()], 422);
        }
        $customerId = (int) ($data['customer_id'] ?? 0) ?: null;
        $machineId = (int) ($data['machine_id'] ?? 0) ?: null;
        unset($data['_csrf']);
        $id = $this->db->insert('cost_estimates', [
            'calculator' => $slug, 'title' => $title, 'customer_id' => $customerId, 'machine_id' => $machineId,
            'product_id' => (int) ($data['product_id'] ?? 0) ?: null,
            'quantity' => $r['quantity'], 'inputs' => json_encode($data, JSON_UNESCAPED_UNICODE), 'breakdown' => json_encode($r, JSON_UNESCAPED_UNICODE),
            'total_cost' => $r['total_cost'], 'unit_cost' => $r['unit_cost'], 'margin_percent' => $r['margin_percent'],
            'selling_price' => $r['price_ht'], 'production_minutes' => $r['minutes'], 'created_by' => auth_user()['id'],
        ]);
        AuditLog::log('create', 'calculator', 'cost_estimate', $id, 'Estimation « ' . $title . ' » : coût ' . money($r['total_cost']) . ', prix ' . money($r['price_ht']) . ' HT');
        $out = ['success' => true, 'id' => $id, 'url' => url('calculator/estimates/' . $id)];
        if (!empty($data['make_quote'])) {
            try {
                $out['quote_url'] = url('quotations/' . $this->quoteFrom($id));
            } catch (\DomainException $e) {
                $out['quote_error'] = $e->getMessage();
            }
        }
        Response::json($out);
    }

    public function estimates(): void
    {
        $calc = Request::string('calculator');
        $q = Request::string('q');
        $where = ['1=1'];
        $params = [];
        if (isset(CostCalculator::CALCULATORS[$calc])) {
            $where[] = 'ce.calculator = :calc';
            $params['calc'] = $calc;
        }
        if ($q !== '') {
            $where[] = '(ce.title LIKE :q OR c.full_name LIKE :q2 OR c.company_name LIKE :q3)';
            $params += ['q' => "%{$q}%", 'q2' => "%{$q}%", 'q3' => "%{$q}%"];
        }
        $w = implode(' AND ', $where);
        $from = 'FROM cost_estimates ce LEFT JOIN customers c ON c.id = ce.customer_id LEFT JOIN quotations qt ON qt.id = ce.quotation_id';
        $p = Paginator::fromRequest((int) $this->db->fetchColumn("SELECT COUNT(*) {$from} WHERE {$w}", $params));
        $this->view('calculator/estimates', [
            'title' => 'Estimations enregistrées', 'calc' => $calc, 'q' => $q, 'p' => $p,
            'rows' => $this->db->fetchAll(
                "SELECT ce.*, COALESCE(NULLIF(c.company_name, ''), c.full_name) AS customer_name, qt.number AS quotation_number
                   {$from} WHERE {$w} ORDER BY ce.id DESC LIMIT {$p->limit()} OFFSET {$p->offset()}",
                $params
            ),
            'breadcrumbs' => [['Calculateurs', 'calculator'], ['Estimations', null]],
        ]);
    }

    public function estimate(int $id): void
    {
        $e = $this->findOrFail('cost_estimates', $id, 'calculator/estimates', 'Estimation');
        $this->view('calculator/estimate', [
            'title' => 'Estimation : ' . $e['title'], 'e' => $e, 'r' => json_decode((string) $e['breakdown'], true) ?: [],
            'customer' => $e['customer_id'] ? $this->db->fetch('SELECT * FROM customers WHERE id = ?', [$e['customer_id']]) : null,
            'quotation' => $e['quotation_id'] ? $this->db->fetch('SELECT id, number, status FROM quotations WHERE id = ?', [$e['quotation_id']]) : null,
            'machine' => $e['machine_id'] ? $this->db->fetch('SELECT id, name FROM machines WHERE id = ?', [$e['machine_id']]) : null,
            'product' => $e['product_id'] ? $this->db->fetch('SELECT id, code, name, estimated_cost FROM products WHERE id = ?', [$e['product_id']]) : null,
            'breadcrumbs' => [['Calculateurs', 'calculator'], ['Estimations', 'calculator/estimates'], [$e['title'], null]],
        ]);
    }

    /** Devis (brouillon) à partir d'une estimation. */
    public function toQuote(int $id): void
    {
        try {
            $qid = $this->quoteFrom($id, Request::int('customer_id') ?: null);
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'calculator/estimates/' . $id);
        }
        Session::flash('success', 'Devis brouillon créé à partir de l\'estimation. Vérifiez-le puis envoyez-le.');
        $this->redirect('quotations/' . $qid);
    }

    /** Reporte le coût unitaire estimé sur la fiche produit liée. */
    public function toProduct(int $id): void
    {
        $e = $this->findOrFail('cost_estimates', $id, 'calculator/estimates', 'Estimation');
        $pid = Request::int('product_id') ?: (int) $e['product_id'];
        $p = $pid ? $this->db->fetch('SELECT id, name, estimated_cost, selling_price FROM products WHERE id = ? AND deleted_at IS NULL', [$pid]) : null;
        if (!$p || !can('products.edit')) {
            $this->fail('Choisissez un produit existant (droit de modification requis).', 'calculator/estimates/' . $id);
        }
        $cost = round((float) $e['unit_cost'], 4);
        $selling = (float) $p['selling_price'];
        $this->db->update('products', ['estimated_cost' => $cost, 'margin_percent' => $selling > 0 ? round(($selling - $cost) / $selling * 100, 2) : 0], 'id = :id', ['id' => $pid]);
        $this->db->update('cost_estimates', ['product_id' => $pid], 'id = :id', ['id' => $id]);
        AuditLog::log('update', 'products', 'product', $pid, 'Coût estimé mis à jour depuis l\'estimation #' . $id . ' : ' . money((float) $p['estimated_cost']) . ' → ' . money($cost), ['estimated_cost' => $p['estimated_cost']], ['estimated_cost' => $cost]);
        Session::flash('success', 'Coût de revient de « ' . $p['name'] . ' » mis à jour : ' . money($cost) . ' par unité.');
        $this->redirect('calculator/estimates/' . $id);
    }

    public function deleteEstimate(int $id): void
    {
        $e = $this->findOrFail('cost_estimates', $id, 'calculator/estimates', 'Estimation');
        $this->db->query('DELETE FROM cost_estimates WHERE id = ?', [$id]);
        AuditLog::log('delete', 'calculator', 'cost_estimate', $id, 'Estimation supprimée : ' . $e['title']);
        Session::flash('success', 'Estimation supprimée.');
        $this->redirect('calculator/estimates');
    }

    private function quoteFrom(int $id, ?int $customerId = null): int
    {
        if (!can('quotations.create')) {
            throw new \DomainException('Vous n\'avez pas le droit de créer des devis.');
        }
        $e = $this->db->fetch('SELECT * FROM cost_estimates WHERE id = ?', [$id]);
        if (!$e) {
            throw new \DomainException('Estimation introuvable.');
        }
        $r = json_decode((string) $e['breakdown'], true) ?: [];
        $customerId = $customerId ?: (int) $e['customer_id'];
        if (!$customerId) {
            throw new \DomainException('Choisissez le client de l\'estimation pour établir le devis.');
        }
        $qty = max(1.0, (float) $e['quantity']);
        $summary = (string) ($r['summary']['text'] ?? '');
        $qid = QuotationService::save(null, [
            'customer_id' => $customerId, 'title' => $e['title'],
            'items' => [[
                'type' => 'custom', 'description' => $e['title'] . ($summary !== '' ? ' — ' . $summary : ''), 'quantity' => $qty,
                'unit_price' => round((float) $e['selling_price'] / $qty, 4), 'tax_rate' => (float) ($r['tax_rate'] ?? 20),
            ]],
            'production_days' => $e['production_minutes'] > 0 ? max(1, (int) ceil($e['production_minutes'] / 480)) : null,
        ]);
        $this->db->update('cost_estimates', ['quotation_id' => $qid, 'customer_id' => $customerId], 'id = :id', ['id' => $id]);
        AuditLog::log('create', 'quotations', 'quotation', $qid, 'Devis créé depuis l\'estimation #' . $id);
        return $qid;
    }

    /* ------------------------------------------------------------------
       Paramètres de coûts
       ------------------------------------------------------------------ */
    public function settings(): void
    {
        $rows = $this->db->fetchAll(
            'SELECT cp.*, m.name AS material_name, m.unit_cost AS material_cost FROM cost_parameters cp
               LEFT JOIN materials m ON m.id = cp.material_id ORDER BY FIELD(cp.calculator, \'general\', \'bache\', \'vinyle\', \'dtf\', \'sublimation\', \'laser\', \'konica\'), cp.sort_order'
        );
        $groups = [];
        foreach ($rows as $r) {
            $groups[$r['calculator']][] = $r;
        }
        $this->view('calculator/settings', [
            'title' => 'Paramètres de coûts', 'groups' => $groups,
            'materials' => $this->db->fetchAll('SELECT m.id, m.code, m.name, m.unit_cost, u.symbol FROM materials m JOIN units u ON u.id = m.unit_id WHERE m.deleted_at IS NULL AND m.is_active = 1 ORDER BY m.name'),
            'machines' => $this->db->fetchAll("SELECT id, code, name, hourly_cost, power_kw, electricity_cost_per_hour, maintenance_cost_per_hour, status FROM machines WHERE deleted_at IS NULL ORDER BY code"),
            'kwh' => (float) $this->db->fetchColumn("SELECT value FROM cost_parameters WHERE calculator = 'general' AND param_key = 'electricity_kwh_price'"),
            'breadcrumbs' => [['Calculateurs', 'calculator'], ['Paramètres', null]],
        ]);
    }

    public function saveSettings(): void
    {
        $values = (array) Request::post('value', []);
        $materials = (array) Request::post('material', []);
        $changes = 0;
        foreach ($this->db->fetchAll('SELECT id, label, value, material_id FROM cost_parameters') as $p) {
            $id = (int) $p['id'];
            if (!array_key_exists($id, $values)) {
                continue;
            }
            $v = round(max(0.0, (float) str_replace([' ', ','], ['', '.'], (string) $values[$id])), 4);
            $m = (int) ($materials[$id] ?? 0) ?: null;
            if (abs($v - (float) $p['value']) > 0.00001 || $m !== ($p['material_id'] ? (int) $p['material_id'] : null)) {
                $this->db->update('cost_parameters', ['value' => $v, 'material_id' => $m], 'id = :id', ['id' => $id]);
                $changes++;
            }
        }
        AuditLog::log('update', 'calculator', 'cost_parameters', null, $changes . ' paramètre(s) de coût modifié(s)');
        Session::flash('success', $changes ? $changes . ' paramètre(s) enregistré(s).' : 'Aucune modification.');
        $this->redirect('calculator/settings');
    }

    /** Recherche de clients pour le formulaire (réutilise la recherche existante côté JS). */
    public static function customerLabel(?array $c): string
    {
        return $c ? trim(($c['code'] ?? '') . ' — ' . CustomerService::displayName($c), ' —') : '';
    }
}
