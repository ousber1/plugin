<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\AuditLog;
use App\Core\Auth;
use App\Core\Database;
use App\Core\DocumentNumber;

/**
 * Achats fournisseurs : bons de commande, réceptions (entrée en stock au coût d'achat),
 * factures fournisseurs, règlements (sortie de caisse si espèces), retours (avoir).
 *
 * Dette fournisseur = Σ factures non annulées − Σ règlements valides − Σ retours validés.
 * Reste d'une facture = total − payé − retourné.
 */
final class PurchaseService
{
    public const ORDER_STATUSES = [
        'draft' => ['Brouillon', 'secondary'], 'sent' => ['Envoyée', 'primary'], 'partially_received' => ['Reçue partiellement', 'warning'],
        'received' => ['Reçue', 'success'], 'cancelled' => ['Annulée', 'dark'],
    ];
    public const INVOICE_STATUSES = [
        'unpaid' => ['Non payée', 'danger'], 'partial' => ['Partiellement payée', 'warning'], 'paid' => ['Payée', 'success'], 'cancelled' => ['Annulée', 'dark'],
    ];
    public const RETURN_STATUSES = ['draft' => ['Brouillon', 'secondary'], 'validated' => ['Validé', 'success'], 'cancelled' => ['Annulé', 'dark']];

    public static function badge(array $map, string $status): string
    {
        [$label, $color] = $map[$status] ?? [$status, 'secondary'];
        return '<span class="badge text-bg-' . $color . ($color === 'warning' ? ' text-dark' : '') . '">' . e($label) . '</span>';
    }

