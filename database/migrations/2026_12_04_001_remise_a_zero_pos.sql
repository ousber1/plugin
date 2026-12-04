-- Remise à zéro des données d'exploitation + options du point de vente
SET NAMES utf8mb4;

INSERT IGNORE INTO permissions (code, module, name) VALUES
('system.reset', 'settings', 'Remettre à zéro les ventes, achats et transactions');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT 1, id FROM permissions WHERE code = 'system.reset';

INSERT IGNORE INTO settings (setting_group, setting_key, setting_value, value_type) VALUES
('pos', 'pos_quick_discounts', '5,10,15,20', 'string'),
('pos', 'pos_sound', '1', 'bool');
