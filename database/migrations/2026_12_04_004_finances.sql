-- Phase 7 : gestion financière (achats fournisseurs, dépenses, dettes, rapports)
SET NAMES utf8mb4;

-- Retours fournisseurs imputés sur une facture d'achat
ALTER TABLE purchase_invoices ADD COLUMN returned_amount DECIMAL(15,2) NOT NULL DEFAULT 0.00 AFTER paid_amount;
-- Facture saisie sans bon de commande : le stock a-t-il été réceptionné avec la facture ?
ALTER TABLE purchase_invoices ADD COLUMN stock_received TINYINT(1) NOT NULL DEFAULT 0 AFTER returned_amount;

INSERT IGNORE INTO notification_settings (type, label, is_enabled, days_before, notify_role_id) VALUES
('expense_recurring', 'Dépense récurrente à enregistrer', 1, 3, 2);
