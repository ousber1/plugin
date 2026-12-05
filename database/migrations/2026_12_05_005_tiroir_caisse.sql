-- Tiroir-caisse : ouverture depuis le POS (ESC/POS) + journalisation
SET NAMES utf8mb4;

INSERT IGNORE INTO permissions (code, module, name) VALUES
('pos.drawer', 'pos', 'Ouvrir le tiroir-caisse sans vente');

-- Accordée aux rôles qui ont déjà accès au point de vente
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT rp.role_id, p.id FROM role_permissions rp
JOIN permissions pa ON pa.id = rp.permission_id AND pa.code = 'pos.access'
JOIN permissions p ON p.code = 'pos.drawer';

INSERT IGNORE INTO settings (setting_group, setting_key, setting_value, value_type) VALUES
('pos', 'drawer_mode', 'serial', 'string'),
('pos', 'drawer_pin', '0', 'string'),
('pos', 'drawer_baud', '9600', 'string'),
('pos', 'drawer_auto_cash', '1', 'bool');
