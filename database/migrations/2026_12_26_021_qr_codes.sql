-- =====================================================================
-- HO CREATIVE — Smart QR Code Generator
-- QR statiques et dynamiques, studio visuel, test de lecture réel, campagnes,
-- génération en masse, statistiques de scans, modèles, intégration POS.
-- Réutilise : customers, products, sales_orders, sales_order_items, production_orders,
-- production_files, document_sequences, permissions/roles, notifications.
-- Aucune table existante n'est modifiée.
-- =====================================================================

-- Fichiers : logos clients et documents (PDF) servis par lien public non devinable
CREATE TABLE IF NOT EXISTS qr_code_assets (
  id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  kind           ENUM('logo','document') NOT NULL DEFAULT 'logo',
  customer_id    INT UNSIGNED NULL,
  original_name  VARCHAR(255) NOT NULL,
  stored_name    VARCHAR(255) NOT NULL COMMENT 'chemin relatif à storage/uploads (jamais exposé)',
  mime_type      VARCHAR(100) NOT NULL,
  file_size      INT UNSIGNED NOT NULL DEFAULT 0,
  width_px       INT UNSIGNED NULL,
  height_px      INT UNSIGNED NULL,
  sha256         CHAR(64) NOT NULL,
  public_token   CHAR(32) NULL COMMENT 'documents : lien public /qr/f/{token}',
  created_by     INT UNSIGNED NULL,
  created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  deleted_at     DATETIME NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_qra_token (public_token),
  KEY idx_qra_customer (customer_id, kind),
  CONSTRAINT fk_qra_customer FOREIGN KEY (customer_id) REFERENCES customers (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Campagnes
CREATE TABLE IF NOT EXISTS qr_code_campaigns (
  id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  number         VARCHAR(40) NOT NULL,
  name           VARCHAR(150) NOT NULL,
  customer_id    INT UNSIGNED NULL,
  campaign_type  VARCHAR(40) NOT NULL DEFAULT 'marketing',
  starts_on      DATE NULL,
  ends_on        DATE NULL,
  is_active      TINYINT(1) NOT NULL DEFAULT 1,
  default_destination VARCHAR(2000) NULL,
  notes          TEXT NULL,
  created_by     INT UNSIGNED NULL,
  created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at     DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_qrc_number (number),
  KEY idx_qrc_customer (customer_id),
  KEY idx_qrc_active (is_active, ends_on),
  CONSTRAINT fk_qrc_customer FOREIGN KEY (customer_id) REFERENCES customers (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Lots de génération en masse
CREATE TABLE IF NOT EXISTS qr_code_bulk_batches (
  id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  number         VARCHAR(40) NOT NULL,
  name           VARCHAR(150) NOT NULL,
  source         ENUM('manual','csv','xlsx','products','customers','orders') NOT NULL DEFAULT 'csv',
  qr_type        VARCHAR(20) NOT NULL DEFAULT 'url',
  mode           ENUM('static','dynamic') NOT NULL DEFAULT 'static',
  columns_json   LONGTEXT NULL COMMENT 'en-têtes importés',
  mapping_json   LONGTEXT NULL COMMENT 'champ QR => colonne',
  design_json    LONGTEXT NULL,
  name_column    VARCHAR(80) NULL,
  customer_id    INT UNSIGNED NULL,
  campaign_id    INT UNSIGNED NULL,
  status         ENUM('draft','validated','generating','generated','failed') NOT NULL DEFAULT 'draft',
  total_rows     INT UNSIGNED NOT NULL DEFAULT 0,
  valid_rows     INT UNSIGNED NOT NULL DEFAULT 0,
  invalid_rows   INT UNSIGNED NOT NULL DEFAULT 0,
  duplicate_rows INT UNSIGNED NOT NULL DEFAULT 0,
  generated_rows INT UNSIGNED NOT NULL DEFAULT 0,
  verified_rows  INT UNSIGNED NOT NULL DEFAULT 0,
  zip_name       VARCHAR(255) NULL,
  created_by     INT UNSIGNED NULL,
  created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at     DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_qrb_number (number),
  KEY idx_qrb_status (status),
  CONSTRAINT fk_qrb_customer FOREIGN KEY (customer_id) REFERENCES customers (id) ON DELETE SET NULL,
  CONSTRAINT fk_qrb_campaign FOREIGN KEY (campaign_id) REFERENCES qr_code_campaigns (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- QR codes
CREATE TABLE IF NOT EXISTS qr_codes (
  id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
  number           VARCHAR(40) NOT NULL,
  name             VARCHAR(150) NOT NULL,
  qr_type          VARCHAR(20) NOT NULL,
  mode             ENUM('static','dynamic') NOT NULL DEFAULT 'static',
  short_code       VARCHAR(16) NULL COMMENT 'dynamique : identifiant public aléatoire /q/{code}',
  data_json        LONGTEXT NOT NULL COMMENT 'champs saisis',
  destination      VARCHAR(2000) NULL COMMENT 'dynamique : cible actuelle de la redirection',
  payload          TEXT NOT NULL COMMENT 'texte exact encodé dans le QR',
  summary          VARCHAR(255) NULL,
  design_json      LONGTEXT NOT NULL,
  logo_asset_id    INT UNSIGNED NULL,
  template_id      INT UNSIGNED NULL,
  customer_id      INT UNSIGNED NULL,
  product_id       INT UNSIGNED NULL,
  sales_order_id   INT UNSIGNED NULL,
  sales_order_item_id INT UNSIGNED NULL,
  production_order_id INT UNSIGNED NULL,
  campaign_id      INT UNSIGNED NULL,
  bulk_batch_id    INT UNSIGNED NULL,
  status           ENUM('draft','ready','archived') NOT NULL DEFAULT 'draft',
  is_active        TINYINT(1) NOT NULL DEFAULT 1,
  starts_at        DATETIME NULL,
  expires_at       DATETIME NULL,
  password_hash    VARCHAR(255) NULL,
  verify_status    ENUM('none','passed','failed') NOT NULL DEFAULT 'none',
  verify_hash      CHAR(64) NULL COMMENT 'empreinte contenu + design du dernier test',
  verify_report    LONGTEXT NULL,
  verified_at      DATETIME NULL,
  scan_count       INT UNSIGNED NOT NULL DEFAULT 0,
  last_scan_at     DATETIME NULL,
  created_by       INT UNSIGNED NULL,
  updated_by       INT UNSIGNED NULL,
  created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at       DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_qr_number (number),
  UNIQUE KEY uq_qr_short (short_code),
  KEY idx_qr_customer (customer_id),
  KEY idx_qr_product (product_id),
  KEY idx_qr_order (sales_order_id),
  KEY idx_qr_campaign (campaign_id),
  KEY idx_qr_batch (bulk_batch_id),
  KEY idx_qr_status (status, mode),
  CONSTRAINT fk_qr_logo FOREIGN KEY (logo_asset_id) REFERENCES qr_code_assets (id) ON DELETE SET NULL,
  CONSTRAINT fk_qr_customer FOREIGN KEY (customer_id) REFERENCES customers (id) ON DELETE SET NULL,
  CONSTRAINT fk_qr_product FOREIGN KEY (product_id) REFERENCES products (id) ON DELETE SET NULL,
  CONSTRAINT fk_qr_so FOREIGN KEY (sales_order_id) REFERENCES sales_orders (id) ON DELETE SET NULL,
  CONSTRAINT fk_qr_soi FOREIGN KEY (sales_order_item_id) REFERENCES sales_order_items (id) ON DELETE SET NULL,
  CONSTRAINT fk_qr_po FOREIGN KEY (production_order_id) REFERENCES production_orders (id) ON DELETE SET NULL,
  CONSTRAINT fk_qr_campaign FOREIGN KEY (campaign_id) REFERENCES qr_code_campaigns (id) ON DELETE SET NULL,
  CONSTRAINT fk_qr_batch FOREIGN KEY (bulk_batch_id) REFERENCES qr_code_bulk_batches (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Versions du design (chaque enregistrement du studio)
CREATE TABLE IF NOT EXISTS qr_code_designs (
  id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  qr_id        INT UNSIGNED NOT NULL,
  version_no   INT UNSIGNED NOT NULL,
  design_json  LONGTEXT NOT NULL,
  payload      TEXT NOT NULL,
  verify_status ENUM('none','passed','failed') NOT NULL DEFAULT 'none',
  created_by   INT UNSIGNED NULL,
  created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_qrd_version (qr_id, version_no),
  CONSTRAINT fk_qrd_qr FOREIGN KEY (qr_id) REFERENCES qr_codes (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Historique des destinations d'un QR dynamique (l'image imprimée ne change jamais)
CREATE TABLE IF NOT EXISTS qr_code_redirects (
  id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  qr_id        INT UNSIGNED NOT NULL,
  destination  VARCHAR(2000) NOT NULL,
  previous     VARCHAR(2000) NULL,
  note         VARCHAR(255) NULL,
  changed_by   INT UNSIGNED NULL,
  created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_qrr_qr (qr_id, created_at),
  CONSTRAINT fk_qrr_qr FOREIGN KEY (qr_id) REFERENCES qr_codes (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Scans (QR dynamiques). Aucune adresse IP stockée : empreinte journalière salée pour les visiteurs uniques.
CREATE TABLE IF NOT EXISTS qr_code_scans (
  id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  qr_id         INT UNSIGNED NOT NULL,
  campaign_id   INT UNSIGNED NULL,
  scanned_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  scan_date     DATE NOT NULL,
  outcome       ENUM('redirected','inactive','expired','not_started','password','password_failed') NOT NULL DEFAULT 'redirected',
  device        ENUM('mobile','tablet','desktop','bot','other') NOT NULL DEFAULT 'other',
  os            VARCHAR(30) NULL,
  browser       VARCHAR(30) NULL,
  referrer_host VARCHAR(190) NULL,
  country       CHAR(2) NULL COMMENT 'uniquement si fourni par un en-tête fiable du proxy (ex. CF-IPCountry)',
  city          VARCHAR(80) NULL,
  visitor_hash  CHAR(64) NULL COMMENT 'sha256(sel du jour + IP + navigateur) : non réversible, change chaque jour',
  PRIMARY KEY (id),
  KEY idx_qrs_qr_date (qr_id, scan_date),
  KEY idx_qrs_campaign (campaign_id, scan_date),
  KEY idx_qrs_visitor (qr_id, scan_date, visitor_hash),
  CONSTRAINT fk_qrs_qr FOREIGN KEY (qr_id) REFERENCES qr_codes (id) ON DELETE CASCADE,
  CONSTRAINT fk_qrs_campaign FOREIGN KEY (campaign_id) REFERENCES qr_code_campaigns (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Limitation de débit du point public /q/{code} (compteur par minute, purgé automatiquement)
CREATE TABLE IF NOT EXISTS qr_code_rate_limits (
  bucket       CHAR(64) NOT NULL,
  minute_at    DATETIME NOT NULL,
  hits         INT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (bucket, minute_at),
  KEY idx_qrl_minute (minute_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Modèles (11 modèles système créés au premier accès + modèles personnalisés)
CREATE TABLE IF NOT EXISTS qr_code_templates (
  id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  code         VARCHAR(60) NOT NULL,
  name         VARCHAR(150) NOT NULL,
  name_ar      VARCHAR(150) NULL,
  description  VARCHAR(255) NULL,
  qr_type      VARCHAR(20) NOT NULL,
  mode         ENUM('static','dynamic') NOT NULL DEFAULT 'static',
  data_json    LONGTEXT NULL,
  design_json  LONGTEXT NOT NULL,
  use_case     VARCHAR(40) NULL,
  is_system    TINYINT(1) NOT NULL DEFAULT 0,
  customer_id  INT UNSIGNED NULL,
  logo_asset_id INT UNSIGNED NULL,
  is_active    TINYINT(1) NOT NULL DEFAULT 1,
  created_by   INT UNSIGNED NULL,
  created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at   DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_qrt_code (code),
  KEY idx_qrt_customer (customer_id),
  CONSTRAINT fk_qrt_customer FOREIGN KEY (customer_id) REFERENCES customers (id) ON DELETE SET NULL,
  CONSTRAINT fk_qrt_logo FOREIGN KEY (logo_asset_id) REFERENCES qr_code_assets (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Lignes d'un lot
CREATE TABLE IF NOT EXISTS qr_code_bulk_records (
  id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  batch_id     INT UNSIGNED NOT NULL,
  row_no       INT UNSIGNED NOT NULL,
  label        VARCHAR(150) NULL,
  data_json    LONGTEXT NOT NULL,
  payload      TEXT NULL,
  payload_hash CHAR(64) NULL,
  status       ENUM('pending','valid','invalid','duplicate','generated','failed') NOT NULL DEFAULT 'pending',
  errors_json  TEXT NULL,
  qr_id        INT UNSIGNED NULL,
  verified     TINYINT(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (id),
  UNIQUE KEY uq_qrbr_row (batch_id, row_no),
  KEY idx_qrbr_hash (batch_id, payload_hash),
  CONSTRAINT fk_qrbr_batch FOREIGN KEY (batch_id) REFERENCES qr_code_bulk_batches (id) ON DELETE CASCADE,
  CONSTRAINT fk_qrbr_qr FOREIGN KEY (qr_id) REFERENCES qr_codes (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Réglages du module
CREATE TABLE IF NOT EXISTS qr_code_settings (
  setting_key   VARCHAR(60) NOT NULL,
  setting_value TEXT NULL,
  updated_by    INT UNSIGNED NULL,
  updated_at    DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (setting_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Journal d'activité
CREATE TABLE IF NOT EXISTS qr_code_activity_logs (
  id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  qr_id        INT UNSIGNED NULL,
  campaign_id  INT UNSIGNED NULL,
  batch_id     INT UNSIGNED NULL,
  action       VARCHAR(40) NOT NULL,
  details      TEXT NULL,
  user_id      INT UNSIGNED NULL,
  created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_qral_qr (qr_id, created_at),
  KEY idx_qral_campaign (campaign_id),
  KEY idx_qral_batch (batch_id),
  CONSTRAINT fk_qral_qr FOREIGN KEY (qr_id) REFERENCES qr_codes (id) ON DELETE CASCADE,
  CONSTRAINT fk_qral_campaign FOREIGN KEY (campaign_id) REFERENCES qr_code_campaigns (id) ON DELETE CASCADE,
  CONSTRAINT fk_qral_batch FOREIGN KEY (batch_id) REFERENCES qr_code_bulk_batches (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Numérotation, réglages, permissions
-- ---------------------------------------------------------------------
INSERT IGNORE INTO document_sequences (doc_type, label, prefix, format, padding, reset_policy) VALUES
('qr_code', 'QR code', 'QR', '{PREFIX}-{YYYY}-{SEQ}', 5, 'yearly'),
('qr_campaign', 'Campagne QR', 'QRC', '{PREFIX}-{YYYY}-{SEQ}', 4, 'yearly'),
('qr_bulk', 'Lot de QR codes', 'QRB', '{PREFIX}-{YYYY}-{SEQ}', 4, 'yearly');

INSERT IGNORE INTO qr_code_settings (setting_key, setting_value) VALUES
('public_base_url', ''),
('min_module_mm', '0.4'),
('scan_distance_cm', '30'),
('default_ecc', 'M'),
('default_size_mm', '30'),
('rate_limit_per_minute', '30'),
('scan_retention_days', '395'),
('blocked_domains', ''),
('max_bulk_rows', '5000'),
('logo_max_kb', '2048'),
('document_max_kb', '10240'),
('trust_country_header', '0');

INSERT IGNORE INTO permissions (code, module, name) VALUES
('qr.view', 'qr', 'Voir les QR codes, le tableau de bord et les modèles'),
('qr.create', 'qr', 'Créer et dupliquer des QR codes'),
('qr.edit', 'qr', 'Modifier le contenu et le design des QR codes'),
('qr.delete', 'qr', 'Archiver ou supprimer des QR codes'),
('qr.dynamic.manage', 'qr', 'Gérer les QR dynamiques : destination, activation, expiration, mot de passe'),
('qr.campaigns.manage', 'qr', 'Gérer les campagnes QR'),
('qr.bulk', 'qr', 'Générer des QR codes en masse (CSV, Excel, POS)'),
('qr.templates.manage', 'qr', 'Gérer la bibliothèque de modèles QR'),
('qr.analytics.view', 'qr', 'Voir les statistiques de scans'),
('qr.export', 'qr', 'Exporter les QR codes (SVG, PNG, PDF, planches, ZIP)'),
('qr.production', 'qr', 'Lier les QR aux produits, clients, commandes et envoyer en production'),
('qr.settings', 'qr', 'Modifier les réglages du module QR');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON p.module = 'qr' WHERE r.code IN ('admin', 'manager');
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON p.code IN ('qr.view', 'qr.create', 'qr.edit', 'qr.dynamic.manage', 'qr.campaigns.manage', 'qr.bulk',
  'qr.templates.manage', 'qr.analytics.view', 'qr.export', 'qr.production') WHERE r.code = 'designer';
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON p.code IN ('qr.view', 'qr.export') WHERE r.code = 'production';
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON p.code IN ('qr.view', 'qr.create') WHERE r.code = 'cashier';
