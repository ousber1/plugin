-- =====================================================================
-- HO CREATIVE — Smart NFC Business Card Studio
-- Cartes de visite NFC (prêtes à personnaliser ou fabriquées sur mesure), puces NTAG suivies à l'UID,
-- profils numériques hébergés, conception (studio papeterie), BAT, programmation par pont local,
-- production, contrôle qualité, livraison, coûts, statistiques.
-- Réutilise : customers, products, materials (+ stock_movements), suppliers, sales_orders,
-- production_orders, deliveries, invoices, users, stationery_designs, client_proofs.
-- Aucune table existante n'est modifiée (lignes ajoutées seulement).
-- =====================================================================

-- ---------------------------------------------------------------- Catalogue & stock
CREATE TABLE IF NOT EXISTS nfc_suppliers (
  id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  supplier_id    INT UNSIGNED NOT NULL COMMENT 'fournisseur POS',
  lead_time_days SMALLINT UNSIGNED NULL,
  min_order_qty  INT UNSIGNED NULL,
  notes          VARCHAR(500) NULL,
  is_active      TINYINT(1) NOT NULL DEFAULT 1,
  created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_nfcs_supplier (supplier_id),
  CONSTRAINT fk_nfcs_supplier FOREIGN KEY (supplier_id) REFERENCES suppliers (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS nfc_chip_models (
  id                INT UNSIGNED NOT NULL AUTO_INCREMENT,
  code              VARCHAR(30) NOT NULL,
  name              VARCHAR(120) NOT NULL,
  ic_type           ENUM('ntag213','ntag215','ntag216') NOT NULL,
  user_memory_bytes SMALLINT UNSIGNED NOT NULL COMMENT 'zone utilisateur (144 / 504 / 888)',
  cc_size_byte      TINYINT UNSIGNED NOT NULL COMMENT 'octet 2 du conteneur de capacité (0x12 / 0x3E / 0x6D)',
  material_id       INT UNSIGNED NULL COMMENT 'matière POS : quantité en stock et coût moyen',
  unit_cost         DECIMAL(12,4) NOT NULL DEFAULT 0,
  min_stock         INT UNSIGNED NOT NULL DEFAULT 50,
  is_active         TINYINT(1) NOT NULL DEFAULT 1,
  created_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_nfcm_code (code),
  UNIQUE KEY uq_nfcm_ic (ic_type),
  CONSTRAINT fk_nfcm_material FOREIGN KEY (material_id) REFERENCES materials (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS nfc_card_materials (
  id                     INT UNSIGNED NOT NULL AUTO_INCREMENT,
  code                   VARCHAR(40) NOT NULL,
  name                   VARCHAR(120) NOT NULL,
  name_ar                VARCHAR(120) NULL,
  kind                   ENUM('pvc','pvc_transparent','wood','paper','metal','other') NOT NULL,
  thickness_mm           DECIMAL(5,2) NOT NULL DEFAULT 0.76,
  is_blank_card          TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'carte NFC vierge prête à personnaliser (puce déjà intégrée)',
  requires_on_metal_chip TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'métal : puce avec ferrite obligatoire',
  material_id            INT UNSIGNED NULL COMMENT 'matière POS (stock, coût)',
  unit_cost              DECIMAL(12,4) NOT NULL DEFAULT 0,
  notes                  VARCHAR(500) NULL,
  is_active              TINYINT(1) NOT NULL DEFAULT 1,
  created_at             DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_nfcmat_code (code),
  CONSTRAINT fk_nfcmat_material FOREIGN KEY (material_id) REFERENCES materials (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS nfc_chip_batches (
  id                INT UNSIGNED NOT NULL AUTO_INCREMENT,
  number            VARCHAR(40) NOT NULL,
  chip_model_id     INT UNSIGNED NOT NULL,
  nfc_supplier_id   INT UNSIGNED NULL,
  supplier_lot      VARCHAR(80) NULL,
  form_factor       ENUM('inlay','sticker','blank_card','coin','other') NOT NULL DEFAULT 'inlay',
  card_material_id  INT UNSIGNED NULL COMMENT 'cartes NFC vierges : le stock est celui de la matière carte',
  quantity_received INT UNSIGNED NOT NULL,
  unit_cost         DECIMAL(12,4) NOT NULL DEFAULT 0,
  received_at       DATE NOT NULL,
  status            ENUM('open','closed') NOT NULL DEFAULT 'open',
  stock_movement_id INT UNSIGNED NULL,
  notes             VARCHAR(500) NULL,
  created_by        INT UNSIGNED NULL,
  created_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_nfcb_number (number),
  KEY idx_nfcb_model (chip_model_id, status),
  CONSTRAINT fk_nfcb_model FOREIGN KEY (chip_model_id) REFERENCES nfc_chip_models (id),
  CONSTRAINT fk_nfcb_cardmat FOREIGN KEY (card_material_id) REFERENCES nfc_card_materials (id) ON DELETE SET NULL,
  CONSTRAINT fk_nfcb_supplier FOREIGN KEY (nfc_supplier_id) REFERENCES nfc_suppliers (id) ON DELETE SET NULL,
  CONSTRAINT fk_nfcb_user FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS nfc_finishing_options (
  id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
  code             VARCHAR(40) NOT NULL,
  name             VARCHAR(120) NOT NULL,
  name_ar          VARCHAR(120) NULL,
  applies_to       ENUM('all','ready_made','custom') NOT NULL DEFAULT 'all',
  unit_cost        DECIMAL(12,4) NOT NULL DEFAULT 0,
  setup_cost       DECIMAL(12,2) NOT NULL DEFAULT 0,
  minutes_per_unit DECIMAL(8,2) NOT NULL DEFAULT 0,
  sort_order       SMALLINT NOT NULL DEFAULT 0,
  is_active        TINYINT(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (id),
  UNIQUE KEY uq_nfcf_code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS nfc_card_products (
  id                   INT UNSIGNED NOT NULL AUTO_INCREMENT,
  product_id           INT UNSIGNED NOT NULL COMMENT 'produit POS vendu',
  code                 VARCHAR(40) NOT NULL,
  name                 VARCHAR(150) NOT NULL,
  name_ar              VARCHAR(150) NULL,
  route                ENUM('ready_made','custom') NOT NULL COMMENT 'A : carte NFC prête ; B : fabrication / assemblage',
  card_material_id     INT UNSIGNED NOT NULL,
  chip_model_id        INT UNSIGNED NOT NULL,
  width_mm             DECIMAL(6,2) NOT NULL DEFAULT 85.00,
  height_mm            DECIMAL(6,2) NOT NULL DEFAULT 55.00,
  corner_radius_mm     DECIMAL(5,2) NOT NULL DEFAULT 3.00,
  sides                TINYINT UNSIGNED NOT NULL DEFAULT 2,
  print_cost_per_side  DECIMAL(12,4) NOT NULL DEFAULT 0 COMMENT 'encre et impression, par face',
  assembly_cost        DECIMAL(12,4) NOT NULL DEFAULT 0 COMMENT 'intégration de la puce (parcours B)',
  design_cost          DECIMAL(12,2) NOT NULL DEFAULT 0 COMMENT 'par commande',
  programming_minutes  DECIMAL(8,2) NOT NULL DEFAULT 0.50,
  qc_minutes           DECIMAL(8,2) NOT NULL DEFAULT 0.30,
  labor_rate_hour      DECIMAL(10,2) NOT NULL DEFAULT 60.00,
  packaging_cost       DECIMAL(12,4) NOT NULL DEFAULT 0,
  waste_percent        DECIMAL(5,2) NOT NULL DEFAULT 5.00,
  hosting_cost_year    DECIMAL(12,2) NOT NULL DEFAULT 0 COMMENT 'coût du profil hébergé par profil et par an',
  other_cost           DECIMAL(12,4) NOT NULL DEFAULT 0,
  margin_percent       DECIMAL(6,2) NOT NULL DEFAULT 60.00,
  price_tiers          JSON NULL COMMENT '[{"min_qty":50,"discount":5},…]',
  default_finishings   JSON NULL,
  description          TEXT NULL,
  is_active            TINYINT(1) NOT NULL DEFAULT 1,
  created_at           DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at           DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_nfcp_product (product_id),
  UNIQUE KEY uq_nfcp_code (code),
  CONSTRAINT fk_nfcp_product FOREIGN KEY (product_id) REFERENCES products (id),
  CONSTRAINT fk_nfcp_material FOREIGN KEY (card_material_id) REFERENCES nfc_card_materials (id),
  CONSTRAINT fk_nfcp_chip FOREIGN KEY (chip_model_id) REFERENCES nfc_chip_models (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------- Profils hébergés
CREATE TABLE IF NOT EXISTS nfc_digital_profiles (
  id                      INT UNSIGNED NOT NULL AUTO_INCREMENT,
  number                  VARCHAR(40) NOT NULL,
  customer_id             INT UNSIGNED NOT NULL,
  slug                    CHAR(16) NOT NULL COMMENT 'identifiant public aléatoire (≈ 95 bits)',
  status                  ENUM('draft','active','suspended','revoked') NOT NULL DEFAULT 'draft',
  language                ENUM('fr','ar') NOT NULL DEFAULT 'fr',
  full_name               VARCHAR(150) NOT NULL,
  job_title               VARCHAR(150) NULL,
  company                 VARCHAR(150) NULL,
  description             TEXT NULL,
  theme_color             CHAR(7) NOT NULL DEFAULT '#1f3a93',
  accent_color            CHAR(7) NOT NULL DEFAULT '#f15a24',
  style                   ENUM('classic','bold','minimal') NOT NULL DEFAULT 'classic',
  photo_media_id          INT UNSIGNED NULL,
  cover_media_id          INT UNSIGNED NULL,
  show_vcard              TINYINT(1) NOT NULL DEFAULT 1,
  noindex                 TINYINT(1) NOT NULL DEFAULT 1,
  version                 INT UNSIGNED NOT NULL DEFAULT 1,
  published_at            DATETIME NULL,
  suspended_at            DATETIME NULL,
  suspended_reason        VARCHAR(255) NULL,
  suspension_requested_at DATETIME NULL,
  revoked_at              DATETIME NULL,
  created_by              INT UNSIGNED NULL,
  created_at              DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at              DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
  deleted_at              DATETIME NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_nfcpr_slug (slug),
  UNIQUE KEY uq_nfcpr_number (number),
  KEY idx_nfcpr_customer (customer_id, status),
  CONSTRAINT fk_nfcpr_customer FOREIGN KEY (customer_id) REFERENCES customers (id),
  CONSTRAINT fk_nfcpr_user FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS nfc_profile_media (
  id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  profile_id   INT UNSIGNED NOT NULL,
  kind         ENUM('photo','cover') NOT NULL,
  stored_name  VARCHAR(255) NOT NULL COMMENT 'relatif à storage/uploads (jamais exposé)',
  mime_type    VARCHAR(60) NOT NULL,
  file_size    INT UNSIGNED NOT NULL,
  width_px     INT UNSIGNED NOT NULL,
  height_px    INT UNSIGNED NOT NULL,
  sha256       CHAR(64) NOT NULL,
  created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_nfcmed_profile (profile_id, kind),
  CONSTRAINT fk_nfcmed_profile FOREIGN KEY (profile_id) REFERENCES nfc_digital_profiles (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS nfc_profile_contacts (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  profile_id  INT UNSIGNED NOT NULL,
  kind        ENUM('phone','mobile','whatsapp','email','website','address','map') NOT NULL,
  label       VARCHAR(80) NULL,
  value       VARCHAR(500) NOT NULL,
  sort_order  SMALLINT NOT NULL DEFAULT 0,
  PRIMARY KEY (id),
  KEY idx_nfcc_profile (profile_id, sort_order),
  CONSTRAINT fk_nfcc_profile FOREIGN KEY (profile_id) REFERENCES nfc_digital_profiles (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS nfc_profile_social_links (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  profile_id  INT UNSIGNED NOT NULL,
  network     VARCHAR(30) NOT NULL,
  url         VARCHAR(500) NOT NULL,
  sort_order  SMALLINT NOT NULL DEFAULT 0,
  PRIMARY KEY (id),
  KEY idx_nfcsl_profile (profile_id, sort_order),
  CONSTRAINT fk_nfcsl_profile FOREIGN KEY (profile_id) REFERENCES nfc_digital_profiles (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS nfc_profile_buttons (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  profile_id  INT UNSIGNED NOT NULL,
  kind        ENUM('call','whatsapp','email','website','vcard','map','custom') NOT NULL,
  label       VARCHAR(60) NULL,
  target      VARCHAR(500) NULL,
  sort_order  SMALLINT NOT NULL DEFAULT 0,
  is_active   TINYINT(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (id),
  KEY idx_nfcbt_profile (profile_id, sort_order),
  CONSTRAINT fk_nfcbt_profile FOREIGN KEY (profile_id) REFERENCES nfc_digital_profiles (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS nfc_profile_versions (
  id                INT UNSIGNED NOT NULL AUTO_INCREMENT,
  profile_id        INT UNSIGNED NOT NULL,
  version_no        INT UNSIGNED NOT NULL,
  snapshot          JSON NOT NULL,
  source            ENUM('staff','portal','system') NOT NULL DEFAULT 'staff',
  user_id           INT UNSIGNED NULL,
  portal_customer_id INT UNSIGNED NULL,
  summary           VARCHAR(255) NULL,
  created_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_nfcpv (profile_id, version_no),
  CONSTRAINT fk_nfcpv_profile FOREIGN KEY (profile_id) REFERENCES nfc_digital_profiles (id) ON DELETE CASCADE,
  CONSTRAINT fk_nfcpv_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS nfc_profile_analytics (
  id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  profile_id     INT UNSIGNED NOT NULL,
  event          ENUM('visit','vcard','click') NOT NULL,
  button_kind    VARCHAR(20) NULL,
  button_id      INT UNSIGNED NULL,
  event_date     DATE NOT NULL,
  created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  device         ENUM('mobile','tablet','desktop','bot','other') NOT NULL DEFAULT 'other',
  os             VARCHAR(30) NULL,
  browser        VARCHAR(30) NULL,
  referrer_host  VARCHAR(190) NULL,
  visitor_hash   CHAR(64) NOT NULL COMMENT 'condensat journalier (aucune IP stockée)',
  PRIMARY KEY (id),
  KEY idx_nfca_profile (profile_id, event_date, event),
  KEY idx_nfca_date (event_date),
  CONSTRAINT fk_nfca_profile FOREIGN KEY (profile_id) REFERENCES nfc_digital_profiles (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS nfc_profile_subscriptions (
  id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
  profile_id      INT UNSIGNED NOT NULL,
  plan            ENUM('included','yearly','lifetime') NOT NULL DEFAULT 'yearly',
  starts_on       DATE NOT NULL,
  ends_on         DATE NULL,
  price           DECIMAL(12,2) NOT NULL DEFAULT 0,
  status          ENUM('active','expired','cancelled') NOT NULL DEFAULT 'active',
  sales_order_id  INT UNSIGNED NULL,
  invoice_id      INT UNSIGNED NULL,
  notes           VARCHAR(255) NULL,
  created_by      INT UNSIGNED NULL,
  created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_nfcsub_profile (profile_id, status, ends_on),
  CONSTRAINT fk_nfcsub_profile FOREIGN KEY (profile_id) REFERENCES nfc_digital_profiles (id) ON DELETE CASCADE,
  CONSTRAINT fk_nfcsub_so FOREIGN KEY (sales_order_id) REFERENCES sales_orders (id) ON DELETE SET NULL,
  CONSTRAINT fk_nfcsub_inv FOREIGN KEY (invoice_id) REFERENCES invoices (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------- Commandes de cartes (production)
CREATE TABLE IF NOT EXISTS nfc_card_production_jobs (
  id                  INT UNSIGNED NOT NULL AUTO_INCREMENT,
  number              VARCHAR(40) NOT NULL,
  customer_id         INT UNSIGNED NOT NULL,
  card_product_id     INT UNSIGNED NOT NULL,
  route               ENUM('ready_made','custom') NOT NULL,
  quantity            INT UNSIGNED NOT NULL,
  profile_id          INT UNSIGNED NULL COMMENT 'profil principal (les cartes peuvent pointer vers des profils différents)',
  stage               ENUM('new','design','approval','material_prep','printing','personalization','embedding','finishing','programming','qc','ready','delivered','cancelled') NOT NULL DEFAULT 'new',
  status              ENUM('open','on_hold','completed','cancelled') NOT NULL DEFAULT 'open',
  finishings          JSON NULL,
  cost_snapshot       JSON NULL,
  unit_price          DECIMAL(12,2) NOT NULL DEFAULT 0,
  total_price         DECIMAL(14,2) NOT NULL DEFAULT 0,
  total_cost          DECIMAL(14,2) NOT NULL DEFAULT 0,
  quotation_id        INT UNSIGNED NULL,
  sales_order_id      INT UNSIGNED NULL,
  production_order_id INT UNSIGNED NULL,
  assigned_to         INT UNSIGNED NULL,
  deadline            DATE NULL,
  notes               TEXT NULL,
  created_by          INT UNSIGNED NULL,
  created_at          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at          DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
  completed_at        DATETIME NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_nfcj_number (number),
  KEY idx_nfcj_stage (status, stage),
  KEY idx_nfcj_customer (customer_id),
  CONSTRAINT fk_nfcj_customer FOREIGN KEY (customer_id) REFERENCES customers (id),
  CONSTRAINT fk_nfcj_product FOREIGN KEY (card_product_id) REFERENCES nfc_card_products (id),
  CONSTRAINT fk_nfcj_profile FOREIGN KEY (profile_id) REFERENCES nfc_digital_profiles (id) ON DELETE SET NULL,
  CONSTRAINT fk_nfcj_so FOREIGN KEY (sales_order_id) REFERENCES sales_orders (id) ON DELETE SET NULL,
  CONSTRAINT fk_nfcj_po FOREIGN KEY (production_order_id) REFERENCES production_orders (id) ON DELETE SET NULL,
  CONSTRAINT fk_nfcj_assigned FOREIGN KEY (assigned_to) REFERENCES users (id) ON DELETE SET NULL,
  CONSTRAINT fk_nfcj_user FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS nfc_chips (
  id                INT UNSIGNED NOT NULL AUTO_INCREMENT,
  uid               VARCHAR(20) NOT NULL COMMENT 'UID hexadécimal (7 octets pour NTAG) — identifiant, jamais un secret',
  chip_model_id     INT UNSIGNED NOT NULL,
  batch_id          INT UNSIGNED NULL,
  status            ENUM('available','reserved','assigned','programmed','verified','defective','blocked') NOT NULL DEFAULT 'available',
  registered_via    ENUM('import','bridge','manual') NOT NULL DEFAULT 'manual',
  detected_model    VARCHAR(20) NULL,
  is_demo           TINYINT(1) NOT NULL DEFAULT 0,
  stock_consumed_at DATETIME NULL COMMENT 'sortie de stock POS effectuée',
  last_seen_at      DATETIME NULL,
  notes             VARCHAR(255) NULL,
  created_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at        DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_nfcch_uid (uid),
  KEY idx_nfcch_status (chip_model_id, status),
  KEY idx_nfcch_batch (batch_id),
  CONSTRAINT fk_nfcch_model FOREIGN KEY (chip_model_id) REFERENCES nfc_chip_models (id),
  CONSTRAINT fk_nfcch_batch FOREIGN KEY (batch_id) REFERENCES nfc_chip_batches (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Une ligne par carte physique : profil visé, puce liée (une puce = une carte = une commande)
CREATE TABLE IF NOT EXISTS nfc_chip_assignments (
  id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  card_job_id    INT UNSIGNED NOT NULL,
  unit_no        INT UNSIGNED NOT NULL,
  profile_id     INT UNSIGNED NOT NULL,
  chip_id        INT UNSIGNED NULL,
  url            VARCHAR(255) NOT NULL COMMENT 'URL écrite dans la puce (= URL du QR imprimé)',
  status         ENUM('pending','programmed','verified','qc_passed','qc_failed','defective','delivered','revoked') NOT NULL DEFAULT 'pending',
  is_demo        TINYINT(1) NOT NULL DEFAULT 0,
  attempts       SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  replaces_id    INT UNSIGNED NULL COMMENT 'carte refaite après défaut',
  programmed_at  DATETIME NULL,
  verified_at    DATETIME NULL,
  qc_at          DATETIME NULL,
  delivered_at   DATETIME NULL,
  revoked_at     DATETIME NULL,
  revoke_reason  VARCHAR(255) NULL,
  created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at     DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_nfcas_unit (card_job_id, unit_no),
  UNIQUE KEY uq_nfcas_chip (chip_id),
  KEY idx_nfcas_status (card_job_id, status),
  KEY idx_nfcas_profile (profile_id),
  CONSTRAINT fk_nfcas_job FOREIGN KEY (card_job_id) REFERENCES nfc_card_production_jobs (id) ON DELETE CASCADE,
  CONSTRAINT fk_nfcas_profile FOREIGN KEY (profile_id) REFERENCES nfc_digital_profiles (id),
  CONSTRAINT fk_nfcas_chip FOREIGN KEY (chip_id) REFERENCES nfc_chips (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS nfc_inventory_transactions (
  id                INT UNSIGNED NOT NULL AUTO_INCREMENT,
  kind              ENUM('receive','register','reserve','release','assign','program','verify','consume','defective','block','unblock','adjust') NOT NULL,
  chip_model_id     INT UNSIGNED NOT NULL,
  batch_id          INT UNSIGNED NULL,
  chip_id           INT UNSIGNED NULL,
  card_job_id       INT UNSIGNED NULL,
  quantity          INT NOT NULL DEFAULT 1,
  stock_movement_id INT UNSIGNED NULL COMMENT 'mouvement de stock POS correspondant',
  user_id           INT UNSIGNED NULL,
  note              VARCHAR(255) NULL,
  created_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_nfcit_model (chip_model_id, created_at),
  KEY idx_nfcit_chip (chip_id),
  KEY idx_nfcit_job (card_job_id),
  CONSTRAINT fk_nfcit_model FOREIGN KEY (chip_model_id) REFERENCES nfc_chip_models (id),
  CONSTRAINT fk_nfcit_batch FOREIGN KEY (batch_id) REFERENCES nfc_chip_batches (id) ON DELETE SET NULL,
  CONSTRAINT fk_nfcit_chip FOREIGN KEY (chip_id) REFERENCES nfc_chips (id) ON DELETE SET NULL,
  CONSTRAINT fk_nfcit_job FOREIGN KEY (card_job_id) REFERENCES nfc_card_production_jobs (id) ON DELETE SET NULL,
  CONSTRAINT fk_nfcit_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------- Conception
CREATE TABLE IF NOT EXISTS nfc_card_templates (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  code        VARCHAR(40) NOT NULL,
  name        VARCHAR(120) NOT NULL,
  name_ar     VARCHAR(120) NULL,
  route       ENUM('any','ready_made','custom') NOT NULL DEFAULT 'any',
  layout      JSON NOT NULL COMMENT 'mise en page du studio (85 × 55, recto / verso)',
  zones       JSON NOT NULL COMMENT 'zones antenne / puce / symbole NFC',
  is_system   TINYINT(1) NOT NULL DEFAULT 0,
  is_active   TINYINT(1) NOT NULL DEFAULT 1,
  created_by  INT UNSIGNED NULL,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_nfct_code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS nfc_card_assets (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  kind        ENUM('icon','logo','image') NOT NULL,
  code        VARCHAR(40) NULL,
  name        VARCHAR(120) NOT NULL,
  src         VARCHAR(80) NOT NULL COMMENT 'référence du studio (asset:…)',
  customer_id INT UNSIGNED NULL,
  created_by  INT UNSIGNED NULL,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_nfcast_code (code),
  CONSTRAINT fk_nfcast_customer FOREIGN KEY (customer_id) REFERENCES customers (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS nfc_card_designs (
  id                    INT UNSIGNED NOT NULL AUTO_INCREMENT,
  card_job_id           INT UNSIGNED NOT NULL,
  stationery_design_id  INT UNSIGNED NOT NULL COMMENT 'création du studio (mise en page, versions, PDF)',
  template_id           INT UNSIGNED NULL,
  status                ENUM('draft','waiting_approval','approved','changes_requested','rejected') NOT NULL DEFAULT 'draft',
  approved_version_id   INT UNSIGNED NULL,
  last_check            JSON NULL,
  created_at            DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at            DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_nfcd_job (card_job_id),
  UNIQUE KEY uq_nfcd_st (stationery_design_id),
  CONSTRAINT fk_nfcd_job FOREIGN KEY (card_job_id) REFERENCES nfc_card_production_jobs (id) ON DELETE CASCADE,
  CONSTRAINT fk_nfcd_st FOREIGN KEY (stationery_design_id) REFERENCES stationery_designs (id),
  CONSTRAINT fk_nfcd_tpl FOREIGN KEY (template_id) REFERENCES nfc_card_templates (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS nfc_card_design_elements (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  design_id   INT UNSIGNED NOT NULL,
  side        TINYINT UNSIGNED NOT NULL DEFAULT 0,
  kind        ENUM('antenna_zone','chip_zone','nfc_symbol','keep_out') NOT NULL,
  x_mm        DECIMAL(7,2) NOT NULL,
  y_mm        DECIMAL(7,2) NOT NULL,
  w_mm        DECIMAL(7,2) NOT NULL,
  h_mm        DECIMAL(7,2) NOT NULL,
  note        VARCHAR(255) NULL,
  PRIMARY KEY (id),
  KEY idx_nfcde_design (design_id),
  CONSTRAINT fk_nfcde_design FOREIGN KEY (design_id) REFERENCES nfc_card_designs (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS nfc_card_design_versions (
  id                    INT UNSIGNED NOT NULL AUTO_INCREMENT,
  design_id             INT UNSIGNED NOT NULL,
  version_no            INT UNSIGNED NOT NULL,
  stationery_version_id INT UNSIGNED NULL,
  zones                 JSON NOT NULL,
  check_result          JSON NULL,
  checksum              CHAR(64) NULL COMMENT 'SHA-256 du PDF figé',
  proof_id              INT UNSIGNED NULL,
  created_by            INT UNSIGNED NULL,
  created_at            DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_nfcdv (design_id, version_no),
  CONSTRAINT fk_nfcdv_design FOREIGN KEY (design_id) REFERENCES nfc_card_designs (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS nfc_design_approvals (
  id                INT UNSIGNED NOT NULL AUTO_INCREMENT,
  design_id         INT UNSIGNED NOT NULL,
  design_version_id INT UNSIGNED NULL,
  proof_id          INT UNSIGNED NULL,
  decision          ENUM('sent','approved','changes_requested','rejected','override') NOT NULL,
  decided_by        VARCHAR(150) NULL,
  note              VARCHAR(500) NULL,
  created_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_nfcda_design (design_id, created_at),
  CONSTRAINT fk_nfcda_design FOREIGN KEY (design_id) REFERENCES nfc_card_designs (id) ON DELETE CASCADE,
  CONSTRAINT fk_nfcda_proof FOREIGN KEY (proof_id) REFERENCES client_proofs (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------- Matériel & programmation
CREATE TABLE IF NOT EXISTS nfc_readers (
  id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  name           VARCHAR(120) NOT NULL,
  location       VARCHAR(120) NULL,
  key_id         CHAR(16) NOT NULL COMMENT 'identifiant public du poste',
  secret_enc     TEXT NOT NULL COMMENT 'clé de signature HMAC chiffrée',
  is_demo        TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'lecteur de démonstration : jamais de production',
  status         ENUM('pending','active','disabled') NOT NULL DEFAULT 'pending',
  device_name    VARCHAR(190) NULL COMMENT 'nom PC/SC rapporté par le pont',
  bridge_version VARCHAR(20) NULL,
  last_seen_at   DATETIME NULL,
  last_ip        VARCHAR(45) NULL,
  created_by     INT UNSIGNED NULL,
  created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_nfcr_key (key_id),
  CONSTRAINT fk_nfcr_user FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS nfc_hardware_logs (
  id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  reader_id   INT UNSIGNED NULL,
  event       VARCHAR(40) NOT NULL,
  nonce       CHAR(32) NULL COMMENT 'anti-rejeu',
  ip          VARCHAR(45) NULL,
  details     VARCHAR(1000) NULL,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_nfchl_nonce (reader_id, nonce),
  KEY idx_nfchl_reader (reader_id, created_at),
  CONSTRAINT fk_nfchl_reader FOREIGN KEY (reader_id) REFERENCES nfc_readers (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS nfc_programming_jobs (
  id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
  card_job_id      INT UNSIGNED NULL,
  reader_id        INT UNSIGNED NOT NULL,
  mode             ENUM('program','verify','register') NOT NULL DEFAULT 'program',
  register_batch_id INT UNSIGNED NULL,
  status           ENUM('open','completed','cancelled') NOT NULL DEFAULT 'open',
  total            INT UNSIGNED NOT NULL DEFAULT 0,
  done_count       INT UNSIGNED NOT NULL DEFAULT 0,
  failed_count     INT UNSIGNED NOT NULL DEFAULT 0,
  current_unit_id  INT UNSIGNED NULL,
  created_by       INT UNSIGNED NULL,
  created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  completed_at     DATETIME NULL,
  PRIMARY KEY (id),
  KEY idx_nfcpj_reader (reader_id, status),
  CONSTRAINT fk_nfcpj_job FOREIGN KEY (card_job_id) REFERENCES nfc_card_production_jobs (id) ON DELETE CASCADE,
  CONSTRAINT fk_nfcpj_reader FOREIGN KEY (reader_id) REFERENCES nfc_readers (id),
  CONSTRAINT fk_nfcpj_batch FOREIGN KEY (register_batch_id) REFERENCES nfc_chip_batches (id) ON DELETE SET NULL,
  CONSTRAINT fk_nfcpj_user FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS nfc_programming_logs (
  id                 BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  programming_job_id INT UNSIGNED NULL,
  unit_id            INT UNSIGNED NULL,
  reader_id          INT UNSIGNED NOT NULL,
  chip_id            INT UNSIGNED NULL,
  uid                VARCHAR(20) NULL,
  detected_model     VARCHAR(20) NULL,
  step               ENUM('detect','write','readback','verify','register') NOT NULL,
  result             ENUM('success','failure') NOT NULL,
  error_code         VARCHAR(40) NULL,
  message            VARCHAR(500) NULL,
  expected_url       VARCHAR(255) NULL,
  readback_url       VARCHAR(255) NULL,
  attempt_no         SMALLINT UNSIGNED NOT NULL DEFAULT 1,
  duration_ms        INT UNSIGNED NULL,
  is_demo            TINYINT(1) NOT NULL DEFAULT 0,
  created_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_nfcpl_job (programming_job_id),
  KEY idx_nfcpl_unit (unit_id),
  KEY idx_nfcpl_uid (uid),
  CONSTRAINT fk_nfcpl_pj FOREIGN KEY (programming_job_id) REFERENCES nfc_programming_jobs (id) ON DELETE SET NULL,
  CONSTRAINT fk_nfcpl_unit FOREIGN KEY (unit_id) REFERENCES nfc_chip_assignments (id) ON DELETE SET NULL,
  CONSTRAINT fk_nfcpl_reader FOREIGN KEY (reader_id) REFERENCES nfc_readers (id),
  CONSTRAINT fk_nfcpl_chip FOREIGN KEY (chip_id) REFERENCES nfc_chips (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS nfc_ndef_records (
  id                 INT UNSIGNED NOT NULL AUTO_INCREMENT,
  unit_id            INT UNSIGNED NOT NULL,
  chip_id            INT UNSIGNED NULL,
  programming_log_id BIGINT UNSIGNED NULL,
  record_type        CHAR(1) NOT NULL DEFAULT 'U',
  uri_prefix         TINYINT UNSIGNED NOT NULL,
  payload            VARCHAR(255) NOT NULL,
  bytes_hex          VARCHAR(1800) NOT NULL COMMENT 'octets écrits à partir de la page 4 (TLV + terminateur)',
  bytes_len          SMALLINT UNSIGNED NOT NULL,
  sha256             CHAR(64) NOT NULL,
  verified           TINYINT(1) NOT NULL DEFAULT 0,
  created_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_nfcnd_unit (unit_id),
  CONSTRAINT fk_nfcnd_unit FOREIGN KEY (unit_id) REFERENCES nfc_chip_assignments (id) ON DELETE CASCADE,
  CONSTRAINT fk_nfcnd_chip FOREIGN KEY (chip_id) REFERENCES nfc_chips (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------- Production, contrôle, livraison
CREATE TABLE IF NOT EXISTS nfc_card_assembly_records (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  card_job_id   INT UNSIGNED NOT NULL,
  stage         VARCHAR(30) NOT NULL,
  operator_id   INT UNSIGNED NULL,
  qty_done      INT UNSIGNED NOT NULL DEFAULT 0,
  qty_defective INT UNSIGNED NOT NULL DEFAULT 0,
  waste_qty     INT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'cartes vierges / matières perdues',
  minutes       DECIMAL(8,2) NOT NULL DEFAULT 0,
  notes         VARCHAR(500) NULL,
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_nfcar_job (card_job_id, stage),
  CONSTRAINT fk_nfcar_job FOREIGN KEY (card_job_id) REFERENCES nfc_card_production_jobs (id) ON DELETE CASCADE,
  CONSTRAINT fk_nfcar_user FOREIGN KEY (operator_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS nfc_quality_checks (
  id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  card_job_id  INT UNSIGNED NOT NULL,
  unit_id      INT UNSIGNED NULL,
  check_type   ENUM('chip_detect','ndef_verify','url_valid','nfc_tap','qr_scan','physical','print') NOT NULL,
  result       ENUM('pass','fail') NOT NULL,
  is_automatic TINYINT(1) NOT NULL DEFAULT 0,
  evidence     VARCHAR(500) NULL,
  operator_id  INT UNSIGNED NULL,
  created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_nfcqc_job (card_job_id, unit_id),
  CONSTRAINT fk_nfcqc_job FOREIGN KEY (card_job_id) REFERENCES nfc_card_production_jobs (id) ON DELETE CASCADE,
  CONSTRAINT fk_nfcqc_unit FOREIGN KEY (unit_id) REFERENCES nfc_chip_assignments (id) ON DELETE CASCADE,
  CONSTRAINT fk_nfcqc_user FOREIGN KEY (operator_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS nfc_card_delivery_records (
  id                 INT UNSIGNED NOT NULL AUTO_INCREMENT,
  card_job_id        INT UNSIGNED NOT NULL,
  delivery_id        INT UNSIGNED NULL COMMENT 'bon de livraison POS',
  quantity           INT UNSIGNED NOT NULL,
  method             ENUM('pickup','courier','shipping') NOT NULL DEFAULT 'pickup',
  recipient          VARCHAR(150) NULL,
  profiles_activated TINYINT(1) NOT NULL DEFAULT 0,
  notes              VARCHAR(500) NULL,
  delivered_at       DATETIME NOT NULL,
  created_by         INT UNSIGNED NULL,
  created_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_nfcdl_job (card_job_id),
  CONSTRAINT fk_nfcdl_job FOREIGN KEY (card_job_id) REFERENCES nfc_card_production_jobs (id) ON DELETE CASCADE,
  CONSTRAINT fk_nfcdl_delivery FOREIGN KEY (delivery_id) REFERENCES deliveries (id) ON DELETE SET NULL,
  CONSTRAINT fk_nfcdl_user FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------- Données de base
INSERT IGNORE INTO document_sequences (doc_type, label, prefix, format, padding, reset_policy) VALUES
('nfc_job', 'Commande de cartes NFC', 'NFC', '{PREFIX}-{YYYY}-{SEQ}', 5, 'yearly'),
('nfc_profile', 'Profil NFC hébergé', 'NFP', '{PREFIX}-{YYYY}-{SEQ}', 5, 'yearly'),
('nfc_batch', 'Lot de puces NFC', 'NFL', '{PREFIX}-{YYYY}-{SEQ}', 4, 'yearly');

INSERT IGNORE INTO stationery_document_types (code, category_id, name, name_ar, page_format, width_mm, height_mm, sides, default_qty, sort_order)
SELECT 'nfc_business_card', c.id, 'Carte de visite NFC', 'بطاقة أعمال NFC', 'custom', 85.00, 55.00, 2, 100, 5
  FROM stationery_categories c WHERE c.code = 'business';

INSERT IGNORE INTO permissions (code, module, name) VALUES
('nfc.view', 'nfc', 'Voir le module cartes NFC'),
('nfc.create', 'nfc', 'Créer des commandes de cartes NFC'),
('nfc.products', 'nfc', 'Gérer produits, matières, finitions et coûts NFC'),
('nfc.inventory', 'nfc', 'Gérer le stock de puces (lots, UID, statuts)'),
('nfc.design', 'nfc', 'Concevoir les cartes et envoyer les BAT'),
('nfc.profiles', 'nfc', 'Gérer les profils numériques hébergés'),
('nfc.program', 'nfc', 'Programmer et vérifier les puces'),
('nfc.hardware', 'nfc', 'Gérer les postes et lecteurs NFC'),
('nfc.production', 'nfc', 'Suivre la production des cartes NFC'),
('nfc.qc', 'nfc', 'Contrôle qualité des cartes NFC'),
('nfc.analytics', 'nfc', 'Voir les statistiques des profils'),
('nfc.settings', 'nfc', 'Modifier les réglages du module NFC');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON p.module = 'nfc' WHERE r.code IN ('admin', 'manager');
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON p.code IN ('nfc.view', 'nfc.create', 'nfc.design', 'nfc.profiles', 'nfc.analytics') WHERE r.code = 'designer';
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON p.code IN ('nfc.view', 'nfc.program', 'nfc.production', 'nfc.qc') WHERE r.code = 'production';
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON p.code IN ('nfc.view', 'nfc.inventory') WHERE r.code = 'stock';
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON p.code IN ('nfc.view', 'nfc.create') WHERE r.code = 'cashier';

INSERT IGNORE INTO settings (setting_group, setting_key, setting_value, value_type) VALUES
('nfc', 'nfc_public_base_url', 'https://card.hocreative.shop', 'string'),
('nfc', 'nfc_allow_demo', '0', 'bool'),
('nfc', 'nfc_auto_register_uid', '1', 'bool'),
('nfc', 'nfc_max_attempts', '3', 'int'),
('nfc', 'nfc_signature_window', '300', 'int'),
('nfc', 'nfc_require_https', '1', 'bool'),
('nfc', 'nfc_default_hosting_price', '120', 'string'),
('nfc', 'nfc_hosting_grace_days', '30', 'int'),
('nfc', 'nfc_analytics_retention_days', '395', 'int'),
('nfc', 'nfc_profile_rate_limit', '60', 'int');
