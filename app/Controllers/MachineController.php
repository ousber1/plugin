<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\AuditLog;
use App\Core\Controller;
use App\Core\Request;
use App\Core\Session;
use App\Services\CostCalculator;
use App\Services\MachineService;
use App\Services\ProductionService;

/**
 * Parc machines : fiche, coût horaire complet, maintenance, pannes,
 * heures d'utilisation, consommables, amortissement estimé.
 */
final class MachineController extends Controller
{
    public function index(): void
    {
        MachineService::refreshReminders();
        $machines = $this->db->fetchAll(
            "SELECT m.*, (SELECT COALESCE(SUM(hours),0) FROM machine_usage WHERE machine_id = m.id AND usage_date >= (CURDATE() - INTERVAL 30 DAY)) AS hours_30,
                    (SELECT COUNT(*) FROM production_orders po WHERE po.deleted_at IS NULL AND po.machine_id = m.id AND po.status NOT IN ('completed','cancelled')) AS open_jobs,
                    (SELECT started_at FROM machine_downtimes WHERE machine_id = m.id AND ended_at IS NULL LIMIT 1) AS down_since
               FROM machines m WHERE m.deleted_at IS NULL ORDER BY m.is_active DESC, m.code"
        );
        $kwh = MachineService::kwhPrice();
        foreach ($machines as &$m) {
            $m['hourly'] = CostCalculator::machineHourly($m, $kwh);
        }
        unset($m);
        $this->view('machines/index', ['title' => 'Machines', 'machines' => $machines, 'kwh' => $kwh]);
    }

    public function create(): void
    {
        $this->view('machines/form', ['title' => 'Nouvelle machine', 'm' => null, 'suppliers' => $this->suppliers(),
            'breadcrumbs' => [['Machines', 'machines'], ['Nouvelle', null]]]);
    }

