<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\AuditLog;
use App\Core\Auth;
use App\Core\Database;
use App\Core\DocumentNumber;
use App\Core\Settings;

/**
 * Bons de retrait / reçus d'acompte.
 *
 * Remis au client quand une commande demande un délai de réalisation ou qu'un
 * acompte est versé. Toujours établi à partir d'une pièce existante (ticket de
 * vente ou facture) : les montants viennent de la comptabilité, jamais d'une
 * saisie libre. Les montants imprimés sont ceux du jour d'émission ; le reste à
 * payer « en direct » suit les règlements enregistrés ensuite.
 */
final class OrderSlipService
{
    public const STATUSES = [
        'open'      => ['À retirer', 'warning'],
        'collected' => ['Retiré', 'success'],
        'cancelled' => ['Annulé', 'secondary'],
    ];

    /** Pièce d'origine : ['type', 'id', 'number', 'customer', 'total', 'paid', 'balance', 'lines', 'date']. */
    public static function source(?int $saleId, ?int $invoiceId): array
    {
        $db = Database::instance();
        if ($saleId) {
            $s = $db->fetch("SELECT s.*, c.full_name, c.company_name, c.phone, c.whatsapp, c.is_walk_in
                               FROM sales s JOIN customers c ON c.id = s.customer_id
                              WHERE s.id = ? AND s.status IN ('completed','partially_refunded')", [$saleId]);
            if (!$s) {
                throw new \DomainException('Ticket introuvable ou non encaissé (vente annulée, remboursée ou en attente).');
            }
            $lines = $db->fetchAll('SELECT description, quantity, line_total, notes FROM sale_items WHERE sale_id = ? ORDER BY sort_order, id', [$saleId]);
            $total = (float) $s['total'];
            $paid = min($total, (float) $s['paid_amount']);
            return ['type' => 'sale', 'id' => (int) $s['id'], 'number' => $s['number'], 'customer' => $s, 'customer_id' => (int) $s['customer_id'],
                'total' => $total, 'paid' => $paid, 'balance' => round(max(0, $total - $paid), 2), 'lines' => $lines, 'date' => $s['sale_date']];
        }
        if ($invoiceId) {
            $i = $db->fetch("SELECT i.*, c.full_name, c.company_name, c.phone, c.whatsapp, c.is_walk_in
                               FROM invoices i JOIN customers c ON c.id = i.customer_id
                              WHERE i.id = ? AND i.status NOT IN ('draft','cancelled')", [$invoiceId]);
            if (!$i) {
                throw new \DomainException('Facture introuvable, brouillon ou annulée.');
            }
            $lines = $db->fetchAll('SELECT description, quantity, line_total, NULL AS notes FROM invoice_items WHERE invoice_id = ? ORDER BY sort_order, id', [$invoiceId]);
            $total = (float) $i['total'];
            $balance = max(0, (float) $i['balance_due']);
            return ['type' => 'invoice', 'id' => (int) $i['id'], 'number' => $i['number'], 'customer' => $i, 'customer_id' => (int) $i['customer_id'],
                'total' => $total, 'paid' => round($total - $balance, 2), 'balance' => round($balance, 2), 'lines' => $lines, 'date' => $i['issue_date']];
        }
        throw new \DomainException('Choisissez le ticket ou la facture de la commande.');
    }

    /** Résumé des travaux pour le bon (une ligne par article). */
    public static function describe(array $lines): string
    {
        $out = [];
        foreach ($lines as $l) {
            $q = (float) $l['quantity'];
            $out[] = rtrim(rtrim(number_format($q, 3, ',', ''), '0'), ',') . ' × ' . trim((string) $l['description'])
                . (!empty($l['notes']) ? ' — ' . trim((string) $l['notes']) : '');
        }
        return mb_substr(implode("\n", $out), 0, 4000);
    }

    /** Bon ouvert déjà établi pour cette pièce (un seul bon actif par commande). */
    public static function openFor(?int $saleId, ?int $invoiceId): ?array
    {
        $db = Database::instance();
        return $saleId
            ? $db->fetch("SELECT * FROM order_slips WHERE sale_id = ? AND status = 'open' ORDER BY id DESC LIMIT 1", [$saleId])
            : $db->fetch("SELECT * FROM order_slips WHERE invoice_id = ? AND status = 'open' ORDER BY id DESC LIMIT 1", [(int) $invoiceId]);
    }

    public static function create(?int $saleId, ?int $invoiceId, array $in): int
    {
        $src = self::source($saleId, $invoiceId);
        if ($existing = self::openFor($src['type'] === 'sale' ? $src['id'] : null, $src['type'] === 'invoice' ? $src['id'] : null)) {
            throw new \DomainException('Un bon de retrait est déjà ouvert pour cette commande : ' . $existing['number'] . '.');
        }
        $s = static fn(string $k, int $max) => mb_substr(trim((string) ($in[$k] ?? '')), 0, $max);
        $date = $s('expected_date', 10);
        if ($date !== '' && (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || !checkdate((int) substr($date, 5, 2), (int) substr($date, 8, 2), (int) substr($date, 0, 4)))) {
            throw new \DomainException('Date de retrait invalide.');
        }
        if ($date !== '' && $date < date('Y-m-d')) {
            throw new \DomainException('La date de retrait prévue ne peut pas être passée.');
        }
        if ($src['balance'] <= 0.004 && $date === '') {
            throw new \DomainException('Commande entièrement payée : indiquez la date de retrait prévue (délai de réalisation).');
        }
        $c = $src['customer'];
        $walkIn = (int) $c['is_walk_in'] === 1;
        $contact = $s('contact_name', 150) ?: ($walkIn ? '' : CustomerService::displayName($c));
        $phone = $s('contact_phone', 30) ?: ($walkIn ? '' : (string) ($c['phone'] ?: $c['whatsapp']));
        if ($walkIn && ($contact === '' || $phone === '')) {
            throw new \DomainException('Client comptoir : indiquez le nom et le téléphone de la personne qui retirera la commande.');
        }
        $row = [
            'pickup_code' => self::code(), 'customer_id' => $src['customer_id'],
            'sale_id' => $src['type'] === 'sale' ? $src['id'] : null, 'invoice_id' => $src['type'] === 'invoice' ? $src['id'] : null,
            'contact_name' => $contact ?: null, 'contact_phone' => $phone ?: null,
            'description' => $s('description', 4000) ?: self::describe($src['lines']),
            'total' => round($src['total'], 2), 'deposit' => round($src['paid'], 2), 'balance' => round($src['balance'], 2),
            'expected_date' => $date ?: null, 'delay_reason' => $s('delay_reason', 255) ?: null, 'notes' => $s('notes', 2000) ?: null,
            'status' => 'open', 'created_by' => Auth::id(),
        ];
        $id = Database::instance()->transaction(static function (Database $db) use ($row): int {
            $row['number'] = DocumentNumber::next('order_slip');
            return $db->insert('order_slips', $row);
        });
        $number = (string) Database::instance()->fetchColumn('SELECT number FROM order_slips WHERE id = ?', [$id]);
        AuditLog::log('create', 'sales', 'order_slip', $id, sprintf('Bon de retrait %s (%s %s) : total %s, acompte %s, reste %s',
            $number, $src['type'] === 'sale' ? 'ticket' : 'facture', $src['number'], money($row['total']), money($row['deposit']), money($row['balance'])));
        return $id;
    }

    /** Code de retrait : 6 caractères sans ambiguïté (ni 0/O, ni 1/I). */
    private static function code(): string
    {
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $c = '';
        for ($i = 0; $i < 6; $i++) {
            $c .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        }
        return $c;
    }

    public static function find(int $id): array
    {
        $o = Database::instance()->fetch('SELECT * FROM order_slips WHERE id = ?', [$id]);
        if (!$o) {
            throw new \DomainException('Bon de retrait introuvable.');
        }
        return $o;
    }

    /** Montants à jour (règlements enregistrés depuis l'émission). */
    public static function live(array $slip): array
    {
        try {
            $src = self::source($slip['sale_id'] ? (int) $slip['sale_id'] : null, $slip['invoice_id'] ? (int) $slip['invoice_id'] : null);
            return ['total' => $src['total'], 'paid' => $src['paid'], 'balance' => $src['balance'], 'source' => $src];
        } catch (\DomainException) {
            return ['total' => (float) $slip['total'], 'paid' => (float) $slip['deposit'], 'balance' => (float) $slip['balance'], 'source' => null];
        }
    }

    /**
     * Retrait de la commande. Si un reste est dû, le retrait n'est possible qu'avec
     * confirmation explicite (le reste demeure au compte du client).
     */
    public static function collect(int $id, string $by, bool $allowUnpaid = false): void
    {
        $o = self::find($id);
        if ($o['status'] !== 'open') {
            throw new \DomainException('Ce bon n\'est plus ouvert.');
        }
        $by = mb_substr(trim($by), 0, 150);
        if ($by === '') {
            throw new \DomainException('Indiquez le nom de la personne qui retire la commande.');
        }
        $live = self::live($o);
        if ($live['balance'] > 0.004 && !$allowUnpaid) {
            throw new \DomainException('Reste à payer : ' . money($live['balance']) . '. Encaissez le solde avant le retrait, ou confirmez le retrait avec solde impayé.');
        }
        if ($live['balance'] > 0.004 && $live['source'] && (int) $live['source']['customer']['is_walk_in'] === 1) {
            throw new \DomainException('Client comptoir : le solde de ' . money($live['balance']) . ' doit être encaissé avant le retrait.');
        }
        Database::instance()->update('order_slips', ['status' => 'collected', 'collected_at' => date('Y-m-d H:i:s'), 'collected_by' => Auth::id(),
            'collected_name' => $by], 'id = :id', ['id' => $id]);
        AuditLog::log('collect', 'sales', 'order_slip', $id, 'Commande ' . $o['number'] . ' retirée par ' . $by
            . ($live['balance'] > 0.004 ? ' — solde impayé ' . money($live['balance']) . ' laissé au compte du client' : ''));
    }

    public static function cancel(int $id, string $reason): void
    {
        $o = self::find($id);
        if ($o['status'] !== 'open') {
            throw new \DomainException('Ce bon n\'est plus ouvert.');
        }
        $reason = mb_substr(trim($reason), 0, 255);
        if (mb_strlen($reason) < 3) {
            throw new \DomainException('Indiquez le motif de l\'annulation.');
        }
        Database::instance()->update('order_slips', ['status' => 'cancelled', 'cancel_reason' => $reason], 'id = :id', ['id' => $id]);
        AuditLog::log('cancel', 'sales', 'order_slip', $id, 'Bon de retrait ' . $o['number'] . ' annulé : ' . $reason);
    }

    /** Titre imprimé selon la situation. */
    public static function title(array $slip): string
    {
        $deposit = (float) $slip['deposit'] > 0.004 && (float) $slip['balance'] > 0.004;
        return $deposit ? 'REÇU D\'ACOMPTE & BON DE RETRAIT' : 'BON DE RETRAIT';
    }

    /** Date de retrait par défaut proposée (paramètre « order_slip_days », jours ouvrés hors dimanche). */
    public static function defaultDate(): string
    {
        $d = new \DateTimeImmutable('today');
        $n = max(0, (int) Settings::get('order_slip_days', 3));
        while ($n > 0) {
            $d = $d->modify('+1 day');
            if ($d->format('N') !== '7') {
                $n--;
            }
        }
        return $d->format('Y-m-d');
    }
}
