-- =====================================================================
-- HO CREATIVE — Smart Numbering & Serial Designer Pro
-- Données variables (VDP), numérotation sécurisée, QR / codes-barres, imposition, découpe, vérification.
-- Réutilise : utilisateurs, rôles, clients, produits, papiers de l'imposition (imposition_papers),
-- profil société (paramètres « Entreprise »), séquences de documents.
-- =====================================================================

-- Types de produits (tickets, cartes, bons…) avec leurs valeurs par défaut
CREATE TABLE IF NOT EXISTS serial_products (
  id                  INT UNSIGNED NOT NULL AUTO_INCREMENT,
  code                VARCHAR(40)  NOT NULL,
  name                VARCHAR(120) NOT NULL,
  name_ar             VARCHAR(120) NULL,
  icon                VARCHAR(40)  NOT NULL DEFAULT 'bi-ticket-perforated',
  width_mm            DECIMAL(7,2) NOT NULL DEFAULT 85.60,
  height_mm           DECIMAL(7,2) NOT NULL DEFAULT 53.98,
  bleed_mm            DECIMAL(5,2) NOT NULL DEFAULT 2.00,
  double_sided        TINYINT(1)   NOT NULL DEFAULT 0,
  default_template_id INT UNSIGNED NULL,
  default_series_id   INT UNSIGNED NULL,
  settings            TEXT         NULL COMMENT 'JSON : papier, finition, vérification par défaut',
  is_system           TINYINT(1)   NOT NULL DEFAULT 0,
  is_active           TINYINT(1)   NOT NULL DEFAULT 1,
  created_at          DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at          DATETIME     NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_serial_product_code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS serial_templates (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  product_id    INT UNSIGNED NULL,
  name          VARCHAR(150) NOT NULL,
  preset        VARCHAR(40)  NULL,
  width_mm      DECIMAL(7,2) NOT NULL,
  height_mm     DECIMAL(7,2) NOT NULL,
  settings      MEDIUMTEXT   NULL COMMENT 'JSON : fond perdu, zone de sécurité, recto / verso, souche, coins, faces',
  version       INT UNSIGNED NOT NULL DEFAULT 1,
  is_default    TINYINT(1)   NOT NULL DEFAULT 0,
  is_archived   TINYINT(1)   NOT NULL DEFAULT 0,
  created_by    INT UNSIGNED NULL,
  updated_by    INT UNSIGNED NULL,
  created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at    DATETIME     NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_serial_tpl_product (product_id, is_archived),
  CONSTRAINT fk_serial_tpl_product FOREIGN KEY (product_id) REFERENCES serial_products (id) ON DELETE SET NULL,
  CONSTRAINT fk_serial_tpl_creator FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL,
  CONSTRAINT fk_serial_tpl_editor FOREIGN KEY (updated_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Éléments de mise en page (JSON structuré), par face : 1 = recto, 2 = verso
CREATE TABLE IF NOT EXISTS serial_template_elements (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  template_id   INT UNSIGNED NOT NULL,
  side          TINYINT UNSIGNED NOT NULL DEFAULT 1,
  sort_order    SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  element_key   VARCHAR(24)  NOT NULL,
  type          VARCHAR(20)  NOT NULL,
  data          TEXT         NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_serial_el (template_id, side, element_key),
  KEY idx_serial_el_order (template_id, side, sort_order),
  CONSTRAINT chk_serial_el_side CHECK (side IN (1, 2)),
  CONSTRAINT fk_serial_el_tpl FOREIGN KEY (template_id) REFERENCES serial_templates (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Champs dynamiques d'un modèle ({field.cle})
CREATE TABLE IF NOT EXISTS serial_dynamic_fields (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  template_id   INT UNSIGNED NOT NULL,
  field_key     VARCHAR(40)  NOT NULL,
  label         VARCHAR(80)  NOT NULL,
  label_ar      VARCHAR(80)  NULL,
  field_type    ENUM('text','number','date','money') NOT NULL DEFAULT 'text',
  default_value VARCHAR(255) NULL,
  sample_value  VARCHAR(255) NULL,
  is_required   TINYINT(1)   NOT NULL DEFAULT 0,
  sort_order    SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (id),
  UNIQUE KEY uq_serial_field (template_id, field_key),
  CONSTRAINT fk_serial_field_tpl FOREIGN KEY (template_id) REFERENCES serial_templates (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS serial_numbering_series (
  id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  name           VARCHAR(120) NOT NULL,
  product_id     INT UNSIGNED NULL,
  mode           ENUM('sequential','random') NOT NULL DEFAULT 'sequential',
  pattern        VARCHAR(120) NOT NULL DEFAULT '{prefix}{n}{suffix}',
  prefix         VARCHAR(40)  NOT NULL DEFAULT '',
  suffix         VARCHAR(40)  NOT NULL DEFAULT '',
  separator_char VARCHAR(5)   NOT NULL DEFAULT '-',
  digits         TINYINT UNSIGNED NOT NULL DEFAULT 6,
  zero_pad       TINYINT(1)   NOT NULL DEFAULT 1,
  num_format     ENUM('numeric','alpha','base36') NOT NULL DEFAULT 'numeric',
  step           INT UNSIGNED NOT NULL DEFAULT 1,
  start_number   BIGINT UNSIGNED NOT NULL DEFAULT 1,
  end_number     BIGINT UNSIGNED NULL COMMENT 'dernier numéro autorisé (NULL = illimité)',
  next_number    BIGINT UNSIGNED NOT NULL DEFAULT 1 COMMENT 'jamais diminué : aucun numéro réattribué',
  random_length  TINYINT UNSIGNED NOT NULL DEFAULT 8,
  charset        ENUM('numeric','alpha','alnum','safe') NOT NULL DEFAULT 'safe',
  is_active      TINYINT(1)   NOT NULL DEFAULT 1,
  created_by     INT UNSIGNED NULL,
  created_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at     DATETIME     NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_serial_series_product (product_id, is_active),
  CONSTRAINT fk_serial_series_product FOREIGN KEY (product_id) REFERENCES serial_products (id) ON DELETE SET NULL,
  CONSTRAINT fk_serial_series_creator FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Fichiers importés (Excel / CSV) ou listes constituées depuis les clients, produits ou la saisie manuelle
CREATE TABLE IF NOT EXISTS serial_import_batches (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  name          VARCHAR(150) NOT NULL,
  source        ENUM('xlsx','csv','customers','products','manual') NOT NULL,
  original_name VARCHAR(200) NULL,
  headers       TEXT         NOT NULL COMMENT 'JSON : colonnes',
  mapping       TEXT         NULL COMMENT 'JSON : colonne => champ dynamique',
  template_id   INT UNSIGNED NULL,
  row_count     INT UNSIGNED NOT NULL DEFAULT 0,
  created_by    INT UNSIGNED NULL,
  created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at    DATETIME     NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_serial_import_date (created_at),
  CONSTRAINT fk_serial_import_tpl FOREIGN KEY (template_id) REFERENCES serial_templates (id) ON DELETE SET NULL,
  CONSTRAINT fk_serial_import_user FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS serial_import_rows (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  import_id     INT UNSIGNED NOT NULL,
  row_no        INT UNSIGNED NOT NULL,
  data          TEXT         NOT NULL COMMENT 'JSON : valeurs dans l''ordre des colonnes',
  customer_id   INT UNSIGNED NULL,
  product_id    INT UNSIGNED NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_serial_import_row (import_id, row_no),
  CONSTRAINT fk_serial_row_import FOREIGN KEY (import_id) REFERENCES serial_import_batches (id) ON DELETE CASCADE,
  CONSTRAINT fk_serial_row_customer FOREIGN KEY (customer_id) REFERENCES customers (id) ON DELETE SET NULL,
  CONSTRAINT fk_serial_row_product FOREIGN KEY (product_id) REFERENCES products (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Lots de production
CREATE TABLE IF NOT EXISTS serial_production_batches (
  id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
  number           VARCHAR(30)  NOT NULL,
  name             VARCHAR(150) NOT NULL,
  product_id       INT UNSIGNED NULL,
  template_id      INT UNSIGNED NULL,
  template_version INT UNSIGNED NOT NULL DEFAULT 1,
  template_snapshot MEDIUMTEXT  NOT NULL COMMENT 'modèle figé au lancement : une réimpression reste identique',
  series_id        INT UNSIGNED NOT NULL,
  quantity         INT UNSIGNED NOT NULL,
  data_source      ENUM('none','import','customers','products','manual') NOT NULL DEFAULT 'none',
  import_id        INT UNSIGNED NULL,
  customer_id      INT UNSIGNED NULL COMMENT 'client commanditaire',
  options          MEDIUMTEXT   NOT NULL COMMENT 'JSON : imposition, finition, recto / verso, export, vérification',
  status           ENUM('queued','running','paused','completed','failed','cancelled') NOT NULL DEFAULT 'queued',
  phase            ENUM('records','render','validate','done') NOT NULL DEFAULT 'records',
  records_done     INT UNSIGNED NOT NULL DEFAULT 0,
  parts_total      INT UNSIGNED NOT NULL DEFAULT 0,
  parts_done       INT UNSIGNED NOT NULL DEFAULT 0,
  sheets           INT UNSIGNED NOT NULL DEFAULT 0,
  per_sheet        INT UNSIGNED NOT NULL DEFAULT 0,
  pages            INT UNSIGNED NOT NULL DEFAULT 0,
  validation       MEDIUMTEXT   NULL COMMENT 'JSON : contrôles du PDF avant production',
  validated        TINYINT(1)   NOT NULL DEFAULT 0,
  files            TEXT         NULL COMMENT 'JSON : fichiers produits',
  last_error       VARCHAR(500) NULL,
  regenerations    INT UNSIGNED NOT NULL DEFAULT 0,
  created_by       INT UNSIGNED NULL,
  created_at       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at       DATETIME     NULL ON UPDATE CURRENT_TIMESTAMP,
  started_at       DATETIME     NULL,
  paused_at        DATETIME     NULL,
  completed_at     DATETIME     NULL,
  cancelled_at     DATETIME     NULL,
  printed_at       DATETIME     NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_serial_batch_number (number),
  KEY idx_serial_batch_status (status, updated_at),
  CONSTRAINT fk_serial_batch_product FOREIGN KEY (product_id) REFERENCES serial_products (id) ON DELETE SET NULL,
  CONSTRAINT fk_serial_batch_tpl FOREIGN KEY (template_id) REFERENCES serial_templates (id) ON DELETE SET NULL,
  CONSTRAINT fk_serial_batch_series FOREIGN KEY (series_id) REFERENCES serial_numbering_series (id),
  CONSTRAINT fk_serial_batch_import FOREIGN KEY (import_id) REFERENCES serial_import_batches (id) ON DELETE SET NULL,
  CONSTRAINT fk_serial_batch_customer FOREIGN KEY (customer_id) REFERENCES customers (id) ON DELETE SET NULL,
  CONSTRAINT fk_serial_batch_user FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Plages de numéros réservées (sous verrou) : un numéro réservé n'est jamais rendu ni réattribué
CREATE TABLE IF NOT EXISTS serial_number_allocations (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  series_id     INT UNSIGNED NOT NULL,
  batch_id      INT UNSIGNED NULL,
  first_number  BIGINT UNSIGNED NOT NULL,
  last_number   BIGINT UNSIGNED NOT NULL,
  step          INT UNSIGNED NOT NULL DEFAULT 1,
  quantity      INT UNSIGNED NOT NULL,
  used_count    INT UNSIGNED NOT NULL DEFAULT 0,
  status        ENUM('reserved','used','partial','void') NOT NULL DEFAULT 'reserved',
  void_count    INT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'numéros réservés jamais utilisés (lot annulé)',
  note          VARCHAR(255) NULL,
  created_by    INT UNSIGNED NULL,
  created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at    DATETIME     NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_serial_alloc_start (series_id, first_number),
  KEY idx_serial_alloc_batch (batch_id),
  CONSTRAINT fk_serial_alloc_series FOREIGN KEY (series_id) REFERENCES serial_numbering_series (id),
  CONSTRAINT fk_serial_alloc_batch FOREIGN KEY (batch_id) REFERENCES serial_production_batches (id) ON DELETE SET NULL,
  CONSTRAINT fk_serial_alloc_user FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Un enregistrement par copie produite : numéro unique dans la série, jeton de vérification unique
CREATE TABLE IF NOT EXISTS serial_generated_records (
  id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  batch_id       INT UNSIGNED NOT NULL,
  series_id      INT UNSIGNED NOT NULL,
  seq            INT UNSIGNED NOT NULL COMMENT 'rang dans le lot (1…quantité)',
  number_value   BIGINT UNSIGNED NOT NULL,
  serial         VARCHAR(80)  NOT NULL,
  token          CHAR(24)     NOT NULL,
  data           TEXT         NULL COMMENT 'JSON : données variables',
  customer_id    INT UNSIGNED NULL,
  product_id     INT UNSIGNED NULL,
  expires_on     DATE         NULL,
  status         ENUM('generated','printed','active','used','redeemed','expired','cancelled') NOT NULL DEFAULT 'generated',
  status_at      DATETIME     NULL,
  status_by      INT UNSIGNED NULL,
  sheet_no       INT UNSIGNED NULL,
  slot_no        SMALLINT UNSIGNED NULL,
  use_count      INT UNSIGNED NOT NULL DEFAULT 0,
  created_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_serial_record_serial (series_id, serial),
  UNIQUE KEY uq_serial_record_token (token),
  UNIQUE KEY uq_serial_record_seq (batch_id, seq),
  KEY idx_serial_record_value (series_id, number_value),
  KEY idx_serial_record_status (status),
  KEY idx_serial_record_serial (serial),
  CONSTRAINT fk_serial_record_batch FOREIGN KEY (batch_id) REFERENCES serial_production_batches (id) ON DELETE CASCADE,
  CONSTRAINT fk_serial_record_series FOREIGN KEY (series_id) REFERENCES serial_numbering_series (id),
  CONSTRAINT fk_serial_record_customer FOREIGN KEY (customer_id) REFERENCES customers (id) ON DELETE SET NULL,
  CONSTRAINT fk_serial_record_product FOREIGN KEY (product_id) REFERENCES products (id) ON DELETE SET NULL,
  CONSTRAINT fk_serial_record_user FOREIGN KEY (status_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Contenu exact de chaque QR code imprimé (recherche par contenu scanné)
CREATE TABLE IF NOT EXISTS serial_qr_codes (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  record_id     INT UNSIGNED NOT NULL,
  element_key   VARCHAR(24)  NOT NULL,
  payload       VARCHAR(1000) NOT NULL,
  payload_hash  CHAR(40)     NOT NULL,
  ecc           CHAR(1)      NOT NULL DEFAULT 'M',
  modules       SMALLINT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'taille de la matrice',
  PRIMARY KEY (id),
  UNIQUE KEY uq_serial_qr (record_id, element_key),
  KEY idx_serial_qr_hash (payload_hash),
  CONSTRAINT fk_serial_qr_record FOREIGN KEY (record_id) REFERENCES serial_generated_records (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Valeur exacte de chaque code-barres imprimé (clé de contrôle comprise)
CREATE TABLE IF NOT EXISTS serial_barcode_records (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  record_id     INT UNSIGNED NOT NULL,
  element_key   VARCHAR(24)  NOT NULL,
  symbology     VARCHAR(12)  NOT NULL,
  value         VARCHAR(100) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_serial_bc (record_id, element_key),
  KEY idx_serial_bc_value (value),
  CONSTRAINT fk_serial_bc_record FOREIGN KEY (record_id) REFERENCES serial_generated_records (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Feuilles produites : quels enregistrements dans quels emplacements
CREATE TABLE IF NOT EXISTS serial_print_sheets (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  batch_id      INT UNSIGNED NOT NULL,
  sheet_no      INT UNSIGNED NOT NULL,
  part_no       INT UNSIGNED NOT NULL DEFAULT 1,
  copies        SMALLINT UNSIGNED NOT NULL,
  first_seq     INT UNSIGNED NULL,
  last_seq      INT UNSIGNED NULL,
  slots         TEXT         NOT NULL COMMENT 'JSON : rang (seq) de chaque emplacement, null = vide',
  PRIMARY KEY (id),
  UNIQUE KEY uq_serial_sheet (batch_id, sheet_no),
  CONSTRAINT fk_serial_sheet_batch FOREIGN KEY (batch_id) REFERENCES serial_production_batches (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS serial_verification_logs (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  record_id     INT UNSIGNED NULL,
  query         VARCHAR(200) NULL,
  action        ENUM('lookup','activate','use','redeem','expire','cancel','reactivate') NOT NULL DEFAULT 'lookup',
  result        ENUM('ok','refused','not_found','expired','already_used','cancelled','invalid') NOT NULL,
  channel       ENUM('public','staff','scan') NOT NULL DEFAULT 'staff',
  message       VARCHAR(255) NULL,
  user_id       INT UNSIGNED NULL,
  ip            VARCHAR(45)  NULL,
  created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_serial_vlog_record (record_id, created_at),
  KEY idx_serial_vlog_date (created_at),
  CONSTRAINT fk_serial_vlog_record FOREIGN KEY (record_id) REFERENCES serial_generated_records (id) ON DELETE CASCADE,
  CONSTRAINT fk_serial_vlog_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS serial_print_history (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  batch_id      INT UNSIGNED NULL,
  record_id     INT UNSIGNED NULL,
  action        ENUM('download','print','individual','record_pdf','cutlines','svg','approve','regenerate','records_csv') NOT NULL,
  file_name     VARCHAR(200) NULL,
  pages         INT UNSIGNED NOT NULL DEFAULT 0,
  note          VARCHAR(255) NULL,
  user_id       INT UNSIGNED NULL,
  created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_serial_ph_batch (batch_id, created_at),
  CONSTRAINT fk_serial_ph_batch FOREIGN KEY (batch_id) REFERENCES serial_production_batches (id) ON DELETE CASCADE,
  CONSTRAINT fk_serial_ph_record FOREIGN KEY (record_id) REFERENCES serial_generated_records (id) ON DELETE SET NULL,
  CONSTRAINT fk_serial_ph_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Types de produits par défaut
-- ---------------------------------------------------------------------
INSERT IGNORE INTO serial_products (code, name, name_ar, icon, width_mm, height_mm, bleed_mm, double_sided, is_system) VALUES
('raffle',     'Tickets de tombola',          'تذاكر اليانصيب',        'bi-ticket-perforated', 150.00, 55.00, 2.00, 0, 1),
('event',      'Tickets d''événement',        'تذاكر الحفلات',         'bi-ticket',            180.00, 60.00, 2.00, 0, 1),
('admission',  'Tickets d''entrée',           'تذاكر الدخول',          'bi-door-open',         120.00, 50.00, 2.00, 0, 1),
('membership', 'Cartes de membre',            'بطاقات العضوية',        'bi-person-badge',       85.60, 53.98, 2.00, 1, 1),
('loyalty',    'Cartes de fidélité',          'بطاقات الوفاء',          'bi-heart',              85.60, 53.98, 2.00, 1, 1),
('warranty',   'Cartes de garantie',          'بطاقات الضمان',          'bi-shield-check',      105.00, 74.00, 2.00, 1, 1),
('coupon',     'Coupons de réduction',        'قسائم التخفيض',          'bi-percent',            99.00, 50.00, 2.00, 0, 1),
('voucher',    'Bons cadeaux',                'قسائم الهدايا',          'bi-gift',              210.00, 99.00, 3.00, 0, 1),
('parking',    'Tickets de parking',          'تذاكر المرآب',           'bi-p-square',           80.00, 50.00, 2.00, 0, 1),
('receipt',    'Reçus numérotés',             'وصولات مرقمة',           'bi-receipt',           105.00, 148.00, 2.00, 0, 1),
('serial_label','Étiquettes numéro de série', 'ملصقات الأرقام التسلسلية','bi-upc',              40.00, 20.00, 1.00, 0, 1),
('product_id', 'Cartes d''identification produit','بطاقات تعريف المنتج',  'bi-tag',               70.00, 40.00, 2.00, 0, 1),
('custom',     'Documents numérotés',         'وثائق مرقمة',            'bi-file-earmark-text', 148.00, 105.00, 2.00, 0, 1);

INSERT IGNORE INTO document_sequences (doc_type, label, prefix, format, padding, reset_policy) VALUES
('serial_batch', 'Lot de production numérotée', 'SER', '{PREFIX}-{YYYY}-{SEQ}', 4, 'yearly');

-- ---------------------------------------------------------------------
-- Permissions et réglages
-- ---------------------------------------------------------------------
INSERT IGNORE INTO permissions (code, module, name) VALUES
('serial.view', 'serial', 'Voir la production numérotée (lots, numéros, historique)'),
('serial.design', 'serial', 'Créer et modifier les modèles de tickets et cartes'),
('serial.generate', 'serial', 'Importer des données, lancer, suspendre et annuler des lots, exporter les PDF'),
('serial.verify', 'serial', 'Vérifier les numéros et changer leur statut (utilisé, échangé…)'),
('serial.settings', 'serial', 'Types de produits, séries de numérotation et réglages');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON p.module = 'serial' WHERE r.code IN ('admin', 'manager');
-- Rôles qui ont accès au point de vente : vérification des tickets à l'entrée / à l'encaissement
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT DISTINCT rp.role_id, p.id FROM role_permissions rp
JOIN permissions pa ON pa.id = rp.permission_id AND pa.code = 'pos.access'
JOIN permissions p ON p.code IN ('serial.view', 'serial.verify');
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON p.code IN ('serial.view', 'serial.design') WHERE r.code = 'designer';
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON p.code IN ('serial.view', 'serial.generate') WHERE r.code = 'production';

INSERT IGNORE INTO settings (setting_group, setting_key, setting_value, value_type) VALUES
('serial', 'serial_verify_base_url', '', 'string'),
('serial', 'serial_sheets_per_file', '50', 'int'),
('serial', 'serial_tick_seconds', '4', 'int'),
('serial', 'serial_max_quantity', '100000', 'int'),
('serial', 'serial_individual_max', '2000', 'int'),
('serial', 'serial_default_paper_id', '', 'string'),
('serial', 'serial_public_verify', '1', 'bool'),
('serial', 'serial_qr_ecc', 'M', 'string');
