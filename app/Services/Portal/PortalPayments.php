<?php
declare(strict_types=1);

namespace App\Services\Portal;

use App\Core\Auth;
use App\Core\AuditLog;
use App\Core\Database;
use App\Services\NotificationService;
use App\Services\PaymentService;

/**
 * Paiements du portail. Le client DÉCLARE un paiement (virement avec justificatif) ;
 * seul un employé autorisé le confirme après vérification, ce qui crée le paiement POS
 * (PaymentService : caisse, comptabilité, affectation aux factures ou avance client).
 * Une capture d'écran ne confirme jamais un paiement à elle seule.
 */
final class PortalPayments
{
    public const METHODS = ['transfer', 'cash', 'card', 'cheque', 'online'];
    private const PROOF_TYPES = ['pdf' => 'application/pdf', 'png' => 'image/png', 'jpg' => 'image/jpeg'];

    /** Total confirmé pour une demande. */
    public static function paid(int $requestId): float
    {
        return round((float) Portal::db()->fetchColumn("SELECT COALESCE(SUM(amount), 0) FROM portal_payments WHERE request_id = ? AND status = 'confirmed'", [$requestId]), 2);
    }

    public static function summary(int $requestId): array
    {
        $db = Portal::db();
        $r = $db->fetch('SELECT r.*, q.total AS quote_total, so.total AS order_total FROM portal_order_requests r LEFT JOIN quotations q ON q.id = r.quotation_id
            LEFT JOIN sales_orders so ON so.id = r.sales_order_id WHERE r.id = ?', [$requestId]);
        $total = $r['order_total'] !== null ? (float) $r['order_total'] : ($r['quote_total'] !== null ? (float) $r['quote_total'] : (float) $r['estimate_ttc']);
        $paid = self::paid($requestId);
        $pending = round((float) $db->fetchColumn("SELECT COALESCE(SUM(amount), 0) FROM portal_payments WHERE request_id = ? AND status = 'declared'", [$requestId]), 2);
        $deposit = (float) $r['deposit_required'];
        $status = match (true) {
            $r['sales_order_id'] === null => 'not_due',
            $paid >= $total - 0.004 => 'paid',
            $paid > 0 && $paid >= $deposit - 0.004 => 'deposit_paid',
            $paid > 0 => 'partial',
            default => 'unpaid',
        };
        return ['total' => round($total, 2), 'paid' => $paid, 'pending' => $pending, 'deposit' => $deposit, 'balance' => round($total - $paid, 2),
            'deposit_due' => round(max(0, $deposit - $paid), 2), 'status' => $status, 'is_final' => $r['order_total'] !== null];
    }

    public static function forRequest(int $requestId): array
    {
        return Portal::db()->fetchAll('SELECT pp.*, p.number AS payment_number, u.full_name AS verifier FROM portal_payments pp
            LEFT JOIN payments p ON p.id = pp.payment_id LEFT JOIN users u ON u.id = pp.verified_by WHERE pp.request_id = ? ORDER BY pp.id DESC', [$requestId]);
    }

    /** Déclaration d'un paiement par le client (justificatif facultatif mais recommandé). */
    public static function declare(int $requestId, int $pcId, float $amount, string $method, ?string $reference, ?string $note, ?array $proof): int
    {
        $db = Portal::db();
        $r = $db->fetch('SELECT * FROM portal_order_requests WHERE id = ? AND portal_customer_id = ?', [$requestId, $pcId]);
        if (!$r) {
            throw new \DomainException(t('op.err.not_found'));
        }
        if (!$r['sales_order_id'] || $r['status'] === 'cancelled') {
            throw new \DomainException(t('op.err.pay_not_due'));
        }
        if (!in_array($method, ['transfer', 'cheque'], true)) {
            throw new \DomainException(t('op.err.pay_method'));
        }
        $amount = round($amount, 2);
        $s = self::summary($requestId);
        if ($amount <= 0 || $amount > $s['balance'] - $s['pending'] + 0.004) {
            throw new \DomainException(t('op.err.pay_amount', ['max' => Portal::money(max(0, $s['balance'] - $s['pending']))]));
        }
        if (!Portal::allowed('pay_declare', 10, 60)) {
            throw new \DomainException(t('op.err.too_many'));
        }
        $stored = $name = $mime = null;
        if ($proof && ($proof['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            [$stored, $name, $mime] = self::storeProof($requestId, $proof);
        }
        $id = $db->insert('portal_payments', [
            'request_id' => $requestId, 'customer_id' => $r['customer_id'], 'amount' => $amount, 'method' => $method,
            'reference' => $reference !== null ? (mb_substr(trim($reference), 0, 100) ?: null) : null, 'proof_stored' => $stored, 'proof_name' => $name, 'proof_mime' => $mime,
            'status' => 'declared', 'source' => 'customer', 'customer_note' => $note !== null ? (mb_substr(trim($note), 0, 500) ?: null) : null,
        ]);
        Portal::log('pay_declare', Portal::money($amount), $pcId, $requestId);
        NotificationService::create('portal_payment', t('op.notif.payment', ['n' => $r['number'], 'a' => Portal::money($amount)]), t('op.notif.payment_verify'),
            'portal/payments', 'warning', null, 3, 'portal_payment:' . $id, 'portal_request', $requestId);
        return $id;
    }

    private static function storeProof(int $requestId, array $f): array
    {
        if (($f['error'] ?? 0) !== UPLOAD_ERR_OK || !is_uploaded_file((string) $f['tmp_name'])) {
            throw new \DomainException(t('op.err.upload'));
        }
        if ((int) $f['size'] > 10 * 1024 * 1024) {
            throw new \DomainException(t('op.err.file_size', ['mb' => 10]));
        }
        $type = PortalFiles::detect((string) $f['tmp_name'], (string) $f['name']);
        if (!isset(self::PROOF_TYPES[$type])) {
            throw new \DomainException(t('op.err.proof_type'));
        }
        $dir = PortalFiles::dir() . '/' . $requestId;
        @mkdir($dir, 0750, true);
        $stored = $requestId . '/' . bin2hex(random_bytes(16)) . '.' . $type;
        if (!move_uploaded_file((string) $f['tmp_name'], PortalFiles::dir() . '/' . $stored)) {
            throw new \RuntimeException(t('op.err.file_save'));
        }
        return [$stored, mb_substr(preg_replace('/[^\p{L}\p{N}._\- ]/u', '_', basename((string) $f['name'])) ?: 'justificatif', 0, 200), self::PROOF_TYPES[$type]];
    }

    /**
     * Vérification par un employé : crée le paiement POS (affecté aux factures ouvertes de la commande,
     * sinon enregistré en avance client) puis met à jour la demande.
     */
    public static function confirm(int $portalPaymentId, int $methodId, string $date, ?string $reference): int
    {
        if (!Auth::can('portal.payments')) {
            throw new \DomainException(t('op.err.forbidden'));
        }
        $db = Portal::db();
        $result = $db->transaction(function (Database $db) use ($portalPaymentId, $methodId, $date, $reference): array {
            $pp = $db->fetch('SELECT * FROM portal_payments WHERE id = ? FOR UPDATE', [$portalPaymentId]);
            if (!$pp || $pp['status'] !== 'declared') {
                throw new \DomainException(t('op.err.pay_state'));
            }
            $r = $db->fetch('SELECT * FROM portal_order_requests WHERE id = ?', [$pp['request_id']]);
            $alloc = self::allocation($r, (float) $pp['amount']);
            $res = PaymentService::register((int) $pp['customer_id'], (float) $pp['amount'], $methodId, $date,
                ($reference ?: $pp['reference']) ?: null, 'Portail client ' . $r['number'] . ' (paiement déclaré #' . $pp['id'] . ')', $alloc, []);
            $paymentId = (int) ($res['ids'][0] ?? 0);
            $db->update('portal_payments', ['status' => 'confirmed', 'payment_id' => $paymentId ?: null, 'verified_by' => Auth::id(), 'verified_at' => date('Y-m-d H:i:s')],
                'id = :id', ['id' => $portalPaymentId]);
            return ['r' => $r, 'pp' => $pp, 'payment_id' => $paymentId];
        });
        self::afterConfirmed((int) $result['r']['id'], (float) $result['pp']['amount'], 'c' . $portalPaymentId);
        AuditLog::log('payment_confirm', 'portal', 'portal_request', (int) $result['r']['id'], 'Paiement portail #' . $portalPaymentId . ' confirmé (' . Portal::money((float) $result['pp']['amount']) . ')');
        return $result['payment_id'];
    }

    /** Paiement encaissé directement par l'équipe (espèces au magasin, carte, chèque, virement reçu). */
    public static function recordByStaff(int $requestId, float $amount, int $methodId, string $date, ?string $reference): int
    {
        $db = Portal::db();
        $r = $db->fetch('SELECT * FROM portal_order_requests WHERE id = ?', [$requestId]);
        if (!$r || !$r['sales_order_id']) {
            throw new \DomainException(t('op.err.pay_not_due'));
        }
        $method = (string) $db->fetchColumn('SELECT code FROM payment_methods WHERE id = ?', [$methodId]);
        $map = ['cash' => 'cash', 'card' => 'card', 'transfer' => 'transfer', 'cheque' => 'cheque'];
        $id = $db->insert('portal_payments', ['request_id' => $requestId, 'customer_id' => $r['customer_id'], 'amount' => round($amount, 2),
            'method' => $map[$method] ?? 'cash', 'reference' => $reference ? mb_substr($reference, 0, 100) : null, 'status' => 'declared', 'source' => 'staff']);
        try {
            return self::confirm($id, $methodId, $date, $reference);
        } catch (\Throwable $e) {
            $db->query('DELETE FROM portal_payments WHERE id = ? AND status = ?', [$id, 'declared']);
            throw $e;
        }
    }

    public static function reject(int $portalPaymentId, string $reason): void
    {
        if (mb_strlen(trim($reason)) < 3) {
            throw new \DomainException(t('op.err.reject_reason'));
        }
        $db = Portal::db();
        $pp = $db->fetch('SELECT * FROM portal_payments WHERE id = ?', [$portalPaymentId]);
        if (!$pp || $pp['status'] !== 'declared') {
            throw new \DomainException(t('op.err.pay_state'));
        }
        $db->update('portal_payments', ['status' => 'rejected', 'reject_reason' => mb_substr(trim($reason), 0, 255), 'verified_by' => Auth::id(), 'verified_at' => date('Y-m-d H:i:s')],
            'id = :id', ['id' => $portalPaymentId]);
        PortalNotifier::event((int) $pp['request_id'], 'payment_rejected', ['amount' => Portal::money((float) $pp['amount']), 'message' => trim($reason)], 'r' . $portalPaymentId);
        AuditLog::log('payment_reject', 'portal', 'portal_request', (int) $pp['request_id'], 'Paiement portail #' . $portalPaymentId . ' refusé : ' . $reason);
    }

    /** Factures ouvertes de la commande, servies dans l'ordre jusqu'au montant. */
    private static function allocation(array $r, float $amount): array
    {
        if (!$r['sales_order_id']) {
            return [];
        }
        $alloc = [];
        $left = $amount;
        foreach (Portal::db()->fetchAll("SELECT id, balance_due FROM invoices WHERE (sales_order_id = ? OR quotation_id = ?) AND customer_id = ?
            AND status IN ('validated','partial','overdue','sent','unpaid') AND balance_due > 0 ORDER BY id", [$r['sales_order_id'], (int) $r['quotation_id'], $r['customer_id']]) as $inv) {
            if ($left <= 0.004) {
                break;
            }
            $a = round(min($left, (float) $inv['balance_due']), 2);
            $alloc[(int) $inv['id']] = $a;
            $left -= $a;
        }
        return $alloc;
    }

    private static function afterConfirmed(int $requestId, float $amount, string $key): void
    {
        $s = self::summary($requestId);
        PortalNotifier::event($requestId, 'payment_received', ['amount' => Portal::money($amount), 'balance' => Portal::money(max(0, $s['balance']))], $key);
        $r = Portal::db()->fetch('SELECT status FROM portal_order_requests WHERE id = ?', [$requestId]);
        if ($r && $r['status'] === 'awaiting_deposit' && $s['deposit_due'] <= 0.004) {
            PortalOrders::setStatus($requestId, 'confirmed', 'system', 'Acompte reçu', null);
        }
    }

    public static function proofFile(int $portalPaymentId): ?array
    {
        $pp = Portal::db()->fetch('SELECT * FROM portal_payments WHERE id = ? AND proof_stored IS NOT NULL', [$portalPaymentId]);
        return $pp ? ['stored_name' => $pp['proof_stored'], 'original_name' => $pp['proof_name'], 'mime_type' => $pp['proof_mime'], 'request_id' => $pp['request_id']] : null;
    }

    public static function pending(): array
    {
        return Portal::db()->fetchAll("SELECT pp.*, r.number, r.tracking_token, r.title, c.full_name, c.company_name FROM portal_payments pp
            JOIN portal_order_requests r ON r.id = pp.request_id JOIN customers c ON c.id = pp.customer_id
            ORDER BY pp.status = 'declared' DESC, pp.id DESC LIMIT 200");
    }

    /** Paiement en ligne : interface prévue, aucun prestataire n'est branché. */
    public static function onlineAvailable(): bool
    {
        return false;
    }
}
