-- Bons de livraison, fiche de suivi A5 avec QR code, suivi public et e-mails aux clients
SET NAMES utf8mb4;

-- Les tables deliveries / delivery_items existent depuis la phase 1 (sans interface) : elles sont complétées.
ALTER TABLE deliveries ADD COLUMN tracking_token CHAR(32) NULL AFTER number, ADD UNIQUE KEY uq_del_token (tracking_token);
ALTER TABLE deliveries ADD COLUMN sale_id INT UNSIGNED NULL AFTER sales_order_id, ADD KEY idx_del_sale (sale_id), ADD CONSTRAINT fk_del_sale FOREIGN KEY (sale_id) REFERENCES sales (id) ON DELETE SET NULL;
ALTER TABLE deliveries ADD COLUMN shipped_at DATETIME NULL AFTER recipient_name, ADD COLUMN delivered_by INT UNSIGNED NULL AFTER delivered_at, ADD COLUMN cancel_reason VARCHAR(255) NULL AFTER notes, ADD CONSTRAINT fk_del_deliverer FOREIGN KEY (delivered_by) REFERENCES users (id) ON DELETE SET NULL;
ALTER TABLE delivery_items MODIFY description TEXT NOT NULL, ADD COLUMN product_id INT UNSIGNED NULL AFTER delivery_id, ADD COLUMN source_item_id INT UNSIGNED NULL COMMENT 'ligne du document d''origine (livraisons partielles)' AFTER production_order_item_id, ADD COLUMN dimensions VARCHAR(60) NULL AFTER description, ADD COLUMN unit VARCHAR(20) NULL AFTER dimensions, ADD COLUMN ordered_quantity DECIMAL(15,3) NULL AFTER unit, ADD COLUMN sort_order SMALLINT NOT NULL DEFAULT 0, ADD KEY idx_di_source (source_item_id), ADD CONSTRAINT fk_di_product FOREIGN KEY (product_id) REFERENCES products (id) ON DELETE SET NULL;
UPDATE deliveries SET tracking_token = MD5(CONCAT(id, '-', number, '-', RAND(), '-', NOW(6))) WHERE tracking_token IS NULL;

-- File d'attente des e-mails envoyés aux clients (envoi différé par les tâches planifiées)
CREATE TABLE IF NOT EXISTS customer_emails (
  id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  customer_id  INT UNSIGNED NOT NULL,
  event        VARCHAR(50)  NOT NULL,
  entity_type  VARCHAR(40)  NOT NULL,
  entity_id    INT UNSIGNED NOT NULL,
  to_email     VARCHAR(190) NOT NULL,
  subject      VARCHAR(190) NOT NULL,
  status       ENUM('pending','sent','failed','skipped') NOT NULL DEFAULT 'pending',
  error        VARCHAR(255) NULL,
  sent_at      DATETIME NULL,
  created_by   INT UNSIGNED NULL,
  created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_ce_event (entity_type, entity_id, event),
  KEY idx_ce_status (status, id),
  KEY idx_ce_customer (customer_id),
  CONSTRAINT fk_cmail_customer FOREIGN KEY (customer_id) REFERENCES customers (id) ON DELETE CASCADE,
  CONSTRAINT fk_cmail_creator FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Lien de suivi des ordres de production (QR code de la fiche A5)
ALTER TABLE production_orders ADD COLUMN tracking_token CHAR(32) NULL AFTER number, ADD UNIQUE KEY uq_prod_token (tracking_token);

INSERT IGNORE INTO document_sequences (doc_type, label, prefix, format, padding, reset_policy) VALUES
('delivery', 'Bon de livraison', 'BL', '{PREFIX}-{YYYY}-{SEQ}', 4, 'yearly');

-- deliveries.view et deliveries.manage existent déjà ; ajout de l'annulation
INSERT IGNORE INTO permissions (code, module, name) VALUES
('deliveries.cancel', 'deliveries', 'Annuler un bon de livraison');
UPDATE permissions SET name = 'Créer les bons de livraison, marquer en livraison / livré, envoyer au client' WHERE code = 'deliveries.manage';

-- Rôles qui gèrent la production ou facturent : voir et établir les bons
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT DISTINCT rp.role_id, p.id FROM role_permissions rp
JOIN permissions pa ON pa.id = rp.permission_id AND pa.code IN ('production.status', 'invoices.create')
JOIN permissions p ON p.code IN ('deliveries.view', 'deliveries.manage');
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON p.code IN ('deliveries.view', 'deliveries.manage', 'deliveries.cancel') WHERE r.code = 'admin';

INSERT IGNORE INTO settings (setting_group, setting_key, setting_value, value_type) VALUES
('documents', 'delivery_terms', 'Marchandise livrée conforme à la commande et en bon état. Toute réclamation doit être formulée dans les 48 heures suivant la livraison. Le bon signé vaut accusé de réception.', 'string'),
('notifications', 'customer_email_enabled', '1', 'bool'),
('notifications', 'customer_email_statuses', '["production","ready","delivery","completed"]', 'json'),
('notifications', 'customer_email_delivery', '1', 'bool'),
('notifications', 'customer_email_attach_pdf', '1', 'bool');

INSERT IGNORE INTO notification_settings (type, label, is_enabled) VALUES
('delivery_done', 'Bon de livraison livré au client', 1),
('production_status', 'Changement de statut d''un ordre de production', 0),
('customer_email_failed', 'E-mail au client non envoyé', 1);