    /** Solde dû à un fournisseur (SQL réutilisable : alias de table « s »). */
    public const BALANCE_SQL = "((SELECT COALESCE(SUM(pi.total), 0) FROM purchase_invoices pi WHERE pi.supplier_id = s.id AND pi.status <> 'cancelled')
        - (SELECT COALESCE(SUM(sp.amount), 0) FROM supplier_payments sp WHERE sp.supplier_id = s.id AND sp.status = 'valid')
        - (SELECT COALESCE(SUM(sr.total), 0) FROM supplier_returns sr WHERE sr.supplier_id = s.id AND sr.status = 'validated'))";

    public static function balance(int $supplierId): float
    {
        return round((float) Database::instance()->fetchColumn('SELECT ' . self::BALANCE_SQL . ' FROM suppliers s WHERE s.id = ?', [$supplierId]), 2);
    }

    /* ------------------------------------------------------------------
       Lignes
       ------------------------------------------------------------------ */

    /**
     * Normalise les lignes saisies : type (material|product|free), item_id, description, quantity, unit_cost (HT), tax_rate.
     * @return array{0: array, 1: array{subtotal: float, tax_total: float, total: float}}
     */
    public static function cleanItems(array $raw): array
    {
        $db = Database::instance();
        $items = [];
        $subtotal = $tax = 0.0;
        foreach ($raw as $l) {
            $type = in_array($l['type'] ?? '', ['material', 'product'], true) ? $l['type'] : 'free';
            $itemId = (int) ($l['item_id'] ?? 0);
            $qty = round((float) ($l['quantity'] ?? 0), 3);
            $cost = round(max(0, (float) ($l['unit_cost'] ?? 0)), 4);
            $rate = round(max(0, min(100, (float) ($l['tax_rate'] ?? 0))), 3);
            $desc = mb_substr(trim((string) ($l['description'] ?? '')), 0, 255);
            if ($qty <= 0 && $desc === '' && !$itemId) {
                continue;
            }
            if ($qty <= 0) {
                throw new \DomainException('Chaque ligne doit avoir une quantité positive.');
            }
            $materialId = $productId = null;
            if ($type === 'material' && $itemId) {
                $name = $db->fetchColumn('SELECT name FROM materials WHERE id = ? AND deleted_at IS NULL', [$itemId]);
                if ($name === false) {
                    throw new \DomainException('Matière introuvable sur une ligne.');
                }
                $materialId = $itemId;
                $desc = $desc !== '' ? $desc : (string) $name;
            } elseif ($type === 'product' && $itemId) {
                $name = $db->fetchColumn('SELECT name FROM products WHERE id = ? AND deleted_at IS NULL', [$itemId]);
                if ($name === false) {
                    throw new \DomainException('Produit introuvable sur une ligne.');
                }
                $productId = $itemId;
                $desc = $desc !== '' ? $desc : (string) $name;
            }
            if ($desc === '') {
                throw new \DomainException('Décrivez chaque ligne libre.');
            }
            $line = round($qty * $cost, 2);
            $subtotal += $line;
            $tax += $line * $rate / 100;
            $items[] = ['material_id' => $materialId, 'product_id' => $productId, 'description' => $desc, 'quantity' => $qty,
                'unit_cost' => $cost, 'tax_rate' => $rate, 'line_total' => $line];
        }
        if (!$items) {
            throw new \DomainException('Ajoutez au moins une ligne.');
        }
        $subtotal = round($subtotal, 2);
        $tax = round($tax, 2);
        return [$items, ['subtotal' => $subtotal, 'tax_total' => $tax, 'total' => round($subtotal + $tax, 2)]];
    }

    private static function supplier(int $id): array
    {
        $s = Database::instance()->fetch('SELECT id, COALESCE(NULLIF(company, \'\'), name) AS name FROM suppliers WHERE id = ? AND deleted_at IS NULL', [$id]);
        if (!$s) {
            throw new \DomainException('Choisissez un fournisseur.');
        }
        return $s;
    }

    private static function date(string $d, string $label): string
    {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) || !strtotime($d)) {
            throw new \DomainException($label . ' invalide.');
        }
        return $d;
    }

    /* ------------------------------------------------------------------
       Bons de commande
       ------------------------------------------------------------------ */

    public static function saveOrder(?int $id, array $d, array $rawItems): int
    {
        $supplier = self::supplier((int) ($d['supplier_id'] ?? 0));
        [$items, $totals] = self::cleanItems($rawItems);
        $row = [
            'supplier_id' => $supplier['id'], 'order_date' => self::date((string) ($d['order_date'] ?? ''), 'Date de commande'),
            'expected_date' => ($d['expected_date'] ?? '') !== '' ? self::date((string) $d['expected_date'], 'Date de livraison prévue') : null,
            'notes' => trim((string) ($d['notes'] ?? '')) ?: null,
        ] + $totals;
        return Database::instance()->transaction(function (Database $db) use ($id, $row, $items): int {
            if ($id) {
                $o = $db->fetch('SELECT * FROM purchase_orders WHERE id = ? FOR UPDATE', [$id]);
                if (!$o || !in_array($o['status'], ['draft', 'sent'], true)) {
                    throw new \DomainException('Seule une commande en brouillon ou envoyée (non reçue) peut être modifiée.');
                }
                $db->update('purchase_orders', $row, 'id = :id', ['id' => $id]);
                $db->query('DELETE FROM purchase_order_items WHERE purchase_order_id = ?', [$id]);
                AuditLog::log('update', 'purchases', 'purchase_order', $id, 'Commande fournisseur ' . $o['number'] . ' modifiée');
            } else {
                $row['number'] = DocumentNumber::next('purchase_order');
                $row['user_id'] = Auth::id();
                $row['status'] = 'draft';
                $id = $db->insert('purchase_orders', $row);
                AuditLog::log('create', 'purchases', 'purchase_order', $id, 'Commande fournisseur ' . $row['number'] . ' (' . money($row['total']) . ')');
            }
            foreach ($items as $it) {
                $db->insert('purchase_order_items', $it + ['purchase_order_id' => $id]);
            }
            return $id;
        });
    }

    public static function setOrderStatus(int $id, string $status): void
    {
        Database::instance()->transaction(function (Database $db) use ($id, $status): void {
            $o = $db->fetch('SELECT * FROM purchase_orders WHERE id = ? FOR UPDATE', [$id]);
            if (!$o) {
                throw new \DomainException('Commande introuvable.');
            }
            $received = (float) $db->fetchColumn('SELECT COALESCE(SUM(received_quantity), 0) FROM purchase_order_items WHERE purchase_order_id = ?', [$id]);
            $allowed = match ($status) {
                'sent' => $o['status'] === 'draft',
                'draft' => $o['status'] === 'sent',
                'cancelled' => in_array($o['status'], ['draft', 'sent'], true) && $received <= 0,
                // Clôture : reliquat abandonné, ou commande sans article stockable (services, frais)
                'received' => in_array($o['status'], ['draft', 'sent', 'partially_received'], true),
                default => false,
            };
            if (!$allowed) {
                throw new \DomainException($status === 'cancelled' ? 'Une commande déjà (partiellement) reçue ne peut pas être annulée.' : 'Changement de statut impossible.');
            }
            $db->update('purchase_orders', ['status' => $status], 'id = :id', ['id' => $id]);
            AuditLog::log('status', 'purchases', 'purchase_order', $id, 'Commande ' . $o['number'] . ' : ' . self::ORDER_STATUSES[$status][0]);
        });
    }

    /**
     * Réceptionne des quantités : entrée en stock (matières / produits suivis) au coût d'achat HT,
     * historique des prix fournisseur pour les matières.
     * @param array<int, float> $quantities purchase_order_item_id => quantité reçue
     */
    public static function receive(int $orderId, array $quantities, ?string $note = null): int
    {
        return Database::instance()->transaction(function (Database $db) use ($orderId, $quantities, $note): int {
            $o = $db->fetch('SELECT * FROM purchase_orders WHERE id = ? FOR UPDATE', [$orderId]);
            if (!$o || !in_array($o['status'], ['draft', 'sent', 'partially_received'], true)) {
                throw new \DomainException('Cette commande ne peut plus être réceptionnée.');
            }
            $n = 0;
            foreach ($db->fetchAll('SELECT * FROM purchase_order_items WHERE purchase_order_id = ? FOR UPDATE', [$orderId]) as $it) {
                $q = round((float) ($quantities[$it['id']] ?? 0), 3);
                if ($q <= 0) {
                    continue;
                }
                $remaining = round((float) $it['quantity'] - (float) $it['received_quantity'], 3);
                if ($q > $remaining + 0.0005) {
                    throw new \DomainException('« ' . $it['description'] . ' » : quantité reçue supérieure au reliquat (' . number_fr($remaining, 3) . ').');
                }
                self::stockIn($it, $q, 'purchase_order', $orderId, 'Réception ' . $o['number'] . ($note ? ' — ' . $note : ''), (int) $o['supplier_id'], $o['order_date']);
                $db->update('purchase_order_items', ['received_quantity' => round((float) $it['received_quantity'] + $q, 3)], 'id = :id', ['id' => $it['id']]);
                $n++;
            }
            if (!$n) {
                throw new \DomainException('Indiquez au moins une quantité reçue.');
            }
            // Les lignes libres (frais, services) ne se réceptionnent pas
            $left = (float) $db->fetchColumn('SELECT COALESCE(SUM(GREATEST(quantity - received_quantity, 0)), 0) FROM purchase_order_items
                WHERE purchase_order_id = ? AND (material_id IS NOT NULL OR product_id IS NOT NULL)', [$orderId]);
            $status = $left > 0.0005 ? 'partially_received' : 'received';
            $db->update('purchase_orders', ['status' => $status], 'id = :id', ['id' => $orderId]);
            AuditLog::log('receive', 'purchases', 'purchase_order', $orderId, 'Réception commande ' . $o['number'] . ' (' . $n . ' ligne(s))');
            return $n;
        });
    }

    /** Entrée en stock d'une ligne d'achat (ignorée pour les lignes libres et produits non suivis). */
    private static function stockIn(array $it, float $qty, string $refType, int $refId, string $reason, int $supplierId, string $date): bool
    {
        $db = Database::instance();
        if ($it['material_id']) {
            StockService::move('material', (int) $it['material_id'], $qty, 'purchase', (float) $it['unit_cost'], $refType, $refId, $reason);
            if ((float) $it['unit_cost'] > 0) {
                $last = $db->fetchColumn('SELECT price FROM supplier_material_prices WHERE supplier_id = ? AND material_id = ? ORDER BY valid_from DESC, id DESC LIMIT 1', [$supplierId, $it['material_id']]);
                if ($last === false || abs((float) $last - (float) $it['unit_cost']) > 0.00005) {
                    $db->insert('supplier_material_prices', ['supplier_id' => $supplierId, 'material_id' => $it['material_id'], 'price' => $it['unit_cost'],
                        'min_quantity' => 1, 'valid_from' => min($date, date('Y-m-d')), 'notes' => mb_substr('Prix constaté — ' . $reason, 0, 255)]);
                }
            }
            return true;
        }
        if ($it['product_id'] && (int) $db->fetchColumn('SELECT track_stock FROM products WHERE id = ?', [$it['product_id']]) === 1) {
            StockService::move('product', (int) $it['product_id'], $qty, 'purchase', (float) $it['unit_cost'], $refType, $refId, $reason);
            return true;
        }
        return false;
    }

    /* ------------------------------------------------------------------
       Factures fournisseurs
       ------------------------------------------------------------------ */

    /** Crée la facture fournisseur d'une commande (lignes reçues, à défaut commandées). */
    public static function invoiceFromOrder(int $orderId): int
    {
        $db = Database::instance();
        $existing = $db->fetchColumn("SELECT id FROM purchase_invoices WHERE purchase_order_id = ? AND status <> 'cancelled' LIMIT 1", [$orderId]);
        if ($existing) {
            return (int) $existing;
        }
        $o = $db->fetch('SELECT * FROM purchase_orders WHERE id = ?', [$orderId]);
        if (!$o || $o['status'] === 'cancelled') {
            throw new \DomainException('Commande introuvable ou annulée.');
        }
        $lines = [];
        foreach ($db->fetchAll('SELECT * FROM purchase_order_items WHERE purchase_order_id = ? ORDER BY id', [$orderId]) as $it) {
            $free = !$it['material_id'] && !$it['product_id'];
            $q = $free ? (float) $it['quantity']
                : ((float) $it['received_quantity'] > 0 ? (float) $it['received_quantity'] : ($o['status'] === 'received' ? 0 : (float) $it['quantity']));
            if ($q <= 0) {
                continue;
            }
            $lines[] = ['type' => $it['material_id'] ? 'material' : ($it['product_id'] ? 'product' : 'free'), 'item_id' => $it['material_id'] ?: $it['product_id'],
                'description' => $it['description'], 'quantity' => $q, 'unit_cost' => $it['unit_cost'], 'tax_rate' => $it['tax_rate']];
        }
        return self::saveInvoice(null, ['supplier_id' => $o['supplier_id'], 'purchase_order_id' => $orderId, 'invoice_date' => date('Y-m-d'),
            'notes' => 'Facture de la commande ' . $o['number']], $lines);
    }

    /**
     * @param array $d supplier_id, purchase_order_id, supplier_invoice_number, invoice_date, due_date, notes, receive_stock (factures directes)
     */
    public static function saveInvoice(?int $id, array $d, array $rawItems, ?string $attachment = null): int
    {
        $db = Database::instance();
        $supplier = self::supplier((int) ($d['supplier_id'] ?? 0));
        [$items, $totals] = self::cleanItems($rawItems);
        $date = self::date((string) ($d['invoice_date'] ?? ''), 'Date de facture');
        $due = ($d['due_date'] ?? '') !== '' ? self::date((string) $d['due_date'], 'Échéance') : null;
        if ($due === null) {
            $days = (int) $db->fetchColumn('SELECT payment_terms_days FROM suppliers WHERE id = ?', [$supplier['id']]);
            $due = $days > 0 ? date('Y-m-d', strtotime($date . ' +' . $days . ' days')) : $date;
        }
        if ($due < $date) {
            throw new \DomainException('L\'échéance ne peut pas précéder la date de facture.');
        }
        $orderId = (int) ($d['purchase_order_id'] ?? 0) ?: null;
        $row = ['supplier_id' => $supplier['id'], 'purchase_order_id' => $orderId, 'invoice_date' => $date, 'due_date' => $due,
            'supplier_invoice_number' => mb_substr(trim((string) ($d['supplier_invoice_number'] ?? '')), 0, 60) ?: null,
            'notes' => trim((string) ($d['notes'] ?? '')) ?: null] + $totals;
        if ($attachment !== null) {
            $row['attachment'] = $attachment;
        }
        if ($row['supplier_invoice_number'] && $db->fetchColumn("SELECT id FROM purchase_invoices WHERE supplier_id = ? AND supplier_invoice_number = ? AND status <> 'cancelled' AND id <> ?",
            [$supplier['id'], $row['supplier_invoice_number'], (int) $id])) {
            throw new \DomainException('La facture n° ' . $row['supplier_invoice_number'] . ' de ce fournisseur est déjà enregistrée.');
        }
        $receive = !$orderId && !empty($d['receive_stock']);
        return $db->transaction(function (Database $db) use ($id, $row, $items, $receive): int {
            if ($id) {
                $inv = $db->fetch('SELECT * FROM purchase_invoices WHERE id = ? FOR UPDATE', [$id]);
                if (!$inv || $inv['status'] === 'cancelled') {
                    throw new \DomainException('Facture introuvable ou annulée.');
                }
                $hasPay = (float) $inv['paid_amount'] > 0 || (float) $inv['returned_amount'] > 0;
                if ($hasPay || (int) $inv['stock_received']) {
                    throw new \DomainException('Facture déjà réglée, retournée ou réceptionnée en stock : annulez les opérations liées avant de la modifier.');
                }
                if ($row['supplier_id'] !== (int) $inv['supplier_id'] && $inv['purchase_order_id']) {
                    throw new \DomainException('Le fournisseur d\'une facture de commande ne peut pas changer.');
                }
                unset($row['purchase_order_id']);
                $db->update('purchase_invoices', $row, 'id = :id', ['id' => $id]);
                $db->query('DELETE FROM purchase_invoice_items WHERE purchase_invoice_id = ?', [$id]);
                AuditLog::log('update', 'purchases', 'purchase_invoice', $id, 'Facture fournisseur ' . $inv['number'] . ' modifiée', $inv, $row);
                $number = $inv['number'];
            } else {
                $row['number'] = $number = DocumentNumber::next('purchase_invoice');
                $row['user_id'] = Auth::id();
                $row['status'] = 'unpaid';
                $id = $db->insert('purchase_invoices', $row);
                AuditLog::log('create', 'purchases', 'purchase_invoice', $id, 'Facture fournisseur ' . $number . ' (' . money($row['total']) . ')');
            }
            foreach ($items as $it) {
                $db->insert('purchase_invoice_items', $it + ['purchase_invoice_id' => $id]);
            }
            if ($receive) {
                $any = false;
                foreach ($items as $it) {
                    $any = self::stockIn($it, (float) $it['quantity'], 'purchase_invoice', $id, 'Facture fournisseur ' . $number, (int) $row['supplier_id'], $row['invoice_date']) || $any;
                }
                if ($any) {
                    $db->update('purchase_invoices', ['stock_received' => 1], 'id = :id', ['id' => $id]);
                }
            }
            self::refreshInvoice($id);
            return $id;
        });
    }

    /** Recalcule payé / statut d'une facture. */
    public static function refreshInvoice(int $id): void
    {
        $db = Database::instance();
        $inv = $db->fetch('SELECT total, returned_amount, status FROM purchase_invoices WHERE id = ?', [$id]);
        if (!$inv || $inv['status'] === 'cancelled') {
            return;
        }
        $paid = round((float) $db->fetchColumn("SELECT COALESCE(SUM(amount), 0) FROM supplier_payments WHERE purchase_invoice_id = ? AND status = 'valid'", [$id]), 2);
        $left = round((float) $inv['total'] - $paid - (float) $inv['returned_amount'], 2);
        $status = $left <= 0.004 ? 'paid' : ($paid > 0 || (float) $inv['returned_amount'] > 0 ? 'partial' : 'unpaid');
        $db->update('purchase_invoices', ['paid_amount' => $paid, 'status' => $status], 'id = :id', ['id' => $id]);
    }

    public static function cancelInvoice(int $id): void
    {
        Database::instance()->transaction(function (Database $db) use ($id): void {
            $inv = $db->fetch('SELECT * FROM purchase_invoices WHERE id = ? FOR UPDATE', [$id]);
            if (!$inv || $inv['status'] === 'cancelled') {
                throw new \DomainException('Facture introuvable ou déjà annulée.');
            }
            if ((float) $inv['paid_amount'] > 0 || $db->fetchColumn("SELECT id FROM supplier_returns WHERE purchase_invoice_id = ? AND status = 'validated' LIMIT 1", [$id])) {
                throw new \DomainException('Annulez d\'abord les règlements et retours liés à cette facture.');
            }
            if ((int) $inv['stock_received']) {
                // Contre-passe l'entrée en stock de la facture directe
                foreach ($db->fetchAll("SELECT * FROM stock_movements WHERE reference_type = 'purchase_invoice' AND reference_id = ? AND movement_type = 'purchase'", [$id]) as $m) {
                    StockService::move($m['material_id'] ? 'material' : 'product', (int) ($m['material_id'] ?: $m['product_id']), -(float) $m['quantity'], 'adjustment',
                        null, 'purchase_invoice', $id, 'Annulation facture fournisseur ' . $inv['number'], (int) $m['location_id'], true);
                }
            }
            $db->update('purchase_invoices', ['status' => 'cancelled'], 'id = :id', ['id' => $id]);
            AuditLog::log('cancel', 'purchases', 'purchase_invoice', $id, 'Facture fournisseur ' . $inv['number'] . ' annulée', $inv);
        });
    }

    /* ------------------------------------------------------------------
       Règlements fournisseurs
       ------------------------------------------------------------------ */

    /**
     * Enregistre un règlement. Sans facture précisée, il est imputé sur les factures ouvertes les plus anciennes
     * (un bon par facture) et le reliquat reste en acompte.
     * @return int[] identifiants des règlements créés
     */
    public static function pay(array $d): array
    {
        $db = Database::instance();
        $supplier = self::supplier((int) ($d['supplier_id'] ?? 0));
        $amount = round((float) ($d['amount'] ?? 0), 2);
        if ($amount <= 0) {
            throw new \DomainException('Le montant du règlement doit être positif.');
        }
        $method = $db->fetch('SELECT * FROM payment_methods WHERE id = ? AND is_active = 1 AND is_credit = 0', [(int) ($d['payment_method_id'] ?? 0)]);
        if (!$method) {
            throw new \DomainException('Choisissez le mode de règlement.');
        }
        $date = self::date((string) ($d['payment_date'] ?? ''), 'Date de règlement');
        if ($date > date('Y-m-d')) {
            throw new \DomainException('La date de règlement ne peut pas être dans le futur.');
        }
        $reference = mb_substr(trim((string) ($d['reference'] ?? '')), 0, 100) ?: null;
        if ((int) $method['requires_reference'] && !$reference) {
            throw new \DomainException('Indiquez la référence du ' . mb_strtolower($method['name']) . '.');
        }
        $notes = mb_substr(trim((string) ($d['notes'] ?? '')), 0, 500) ?: null;
        $invoiceId = (int) ($d['purchase_invoice_id'] ?? 0) ?: null;

        return $db->transaction(function (Database $db) use ($supplier, $amount, $method, $date, $reference, $notes, $invoiceId): array {
            $session = null;
            if ((int) $method['affects_cash']) {
                $session = CashService::openSession();
                if (!$session) {
                    throw new \DomainException('Règlement en espèces : ouvrez la caisse, ou choisissez un autre mode.');
                }
            }
            $open = $invoiceId
                ? $db->fetchAll("SELECT * FROM purchase_invoices WHERE id = ? AND supplier_id = ? AND status IN ('unpaid','partial') FOR UPDATE", [$invoiceId, $supplier['id']])
                : $db->fetchAll("SELECT * FROM purchase_invoices WHERE supplier_id = ? AND status IN ('unpaid','partial') ORDER BY COALESCE(due_date, invoice_date), invoice_date, id FOR UPDATE", [$supplier['id']]);
            if ($invoiceId && !$open) {
                throw new \DomainException('Cette facture est déjà soldée ou annulée.');
            }
            $parts = [];
            $left = $amount;
            foreach ($open as $inv) {
                $due = round((float) $inv['total'] - (float) $inv['paid_amount'] - (float) $inv['returned_amount'], 2);
                if ($due <= 0 || $left <= 0) {
                    continue;
                }
                $part = min($due, $left);
                if ($invoiceId && $amount > $due + 0.004) {
                    throw new \DomainException('Montant supérieur au reste à payer de la facture (' . money($due) . ').');
                }
                $parts[] = [(int) $inv['id'], $part, $inv['number']];
                $left = round($left - $part, 2);
            }
            if ($left > 0.004) {
                $parts[] = [null, $left, null];
            }
            $ids = [];
            foreach ($parts as [$invId, $part, $invNumber]) {
                $number = DocumentNumber::next('supplier_payment');
                $pid = $db->insert('supplier_payments', [
                    'number' => $number, 'supplier_id' => $supplier['id'], 'purchase_invoice_id' => $invId, 'payment_method_id' => $method['id'],
                    'cash_session_id' => $session ? $session['id'] : null, 'amount' => $part, 'payment_date' => $date, 'reference' => $reference,
                    'notes' => $notes, 'status' => 'valid', 'user_id' => Auth::id(),
                ]);
                if ($session) {
                    CashService::movement((int) $session['id'], 'supplier_payment', -$part, (int) $method['id'], 'supplier_payment', $pid,
                        'Règlement ' . $supplier['name'] . ($invNumber ? ' — ' . $invNumber : ' — acompte'));
                }
                if ($invId) {
                    self::refreshInvoice($invId);
                }
                AuditLog::log('create', 'purchases', 'supplier_payment', $pid, 'Règlement ' . $number . ' à ' . $supplier['name'] . ' : ' . money($part) . ($invNumber ? ' (' . $invNumber . ')' : ' (acompte)'));
                $ids[] = $pid;
            }
            $db->query("UPDATE notifications SET read_at = NOW() WHERE type = 'supplier_debt' AND entity_type = 'purchase_invoice' AND read_at IS NULL
                AND entity_id IN (SELECT id FROM purchase_invoices WHERE supplier_id = ? AND status = 'paid')", [$supplier['id']]);
            return $ids;
        });
    }

    public static function cancelPayment(int $id, string $reason): void
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw new \DomainException('Indiquez le motif d\'annulation.');
        }
        Database::instance()->transaction(function (Database $db) use ($id, $reason): void {
            $p = $db->fetch('SELECT * FROM supplier_payments WHERE id = ? FOR UPDATE', [$id]);
            if (!$p || $p['status'] !== 'valid') {
                throw new \DomainException('Règlement introuvable ou déjà annulé.');
            }
            if ($p['cash_session_id']) {
                $session = CashService::openSession();
                if (!$session) {
                    throw new \DomainException('Ce règlement a été payé en espèces : ouvrez la caisse pour réintégrer le montant.');
                }
                CashService::movement((int) $session['id'], 'adjustment', (float) $p['amount'], (int) $p['payment_method_id'], 'supplier_payment', $id, 'Annulation règlement ' . $p['number']);
            }
            $db->update('supplier_payments', ['status' => 'cancelled', 'notes' => mb_substr(trim(($p['notes'] ? $p['notes'] . ' — ' : '') . 'Annulé : ' . $reason), 0, 500)], 'id = :id', ['id' => $id]);
            if ($p['purchase_invoice_id']) {
                self::refreshInvoice((int) $p['purchase_invoice_id']);
            }
            AuditLog::log('cancel', 'purchases', 'supplier_payment', $id, 'Règlement ' . $p['number'] . ' annulé : ' . $reason, $p);
        });
    }

    /* ------------------------------------------------------------------
       Retours fournisseurs
       ------------------------------------------------------------------ */

    public static function saveReturn(array $d, array $rawItems): int
    {
        $db = Database::instance();
        $supplier = self::supplier((int) ($d['supplier_id'] ?? 0));
        $reason = mb_substr(trim((string) ($d['reason'] ?? '')), 0, 255);
        if ($reason === '') {
            throw new \DomainException('Indiquez le motif du retour.');
        }
        $invoiceId = (int) ($d['purchase_invoice_id'] ?? 0) ?: null;
        if ($invoiceId && !$db->fetchColumn("SELECT id FROM purchase_invoices WHERE id = ? AND supplier_id = ? AND status <> 'cancelled'", [$invoiceId, $supplier['id']])) {
            throw new \DomainException('Facture liée invalide.');
        }
        $lines = [];
        $total = 0.0;
        foreach ($rawItems as $l) {
            $type = $l['type'] ?? '';
            $itemId = (int) ($l['item_id'] ?? 0);
            $qty = round((float) ($l['quantity'] ?? 0), 3);
            if ($qty <= 0 || !$itemId || !in_array($type, ['material', 'product'], true)) {
                continue;
            }
            $cost = round(max(0, (float) ($l['unit_cost'] ?? 0)), 4);
            $rate = round(max(0, min(100, (float) ($l['tax_rate'] ?? 0))), 3);
            $line = round($qty * $cost * (1 + $rate / 100), 2);
            $total += $line;
            $lines[] = ['material_id' => $type === 'material' ? $itemId : null, 'product_id' => $type === 'product' ? $itemId : null,
                'quantity' => $qty, 'unit_cost' => $cost, 'line_total' => $line];
        }
        if (!$lines) {
            throw new \DomainException('Ajoutez au moins un article retourné (matière ou produit, quantité positive).');
        }
        return $db->transaction(function (Database $db) use ($supplier, $reason, $invoiceId, $lines, $total, $d): int {
            $number = DocumentNumber::next('supplier_return');
            $id = $db->insert('supplier_returns', ['number' => $number, 'supplier_id' => $supplier['id'], 'purchase_invoice_id' => $invoiceId,
                'return_date' => self::date((string) ($d['return_date'] ?? date('Y-m-d')), 'Date de retour'), 'reason' => $reason, 'total' => round($total, 2),
                'status' => 'draft', 'user_id' => Auth::id()]);
            foreach ($lines as $l) {
                $db->insert('supplier_return_items', $l + ['supplier_return_id' => $id]);
            }
            AuditLog::log('create', 'purchases', 'supplier_return', $id, 'Retour fournisseur ' . $number . ' (' . money($total) . ')');
            return $id;
        });
    }

    /** Valide un retour : sortie de stock + avoir imputé sur la facture liée (le surplus reste au crédit du fournisseur). */
    public static function validateReturn(int $id): void
    {
        Database::instance()->transaction(function (Database $db) use ($id): void {
            $r = $db->fetch('SELECT * FROM supplier_returns WHERE id = ? FOR UPDATE', [$id]);
            if (!$r || $r['status'] !== 'draft') {
                throw new \DomainException('Seul un retour en brouillon peut être validé.');
            }
            foreach ($db->fetchAll('SELECT * FROM supplier_return_items WHERE supplier_return_id = ?', [$id]) as $it) {
                if ($it['product_id'] && (int) $db->fetchColumn('SELECT track_stock FROM products WHERE id = ?', [$it['product_id']]) !== 1) {
                    continue;
                }
                StockService::move($it['material_id'] ? 'material' : 'product', (int) ($it['material_id'] ?: $it['product_id']), -(float) $it['quantity'], 'supplier_return',
                    (float) $it['unit_cost'], 'supplier_return', $id, 'Retour fournisseur ' . $r['number'] . ' — ' . $r['reason']);
            }
            if ($r['purchase_invoice_id']) {
                $inv = $db->fetch('SELECT * FROM purchase_invoices WHERE id = ? FOR UPDATE', [$r['purchase_invoice_id']]);
                $room = max(0, round((float) $inv['total'] - (float) $inv['paid_amount'] - (float) $inv['returned_amount'], 2));
                $db->update('purchase_invoices', ['returned_amount' => round((float) $inv['returned_amount'] + min($room, (float) $r['total']), 2)], 'id = :id', ['id' => $inv['id']]);
                self::refreshInvoice((int) $inv['id']);
            }
            $db->update('supplier_returns', ['status' => 'validated'], 'id = :id', ['id' => $id]);
            AuditLog::log('validate', 'purchases', 'supplier_return', $id, 'Retour fournisseur ' . $r['number'] . ' validé (sortie de stock, avoir ' . money($r['total']) . ')');
        });
    }

    public static function cancelReturn(int $id): void
    {
        Database::instance()->transaction(function (Database $db) use ($id): void {
            $r = $db->fetch('SELECT * FROM supplier_returns WHERE id = ? FOR UPDATE', [$id]);
            if (!$r || $r['status'] !== 'draft') {
                throw new \DomainException('Seul un retour en brouillon peut être annulé (un retour validé a déjà quitté le stock).');
            }
            $db->update('supplier_returns', ['status' => 'cancelled'], 'id = :id', ['id' => $id]);
            AuditLog::log('cancel', 'purchases', 'supplier_return', $id, 'Retour fournisseur ' . $r['number'] . ' annulé');
        });
    }

    /* ------------------------------------------------------------------
       Relevé et échéances
       ------------------------------------------------------------------ */

    /** Relevé fournisseur : factures (crédit), règlements et retours (débit), solde progressif. */
    public static function statement(int $supplierId, string $from, string $to): array
    {
        $db = Database::instance();
        $sql = "SELECT * FROM (
            SELECT invoice_date AS d, 'invoice' AS kind, number AS ref, CONCAT('Facture', IF(supplier_invoice_number IS NULL, '', CONCAT(' n° ', supplier_invoice_number))) AS label,
                   total AS credit, 0 AS debit, id, created_at FROM purchase_invoices WHERE supplier_id = :s1 AND status <> 'cancelled'
            UNION ALL
            SELECT sp.payment_date, 'payment', sp.number, CONCAT('Règlement ', pm.name, IF(sp.reference IS NULL, '', CONCAT(' — ', sp.reference))), 0, sp.amount, sp.id, sp.created_at
              FROM supplier_payments sp JOIN payment_methods pm ON pm.id = sp.payment_method_id WHERE sp.supplier_id = :s2 AND sp.status = 'valid'
            UNION ALL
            SELECT return_date, 'return', number, CONCAT('Retour — ', reason), 0, total, id, created_at FROM supplier_returns WHERE supplier_id = :s3 AND status = 'validated'
        ) x";
        $p = ['s1' => $supplierId, 's2' => $supplierId, 's3' => $supplierId];
        $opening = (float) $db->fetchColumn("SELECT COALESCE(SUM(credit - debit), 0) FROM ({$sql}) y WHERE d < :from", $p + ['from' => $from]);
        $rows = $db->fetchAll("{$sql} WHERE d BETWEEN :from AND :to ORDER BY d, created_at, kind", $p + ['from' => $from, 'to' => $to]);
        $bal = $opening;
        foreach ($rows as &$r) {
            $bal = round($bal + (float) $r['credit'] - (float) $r['debit'], 2);
            $r['balance'] = $bal;
        }
        unset($r);
        return ['opening' => round($opening, 2), 'rows' => $rows, 'closing' => round($bal, 2),
            'credit' => round(array_sum(array_column($rows, 'credit')), 2), 'debit' => round(array_sum(array_column($rows, 'debit')), 2)];
    }

    /** Notifications d'échéances fournisseurs (factures échues ou à échéance sous N jours). */
    public static function notifyDue(): void
    {
        $db = Database::instance();
        $set = $db->fetch("SELECT is_enabled, days_before FROM notification_settings WHERE type = 'supplier_debt'");
        $days = $set ? (int) $set['days_before'] : 3;
        foreach ($db->fetchAll("SELECT pi.id, pi.number, pi.due_date, pi.total - pi.paid_amount - pi.returned_amount AS due, COALESCE(NULLIF(s.company, ''), s.name) AS name
              FROM purchase_invoices pi JOIN suppliers s ON s.id = pi.supplier_id
             WHERE pi.status IN ('unpaid','partial') AND pi.due_date IS NOT NULL AND pi.due_date <= (CURDATE() + INTERVAL ? DAY)", [$days]) as $r) {
            $late = $r['due_date'] < date('Y-m-d');
            NotificationService::create('supplier_debt', ($late ? 'Facture fournisseur échue : ' : 'Échéance fournisseur : ') . $r['name'],
                $r['number'] . ' — ' . money($r['due']) . ' — échéance ' . format_date($r['due_date']), 'purchases/invoices/' . $r['id'],
                $late ? 'warning' : 'info', null, null, 'supplier_debt:' . $r['id'] . ':' . ($late ? 'late' : 'soon'), 'purchase_invoice', (int) $r['id']);
        }
    }
}