    public function store(): void
    {
        try {
            $data = $this->input(null);
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'machines/create');
        }
        $id = $this->db->insert('machines', $data);
        AuditLog::log('create', 'machines', 'machine', $id, 'Machine ' . $data['code'] . ' — ' . $data['name']);
        Session::flash('success', 'Machine enregistrée.');
        $this->redirect('machines/' . $id);
    }

    public function show(int $id): void
    {
        $m = $this->findOrFail('machines', $id, 'machines', 'Machine');
        $kwh = MachineService::kwhPrice();
        $from = preg_match('/^\d{4}-\d{2}-\d{2}$/', Request::string('from')) ? Request::string('from') : date('Y-m-d', strtotime('-12 months'));
        $to = preg_match('/^\d{4}-\d{2}-\d{2}$/', Request::string('to')) ? Request::string('to') : date('Y-m-d');
        $this->view('machines/show', [
            'title' => $m['name'], 'm' => $m, 'kwh' => $kwh,
            'hourly' => CostCalculator::machineHourly($m, $kwh),
            'dep' => MachineService::depreciation($m),
            'stats' => MachineService::stats($id, $from, $to),
            'supplier' => $m['supplier_id'] ? $this->db->fetch('SELECT id, name FROM suppliers WHERE id = ?', [$m['supplier_id']]) : null,
            'maintenance' => $this->db->fetchAll(
                'SELECT mm.*, u.full_name, s.name AS supplier_name FROM machine_maintenance mm LEFT JOIN users u ON u.id = mm.created_by
                   LEFT JOIN suppliers s ON s.id = mm.supplier_id WHERE mm.machine_id = ? ORDER BY mm.maintenance_date DESC, mm.id DESC LIMIT 50', [$id]),
            'downtimes' => $this->db->fetchAll(
                'SELECT d.*, u.full_name, TIMESTAMPDIFF(MINUTE, d.started_at, COALESCE(d.ended_at, NOW())) AS minutes FROM machine_downtimes d
                   LEFT JOIN users u ON u.id = d.created_by WHERE d.machine_id = ? ORDER BY d.started_at DESC LIMIT 30', [$id]),
            'usage' => $this->db->fetchAll(
                'SELECT mu.*, po.number, u.full_name FROM machine_usage mu LEFT JOIN production_orders po ON po.id = mu.production_order_id
                   LEFT JOIN users u ON u.id = mu.user_id WHERE mu.machine_id = ? ORDER BY mu.usage_date DESC, mu.id DESC LIMIT 30', [$id]),
            'consumables' => $this->db->fetchAll(
                'SELECT mt.id, mt.code, mt.name, mt.stock_quantity, mt.min_stock, mt.unit_cost, un.symbol,
                        (SELECT COALESCE(SUM(quantity),0) FROM material_consumption WHERE material_id = mt.id AND machine_id = ? AND created_at >= ?) AS used,
                        (SELECT COALESCE(SUM(total_cost),0) FROM material_consumption WHERE material_id = mt.id AND machine_id = ? AND created_at >= ?) AS used_cost
                   FROM machine_consumables mc JOIN materials mt ON mt.id = mc.material_id JOIN units un ON un.id = mt.unit_id
                  WHERE mc.machine_id = ? AND mt.deleted_at IS NULL ORDER BY mt.name', [$id, $from, $id, $from, $id]),
            'openOrders' => $this->db->fetchAll(
                "SELECT id, number, title FROM production_orders WHERE deleted_at IS NULL AND status NOT IN ('completed','cancelled') ORDER BY deadline IS NULL, deadline LIMIT 100"),
            'suppliers' => $this->suppliers(),
            'breadcrumbs' => [['Machines', 'machines'], [$m['code'], null]],
        ]);
    }

    public function edit(int $id): void
    {
        $m = $this->findOrFail('machines', $id, 'machines', 'Machine');
        $this->view('machines/form', ['title' => 'Modifier ' . $m['name'], 'm' => $m, 'suppliers' => $this->suppliers(),
            'breadcrumbs' => [['Machines', 'machines'], [$m['code'], 'machines/' . $id], ['Modifier', null]]]);
    }

    public function update(int $id): void
    {
        $m = $this->findOrFail('machines', $id, 'machines', 'Machine');
        try {
            $data = $this->input($id);
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'machines/' . $id . '/edit');
        }
        // Recalcule la prochaine maintenance si la fréquence change et qu'aucune date n'est imposée
        if ($data['next_maintenance_at'] === null && $data['maintenance_frequency_days'] && $data['last_maintenance_at']) {
            $data['next_maintenance_at'] = date('Y-m-d', strtotime($data['last_maintenance_at'] . ' +' . $data['maintenance_frequency_days'] . ' days'));
        }
        $this->db->update('machines', $data, 'id = :id', ['id' => $id]);
        AuditLog::log('update', 'machines', 'machine', $id, 'Machine ' . $data['code'] . ' modifiée', $m, $data);
        Session::flash('success', 'Machine mise à jour.');
        $this->redirect('machines/' . $id);
    }

    public function delete(int $id): void
    {
        $m = $this->findOrFail('machines', $id, 'machines', 'Machine');
        $this->db->update('machines', ['deleted_at' => date('Y-m-d H:i:s'), 'is_active' => 0, 'code' => mb_substr($m['code'] . '~' . $id, 0, 30)], 'id = :id', ['id' => $id]);
        AuditLog::log('delete', 'machines', 'machine', $id, 'Machine ' . $m['code'] . ' supprimée (historique conservé)');
        Session::flash('success', 'Machine retirée du parc. Son historique reste visible dans les rapports.');
        $this->redirect('machines');
    }

    public function maintenanceStore(int $id): void
    {
        $this->findOrFail('machines', $id, 'machines', 'Machine');
        try {
            MachineService::addMaintenance($id, [
                'type' => Request::string('type'), 'maintenance_date' => Request::string('maintenance_date'), 'description' => Request::string('description'),
                'cost' => Request::decimal('cost'), 'downtime_hours' => Request::decimal('downtime_hours'), 'performed_by' => Request::string('performed_by'),
                'supplier_id' => Request::int('supplier_id'), 'next_due_date' => Request::string('next_due_date'), 'back_in_service' => Request::int('back_in_service'),
            ]);
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'machines/' . $id);
        }
        Session::flash('success', 'Intervention enregistrée ; la prochaine échéance de maintenance a été mise à jour.');
        $this->redirect('machines/' . $id);
    }

    public function downtimeStart(int $id): void
    {
        try {
            MachineService::startDowntime($id, Request::string('reason'), Request::string('status', 'down'), Request::string('started_at') ?: null);
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'machines/' . $id);
        }
        Session::flash('warning', 'Arrêt machine enregistré.');
        $this->redirect('machines/' . $id);
    }

    public function downtimeEnd(int $id): void
    {
        try {
            MachineService::endDowntime($id);
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'machines/' . $id);
        }
        Session::flash('success', 'Machine remise en service.');
        $this->redirect('machines/' . $id);
    }

    public function usageStore(int $id): void
    {
        try {
            ProductionService::usage($id, Request::int('production_order_id') ?: null, Request::decimal('hours'), Request::decimal('units_produced'),
                Request::string('output_unit'), Request::string('usage_date'), Request::string('notes'));
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), Request::string('return') === 'production' && Request::int('production_order_id') ? 'production/' . Request::int('production_order_id') : 'machines/' . $id);
        }
        Session::flash('success', 'Temps machine enregistré.');
        if (Request::string('return') === 'production' && Request::int('production_order_id')) {
            $this->redirect('production/' . Request::int('production_order_id'));
        }
        $this->redirect('machines/' . $id);
    }

    /** Vue globale de la maintenance : en retard, à venir, historique. */
    public function maintenance(): void
    {
        MachineService::refreshReminders();
        $from = preg_match('/^\d{4}-\d{2}-\d{2}$/', Request::string('from')) ? Request::string('from') : date('Y-m-01', strtotime('-11 months'));
        $to = preg_match('/^\d{4}-\d{2}-\d{2}$/', Request::string('to')) ? Request::string('to') : date('Y-m-d');
        $machine = Request::int('machine');
        $params = [$from, $to];
        $extra = '';
        if ($machine) {
            $extra = ' AND mm.machine_id = ?';
            $params[] = $machine;
        }
        $this->view('machines/maintenance', [
            'title' => 'Maintenance des machines', 'from' => $from, 'to' => $to, 'machineId' => $machine,
            'machines' => $this->db->fetchAll("SELECT id, code, name, status FROM machines WHERE deleted_at IS NULL ORDER BY code"),
            'due' => $this->db->fetchAll(
                "SELECT id, code, name, status, last_maintenance_at, next_maintenance_at, maintenance_frequency_days, DATEDIFF(next_maintenance_at, CURDATE()) AS days_left
                   FROM machines WHERE deleted_at IS NULL AND is_active = 1 AND status <> 'retired' AND next_maintenance_at IS NOT NULL
                  ORDER BY next_maintenance_at"),
            'unplanned' => $this->db->fetchAll(
                "SELECT id, code, name FROM machines WHERE deleted_at IS NULL AND is_active = 1 AND status <> 'retired' AND next_maintenance_at IS NULL ORDER BY code"),
            'down' => $this->db->fetchAll(
                'SELECT d.*, m.code, m.name, m.status, TIMESTAMPDIFF(MINUTE, d.started_at, NOW()) AS minutes FROM machine_downtimes d JOIN machines m ON m.id = d.machine_id
                  WHERE d.ended_at IS NULL AND m.deleted_at IS NULL ORDER BY d.started_at'),
            'history' => $this->db->fetchAll(
                "SELECT mm.*, m.code, m.name AS machine_name, u.full_name FROM machine_maintenance mm JOIN machines m ON m.id = mm.machine_id
                   LEFT JOIN users u ON u.id = mm.created_by WHERE mm.maintenance_date BETWEEN ? AND ?{$extra} ORDER BY mm.maintenance_date DESC, mm.id DESC LIMIT 300", $params),
            'totals' => $this->db->fetch(
                "SELECT COUNT(*) AS n, COALESCE(SUM(cost),0) AS cost, COALESCE(SUM(downtime_hours),0) AS downtime FROM machine_maintenance mm WHERE mm.maintenance_date BETWEEN ? AND ?{$extra}", $params),
        ]);
    }

    /* ------------------------------------------------------------------ */

    private function suppliers(): array
    {
        return $this->db->fetchAll('SELECT id, name FROM suppliers WHERE deleted_at IS NULL ORDER BY name');
    }

    private function input(?int $id): array
    {
        $name = trim(Request::string('name'));
        if ($name === '') {
            throw new \DomainException('Le nom de la machine est obligatoire.');
        }
        $code = strtoupper(preg_replace('/[^A-Za-z0-9_-]/', '', Request::string('code')));
        if ($code === '') {
            $n = (int) $this->db->fetchColumn("SELECT COUNT(*) FROM machines") + 1;
            do {
                $code = sprintf('MAC-%03d', $n++);
            } while ($this->db->fetchColumn('SELECT id FROM machines WHERE code = ?', [$code]));
        }
        if ($this->db->fetchColumn('SELECT id FROM machines WHERE code = ? AND id <> ?', [$code, (int) $id])) {
            throw new \DomainException('Le code « ' . $code . ' » est déjà utilisé par une autre machine.');
        }
        $date = static fn(string $k) => preg_match('/^\d{4}-\d{2}-\d{2}$/', Request::string($k)) ? Request::string($k) : null;
        $dec = static fn(string $k, int $p = 2) => max(0, round(Request::decimal($k), $p));
        $type = Request::string('type');
        $status = Request::string('status', 'operational');
        $freq = Request::int('maintenance_frequency_days');
        return [
            'code' => mb_substr($code, 0, 30), 'name' => mb_substr($name, 0, 150),
            'type' => isset(MachineService::TYPES[$type]) ? $type : 'other',
            'brand' => mb_substr(Request::string('brand'), 0, 100) ?: null, 'model' => mb_substr(Request::string('model'), 0, 100) ?: null,
            'serial_number' => mb_substr(Request::string('serial_number'), 0, 100) ?: null,
            'purchase_date' => $date('purchase_date'), 'purchase_cost' => $dec('purchase_cost'), 'salvage_value' => $dec('salvage_value'),
            'useful_life_years' => min(99, $dec('useful_life_years')), 'supplier_id' => Request::int('supplier_id') ?: null,
            'hourly_cost' => $dec('hourly_cost', 4), 'power_kw' => min(9999, $dec('power_kw', 3)),
            'electricity_cost_per_hour' => $dec('electricity_cost_per_hour', 4), 'maintenance_cost_per_hour' => $dec('maintenance_cost_per_hour', 4),
            'maintenance_frequency_days' => $freq > 0 ? min(3650, $freq) : null,
            'last_maintenance_at' => $date('last_maintenance_at'), 'next_maintenance_at' => $date('next_maintenance_at'),
            'status' => isset(MachineService::STATUSES[$status]) ? $status : 'operational',
            'maintenance_notes' => Request::string('maintenance_notes') ?: null, 'notes' => Request::string('notes') ?: null,
            'is_active' => Request::int('is_active') ? 1 : 0,
        ];
    }
}
