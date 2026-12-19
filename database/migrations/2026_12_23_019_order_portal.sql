-- =====================================================================
-- HO CREATIVE — Smart Order Portal Pro (espace client en ligne)
-- Comptes clients, catalogue en ligne, configurateur, demandes de commande,
-- fichiers clients, suivi, paiements déclarés, notifications.
-- Réutilise : customers, products (prix POS), quotations (devis), sales_orders,
-- production_orders, invoices, payments, deliveries, client_proofs, customer_emails,
-- wa_automations, notifications, document_sequences. Aucune table existante n'est modifiée.
-- =====================================================================

-- Comptes du portail : un compte = un client POS (pas de doublon de fiche client)
CREATE TABLE IF NOT EXISTS portal_customers (
  id                  INT UNSIGNED NOT NULL AUTO_INCREMENT,
  customer_id         INT UNSIGNED NOT NULL,
  email               VARCHAR(190) NOT NULL,
  password_hash       VARCHAR(255) NULL COMMENT 'NULL tant que l''invitation n''est pas acceptée',
  lang                CHAR(2) NOT NULL DEFAULT 'fr',
  status              ENUM('pending','active','disabled') NOT NULL DEFAULT 'pending',
  email_verified_at   DATETIME NULL,
  verify_token_hash   CHAR(64) NULL,
  verify_expires_at   DATETIME NULL,
  reset_token_hash    CHAR(64) NULL,
  reset_expires_at    DATETIME NULL,
  notify_email        TINYINT(1) NOT NULL DEFAULT 1,
  notify_whatsapp     TINYINT(1) NOT NULL DEFAULT 1,
  notify_inapp        TINYINT(1) NOT NULL DEFAULT 1,
  failed_logins       SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  locked_until        DATETIME NULL,
  last_login_at       DATETIME NULL,
  invited_by          INT UNSIGNED NULL,
  created_at          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at          DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_pc_email (email),
  UNIQUE KEY uq_pc_customer (customer_id),
  KEY idx_pc_verify (verify_token_hash),
  KEY idx_pc_reset (reset_token_hash),
  CONSTRAINT fk_op_pc_customer FOREIGN KEY (customer_id) REFERENCES customers (id) ON DELETE CASCADE,
  CONSTRAINT fk_op_pc_invited FOREIGN KEY (invited_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS portal_customer_sessions (
  id                  INT UNSIGNED NOT NULL AUTO_INCREMENT,
  portal_customer_id  INT UNSIGNED NOT NULL,
  session_hash        CHAR(64) NOT NULL,
  ip_address          VARCHAR(45) NULL,
  user_agent          VARCHAR(255) NULL,
  created_at          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  last_seen_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  revoked_at          DATETIME NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_pcs_hash (session_hash),
  KEY idx_pcs_customer (portal_customer_id, revoked_at),
  CONSTRAINT fk_op_pcs_pc FOREIGN KEY (portal_customer_id) REFERENCES portal_customers (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS portal_addresses (
  id                  INT UNSIGNED NOT NULL AUTO_INCREMENT,
  portal_customer_id  INT UNSIGNED NOT NULL,
  label               VARCHAR(60) NOT NULL DEFAULT 'Adresse',
  recipient           VARCHAR(120) NOT NULL,
  phone               VARCHAR(30) NOT NULL,
  address             VARCHAR(255) NOT NULL,
  city                VARCHAR(80) NOT NULL,
  instructions        VARCHAR(255) NULL,
  is_default          TINYINT(1) NOT NULL DEFAULT 0,
  created_at          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_pa_customer (portal_customer_id),
  CONSTRAINT fk_op_pa_pc FOREIGN KEY (portal_customer_id) REFERENCES portal_customers (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Catalogue en ligne (vitrine) : les prix viennent du POS quand le produit y est lié
CREATE TABLE IF NOT EXISTS portal_categories (
  id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  slug         VARCHAR(80) NOT NULL,
  name_fr      VARCHAR(120) NOT NULL,
  name_ar      VARCHAR(120) NULL,
  description_fr VARCHAR(500) NULL,
  description_ar VARCHAR(500) NULL,
  icon         VARCHAR(40) NOT NULL DEFAULT 'bi-grid',
  image        VARCHAR(190) NULL,
  sort_order   INT NOT NULL DEFAULT 0,
  is_active    TINYINT(1) NOT NULL DEFAULT 1,
  created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_pcat_slug (slug),
  KEY idx_pcat_sort (is_active, sort_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS portal_products (
  id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
  category_id      INT UNSIGNED NOT NULL,
  product_id       INT UNSIGNED NULL COMMENT 'produit POS : prix, TVA et remises client du POS',
  slug             VARCHAR(100) NOT NULL,
  name_fr          VARCHAR(150) NOT NULL,
  name_ar          VARCHAR(150) NULL,
  summary_fr       VARCHAR(255) NULL,
  summary_ar       VARCHAR(255) NULL,
  description_fr   TEXT NULL,
  description_ar   TEXT NULL,
  images           TEXT NULL COMMENT 'JSON : chemins d''images publiques (assets/)',
  pricing_mode     ENUM('auto','quote') NOT NULL DEFAULT 'auto' COMMENT 'quote = sur devis uniquement',
  price_basis      ENUM('unit','m2') NOT NULL DEFAULT 'unit',
  base_price       DECIMAL(12,2) NOT NULL DEFAULT 0 COMMENT 'HT, utilisé si aucun produit POS lié',
  tax_rate         DECIMAL(5,2) NOT NULL DEFAULT 20.00 COMMENT 'utilisé si aucun produit POS lié',
  has_dimensions   TINYINT(1) NOT NULL DEFAULT 0,
  min_width_cm     DECIMAL(8,1) NULL,
  max_width_cm     DECIMAL(8,1) NULL,
  min_height_cm    DECIMAL(8,1) NULL,
  max_height_cm    DECIMAL(8,1) NULL,
  min_qty          INT UNSIGNED NOT NULL DEFAULT 1,
  qty_step         INT UNSIGNED NOT NULL DEFAULT 1,
  production_days  SMALLINT UNSIGNED NOT NULL DEFAULT 3,
  artwork_specs_fr VARCHAR(500) NULL,
  artwork_specs_ar VARCHAR(500) NULL,
  requires_artwork TINYINT(1) NOT NULL DEFAULT 1,
  requires_proof   TINYINT(1) NOT NULL DEFAULT 1 COMMENT 'production bloquée sans BAT approuvé',
  preflight_profile_id INT UNSIGNED NULL,
  is_featured      TINYINT(1) NOT NULL DEFAULT 0,
  sort_order       INT NOT NULL DEFAULT 0,
  is_active        TINYINT(1) NOT NULL DEFAULT 1,
  created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at       DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_pp_slug (slug),
  KEY idx_pp_cat (category_id, is_active, sort_order),
  KEY idx_pp_product (product_id),
  CONSTRAINT fk_op_pp_cat FOREIGN KEY (category_id) REFERENCES portal_categories (id) ON DELETE RESTRICT,
  CONSTRAINT fk_op_pp_product FOREIGN KEY (product_id) REFERENCES products (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Configurateur : champs par produit (constructeur de formulaire sans code)
CREATE TABLE IF NOT EXISTS portal_configurator_fields (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  portal_product_id INT UNSIGNED NOT NULL,
  code          VARCHAR(40) NOT NULL,
  label_fr      VARCHAR(120) NOT NULL,
  label_ar      VARCHAR(120) NULL,
  field_type    ENUM('select','radio','checkbox','number','text','textarea') NOT NULL DEFAULT 'select',
  is_required   TINYINT(1) NOT NULL DEFAULT 0,
  help_fr       VARCHAR(255) NULL,
  help_ar       VARCHAR(255) NULL,
  min_value     DECIMAL(12,2) NULL,
  max_value     DECIMAL(12,2) NULL,
  sort_order    INT NOT NULL DEFAULT 0,
  is_active     TINYINT(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (id),
  UNIQUE KEY uq_pcf_code (portal_product_id, code),
  CONSTRAINT fk_op_pcf_pp FOREIGN KEY (portal_product_id) REFERENCES portal_products (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Choix d'un champ et leur effet sur le prix estimé
CREATE TABLE IF NOT EXISTS portal_product_options (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  field_id      INT UNSIGNED NOT NULL,
  label_fr      VARCHAR(120) NOT NULL,
  label_ar      VARCHAR(120) NULL,
  price_mode    ENUM('none','fixed','per_unit','per_m2','percent') NOT NULL DEFAULT 'none',
  price_value   DECIMAL(12,2) NOT NULL DEFAULT 0,
  is_default    TINYINT(1) NOT NULL DEFAULT 0,
  sort_order    INT NOT NULL DEFAULT 0,
  is_active     TINYINT(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (id),
  KEY idx_ppo_field (field_id, sort_order),
  CONSTRAINT fk_op_ppo_field FOREIGN KEY (field_id) REFERENCES portal_configurator_fields (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Demandes de commande en ligne : enveloppe autour du devis / bon de commande / OF du POS
CREATE TABLE IF NOT EXISTS portal_order_requests (
  id                  INT UNSIGNED NOT NULL AUTO_INCREMENT,
  number              VARCHAR(40) NOT NULL,
  tracking_token      CHAR(32) NOT NULL,
  portal_customer_id  INT UNSIGNED NOT NULL,
  customer_id         INT UNSIGNED NOT NULL,
  status              ENUM('submitted','awaiting_quote','quote_sent','awaiting_approval','awaiting_deposit','confirmed','design','proof_sent','awaiting_proof','approved_production','production','quality_control','ready','out_for_delivery','completed','cancelled') NOT NULL DEFAULT 'submitted',
  title               VARCHAR(190) NOT NULL,
  customer_notes      TEXT NULL,
  internal_notes      TEXT NULL,
  needs_design        TINYINT(1) NOT NULL DEFAULT 0,
  requires_proof      TINYINT(1) NOT NULL DEFAULT 0,
  estimate_ht         DECIMAL(15,2) NOT NULL DEFAULT 0,
  estimate_tax        DECIMAL(15,2) NOT NULL DEFAULT 0,
  estimate_ttc        DECIMAL(15,2) NOT NULL DEFAULT 0,
  quotation_id        INT UNSIGNED NULL,
  sales_order_id      INT UNSIGNED NULL,
  production_order_id INT UNSIGNED NULL,
  delivery_id         INT UNSIGNED NULL,
  deposit_required    DECIMAL(15,2) NOT NULL DEFAULT 0,
  delivery_mode       ENUM('pickup','local','city') NOT NULL DEFAULT 'pickup',
  delivery_fee        DECIMAL(12,2) NOT NULL DEFAULT 0,
  recipient           VARCHAR(120) NULL,
  recipient_phone     VARCHAR(30) NULL,
  delivery_address    VARCHAR(255) NULL,
  delivery_city       VARCHAR(80) NULL,
  delivery_instructions VARCHAR(255) NULL,
  delivery_status     ENUM('none','preparing','shipped','delivered','failed') NOT NULL DEFAULT 'none',
  carrier             VARCHAR(80) NULL,
  carrier_reference   VARCHAR(80) NULL,
  desired_date        DATE NULL,
  assigned_to         INT UNSIGNED NULL,
  quote_viewed_at     DATETIME NULL,
  quote_decided_at    DATETIME NULL,
  quote_reminded_at   DATETIME NULL,
  cancel_reason       VARCHAR(255) NULL,
  ip_address          VARCHAR(45) NULL,
  created_at          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at          DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_por_number (number),
  UNIQUE KEY uq_por_token (tracking_token),
  UNIQUE KEY uq_por_quotation (quotation_id),
  UNIQUE KEY uq_por_sales_order (sales_order_id),
  KEY idx_por_status (status, created_at),
  KEY idx_por_pc (portal_customer_id, created_at),
  KEY idx_por_customer (customer_id),
  KEY idx_por_production (production_order_id),
  CONSTRAINT fk_op_por_pc FOREIGN KEY (portal_customer_id) REFERENCES portal_customers (id) ON DELETE RESTRICT,
  CONSTRAINT fk_op_por_customer FOREIGN KEY (customer_id) REFERENCES customers (id) ON DELETE RESTRICT,
  CONSTRAINT fk_op_por_quotation FOREIGN KEY (quotation_id) REFERENCES quotations (id) ON DELETE SET NULL,
  CONSTRAINT fk_op_por_so FOREIGN KEY (sales_order_id) REFERENCES sales_orders (id) ON DELETE SET NULL,
  CONSTRAINT fk_op_por_po FOREIGN KEY (production_order_id) REFERENCES production_orders (id) ON DELETE SET NULL,
  CONSTRAINT fk_op_por_delivery FOREIGN KEY (delivery_id) REFERENCES deliveries (id) ON DELETE SET NULL,
  CONSTRAINT fk_op_por_assigned FOREIGN KEY (assigned_to) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS portal_order_items (
  id                 INT UNSIGNED NOT NULL AUTO_INCREMENT,
  request_id         INT UNSIGNED NOT NULL,
  portal_product_id  INT UNSIGNED NULL,
  product_id         INT UNSIGNED NULL,
  label              VARCHAR(190) NOT NULL,
  quantity           INT UNSIGNED NOT NULL DEFAULT 1,
  width_cm           DECIMAL(8,1) NULL,
  height_cm          DECIMAL(8,1) NULL,
  base_unit_price    DECIMAL(12,2) NOT NULL DEFAULT 0,
  options_total      DECIMAL(12,2) NOT NULL DEFAULT 0,
  estimate_ht        DECIMAL(15,2) NOT NULL DEFAULT 0,
  tax_rate           DECIMAL(5,2) NOT NULL DEFAULT 0,
  is_quote_only      TINYINT(1) NOT NULL DEFAULT 0,
  instructions       TEXT NULL,
  sort_order         INT NOT NULL DEFAULT 0,
  PRIMARY KEY (id),
  KEY idx_poi_request (request_id),
  CONSTRAINT fk_op_poi_request FOREIGN KEY (request_id) REFERENCES portal_order_requests (id) ON DELETE CASCADE,
  CONSTRAINT fk_op_poi_pp FOREIGN KEY (portal_product_id) REFERENCES portal_products (id) ON DELETE SET NULL,
  CONSTRAINT fk_op_poi_product FOREIGN KEY (product_id) REFERENCES products (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Valeurs saisies dans le configurateur (copie figée : survit aux changements du catalogue)
CREATE TABLE IF NOT EXISTS portal_configurator_values (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  item_id     INT UNSIGNED NOT NULL,
  field_id    INT UNSIGNED NULL,
  option_id   INT UNSIGNED NULL,
  label       VARCHAR(120) NOT NULL,
  value_text  VARCHAR(500) NOT NULL,
  price_effect DECIMAL(12,2) NOT NULL DEFAULT 0,
  PRIMARY KEY (id),
  KEY idx_pcv_item (item_id),
  CONSTRAINT fk_op_pcv_item FOREIGN KEY (item_id) REFERENCES portal_order_items (id) ON DELETE CASCADE,
  CONSTRAINT fk_op_pcv_field FOREIGN KEY (field_id) REFERENCES portal_configurator_fields (id) ON DELETE SET NULL,
  CONSTRAINT fk_op_pcv_option FOREIGN KEY (option_id) REFERENCES portal_product_options (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Fichiers du client : stockage privé, jamais modifiés, versions successives
CREATE TABLE IF NOT EXISTS portal_order_files (
  id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  request_id     INT UNSIGNED NOT NULL,
  item_id        INT UNSIGNED NULL,
  replaces_id    INT UNSIGNED NULL,
  version_no     SMALLINT UNSIGNED NOT NULL DEFAULT 1,
  original_name  VARCHAR(200) NOT NULL,
  stored_name    VARCHAR(120) NOT NULL,
  file_type      VARCHAR(10) NOT NULL,
  mime_type      VARCHAR(100) NOT NULL,
  file_size      BIGINT UNSIGNED NOT NULL,
  sha256         CHAR(64) NOT NULL,
  width_px       INT UNSIGNED NULL,
  height_px      INT UNSIGNED NULL,
  dpi            INT UNSIGNED NULL,
  width_mm       DECIMAL(9,1) NULL,
  height_mm      DECIMAL(9,1) NULL,
  pages          SMALLINT UNSIGNED NULL,
  color_mode     VARCHAR(20) NULL,
  warnings       TEXT NULL COMMENT 'JSON [{code, level, text}]',
  customer_note  VARCHAR(500) NULL,
  designer_note  VARCHAR(500) NULL COMMENT 'interne, jamais montré au client',
  uploaded_by_customer TINYINT(1) NOT NULL DEFAULT 1,
  uploaded_by    INT UNSIGNED NULL,
  production_file_id INT UNSIGNED NULL,
  superseded_at  DATETIME NULL,
  created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_pof_stored (stored_name),
  KEY idx_pof_request (request_id, superseded_at),
  KEY idx_pof_item (item_id),
  CONSTRAINT fk_op_pof_request FOREIGN KEY (request_id) REFERENCES portal_order_requests (id) ON DELETE CASCADE,
  CONSTRAINT fk_op_pof_item FOREIGN KEY (item_id) REFERENCES portal_order_items (id) ON DELETE SET NULL,
  CONSTRAINT fk_op_pof_replaces FOREIGN KEY (replaces_id) REFERENCES portal_order_files (id) ON DELETE SET NULL,
  CONSTRAINT fk_op_pof_user FOREIGN KEY (uploaded_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS portal_order_status_history (
  id                 INT UNSIGNED NOT NULL AUTO_INCREMENT,
  request_id         INT UNSIGNED NOT NULL,
  from_status        VARCHAR(30) NULL,
  to_status          VARCHAR(30) NOT NULL,
  actor_type         ENUM('staff','customer','system') NOT NULL DEFAULT 'staff',
  user_id            INT UNSIGNED NULL,
  internal_note      VARCHAR(500) NULL,
  customer_message   VARCHAR(500) NULL,
  created_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_posh_request (request_id, id),
  CONSTRAINT fk_op_posh_request FOREIGN KEY (request_id) REFERENCES portal_order_requests (id) ON DELETE CASCADE,
  CONSTRAINT fk_op_posh_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Échanges client ↔ HO CREATIVE sur une demande
CREATE TABLE IF NOT EXISTS portal_messages (
  id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  request_id   INT UNSIGNED NOT NULL,
  author_type  ENUM('customer','staff') NOT NULL,
  user_id      INT UNSIGNED NULL,
  body         TEXT NOT NULL,
  read_at      DATETIME NULL,
  created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_pm_request (request_id, id),
  CONSTRAINT fk_op_pm_request FOREIGN KEY (request_id) REFERENCES portal_order_requests (id) ON DELETE CASCADE,
  CONSTRAINT fk_op_pm_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Paiements déclarés par le client : jamais confirmés sans vérification d'un employé
CREATE TABLE IF NOT EXISTS portal_payments (
  id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  request_id     INT UNSIGNED NOT NULL,
  customer_id    INT UNSIGNED NOT NULL,
  amount         DECIMAL(15,2) NOT NULL,
  method         ENUM('transfer','cash','card','cheque','online') NOT NULL DEFAULT 'transfer',
  reference      VARCHAR(100) NULL,
  proof_stored   VARCHAR(120) NULL,
  proof_name     VARCHAR(200) NULL,
  proof_mime     VARCHAR(100) NULL,
  status         ENUM('declared','confirmed','rejected') NOT NULL DEFAULT 'declared',
  source         ENUM('customer','staff','gateway') NOT NULL DEFAULT 'customer',
  payment_id     INT UNSIGNED NULL COMMENT 'paiement POS créé à la vérification',
  verified_by    INT UNSIGNED NULL,
  verified_at    DATETIME NULL,
  reject_reason  VARCHAR(255) NULL,
  customer_note  VARCHAR(500) NULL,
  created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_ppay_payment (payment_id),
  KEY idx_ppay_request (request_id, status),
  KEY idx_ppay_status (status, created_at),
  CONSTRAINT fk_op_ppay_request FOREIGN KEY (request_id) REFERENCES portal_order_requests (id) ON DELETE CASCADE,
  CONSTRAINT fk_op_ppay_customer FOREIGN KEY (customer_id) REFERENCES customers (id) ON DELETE RESTRICT,
  CONSTRAINT fk_op_ppay_payment FOREIGN KEY (payment_id) REFERENCES payments (id) ON DELETE SET NULL,
  CONSTRAINT fk_op_ppay_user FOREIGN KEY (verified_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Journal des notifications au client (une ligne par canal ; pas de doublon par clé)
CREATE TABLE IF NOT EXISTS portal_notifications (
  id                 INT UNSIGNED NOT NULL AUTO_INCREMENT,
  portal_customer_id INT UNSIGNED NOT NULL,
  request_id         INT UNSIGNED NULL,
  event              VARCHAR(40) NOT NULL,
  channel            ENUM('inapp','email','whatsapp') NOT NULL,
  dedup_key          VARCHAR(120) NOT NULL,
  title              VARCHAR(190) NOT NULL,
  body               TEXT NULL,
  status             ENUM('sent','queued','failed','skipped','covered') NOT NULL DEFAULT 'sent',
  result             VARCHAR(255) NULL,
  read_at            DATETIME NULL,
  created_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_pn_dedup (dedup_key, channel),
  KEY idx_pn_customer (portal_customer_id, channel, read_at),
  KEY idx_pn_request (request_id),
  CONSTRAINT fk_op_pn_pc FOREIGN KEY (portal_customer_id) REFERENCES portal_customers (id) ON DELETE CASCADE,
  CONSTRAINT fk_op_pn_request FOREIGN KEY (request_id) REFERENCES portal_order_requests (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Modèles de messages modifiables (français et darija marocaine)
CREATE TABLE IF NOT EXISTS portal_message_templates (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  event       VARCHAR(40) NOT NULL,
  lang        ENUM('fr','darija') NOT NULL,
  subject     VARCHAR(190) NOT NULL,
  body        TEXT NOT NULL,
  is_enabled  TINYINT(1) NOT NULL DEFAULT 1,
  updated_by  INT UNSIGNED NULL,
  updated_at  DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_pmt (event, lang),
  CONSTRAINT fk_op_pmt_user FOREIGN KEY (updated_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS portal_favorites (
  portal_customer_id INT UNSIGNED NOT NULL,
  portal_product_id  INT UNSIGNED NOT NULL,
  created_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (portal_customer_id, portal_product_id),
  CONSTRAINT fk_op_pf_pc FOREIGN KEY (portal_customer_id) REFERENCES portal_customers (id) ON DELETE CASCADE,
  CONSTRAINT fk_op_pf_pp FOREIGN KEY (portal_product_id) REFERENCES portal_products (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Journal d'activité du portail (sert aussi à limiter les tentatives par IP)
CREATE TABLE IF NOT EXISTS portal_activity_logs (
  id                 BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  portal_customer_id INT UNSIGNED NULL,
  request_id         INT UNSIGNED NULL,
  action             VARCHAR(40) NOT NULL,
  details            VARCHAR(500) NULL,
  ip_address         VARCHAR(45) NULL,
  created_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_pal_rate (ip_address, action, created_at),
  KEY idx_pal_customer (portal_customer_id, id),
  KEY idx_pal_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Numérotation, permissions, réglages, automatisation WhatsApp, notifications
-- ---------------------------------------------------------------------
INSERT IGNORE INTO document_sequences (doc_type, label, prefix, format, padding, reset_policy) VALUES
('portal_request', 'Demande de commande en ligne', 'WEB', '{PREFIX}-{YYYY}-{SEQ}', 5, 'yearly');

INSERT IGNORE INTO permissions (code, module, name) VALUES
('portal.view', 'portal', 'Voir les demandes du portail client et le tableau de bord en ligne'),
('portal.manage', 'portal', 'Traiter les demandes en ligne : devis, statuts, fichiers, messages, livraison'),
('portal.payments', 'portal', 'Vérifier et confirmer les paiements déclarés sur le portail'),
('portal.settings', 'portal', 'Catalogue en ligne, configurateur, modèles de messages, comptes clients et réglages du portail');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON p.module = 'portal' WHERE r.code IN ('admin', 'manager');
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON p.code IN ('portal.view', 'portal.manage') WHERE r.code = 'designer';
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON p.code IN ('portal.view', 'portal.payments') WHERE r.code = 'cashier';
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON p.code = 'portal.view' WHERE r.code = 'production';

INSERT IGNORE INTO settings (setting_group, setting_key, setting_value, value_type) VALUES
('portal', 'portal_enabled', '1', 'bool'),
('portal', 'portal_registration', '1', 'bool'),
('portal', 'portal_require_verification', '1', 'bool'),
('portal', 'portal_max_upload_mb', '100', 'int'),
('portal', 'portal_max_files', '20', 'int'),
('portal', 'portal_min_dpi', '150', 'int'),
('portal', 'portal_deposit_percent', '50', 'int'),
('portal', 'portal_block_without_deposit', '1', 'bool'),
('portal', 'portal_quote_validity_days', '15', 'int'),
('portal', 'portal_quote_reminder_hours', '48', 'int'),
('portal', 'portal_delivery_fee_local', '30', 'decimal'),
('portal', 'portal_delivery_fee_city', '60', 'decimal'),
('portal', 'portal_bank_details', 'Banque : à compléter\nRIB : à compléter\nBénéficiaire : HO CREATIVE', 'text'),
('portal', 'portal_online_payment', '0', 'bool'),
('portal', 'portal_session_minutes', '240', 'int'),
('portal', 'portal_welcome_fr', 'Commandez vos impressions et vos projets publicitaires en ligne, suivez chaque étape en temps réel.', 'string'),
('portal', 'portal_welcome_ar', 'اطلب مطبوعاتك ومشاريعك الإشهارية عبر الإنترنت وتابع كل مرحلة في الوقت الحقيقي.', 'string');

INSERT IGNORE INTO wa_automations (code, name, message_text, template_params, delay_days) VALUES
('portal_update', 'Portail client : avis de suivi de commande', 'Salam {customer_name}, {message}\n{url}', 'customer_name,message,url', 0);

INSERT IGNORE INTO notification_settings (type, label, is_enabled, send_email, notify_role_id) VALUES
('portal_request', 'Portail : nouvelle demande de commande', 1, 1, 2),
('portal_quote_decision', 'Portail : réponse du client à un devis', 1, 1, 2),
('portal_payment', 'Portail : paiement déclaré à vérifier', 1, 1, 3),
('portal_message', 'Portail : message d''un client', 1, 0, NULL),
('portal_file', 'Portail : nouveau fichier client', 1, 0, 5);

-- ---------------------------------------------------------------------
-- Modèles de messages (français / darija) — modifiables dans Portail › Modèles
-- Variables : {customer_name} {number} {status} {url} {amount} {balance} {deposit} {message}
-- ---------------------------------------------------------------------
INSERT IGNORE INTO portal_message_templates (event, lang, subject, body) VALUES
('request_received', 'fr', 'Demande {number} bien reçue', 'Nous avons bien reçu votre demande {number}. Notre équipe l''étudie et vous envoie un devis rapidement.'),
('request_received', 'darija', 'توصلنا بالطلب ديالك {number}', 'توصلنا بالطلب ديالك {number}. الفريق ديالنا كيشوفو ودابا نصيفطو ليك الدوفي.'),
('quote_ready', 'fr', 'Votre devis {number} est prêt', 'Votre devis pour la demande {number} est prêt ({amount}). Consultez-le et validez-le en ligne.'),
('quote_ready', 'darija', 'الدوفي ديالك {number} واجد', 'الدوفي ديال الطلب {number} واجد ({amount}). شوفو ووافق عليه من الحساب ديالك.'),
('quote_reminder', 'fr', 'Rappel : votre devis {number} attend votre réponse', 'Votre devis {number} attend toujours votre validation. Sans réponse, nous ne pouvons pas lancer votre commande.'),
('quote_reminder', 'darija', 'تذكير: الدوفي {number} كيتسنى الجواب ديالك', 'الدوفي {number} مازال كيتسنى الموافقة ديالك. بلا جواب ما نقدروش نبداو الخدمة.'),
('deposit_required', 'fr', 'Acompte requis pour {number}', 'Merci pour votre accord ! Un acompte de {deposit} est nécessaire pour lancer la commande {number}.'),
('deposit_required', 'darija', 'خاص التسبيق باش نبداو {number}', 'شكرا على الموافقة! خاص تسبيق ديال {deposit} باش نبداو الطلب {number}.'),
('payment_received', 'fr', 'Paiement reçu — {number}', 'Nous avons bien reçu votre paiement de {amount}. Reste à payer : {balance}.'),
('payment_received', 'darija', 'توصلنا بالخلاص — {number}', 'توصلنا بالخلاص ديالك {amount}. الباقي: {balance}.'),
('payment_rejected', 'fr', 'Paiement non confirmé — {number}', 'Nous n''avons pas pu confirmer votre paiement de {amount} : {message}'),
('payment_rejected', 'darija', 'الخلاص ما تأكدش — {number}', 'ما قدرناش نأكدو الخلاص ديالك {amount}: {message}'),
('proof_ready', 'fr', 'Maquette à valider — {number}', 'La maquette de votre commande {number} est prête. Merci de la consulter et de l''approuver.'),
('proof_ready', 'darija', 'الماكيت واجدة — {number}', 'الماكيت ديال الطلب {number} واجدة. شوفها ووافق عليها عافاك.'),
('proof_approved', 'fr', 'Maquette approuvée — {number}', 'Merci, votre accord sur la maquette est enregistré. Votre commande {number} passe en production.'),
('proof_approved', 'darija', 'تمت الموافقة على الماكيت — {number}', 'شكرا، تسجلات الموافقة ديالك. الطلب {number} داز للإنتاج.'),
('production_started', 'fr', 'Production lancée — {number}', 'Bonne nouvelle : votre commande {number} est en cours de fabrication.'),
('production_started', 'darija', 'بدينا الإنتاج — {number}', 'خبر زوين: الطلب ديالك {number} راه فالإنتاج.'),
('ready', 'fr', 'Commande prête — {number}', 'Votre commande {number} est prête. {message}'),
('ready', 'darija', 'الطلب واجد — {number}', 'الطلب ديالك {number} واجد. {message}'),
('dispatched', 'fr', 'Commande expédiée — {number}', 'Votre commande {number} est en route. {message}'),
('dispatched', 'darija', 'الطلب خرج للتوصيل — {number}', 'الطلب ديالك {number} فالطريق. {message}'),
('completed', 'fr', 'Commande terminée — {number}', 'Votre commande {number} est terminée. Merci pour votre confiance !'),
('completed', 'darija', 'الطلب تسالا — {number}', 'الطلب ديالك {number} تسالا. شكرا على الثقة ديالك!'),
('status_update', 'fr', 'Mise à jour de votre commande {number}', 'Votre commande {number} : {status}. {message}'),
('status_update', 'darija', 'جديد الطلب ديالك {number}', 'الطلب ديالك {number}: {status}. {message}'),
('message', 'fr', 'Nouveau message — {number}', 'HO CREATIVE vous a écrit au sujet de {number} : {message}'),
('message', 'darija', 'ميساج جديد — {number}', 'HO CREATIVE كتب ليك على {number}: {message}'),
('account_verify', 'fr', 'Confirmez votre adresse e-mail', 'Bienvenue ! Confirmez votre adresse e-mail pour activer votre espace client.'),
('account_verify', 'darija', 'أكد البريد الإلكتروني ديالك', 'مرحبا! أكد البريد الإلكتروني ديالك باش تفعل الحساب.'),
('password_reset', 'fr', 'Réinitialisation de votre mot de passe', 'Vous avez demandé un nouveau mot de passe. Ce lien est valable 1 heure.'),
('password_reset', 'darija', 'تبديل كلمة السر', 'طلبتي كلمة سر جديدة. هاد الرابط صالح لمدة ساعة.'),
('invitation', 'fr', 'Votre espace client HO CREATIVE', 'Un espace client a été créé pour vous. Choisissez votre mot de passe pour commander et suivre vos commandes en ligne.'),
('invitation', 'darija', 'الحساب ديالك عند HO CREATIVE', 'تصاوب ليك حساب. ختار كلمة السر باش تطلب وتتبع الطلبات ديالك.');

-- ---------------------------------------------------------------------
-- Catalogue de départ : 15 catégories et produits configurables (modifiables sans code)
-- ---------------------------------------------------------------------
INSERT IGNORE INTO portal_categories (slug, name_fr, name_ar, icon, sort_order) VALUES
('grand-format', 'Impression grand format', 'الطباعة الكبيرة', 'bi-aspect-ratio', 1),
('dtf-textile', 'DTF & impression textile', 'DTF والطباعة على الثوب', 'bi-person-badge', 2),
('stickers-etiquettes', 'Stickers & étiquettes', 'الملصقات والإتيكيت', 'bi-sticky', 3),
('enseignes', 'Enseignes & signalétique', 'اللافتات والتشوير', 'bi-signpost-2', 4),
('cartes-flyers', 'Cartes de visite & flyers', 'بطاقات الزيارة والفلايرز', 'bi-postcard', 5),
('impression-digitale', 'Impression digitale', 'الطباعة الرقمية', 'bi-printer', 6),
('laser-co2', 'Découpe & gravure laser CO2', 'القطع والنقش بالليزر', 'bi-lightning', 7),
('sublimation-cadeaux', 'Sublimation & cadeaux personnalisés', 'التسامي والهدايا المخصصة', 'bi-gift', 8),
('serigraphie', 'Sérigraphie', 'الطباعة الحريرية', 'bi-brush', 9),
('packaging', 'Packaging', 'التغليف', 'bi-box-seam', 10),
('branding', 'Branding & identité visuelle', 'الهوية البصرية', 'bi-palette', 11),
('social-media-video', 'Social media & vidéo IA', 'السوشيال ميديا وفيديو الذكاء الاصطناعي', 'bi-camera-reels', 12),
('sites-ecommerce', 'Sites web & e-commerce', 'المواقع والتجارة الإلكترونية', 'bi-globe2', 13),
('photo-produit', 'Photographie produit', 'تصوير المنتجات', 'bi-camera', 14),
('publicite', 'Publicité & communication', 'الإشهار والتواصل', 'bi-megaphone', 15);

INSERT IGNORE INTO portal_products (category_id, slug, name_fr, name_ar, summary_fr, summary_ar, pricing_mode, price_basis, base_price, tax_rate, has_dimensions, min_width_cm, max_width_cm, min_height_cm, max_height_cm, min_qty, production_days, artwork_specs_fr, artwork_specs_ar, requires_proof, is_featured, sort_order)
SELECT c.id, v.slug, v.nf, v.na, v.sf, v.sa, v.pm, v.pb, v.bp, 20, v.hd, v.minw, v.maxw, v.minh, v.maxh, v.mq, v.pd, v.af, v.aa, v.rp, v.ft, v.so
FROM portal_categories c JOIN (
  SELECT 'grand-format' cat, 'banderole-bache' slug, 'Banderole / bâche publicitaire' nf, 'بانر / باش إشهاري' na, 'Bâche PVC imprimée en haute définition, œillets et ourlets au choix.' sf, 'باش PVC مطبوع بجودة عالية مع خيارات التشطيب.' sa, 'auto' pm, 'm2' pb, 90.00 bp, 1 hd, 20.0 minw, 500.0 maxw, 20.0 minh, 300.0 maxh, 1 mq, 2 pd, 'PDF ou TIFF à l''échelle 1:10 minimum, 100 dpi à taille réelle, CMJN, fonds perdus 2 cm.' af, 'PDF أو TIFF، 100 dpi على القياس الحقيقي، CMJN، هامش 2 سم.' aa, 1 rp, 1 ft, 1 so
  UNION ALL SELECT 'dtf-textile', 'transfert-dtf', 'Transferts DTF', 'طبع DTF', 'Transferts DTF prêts à presser sur tous textiles.', 'طبعات DTF جاهزة للضغط على جميع الأثواب.', 'auto', 'unit', 25.00, 1, 3.0, 30.0, 3.0, 40.0, 5, 2, 'PNG transparent 300 dpi à taille réelle.', 'PNG شفاف 300 dpi بالقياس الحقيقي.', 1, 1, 1
  UNION ALL SELECT 'stickers-etiquettes', 'stickers-decoupes', 'Stickers découpés à la forme', 'ملصقات مقطوعة على الشكل', 'Vinyle imprimé et découpé au contour, mat ou brillant.', 'فينيل مطبوع ومقطوع على الشكل، مات أو لامع.', 'auto', 'unit', 3.00, 1, 2.0, 100.0, 2.0, 100.0, 50, 3, 'PDF vectoriel avec tracé de découpe nommé CutContour, 3 mm de fond perdu.', 'PDF فيكتور مع خط القطع CutContour و3 ملم هامش.', 1, 1, 1
  UNION ALL SELECT 'enseignes', 'enseigne-lumineuse', 'Enseigne / caisson lumineux', 'لافتة مضيئة', 'Caisson lumineux LED sur mesure, pose possible.', 'لافتة LED حسب القياس مع إمكانية التركيب.', 'quote', 'm2', 0, 1, 50.0, 800.0, 30.0, 300.0, 1, 10, 'Logo vectoriel (AI, EPS, PDF ou SVG).', 'لوغو فيكتور (AI, EPS, PDF أو SVG).', 1, 0, 1
  UNION ALL SELECT 'cartes-flyers', 'cartes-de-visite', 'Cartes de visite', 'بطاقات الزيارة', 'Cartes 85×55 mm, papier 350 g, recto ou recto-verso.', 'بطاقات 85×55 ملم، ورق 350 غ، وجه أو وجهين.', 'auto', 'unit', 0.40, 0, NULL, NULL, NULL, NULL, 100, 2, 'PDF 91×61 mm (3 mm de fond perdu), 300 dpi, CMJN, textes vectorisés.', 'PDF 91×61 ملم (3 ملم هامش)، 300 dpi، CMJN.', 1, 1, 1
  UNION ALL SELECT 'cartes-flyers', 'flyers', 'Flyers', 'فلايرز', 'Flyers A6, A5 ou A4, papier couché 135 à 250 g.', 'فلايرز A6 أو A5 أو A4، ورق 135 إلى 250 غ.', 'auto', 'unit', 0.60, 0, NULL, NULL, NULL, NULL, 100, 3, 'PDF au format fini + 3 mm de fond perdu, 300 dpi.', 'PDF بالقياس النهائي + 3 ملم هامش، 300 dpi.', 1, 0, 2
  UNION ALL SELECT 'laser-co2', 'gravure-laser', 'Gravure / découpe laser', 'نقش / قطع بالليزر', 'Bois, plexiglas, cuir : gravure et découpe de précision.', 'خشب، بليكسي، جلد: نقش وقطع دقيق.', 'auto', 'unit', 35.00, 1, 2.0, 120.0, 2.0, 80.0, 1, 3, 'Fichier vectoriel (SVG, AI, PDF), traits de découpe en rouge 0,01 mm.', 'ملف فيكتور (SVG, AI, PDF)، خطوط القطع بالأحمر.', 1, 0, 1
  UNION ALL SELECT 'sublimation-cadeaux', 'mug-personnalise', 'Mug personnalisé', 'كوب مخصص', 'Mug céramique blanc 330 ml imprimé en sublimation.', 'كوب سيراميك أبيض 330 مل مطبوع.', 'auto', 'unit', 45.00, 0, NULL, NULL, NULL, NULL, 1, 2, 'Image 20×9 cm, 300 dpi.', 'صورة 20×9 سم، 300 dpi.', 1, 1, 1
  UNION ALL SELECT 'social-media-video', 'pack-social-media', 'Pack social media', 'باك السوشيال ميديا', 'Visuels et vidéos courtes pour vos réseaux sociaux.', 'تصاميم وفيديوهات قصيرة لشبكاتك الاجتماعية.', 'quote', 'unit', 0, 0, NULL, NULL, NULL, NULL, 1, 7, 'Logo, charte graphique et photos de vos produits.', 'اللوغو والهوية البصرية وصور المنتجات.', 0, 0, 1
  UNION ALL SELECT 'sites-ecommerce', 'site-vitrine', 'Site vitrine / e-commerce', 'موقع تعريفي / متجر إلكتروني', 'Conception de site web professionnel sur devis.', 'تصميم موقع احترافي حسب الدوفي.', 'quote', 'unit', 0, 0, NULL, NULL, NULL, NULL, 1, 21, 'Textes, logo et photos (ZIP).', 'النصوص واللوغو والصور (ZIP).', 0, 0, 1
) v ON v.cat = c.slug;

-- Champs du configurateur
INSERT IGNORE INTO portal_configurator_fields (portal_product_id, code, label_fr, label_ar, field_type, is_required, sort_order)
SELECT p.id, v.code, v.lf, v.la, v.ft, v.rq, v.so FROM portal_products p JOIN (
  SELECT 'banderole-bache' slug, 'material' code, 'Matière' lf, 'المادة' la, 'select' ft, 1 rq, 1 so
  UNION ALL SELECT 'banderole-bache', 'quality', 'Qualité d''impression', 'جودة الطباعة', 'radio', 1, 2
  UNION ALL SELECT 'banderole-bache', 'finishing', 'Finition', 'التشطيب', 'select', 1, 3
  UNION ALL SELECT 'banderole-bache', 'design', 'Service de création graphique', 'خدمة التصميم', 'checkbox', 0, 4
  UNION ALL SELECT 'transfert-dtf', 'textile', 'Textile cible', 'نوع الثوب', 'select', 1, 1
  UNION ALL SELECT 'transfert-dtf', 'design', 'Service de création graphique', 'خدمة التصميم', 'checkbox', 0, 2
  UNION ALL SELECT 'stickers-decoupes', 'vinyl', 'Vinyle', 'الفينيل', 'select', 1, 1
  UNION ALL SELECT 'stickers-decoupes', 'lamination', 'Lamination', 'التغليف', 'radio', 1, 2
  UNION ALL SELECT 'stickers-decoupes', 'cut', 'Type de découpe', 'نوع القطع', 'radio', 1, 3
  UNION ALL SELECT 'enseigne-lumineuse', 'type', 'Type d''enseigne', 'نوع اللافتة', 'select', 1, 1
  UNION ALL SELECT 'enseigne-lumineuse', 'install', 'Pose sur site', 'التركيب', 'checkbox', 0, 2
  UNION ALL SELECT 'cartes-de-visite', 'sides', 'Impression', 'الطباعة', 'radio', 1, 1
  UNION ALL SELECT 'cartes-de-visite', 'finish', 'Pelliculage', 'التغليف', 'select', 1, 2
  UNION ALL SELECT 'cartes-de-visite', 'design', 'Service de création graphique', 'خدمة التصميم', 'checkbox', 0, 3
  UNION ALL SELECT 'flyers', 'format', 'Format', 'القياس', 'select', 1, 1
  UNION ALL SELECT 'flyers', 'paper', 'Papier', 'الورق', 'select', 1, 2
  UNION ALL SELECT 'flyers', 'sides', 'Impression', 'الطباعة', 'radio', 1, 3
  UNION ALL SELECT 'gravure-laser', 'material', 'Matière', 'المادة', 'select', 1, 1
  UNION ALL SELECT 'gravure-laser', 'operation', 'Opération', 'العملية', 'radio', 1, 2
  UNION ALL SELECT 'mug-personnalise', 'mug', 'Modèle', 'النوع', 'radio', 1, 1
  UNION ALL SELECT 'mug-personnalise', 'gift_box', 'Boîte cadeau', 'علبة الهدية', 'checkbox', 0, 2
  UNION ALL SELECT 'pack-social-media', 'posts', 'Nombre de visuels par mois', 'عدد التصاميم فالشهر', 'number', 1, 1
  UNION ALL SELECT 'pack-social-media', 'video', 'Vidéos courtes IA', 'فيديوهات قصيرة', 'checkbox', 0, 2
  UNION ALL SELECT 'site-vitrine', 'kind', 'Type de site', 'نوع الموقع', 'select', 1, 1
  UNION ALL SELECT 'site-vitrine', 'pages', 'Nombre de pages', 'عدد الصفحات', 'number', 1, 2
) v ON v.slug = p.slug;

INSERT INTO portal_product_options (field_id, label_fr, label_ar, price_mode, price_value, is_default, sort_order)
SELECT f.id, v.lf, v.la, v.pm, v.pv, v.df, v.so FROM portal_configurator_fields f JOIN portal_products p ON p.id = f.portal_product_id JOIN (
  SELECT 'banderole-bache' slug, 'material' code, 'Bâche frontlit 440 g' lf, 'باش 440 غ' la, 'none' pm, 0 pv, 1 df, 1 so
  UNION ALL SELECT 'banderole-bache', 'material', 'Bâche microperforée (vitrines)', 'باش مثقوب', 'per_m2', 25, 0, 2
  UNION ALL SELECT 'banderole-bache', 'material', 'Bâche blockout 510 g (recto-verso)', 'باش بلوك أوت 510 غ', 'per_m2', 40, 0, 3
  UNION ALL SELECT 'banderole-bache', 'quality', 'Standard 720 dpi', 'عادية 720 dpi', 'none', 0, 1, 1
  UNION ALL SELECT 'banderole-bache', 'quality', 'Haute définition 1440 dpi', 'جودة عالية 1440 dpi', 'percent', 15, 0, 2
  UNION ALL SELECT 'banderole-bache', 'finishing', 'Ourlets + œillets tous les 50 cm', 'حواشي + عيون كل 50 سم', 'per_m2', 8, 1, 1
  UNION ALL SELECT 'banderole-bache', 'finishing', 'Fourreaux haut et bas', 'جيوب فوق وتحت', 'per_m2', 12, 0, 2
  UNION ALL SELECT 'banderole-bache', 'finishing', 'Coupe à vif (sans finition)', 'قطع بلا تشطيب', 'none', 0, 0, 3
  UNION ALL SELECT 'banderole-bache', 'design', 'Oui, créez mon visuel', 'نعم، صمموا لي', 'fixed', 150, 0, 1
  UNION ALL SELECT 'transfert-dtf', 'textile', 'Coton / polyester', 'قطن / بوليستر', 'none', 0, 1, 1
  UNION ALL SELECT 'transfert-dtf', 'textile', 'Nylon / imperméable', 'نايلون', 'per_unit', 3, 0, 2
  UNION ALL SELECT 'transfert-dtf', 'design', 'Oui, créez mon visuel', 'نعم، صمموا لي', 'fixed', 100, 0, 1
  UNION ALL SELECT 'stickers-decoupes', 'vinyl', 'Vinyle blanc monomère', 'فينيل أبيض', 'none', 0, 1, 1
  UNION ALL SELECT 'stickers-decoupes', 'vinyl', 'Vinyle transparent', 'فينيل شفاف', 'percent', 10, 0, 2
  UNION ALL SELECT 'stickers-decoupes', 'vinyl', 'Vinyle polymère (longue durée)', 'فينيل بوليمير', 'percent', 25, 0, 3
  UNION ALL SELECT 'stickers-decoupes', 'lamination', 'Sans lamination', 'بلا تغليف', 'none', 0, 1, 1
  UNION ALL SELECT 'stickers-decoupes', 'lamination', 'Lamination mate', 'تغليف مات', 'percent', 15, 0, 2
  UNION ALL SELECT 'stickers-decoupes', 'lamination', 'Lamination brillante', 'تغليف لامع', 'percent', 15, 0, 3
  UNION ALL SELECT 'stickers-decoupes', 'cut', 'Mi-chair (kiss-cut, sur planche)', 'قطع سطحي', 'none', 0, 1, 1
  UNION ALL SELECT 'stickers-decoupes', 'cut', 'Pleine chair (die-cut, à l''unité)', 'قطع كامل', 'per_unit', 0.5, 0, 2
  UNION ALL SELECT 'enseigne-lumineuse', 'type', 'Caisson lumineux simple face', 'صندوق مضيء وجه واحد', 'none', 0, 1, 1
  UNION ALL SELECT 'enseigne-lumineuse', 'type', 'Caisson double face (drapeau)', 'صندوق وجهين', 'none', 0, 0, 2
  UNION ALL SELECT 'enseigne-lumineuse', 'type', 'Lettres boîtiers lumineuses', 'حروف مضيئة', 'none', 0, 0, 3
  UNION ALL SELECT 'enseigne-lumineuse', 'install', 'Oui, avec pose', 'نعم مع التركيب', 'none', 0, 0, 1
  UNION ALL SELECT 'cartes-de-visite', 'sides', 'Recto', 'وجه واحد', 'none', 0, 1, 1
  UNION ALL SELECT 'cartes-de-visite', 'sides', 'Recto-verso', 'وجهين', 'per_unit', 0.15, 0, 2
  UNION ALL SELECT 'cartes-de-visite', 'finish', 'Sans pelliculage', 'بلا تغليف', 'none', 0, 1, 1
  UNION ALL SELECT 'cartes-de-visite', 'finish', 'Pelliculage mat', 'تغليف مات', 'per_unit', 0.10, 0, 2
  UNION ALL SELECT 'cartes-de-visite', 'finish', 'Soft touch + vernis sélectif', 'سوفت تاتش + فيرني', 'per_unit', 0.45, 0, 3
  UNION ALL SELECT 'cartes-de-visite', 'design', 'Oui, créez ma carte', 'نعم، صمموا لي', 'fixed', 100, 0, 1
  UNION ALL SELECT 'flyers', 'format', 'A6 (105×148 mm)', 'A6', 'percent', -30, 0, 1
  UNION ALL SELECT 'flyers', 'format', 'A5 (148×210 mm)', 'A5', 'none', 0, 1, 2
  UNION ALL SELECT 'flyers', 'format', 'A4 (210×297 mm)', 'A4', 'percent', 80, 0, 3
  UNION ALL SELECT 'flyers', 'paper', 'Couché 135 g', 'ورق 135 غ', 'none', 0, 1, 1
  UNION ALL SELECT 'flyers', 'paper', 'Couché 250 g', 'ورق 250 غ', 'per_unit', 0.15, 0, 2
  UNION ALL SELECT 'flyers', 'sides', 'Recto', 'وجه واحد', 'none', 0, 1, 1
  UNION ALL SELECT 'flyers', 'sides', 'Recto-verso', 'وجهين', 'per_unit', 0.20, 0, 2
  UNION ALL SELECT 'gravure-laser', 'material', 'Bois MDF 3 mm', 'خشب MDF 3 ملم', 'none', 0, 1, 1
  UNION ALL SELECT 'gravure-laser', 'material', 'Plexiglas 3 mm', 'بليكسي 3 ملم', 'per_unit', 15, 0, 2
  UNION ALL SELECT 'gravure-laser', 'material', 'Cuir', 'جلد', 'per_unit', 10, 0, 3
  UNION ALL SELECT 'gravure-laser', 'operation', 'Gravure', 'نقش', 'none', 0, 1, 1
  UNION ALL SELECT 'gravure-laser', 'operation', 'Découpe', 'قطع', 'none', 0, 0, 2
  UNION ALL SELECT 'gravure-laser', 'operation', 'Gravure + découpe', 'نقش + قطع', 'per_unit', 10, 0, 3
  UNION ALL SELECT 'mug-personnalise', 'mug', 'Mug blanc classique', 'كوب أبيض', 'none', 0, 1, 1
  UNION ALL SELECT 'mug-personnalise', 'mug', 'Mug magique (thermo-réactif)', 'كوب سحري', 'per_unit', 25, 0, 2
  UNION ALL SELECT 'mug-personnalise', 'gift_box', 'Oui, en boîte cadeau', 'نعم فعلبة هدية', 'per_unit', 10, 0, 1
  UNION ALL SELECT 'pack-social-media', 'video', 'Oui, ajouter des vidéos', 'نعم مع فيديوهات', 'none', 0, 0, 1
  UNION ALL SELECT 'site-vitrine', 'kind', 'Site vitrine', 'موقع تعريفي', 'none', 0, 1, 1
  UNION ALL SELECT 'site-vitrine', 'kind', 'Boutique e-commerce', 'متجر إلكتروني', 'none', 0, 0, 2
) v ON v.slug = p.slug AND v.code = f.code
WHERE NOT EXISTS (SELECT 1 FROM portal_product_options o WHERE o.field_id = f.id);

UPDATE portal_configurator_fields f JOIN portal_products p ON p.id = f.portal_product_id
SET f.min_value = 1, f.max_value = 60 WHERE p.slug IN ('pack-social-media', 'site-vitrine') AND f.code IN ('posts', 'pages') AND f.min_value IS NULL;
