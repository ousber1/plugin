<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;

/**
 * Dettes clients et fournisseurs : balance âgée.
 * Les règlements et avoirs sont imputés sur les pièces les plus anciennes (FIFO) ;
 * le reste dû de chaque pièce est classé selon son retard par rapport à l'échéance.
 */
final class DebtService
{
    public const BUCKETS = ['current' => 'Non échu', 'd30' => '1–30 j', 'd60' => '31–60 j', 'd90' => '61–90 j', 'd90p' => '+ 90 j'];

    /** Balance âgée des clients (solde > 0). */
    public static function customers(?string $asOf = null): array
    {
        $db = Database::instance();
        $rows = $db->fetchAll('SELECT e.*, c.code, c.full_name, c.company_name, c.phone, c.whatsapp, c.credit_limit FROM ' . CustomerService::allEntriesSql() . ' e
            JOIN customers c ON c.id = e.party_id WHERE c.deleted_at IS NULL ORDER BY e.party_id, e.due_date, e.entry_date');
        return self::age($rows, $asOf, static fn(array $r) => [
            'name' => $r['company_name'] ?: $r['full_name'], 'code' => $r['code'], 'phone' => $r['whatsapp'] ?: $r['phone'], 'credit_limit' => (float) $r['credit_limit'],
        ]);
    }

    /** Balance âgée des fournisseurs (montant dû > 0). */
    public static function suppliers(?string $asOf = null): array
    {
        $db = Database::instance();
        $rows = $db->fetchAll("SELECT e.*, s.code, COALESCE(NULLIF(s.company, ''), s.name) AS name, s.phone, s.whatsapp FROM (
                SELECT supplier_id AS party_id, invoice_date AS entry_date, COALESCE(due_date, invoice_date) AS due_date, 'invoice' AS kind, number AS ref, total AS debit, 0 AS credit
                  FROM purchase_invoices WHERE status <> 'cancelled'
                UNION ALL
                SELECT supplier_id, payment_date, payment_date, 'payment', number, 0, amount FROM supplier_payments WHERE status = 'valid'
                UNION ALL
                SELECT supplier_id, return_date, return_date, 'return', number, 0, total FROM supplier_returns WHERE status = 'validated'
            ) e JOIN suppliers s ON s.id = e.party_id WHERE s.deleted_at IS NULL ORDER BY e.party_id, e.due_date, e.entry_date");
        return self::age($rows, $asOf, static fn(array $r) => ['name' => $r['name'], 'code' => $r['code'], 'phone' => $r['whatsapp'] ?: $r['phone']]);
    }

    /**
     * @param array $rows écritures triées par tiers puis échéance (party_id, due_date, debit, credit, kind, ref)
     * @return array{rows: array, totals: array}
     */
    private static function age(array $rows, ?string $asOf, callable $info): array
    {
        $today = new \DateTimeImmutable($asOf ?: date('Y-m-d'));
        $parties = [];
        foreach ($rows as $r) {
            $id = (int) $r['party_id'];
            $parties[$id] ??= ['id' => $id, 'debits' => [], 'credit' => 0.0, 'last_payment' => null] + $info($r);
            if ((float) $r['debit'] > 0) {
                $parties[$id]['debits'][] = $r;
            }
            if ((float) $r['credit'] > 0) {
                $parties[$id]['credit'] += (float) $r['credit'];
                $parties[$id]['last_payment'] = max($parties[$id]['last_payment'] ?? '', $r['entry_date']);
            }
        }
        $out = [];
        $totals = array_fill_keys(array_keys(self::BUCKETS), 0.0) + ['balance' => 0.0, 'overdue' => 0.0];
        foreach ($parties as $p) {
            $credit = $p['credit'];
            $b = array_fill_keys(array_keys(self::BUCKETS), 0.0);
            $open = [];
            $oldest = null;
            foreach ($p['debits'] as $d) {
                $amount = (float) $d['debit'];
                $used = min($credit, $amount);
                $credit -= $used;
                $left = round($amount - $used, 2);
                if ($left <= 0.004) {
                    continue;
                }
                $late = (int) $today->diff(new \DateTimeImmutable($d['due_date']))->format('%r%a') * -1;
                $key = $late <= 0 ? 'current' : ($late <= 30 ? 'd30' : ($late <= 60 ? 'd60' : ($late <= 90 ? 'd90' : 'd90p')));
                $b[$key] += $left;
                $open[] = ['kind' => $d['kind'], 'ref' => $d['ref'], 'date' => $d['entry_date'], 'due_date' => $d['due_date'], 'left' => $left, 'late' => max(0, $late)];
                $oldest ??= $d['due_date'];
            }
            $balance = round(array_sum($b), 2);
            if ($balance <= 0.004) {
                continue;
            }
            $overdue = round($balance - $b['current'], 2);
            unset($p['debits']);
            $out[] = $p + $b + ['balance' => $balance, 'overdue' => $overdue, 'open' => $open, 'oldest_due' => $oldest,
                'max_late' => $open ? max(array_column($open, 'late')) : 0];
            foreach (self::BUCKETS as $k => $_) {
                $totals[$k] += $b[$k];
            }
            $totals['balance'] += $balance;
            $totals['overdue'] += $overdue;
        }
        usort($out, static fn($a, $b) => [$b['overdue'], $b['balance']] <=> [$a['overdue'], $a['balance']]);
        return ['rows' => $out, 'totals' => array_map(static fn($v) => round($v, 2), $totals)];
    }
}
