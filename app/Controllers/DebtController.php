<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Csv;
use App\Core\Request;
use App\Services\DebtService;
use App\Services\PurchaseService;

/**
 * Dettes : créances clients et dettes fournisseurs, balance âgée, export et impression.
 */
final class DebtController extends Controller
{
    private function asOf(): string
    {
        $d = Request::string('as_of');
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && $d <= date('Y-m-d') ? $d : date('Y-m-d');
    }

    public function customers(): void
    {
        $this->render('customers', DebtService::customers($this->asOf()), 'Créances clients');
    }

    public function suppliers(): void
    {
        PurchaseService::notifyDue();
        $this->render('suppliers', DebtService::suppliers($this->asOf()), 'Dettes fournisseurs');
    }

    private function render(string $side, array $data, string $title): void
    {
        $asOf = $this->asOf();
        $q = trim(Request::string('q'));
        if ($q !== '') {
            $data['rows'] = array_values(array_filter($data['rows'], static fn($r) => stripos($r['name'] . ' ' . $r['code'], $q) !== false));
        }
        if (Request::string('overdue')) {
            $data['rows'] = array_values(array_filter($data['rows'], static fn($r) => $r['overdue'] > 0.004));
        }
        $format = Request::string('format');
        if ($format === 'csv' && can('reports.export')) {
            $rows = array_map(static fn($r) => ['code' => $r['code'], 'name' => $r['name'], 'phone' => $r['phone']] + array_intersect_key($r, DebtService::BUCKETS)
                + ['balance' => $r['balance'], 'overdue' => $r['overdue'], 'oldest' => format_date($r['oldest_due']), 'last' => format_date($r['last_payment'])], $data['rows']);
            Csv::download(($side === 'customers' ? 'creances-clients-' : 'dettes-fournisseurs-') . $asOf . '.csv',
                ['code' => 'Code', 'name' => $side === 'customers' ? 'Client' : 'Fournisseur', 'phone' => 'Téléphone'] + DebtService::BUCKETS
                + ['balance' => 'Solde dû', 'overdue' => 'Dont échu', 'oldest' => 'Plus ancienne échéance', 'last' => 'Dernier règlement'], $rows);
        }
        $vars = ['title' => $title, 'side' => $side, 'asOf' => $asOf, 'q' => $q, 'overdueOnly' => (bool) Request::string('overdue')] + $data;
        if ($format === 'print' || $format === 'pdf') {
            $this->printable('debts/print', $vars + ['docHeadRight' => '<div class="text-end"><div class="doc-title">' . e(mb_strtoupper($title)) . '</div><div>Balance âgée au ' . e(format_date($asOf)) . '</div></div>'],
                ($side === 'customers' ? 'creances-clients-' : 'dettes-fournisseurs-') . $asOf, 'landscape');
            return;
        }
        $this->view('debts/index', $vars);
    }
}
