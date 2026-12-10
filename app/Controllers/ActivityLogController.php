<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Paginator;
use App\Core\Request;

/**
 * Consultation du journal d'audit (lecture seule, permission logs.view).
 */
final class ActivityLogController extends Controller
{
    public function index(): void
    {
        [$filters, $whereSql, $params] = $this->filters();
        $p = Paginator::fromRequest((int) $this->db->fetchColumn("SELECT COUNT(*) FROM activity_logs l WHERE {$whereSql}", $params), 50);
        $logs = $this->db->fetchAll(
            "SELECT l.*, u.full_name FROM activity_logs l LEFT JOIN users u ON u.id = l.user_id
              WHERE {$whereSql} ORDER BY l.id DESC LIMIT {$p->limit()} OFFSET {$p->offset()}",
            $params
        );
        $this->view('logs/index', [
            'title'   => 'Journal d\'activité',
            'logs'    => $logs,
            'p'       => $p,
            'filters' => $filters,
            'canExport' => \App\Core\Auth::can('data.export') || \App\Core\Auth::can('reports.export'),
            'users'   => $this->db->fetchAll('SELECT id, full_name FROM users ORDER BY full_name'),
            'modules' => array_column($this->db->fetchAll('SELECT DISTINCT module FROM activity_logs ORDER BY module'), 'module'),
            'actions' => array_column($this->db->fetchAll('SELECT DISTINCT action FROM activity_logs ORDER BY action'), 'action'),
        ]);
    }

    /** Export CSV des entrées filtrées (max 50 000 lignes). */
    public function export(): void
    {
        if (!\App\Core\Auth::can('data.export') && !\App\Core\Auth::can('reports.export')) {
            $this->fail('Vous n\'avez pas l\'autorisation d\'exporter.', 'logs');
            return;
        }
        [, $whereSql, $params] = $this->filters();
        $rows = $this->db->fetchAll(
            "SELECT l.created_at, u.full_name, l.module, l.action, l.description, l.entity_type, l.entity_id,
                    l.ip_address, l.old_values, l.new_values
               FROM activity_logs l LEFT JOIN users u ON u.id = l.user_id
              WHERE {$whereSql} ORDER BY l.id DESC LIMIT 50000",
            $params
        );
        \App\Core\AuditLog::log('export', 'logs', null, null, 'Export du journal d\'activité (' . count($rows) . ' lignes)');
        \App\Core\Csv::download('journal-activite-' . date('Ymd-His') . '.csv', [
            'created_at' => 'Date', 'full_name' => 'Utilisateur', 'module' => 'Module', 'action' => 'Action',
            'description' => 'Description', 'entity_type' => 'Objet', 'entity_id' => 'N° objet', 'ip_address' => 'Adresse IP',
            'old_values' => 'Avant', 'new_values' => 'Après',
        ], array_map(static function (array $r): array {
            $r['full_name'] = $r['full_name'] ?? 'Système';
            return $r;
        }, $rows));
    }

    /** @return array{0: array<string, mixed>, 1: string, 2: array<string, mixed>} */
    private function filters(): array
    {
        $filters = [
            'user'   => Request::int('user'),
            'module' => Request::string('module'),
            'action' => Request::string('action'),
            'from'   => Request::string('from'),
            'to'     => Request::string('to'),
            'q'      => Request::string('q'),
        ];
        $where = ['1 = 1'];
        $params = [];
        if ($filters['user'] > 0) {
            $where[] = 'l.user_id = :user';
            $params['user'] = $filters['user'];
        }
        if ($filters['module'] !== '') {
            $where[] = 'l.module = :module';
            $params['module'] = $filters['module'];
        }
        if ($filters['action'] !== '') {
            $where[] = 'l.action = :action';
            $params['action'] = $filters['action'];
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $filters['from'])) {
            $where[] = 'l.created_at >= :from';
            $params['from'] = $filters['from'] . ' 00:00:00';
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $filters['to'])) {
            $where[] = 'l.created_at <= :to';
            $params['to'] = $filters['to'] . ' 23:59:59';
        }
        if ($filters['q'] !== '') {
            $where[] = '(l.description LIKE :q1 OR l.ip_address LIKE :q2)';
            $params['q1'] = '%' . $filters['q'] . '%';
            $params['q2'] = '%' . $filters['q'] . '%';
        }
        return [$filters, implode(' AND ', $where), $params];
    }
}
