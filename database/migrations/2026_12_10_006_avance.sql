-- Phase 8 : sauvegardes, tâches planifiées, export de données, notifications e-mail, paramètres avancés
SET NAMES utf8mb4;

ALTER TABLE notification_settings ADD COLUMN send_email TINYINT(1) NOT NULL DEFAULT 0 AFTER is_enabled;

ALTER TABLE notifications ADD COLUMN email_pending TINYINT(1) NOT NULL DEFAULT 0 AFTER dedup_key;

ALTER TABLE notifications ADD KEY idx_notif_email (email_pending);

INSERT IGNORE INTO permissions (code, module, name) VALUES
('data.export', 'backups', 'Exporter toutes les données (ZIP CSV)'),
('analytics.view', 'reports', 'Voir les analyses avancées');

-- Administrateur et manager
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON p.code IN ('data.export', 'analytics.view') WHERE r.id IN (1, 2);

INSERT IGNORE INTO settings (setting_group, setting_key, setting_value, value_type) VALUES
('backup', 'backup_include_files', '0', 'bool'),
('advanced', 'cron_token', LEFT(SHA2(CONCAT(UUID(), RAND(), NOW(6)), 256), 40), 'string'),
('advanced', 'scheduler_last_run', '', 'string'),
('advanced', 'log_retention_days', '365', 'int'),
('advanced', 'notification_retention_days', '90', 'int'),
('advanced', 'maintenance_mode', '0', 'bool'),
('advanced', 'maintenance_message', 'Maintenance en cours : le logiciel sera de nouveau disponible dans quelques minutes.', 'string');

UPDATE settings SET setting_group = 'backup' WHERE setting_key IN ('backup_retention', 'auto_backup_enabled', 'auto_backup_frequency');
