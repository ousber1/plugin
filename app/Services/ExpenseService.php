<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\AuditLog;
use App\Core\Auth;
use App\Core\Database;
use App\Core\DocumentNumber;

/**
 * Dépenses : enregistrement (avec sortie de caisse pour les paiements en espèces),
 * modification, suppression, dépenses récurrentes.
 */
final class ExpenseService
{
    public const FREQUENCIES = ['weekly' => 'Hebdomadaire', 'monthly' => 'Mensuelle', 'quarterly' => 'Trimestrielle', 'yearly' => 'Annuelle'];

    /**
     * @param array $d category_id, supplier_id, machine_id, expense_date, amount (TTC), tax_amount, payment_method_id, reference, description, recurring_expense_id
     */
    public static function save(?int $id, array $d, ?string $attachment = null): int
    {
        $db = Database::instance();
        $row = self::validate($d);
        if ($attachment !== null) {
            $row['attachment'] = $attachment;
        }
        return $db->transaction(function (Database $db) use ($id, $row): int {
            $method = $row['payment_method_id'] ? $db->fetch('SELECT * FROM payment_methods WHERE id = ?', [$row['payment_method_id']]) : null;
            if ($id) {
                $before = $db->fetch('SELECT * FROM expenses WHERE id = ? AND deleted_at IS NULL FOR UPDATE', [$id]);
                if (!$before) {
                    throw new \DomainException('Dépense introuvable.');
                }
                // Le montant d'une dépense payée en caisse n'est corrigé que par contre-passation
                self::reverseCash($before, 'Correction dépense ' . $before['number']);
                $row['cash_session_id'] = self::cashOut($method, (float) $row['amount'], $id, $before['number']);
                $db->update('expenses', $row, 'id = :id', ['id' => $id]);
                AuditLog::log('update', 'expenses', 'expense', $id, 'Dépense ' . $before['number'] . ' modifiée', $before, $row);
                return $id;
            }
            $row['number'] = DocumentNumber::next('expense');
            $row['user_id'] = Auth::id();
            $id = $db->insert('expenses', $row);
            $session = self::cashOut($method, (float) $row['amount'], $id, $row['number']);
            if ($session) {
                $db->update('expenses', ['cash_session_id' => $session], 'id = :id', ['id' => $id]);
            }
            AuditLog::log('create', 'expenses', 'expense', $id, 'Dépense ' . $row['number'] . ' : ' . $row['description'] . ' (' . money($row['amount']) . ')');
            return $id;
        });
    }

