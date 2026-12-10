-- Cachets : registre des cachets fabriqués et justificatifs légaux des clients
SET NAMES utf8mb4;

-- Fichiers client : type de justificatif légal, numéro, date d'expiration
ALTER TABLE customer_files
  ADD COLUMN doc_type   VARCHAR(30) NULL AFTER customer_id,
  ADD COLUMN doc_number VARCHAR(60) NULL AFTER doc_type,
  ADD COLUMN expires_at DATE NULL AFTER doc_number,
  ADD KEY idx_cf_doc_type (customer_id, doc_type);

-- Produits « cachet / tampon » : justificatifs légaux du client obligatoires
ALTER TABLE products
  ADD COLUMN requires_legal_docs TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'cachet : justificatifs légaux du client obligatoires';

CREATE TABLE IF NOT EXISTS stamp_orders (
  id                 INT UNSIGNED NOT NULL AUTO_INCREMENT,
  number             VARCHAR(40)  NOT NULL,
  customer_id        INT UNSIGNED NOT NULL,
  sale_id            INT UNSIGNED NULL,
  product_id         INT UNSIGNED NULL,
  stamp_type         VARCHAR(30)  NOT NULL DEFAULT 'societe',
  quantity           SMALLINT UNSIGNED NOT NULL DEFAULT 1,
  stamp_text         TEXT NULL COMMENT 'texte gravé, ligne par ligne',
  legal_name         VARCHAR(190) NOT NULL COMMENT 'raison sociale / nom figurant sur le cachet',
  ice                VARCHAR(20)  NULL,
  rc                 VARCHAR(30)  NULL,
  if_number          VARCHAR(20)  NULL,
  ae_number          VARCHAR(30)  NULL COMMENT 'n° de la carte d''auto-entrepreneur',
  requester_name     VARCHAR(150) NULL COMMENT 'personne qui passe la commande',
  requester_cin      VARCHAR(20)  NULL,
  requester_quality  VARCHAR(80)  NULL COMMENT 'gérant, titulaire, mandataire…',
  status             ENUM('pending_docs','verified','delivered','cancelled') NOT NULL DEFAULT 'pending_docs',
  verified_by        INT UNSIGNED NULL,
  verified_at        DATETIME NULL,
  verification_note  VARCHAR(255) NULL COMMENT 'motif si validé sans justificatif (dérogation)',
  delivered_to       VARCHAR(150) NULL,
  delivered_cin      VARCHAR(20)  NULL,
  delivered_at       DATETIME NULL,
  delivered_by       INT UNSIGNED NULL,
  proof_file         VARCHAR(255) NULL COMMENT 'BAT / empreinte du cachet (privé)',
  notes              TEXT NULL,
  cancel_reason      VARCHAR(255) NULL,
  created_by         INT UNSIGNED NULL,
  created_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at         DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_stamp_number (number),
  KEY idx_stamp_customer (customer_id),
  KEY idx_stamp_status (status, created_at),
  KEY idx_stamp_sale (sale_id),
  CONSTRAINT fk_stamp_customer FOREIGN KEY (customer_id) REFERENCES customers (id),
  CONSTRAINT fk_stamp_sale FOREIGN KEY (sale_id) REFERENCES sales (id) ON DELETE SET NULL,
  CONSTRAINT fk_stamp_product FOREIGN KEY (product_id) REFERENCES products (id) ON DELETE SET NULL,
  CONSTRAINT fk_stamp_verifier FOREIGN KEY (verified_by) REFERENCES users (id) ON DELETE SET NULL,
  CONSTRAINT fk_stamp_deliverer FOREIGN KEY (delivered_by) REFERENCES users (id) ON DELETE SET NULL,
  CONSTRAINT fk_stamp_creator FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Justificatifs présentés pour chaque cachet (copie figée du lien au moment de la vérification)
CREATE TABLE IF NOT EXISTS stamp_order_documents (
  stamp_order_id    INT UNSIGNED NOT NULL,
  customer_file_id  INT UNSIGNED NOT NULL,
  attached_by       INT UNSIGNED NULL,
  attached_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (stamp_order_id, customer_file_id),
  KEY idx_sod_file (customer_file_id),
  CONSTRAINT fk_sod_order FOREIGN KEY (stamp_order_id) REFERENCES stamp_orders (id) ON DELETE CASCADE,
  CONSTRAINT fk_sod_file FOREIGN KEY (customer_file_id) REFERENCES customer_files (id) ON DELETE CASCADE,
  CONSTRAINT fk_sod_user FOREIGN KEY (attached_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO document_sequences (doc_type, label, prefix, format, padding, reset_policy) VALUES
('stamp', 'Commande de cachet', 'CAC', '{PREFIX}-{YYYY}-{SEQ}', 4, 'yearly');

INSERT IGNORE INTO permissions (code, module, name) VALUES
('stamps.view',     'stamps', 'Voir le registre des cachets'),
('stamps.manage',   'stamps', 'Créer des commandes de cachet et ajouter les justificatifs'),
('stamps.verify',   'stamps', 'Valider les justificatifs et livrer un cachet'),
('stamps.override', 'stamps', 'Valider un cachet sans justificatif (dérogation motivée)');

-- Accordées aux rôles qui ont accès au point de vente (la dérogation reste réservée à l'administrateur)
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT rp.role_id, p.id FROM role_permissions rp
JOIN permissions pa ON pa.id = rp.permission_id AND pa.code = 'pos.access'
JOIN permissions p ON p.code IN ('stamps.view', 'stamps.manage', 'stamps.verify');

INSERT IGNORE INTO settings (setting_group, setting_key, setting_value, value_type) VALUES
('stamps', 'stamp_block_walk_in', '1', 'bool'),
('stamps', 'stamp_require_docs', '1', 'bool'),
('stamps', 'stamp_require_requester_cin', '1', 'bool'),
('stamps', 'stamp_declaration', 'Je soussigné(e), déclare sur l''honneur être habilité(e) à commander ce cachet au nom de la personne physique ou morale indiquée ci-dessus, certifie l''exactitude des informations et l''authenticité des documents fournis, et assume l''entière responsabilité de l''usage qui sera fait de ce cachet. L''agence décline toute responsabilité en cas de fausse déclaration.', 'string');
