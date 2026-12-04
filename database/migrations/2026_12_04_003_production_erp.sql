-- Phase 6 : ERP impression (production, design, machines, calculateurs)
SET NAMES utf8mb4;

-- Déduction des matières (nomenclature) effectuée une seule fois par ordre
ALTER TABLE production_orders ADD COLUMN materials_deducted_at DATETIME NULL AFTER actual_cost;

-- Notifications de production supplémentaires
INSERT IGNORE INTO notification_settings (type, label, is_enabled, days_before, notify_role_id) VALUES
('production_new',   'Nouvel ordre de production',   1, NULL, 4),
('production_ready', 'Travail prêt à livrer',        1, NULL, 2),
('design_validation','Design à valider par le client', 1, NULL, 2);