    private static function validate(array $d): array
    {
        $db = Database::instance();
        $cat = (int) ($d['category_id'] ?? 0);
        if (!$cat || !$db->fetchColumn('SELECT id FROM expense_categories WHERE id = ?', [$cat])) {
            throw new \DomainException('Choisissez la catégorie de dépense.');
        }
        $amount = round((float) ($d['amount'] ?? 0), 2);
        if ($amount <= 0 || $amount > 100000000) {
            throw new \DomainException('Le montant doit être positif.');
        }
        $tax = round(max(0, (float) ($d['tax_amount'] ?? 0)), 2);
        if ($tax >= $amount) {
            throw new \DomainException('La TVA récupérable doit être inférieure au montant TTC.');
        }
        $desc = trim((string) ($d['description'] ?? ''));
        if ($desc === '') {
            throw new \DomainException('Décrivez la dépense.');
        }
        $date = (string) ($d['expense_date'] ?? '');
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || !strtotime($date)) {
            throw new \DomainException('Date de dépense invalide.');
        }
        if ($date > date('Y-m-d', strtotime('+1 year'))) {
            throw new \DomainException('Date de dépense trop lointaine.');
        }
        $method = (int) ($d['payment_method_id'] ?? 0) ?: null;
        if ($method && !$db->fetchColumn('SELECT id FROM payment_methods WHERE id = ? AND is_credit = 0', [$method])) {
            throw new \DomainException('Mode de paiement invalide.');
        }
        return [
            'category_id' => $cat, 'supplier_id' => (int) ($d['supplier_id'] ?? 0) ?: null, 'machine_id' => (int) ($d['machine_id'] ?? 0) ?: null,
            'expense_date' => $date, 'amount' => $amount, 'tax_amount' => $tax, 'payment_method_id' => $method,
            'reference' => mb_substr(trim((string) ($d['reference'] ?? '')), 0, 100) ?: null,
            'description' => mb_substr($desc, 0, 500),
            'recurring_expense_id' => (int) ($d['recurring_expense_id'] ?? 0) ?: null,
        ];
    }

    /** Sortie d'espèces dans la session ouverte (si le mode de paiement touche la caisse). */
    private static function cashOut(?array $method, float $amount, int $expenseId, string $number): ?int
    {
        if (!$method || !(int) $method['affects_cash']) {
            return null;
        }
        $session = CashService::openSession();
        if (!$session) {
            throw new \DomainException('Paiement en espèces : ouvrez la caisse pour enregistrer la sortie, ou choisissez un autre mode de paiement.');
        }
        CashService::movement((int) $session['id'], 'expense', -$amount, (int) $method['id'], 'expense', $expenseId, 'Dépense ' . $number);
        return (int) $session['id'];
    }

    /** Contre-passe la sortie de caisse d'une dépense (dans la session ouverte, sinon celle d'origine si encore ouverte). */
    private static function reverseCash(array $e, string $label): void
    {
        if (!$e['cash_session_id']) {
            return;
        }
        $db = Database::instance();
        $session = CashService::openSession();
        if (!$session) {
            throw new \DomainException('Cette dépense a été payée en espèces : ouvrez la caisse pour contre-passer la sortie.');
        }
        $paid = -(float) $db->fetchColumn("SELECT COALESCE(SUM(amount), 0) FROM cash_movements WHERE reference_type = 'expense' AND reference_id = ?", [$e['id']]);
        if ($paid > 0.004) {
            CashService::movement((int) $session['id'], 'adjustment', $paid, (int) $e['payment_method_id'] ?: null, 'expense', (int) $e['id'], $label);
        }
    }

    public static function delete(int $id): void
    {
        $db = Database::instance();
        $db->transaction(function (Database $db) use ($id): void {
            $e = $db->fetch('SELECT * FROM expenses WHERE id = ? AND deleted_at IS NULL FOR UPDATE', [$id]);
            if (!$e) {
                throw new \DomainException('Dépense introuvable.');
            }
            self::reverseCash($e, 'Annulation dépense ' . $e['number']);
            $db->update('expenses', ['deleted_at' => date('Y-m-d H:i:s')], 'id = :id', ['id' => $id]);
            AuditLog::log('delete', 'expenses', 'expense', $id, 'Dépense ' . $e['number'] . ' supprimée (' . money($e['amount']) . ')', $e);
        });
    }

    /* ------------------------------------------------------------------
       Dépenses récurrentes
       ------------------------------------------------------------------ */

    public static function nextDate(string $date, string $frequency): string
    {
        $map = ['weekly' => '+1 week', 'monthly' => '+1 month', 'quarterly' => '+3 months', 'yearly' => '+1 year'];
        $d = new \DateTimeImmutable($date);
        // Pas de débordement (31/01 + 1 mois ≠ 03/03) ; une échéance en fin de mois reste en fin de mois (31/10 → 30/11 → 31/12)
        if ($frequency !== 'weekly') {
            $day = (int) $d->format('d');
            $endOfMonth = $day === (int) $d->format('t');
            $first = $d->modify('first day of this month')->modify($map[$frequency]);
            $target = $endOfMonth ? (int) $first->format('t') : min($day, (int) $first->format('t'));
            return $first->setDate((int) $first->format('Y'), (int) $first->format('m'), $target)->format('Y-m-d');
        }
        return $d->modify($map[$frequency])->format('Y-m-d');
    }

    /** Enregistre l'occurrence due d'une dépense récurrente et avance la prochaine date. */
    public static function generate(int $recurringId, ?float $amount = null, ?int $methodId = null): int
    {
        $db = Database::instance();
        return $db->transaction(function (Database $db) use ($recurringId, $amount, $methodId): int {
            $r = $db->fetch('SELECT * FROM recurring_expenses WHERE id = ? AND is_active = 1 FOR UPDATE', [$recurringId]);
            if (!$r) {
                throw new \DomainException('Dépense récurrente introuvable ou inactive.');
            }
            $id = self::save(null, [
                'category_id' => $r['category_id'], 'supplier_id' => $r['supplier_id'], 'expense_date' => min($r['next_date'], date('Y-m-d')),
                'amount' => $amount ?? (float) $r['amount'], 'payment_method_id' => $methodId ?? $r['payment_method_id'],
                'description' => $r['description'] . ' — ' . format_date($r['next_date']), 'recurring_expense_id' => $r['id'],
            ]);
            $next = self::nextDate($r['next_date'], $r['frequency']);
            $active = $r['end_date'] === null || $next <= $r['end_date'];
            $db->update('recurring_expenses', ['next_date' => $next, 'is_active' => $active ? 1 : 0], 'id = :id', ['id' => $r['id']]);
            $db->query("UPDATE notifications SET read_at = NOW() WHERE type = 'expense_recurring' AND entity_id = ? AND read_at IS NULL", [$r['id']]);
            return $id;
        });
    }

    /**
     * Génère automatiquement les occurrences échues (auto_create, mode de paiement hors espèces),
     * et notifie celles à saisir manuellement. Appelé à l'ouverture des pages de dépenses / du tableau de bord.
     */
    public static function processRecurring(): int
    {
        $db = Database::instance();
        $n = 0;
        foreach ($db->fetchAll(
            "SELECT r.* FROM recurring_expenses r LEFT JOIN payment_methods pm ON pm.id = r.payment_method_id
              WHERE r.is_active = 1 AND r.auto_create = 1 AND r.next_date <= CURDATE() AND COALESCE(pm.affects_cash, 0) = 0"
        ) as $r) {
            // Rattrape au plus 12 occurrences par passage
            for ($i = 0; $i < 12; $i++) {
                $cur = $db->fetch('SELECT next_date, is_active FROM recurring_expenses WHERE id = ?', [$r['id']]);
                if (!$cur['is_active'] || $cur['next_date'] > date('Y-m-d')) {
                    break;
                }
                try {
                    self::generate((int) $r['id']);
                    $n++;
                } catch (\DomainException) {
                    break;
                }
            }
        }
        $days = $db->fetchColumn("SELECT days_before FROM notification_settings WHERE type = 'expense_recurring'");
        $days = $days === false || $days === null ? 3 : (int) $days;
        foreach ($db->fetchAll(
            'SELECT id, description, amount, next_date FROM recurring_expenses WHERE is_active = 1 AND auto_create = 0 AND next_date <= (CURDATE() + INTERVAL ? DAY)', [$days]
        ) as $r) {
            NotificationService::create('expense_recurring', 'Dépense à enregistrer : ' . $r['description'], money($r['amount']) . ' — échéance ' . format_date($r['next_date']),
                'expenses/recurring', $r['next_date'] < date('Y-m-d') ? 'warning' : 'info', null, null, 'expense_recurring:' . $r['id'] . ':' . $r['next_date'], 'recurring_expense', (int) $r['id']);
        }
        return $n;
    }
}
