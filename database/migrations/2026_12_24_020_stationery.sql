-- =====================================================================
-- HO CREATIVE — Smart Stationery & Document Designer
-- Papeterie professionnelle et documents d'affaires : catalogue, profils de marque client,
-- concepteur visuel, modèles, numérotation, carnets NCR, coûts, BAT, production, portail B2B.
-- Réutilise : customers, products (prix POS), quotations, sales_orders, production_orders,
-- production_files, client_proofs (BAT et lien sécurisé), serial_numbering_series +
-- serial_number_allocations (numérotation sans doublon), imposition_papers (tarifs papier),
-- machines, materials (stock), portal_customers, notifications, document_sequences.
-- Aucune table existante n'est modifiée.
-- =====================================================================

-- Familles de documents (A–E) et secteurs d'activité
CREATE TABLE IF NOT EXISTS stationery_categories (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  code        VARCHAR(40) NOT NULL,
  kind        ENUM('family','sector') NOT NULL DEFAULT 'family',
  name        VARCHAR(120) NOT NULL,
  name_ar     VARCHAR(120) NULL,
  icon        VARCHAR(40) NOT NULL DEFAULT 'bi-file-earmark',
  sort_order  SMALLINT NOT NULL DEFAULT 0,
  is_active   TINYINT(1) NOT NULL DEFAULT 1,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at  DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_stc_code (code),
  KEY idx_stc_kind (kind, sort_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Types de documents (format, recto/verso, numérotation, carnet, médical, produit POS lié)
CREATE TABLE IF NOT EXISTS stationery_document_types (
  id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
  code            VARCHAR(50) NOT NULL,
  category_id     INT UNSIGNED NOT NULL,
  name            VARCHAR(150) NOT NULL,
  name_ar         VARCHAR(150) NULL,
  page_format     VARCHAR(20) NOT NULL DEFAULT 'A4',
  width_mm        DECIMAL(7,2) NOT NULL DEFAULT 210.00,
  height_mm       DECIMAL(7,2) NOT NULL DEFAULT 297.00,
  sides           TINYINT UNSIGNED NOT NULL DEFAULT 1,
  is_numbered     TINYINT(1) NOT NULL DEFAULT 0,
  is_carnet       TINYINT(1) NOT NULL DEFAULT 0,
  is_medical      TINYINT(1) NOT NULL DEFAULT 0,
  default_qty     INT UNSIGNED NOT NULL DEFAULT 500,
  product_id      INT UNSIGNED NULL COMMENT 'article POS utilisé pour le devis / la commande',
  sort_order      SMALLINT NOT NULL DEFAULT 0,
  is_active       TINYINT(1) NOT NULL DEFAULT 1,
  created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at      DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_std_code (code),
  KEY idx_std_cat (category_id, sort_order),
  CONSTRAINT fk_std_cat FOREIGN KEY (category_id) REFERENCES stationery_categories (id),
  CONSTRAINT fk_std_product FOREIGN KEY (product_id) REFERENCES products (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Profils de marque client (plusieurs par client : sociétés, agences, succursales)
CREATE TABLE IF NOT EXISTS stationery_customer_profiles (
  id                     INT UNSIGNED NOT NULL AUTO_INCREMENT,
  customer_id            INT UNSIGNED NOT NULL,
  label                  VARCHAR(120) NOT NULL,
  company_name           VARCHAR(190) NOT NULL,
  company_name_ar        VARCHAR(190) NULL,
  activity               VARCHAR(190) NULL,
  activity_ar            VARCHAR(190) NULL,
  address                VARCHAR(255) NULL,
  address_ar             VARCHAR(255) NULL,
  city                   VARCHAR(100) NULL,
  phone                  VARCHAR(40) NULL,
  phone2                 VARCHAR(40) NULL,
  email                  VARCHAR(190) NULL,
  website                VARCHAR(190) NULL,
  ice                    VARCHAR(30) NULL,
  if_number              VARCHAR(30) NULL,
  rc                     VARCHAR(40) NULL,
  patente                VARCHAR(40) NULL,
  cnss                   VARCHAR(40) NULL,
  logo                   VARCHAR(60) NULL COMMENT 'asset:<hash>.png dans le stockage privé',
  brand_color            CHAR(7) NOT NULL DEFAULT '#1f3a93',
  brand2_color           CHAR(7) NOT NULL DEFAULT '#f39c12',
  font_family            VARCHAR(40) NOT NULL DEFAULT 'sans',
  socials                JSON NULL,
  preferences            JSON NULL,
  authorized_contact     VARCHAR(150) NULL,
  authorized_phone       VARCHAR(40) NULL,
  is_default             TINYINT(1) NOT NULL DEFAULT 0,
  -- Professionnels de santé : informations fournies par le client et vérifiées par l'équipe
  is_medical             TINYINT(1) NOT NULL DEFAULT 0,
  medical_title          VARCHAR(150) NULL,
  medical_specialty      VARCHAR(150) NULL,
  medical_registration   VARCHAR(80) NULL COMMENT 'n° d''inscription à l''Ordre, fourni par le praticien',
  medical_verified_by    INT UNSIGNED NULL,
  medical_verified_at    DATETIME NULL,
  medical_verification   VARCHAR(255) NULL COMMENT 'pièce présentée (carte de l''Ordre, autorisation…)',
  created_by             INT UNSIGNED NULL,
  created_at             DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at             DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  deleted_at             DATETIME NULL,
  PRIMARY KEY (id),
  KEY idx_stp_customer (customer_id, deleted_at),
  CONSTRAINT fk_stp_customer FOREIGN KEY (customer_id) REFERENCES customers (id) ON DELETE CASCADE,
  CONSTRAINT fk_stp_verifier FOREIGN KEY (medical_verified_by) REFERENCES users (id) ON DELETE SET NULL,
  CONSTRAINT fk_stp_creator FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Polices personnalisées (TTF / OTF à contours TrueType), incorporées dans les PDF
CREATE TABLE IF NOT EXISTS stationery_fonts (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  name        VARCHAR(100) NOT NULL,
  file_name   VARCHAR(60) NOT NULL,
  supports_ar TINYINT(1) NOT NULL DEFAULT 0,
  created_by  INT UNSIGNED NULL,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_stf_file (file_name),
  CONSTRAINT fk_stf_creator FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Bibliothèque de modèles
CREATE TABLE IF NOT EXISTS stationery_templates (
  id                INT UNSIGNED NOT NULL AUTO_INCREMENT,
  code              VARCHAR(60) NULL,
  name              VARCHAR(150) NOT NULL,
  name_ar           VARCHAR(150) NULL,
  document_type_id  INT UNSIGNED NOT NULL,
  sector_id         INT UNSIGNED NULL,
  language          ENUM('fr','ar','mixed') NOT NULL DEFAULT 'fr',
  tier              ENUM('free','premium') NOT NULL DEFAULT 'free',
  customer_id       INT UNSIGNED NULL COMMENT 'modèle réservé à un client',
  is_starter        TINYINT(1) NOT NULL DEFAULT 0,
  portal_visible    TINYINT(1) NOT NULL DEFAULT 0,
  layout            LONGTEXT NOT NULL,
  version           INT UNSIGNED NOT NULL DEFAULT 1,
  usage_count       INT UNSIGNED NOT NULL DEFAULT 0,
  last_used_at      DATETIME NULL,
  created_by        INT UNSIGNED NULL,
  created_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at        DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  archived_at       DATETIME NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_stt_code (code),
  KEY idx_stt_type (document_type_id, archived_at),
  KEY idx_stt_sector (sector_id),
  KEY idx_stt_customer (customer_id),
  CONSTRAINT fk_stt_type FOREIGN KEY (document_type_id) REFERENCES stationery_document_types (id),
  CONSTRAINT fk_stt_sector FOREIGN KEY (sector_id) REFERENCES stationery_categories (id) ON DELETE SET NULL,
  CONSTRAINT fk_stt_customer FOREIGN KEY (customer_id) REFERENCES customers (id) ON DELETE CASCADE,
  CONSTRAINT fk_stt_creator FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS stationery_template_versions (
  id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  template_id  INT UNSIGNED NOT NULL,
  version_no   INT UNSIGNED NOT NULL,
  layout       LONGTEXT NOT NULL,
  note         VARCHAR(255) NULL,
  created_by   INT UNSIGNED NULL,
  created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_sttv (template_id, version_no),
  CONSTRAINT fk_sttv_tpl FOREIGN KEY (template_id) REFERENCES stationery_templates (id) ON DELETE CASCADE,
  CONSTRAINT fk_sttv_user FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS stationery_template_favorites (
  user_id      INT UNSIGNED NOT NULL,
  template_id  INT UNSIGNED NOT NULL,
  created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id, template_id),
  CONSTRAINT fk_stfav_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
  CONSTRAINT fk_stfav_tpl FOREIGN KEY (template_id) REFERENCES stationery_templates (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Séries de numérotation papeterie : s'appuient sur serial_numbering_series (verrou + plages uniques)
CREATE TABLE IF NOT EXISTS stationery_numbering_series (
  id                 INT UNSIGNED NOT NULL AUTO_INCREMENT,
  name               VARCHAR(150) NOT NULL,
  customer_id        INT UNSIGNED NULL,
  document_type_id   INT UNSIGNED NULL,
  serial_series_id   INT UNSIGNED NOT NULL COMMENT 'série en cours (change à chaque remise à zéro annuelle)',
  reset_rule         ENUM('never','yearly') NOT NULL DEFAULT 'never',
  period             CHAR(4) NULL,
  is_active          TINYINT(1) NOT NULL DEFAULT 1,
  created_by         INT UNSIGNED NULL,
  created_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at         DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_stns_customer (customer_id),
  CONSTRAINT fk_stns_customer FOREIGN KEY (customer_id) REFERENCES customers (id) ON DELETE SET NULL,
  CONSTRAINT fk_stns_type FOREIGN KEY (document_type_id) REFERENCES stationery_document_types (id) ON DELETE SET NULL,
  CONSTRAINT fk_stns_serial FOREIGN KEY (serial_series_id) REFERENCES serial_numbering_series (id),
  CONSTRAINT fk_stns_creator FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Créations (documents conçus pour un client)
CREATE TABLE IF NOT EXISTS stationery_designs (
  id                   INT UNSIGNED NOT NULL AUTO_INCREMENT,
  number               VARCHAR(40) NOT NULL,
  customer_id          INT UNSIGNED NOT NULL,
  profile_id           INT UNSIGNED NULL,
  template_id          INT UNSIGNED NULL,
  document_type_id     INT UNSIGNED NOT NULL,
  title                VARCHAR(190) NOT NULL,
  status               ENUM('draft','design','waiting_info','waiting_approval','approved','ready','printing','finishing','quality_control','ready_delivery','delivered','cancelled') NOT NULL DEFAULT 'draft',
  layout               LONGTEXT NOT NULL,
  version              INT UNSIGNED NOT NULL DEFAULT 1 COMMENT 'révision courante (verrou optimiste)',
  quantity             INT UNSIGNED NOT NULL DEFAULT 500,
  paper_id             INT UNSIGNED NULL,
  machine_id           INT UNSIGNED NULL,
  finishing            JSON NULL,
  numbering_id         INT UNSIGNED NULL,
  approved_version_id  INT UNSIGNED NULL,
  proof_id             INT UNSIGNED NULL,
  quotation_id         INT UNSIGNED NULL,
  sales_order_id       INT UNSIGNED NULL,
  production_order_id  INT UNSIGNED NULL,
  portal_request_id    INT UNSIGNED NULL,
  reorder_of_id        INT UNSIGNED NULL,
  total_cost           DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  price_ht             DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  deadline             DATE NULL,
  instructions         TEXT NULL,
  assigned_to          INT UNSIGNED NULL,
  design_started_at    DATETIME NULL,
  proof_sent_at        DATETIME NULL,
  approved_at          DATETIME NULL,
  production_started_at DATETIME NULL,
  delivered_at         DATETIME NULL,
  created_by           INT UNSIGNED NULL,
  created_at           DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at           DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  deleted_at           DATETIME NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_sdz_number (number),
  KEY idx_sdz_customer (customer_id, deleted_at),
  KEY idx_sdz_status (status, deleted_at),
  KEY idx_sdz_type (document_type_id),
  KEY idx_sdz_so (sales_order_id),
  KEY idx_sdz_po (production_order_id),
  CONSTRAINT fk_sdz_customer FOREIGN KEY (customer_id) REFERENCES customers (id),
  CONSTRAINT fk_sdz_profile FOREIGN KEY (profile_id) REFERENCES stationery_customer_profiles (id) ON DELETE SET NULL,
  CONSTRAINT fk_sdz_tpl FOREIGN KEY (template_id) REFERENCES stationery_templates (id) ON DELETE SET NULL,
  CONSTRAINT fk_sdz_type FOREIGN KEY (document_type_id) REFERENCES stationery_document_types (id),
  CONSTRAINT fk_sdz_paper FOREIGN KEY (paper_id) REFERENCES imposition_papers (id) ON DELETE SET NULL,
  CONSTRAINT fk_sdz_machine FOREIGN KEY (machine_id) REFERENCES machines (id) ON DELETE SET NULL,
  CONSTRAINT fk_sdz_numbering FOREIGN KEY (numbering_id) REFERENCES stationery_numbering_series (id) ON DELETE SET NULL,
  CONSTRAINT fk_sdz_proof FOREIGN KEY (proof_id) REFERENCES client_proofs (id) ON DELETE SET NULL,
  CONSTRAINT fk_sdz_quote FOREIGN KEY (quotation_id) REFERENCES quotations (id) ON DELETE SET NULL,
  CONSTRAINT fk_sdz_so FOREIGN KEY (sales_order_id) REFERENCES sales_orders (id) ON DELETE SET NULL,
  CONSTRAINT fk_sdz_po FOREIGN KEY (production_order_id) REFERENCES production_orders (id) ON DELETE SET NULL,
  CONSTRAINT fk_sdz_reorder FOREIGN KEY (reorder_of_id) REFERENCES stationery_designs (id) ON DELETE SET NULL,
  CONSTRAINT fk_sdz_assignee FOREIGN KEY (assigned_to) REFERENCES users (id) ON DELETE SET NULL,
  CONSTRAINT fk_sdz_creator FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Versions figées (BAT) : mise en page, PDF, empreinte SHA-256, contrôle avant impression
CREATE TABLE IF NOT EXISTS stationery_design_versions (
  id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  design_id    INT UNSIGNED NOT NULL,
  version_no   INT UNSIGNED NOT NULL,
  layout       LONGTEXT NOT NULL,
  specs        JSON NULL,
  pdf_path     VARCHAR(255) NULL,
  checksum     CHAR(64) NULL,
  preflight    JSON NULL,
  status       ENUM('proof','approved','superseded','rejected') NOT NULL DEFAULT 'proof',
  proof_version_id INT UNSIGNED NULL COMMENT 'version du BAT client (client_proof_versions)',
  note         VARCHAR(255) NULL,
  created_by   INT UNSIGNED NULL,
  created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_sdv (design_id, version_no),
  CONSTRAINT fk_sdv_design FOREIGN KEY (design_id) REFERENCES stationery_designs (id) ON DELETE CASCADE,
  CONSTRAINT fk_sdv_user FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Plages réservées : une ligne = une allocation unique dans serial_number_allocations
CREATE TABLE IF NOT EXISTS stationery_numbering_reservations (
  id                INT UNSIGNED NOT NULL AUTO_INCREMENT,
  numbering_id      INT UNSIGNED NOT NULL,
  serial_series_id  INT UNSIGNED NOT NULL,
  allocation_id     INT UNSIGNED NOT NULL,
  design_id         INT UNSIGNED NULL,
  first_number      BIGINT UNSIGNED NOT NULL,
  last_number       BIGINT UNSIGNED NOT NULL,
  quantity          INT UNSIGNED NOT NULL,
  first_code        VARCHAR(120) NOT NULL,
  last_code         VARCHAR(120) NOT NULL,
  status            ENUM('reserved','printed','cancelled') NOT NULL DEFAULT 'reserved',
  note              VARCHAR(255) NULL,
  cancel_reason     VARCHAR(255) NULL,
  created_by        INT UNSIGNED NULL,
  created_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at        DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_stnr_alloc (allocation_id),
  KEY idx_stnr_series (numbering_id, first_number),
  KEY idx_stnr_design (design_id),
  CONSTRAINT fk_stnr_series FOREIGN KEY (numbering_id) REFERENCES stationery_numbering_series (id),
  CONSTRAINT fk_stnr_serial FOREIGN KEY (serial_series_id) REFERENCES serial_numbering_series (id),
  CONSTRAINT fk_stnr_alloc FOREIGN KEY (allocation_id) REFERENCES serial_number_allocations (id),
  CONSTRAINT fk_stnr_design FOREIGN KEY (design_id) REFERENCES stationery_designs (id) ON DELETE SET NULL,
  CONSTRAINT fk_stnr_user FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Carnets : spécifications et exemplaires NCR (couleur de papier, libellé, numéro)
CREATE TABLE IF NOT EXISTS stationery_carnet_specs (
  design_id         INT UNSIGNED NOT NULL,
  sets_per_book     SMALLINT UNSIGNED NOT NULL DEFAULT 50,
  books             INT UNSIGNED NOT NULL DEFAULT 10,
  copies_per_set    TINYINT UNSIGNED NOT NULL DEFAULT 2,
  ncr               TINYINT(1) NOT NULL DEFAULT 1,
  perforation       ENUM('none','line','stub') NOT NULL DEFAULT 'line',
  stub_mm           DECIMAL(5,1) NOT NULL DEFAULT 0.0,
  binding           ENUM('glued_head','stapled','stitched','wire','none') NOT NULL DEFAULT 'glued_head',
  cover             ENUM('none','cardboard','printed') NOT NULL DEFAULT 'cardboard',
  back_cover        ENUM('none','cardboard') NOT NULL DEFAULT 'cardboard',
  cover_lamination  TINYINT(1) NOT NULL DEFAULT 0,
  calc              JSON NULL,
  updated_at        DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (design_id),
  CONSTRAINT fk_stcs_design FOREIGN KEY (design_id) REFERENCES stationery_designs (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS stationery_carnet_copies (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  design_id     INT UNSIGNED NOT NULL,
  copy_no       TINYINT UNSIGNED NOT NULL,
  label         VARCHAR(60) NOT NULL,
  label_ar      VARCHAR(60) NULL,
  paper_color   CHAR(7) NOT NULL DEFAULT '#ffffff',
  paper_id      INT UNSIGNED NULL,
  print_number  TINYINT(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (id),
  UNIQUE KEY uq_stcc (design_id, copy_no),
  CONSTRAINT fk_stcc_design FOREIGN KEY (design_id) REFERENCES stationery_designs (id) ON DELETE CASCADE,
  CONSTRAINT fk_stcc_paper FOREIGN KEY (paper_id) REFERENCES imposition_papers (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Chiffrages successifs (le dernier fait foi ; un prix imposé exige un motif et un droit)
CREATE TABLE IF NOT EXISTS stationery_costings (
  id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
  design_id        INT UNSIGNED NOT NULL,
  input            JSON NOT NULL,
  result           JSON NOT NULL,
  total_cost       DECIMAL(15,2) NOT NULL,
  suggested_price  DECIMAL(15,2) NOT NULL,
  final_price      DECIMAL(15,2) NOT NULL,
  margin_percent   DECIMAL(7,2) NOT NULL,
  override_reason  VARCHAR(255) NULL,
  created_by       INT UNSIGNED NULL,
  created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_stco_design (design_id, id),
  CONSTRAINT fk_stco_design FOREIGN KEY (design_id) REFERENCES stationery_designs (id) ON DELETE CASCADE,
  CONSTRAINT fk_stco_user FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Impositions calculées (feuille, poses, chute, PDF imposé)
CREATE TABLE IF NOT EXISTS stationery_imposition_jobs (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  design_id     INT UNSIGNED NOT NULL,
  version_id    INT UNSIGNED NULL,
  params        JSON NOT NULL,
  per_sheet     SMALLINT UNSIGNED NOT NULL,
  sheets        INT UNSIGNED NOT NULL,
  utilization   DECIMAL(5,2) NOT NULL,
  pdf_path      VARCHAR(255) NULL,
  created_by    INT UNSIGNED NULL,
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_stij_design (design_id),
  CONSTRAINT fk_stij_design FOREIGN KEY (design_id) REFERENCES stationery_designs (id) ON DELETE CASCADE,
  CONSTRAINT fk_stij_version FOREIGN KEY (version_id) REFERENCES stationery_design_versions (id) ON DELETE SET NULL,
  CONSTRAINT fk_stij_user FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Check-list de production (format, coordonnées, logo, orthographe, numérotation, recto/verso, papier, finition)
CREATE TABLE IF NOT EXISTS stationery_production_checklists (
  design_id   INT UNSIGNED NOT NULL,
  item_key    VARCHAR(30) NOT NULL,
  checked_by  INT UNSIGNED NULL,
  checked_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (design_id, item_key),
  CONSTRAINT fk_stpc_design FOREIGN KEY (design_id) REFERENCES stationery_designs (id) ON DELETE CASCADE,
  CONSTRAINT fk_stpc_user FOREIGN KEY (checked_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Portail B2B : demandes des clients et modèles qui leur sont ouverts
CREATE TABLE IF NOT EXISTS stationery_portal_requests (
  id                  INT UNSIGNED NOT NULL AUTO_INCREMENT,
  number              VARCHAR(40) NOT NULL,
  customer_id         INT UNSIGNED NOT NULL,
  portal_customer_id  INT UNSIGNED NULL,
  kind                ENUM('template','custom','reorder') NOT NULL DEFAULT 'template',
  template_id         INT UNSIGNED NULL,
  document_type_id    INT UNSIGNED NULL,
  profile_id          INT UNSIGNED NULL,
  fields              JSON NULL,
  quantity            INT UNSIGNED NOT NULL DEFAULT 500,
  notes               TEXT NULL,
  logo                VARCHAR(60) NULL,
  status              ENUM('submitted','in_design','converted','cancelled') NOT NULL DEFAULT 'submitted',
  design_id           INT UNSIGNED NULL,
  created_at          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at          DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_stpr_number (number),
  KEY idx_stpr_customer (customer_id, id),
  KEY idx_stpr_status (status),
  CONSTRAINT fk_stpr_customer FOREIGN KEY (customer_id) REFERENCES customers (id) ON DELETE CASCADE,
  CONSTRAINT fk_stpr_pc FOREIGN KEY (portal_customer_id) REFERENCES portal_customers (id) ON DELETE SET NULL,
  CONSTRAINT fk_stpr_tpl FOREIGN KEY (template_id) REFERENCES stationery_templates (id) ON DELETE SET NULL,
  CONSTRAINT fk_stpr_type FOREIGN KEY (document_type_id) REFERENCES stationery_document_types (id) ON DELETE SET NULL,
  CONSTRAINT fk_stpr_profile FOREIGN KEY (profile_id) REFERENCES stationery_customer_profiles (id) ON DELETE SET NULL,
  CONSTRAINT fk_stpr_design FOREIGN KEY (design_id) REFERENCES stationery_designs (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS stationery_customer_permissions (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  customer_id   INT UNSIGNED NOT NULL,
  template_id   INT UNSIGNED NULL COMMENT 'NULL = droits généraux du client',
  can_order     TINYINT(1) NOT NULL DEFAULT 1,
  can_custom    TINYINT(1) NOT NULL DEFAULT 1,
  can_reorder   TINYINT(1) NOT NULL DEFAULT 1,
  created_by    INT UNSIGNED NULL,
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_stcp (customer_id, template_id),
  CONSTRAINT fk_stcp_customer FOREIGN KEY (customer_id) REFERENCES customers (id) ON DELETE CASCADE,
  CONSTRAINT fk_stcp_tpl FOREIGN KEY (template_id) REFERENCES stationery_templates (id) ON DELETE CASCADE,
  CONSTRAINT fk_stcp_user FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Journal d'activité du module (statuts, numérotation, BAT, commandes, portail)
CREATE TABLE IF NOT EXISTS stationery_activity_logs (
  id                  BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  design_id           INT UNSIGNED NULL,
  entity              VARCHAR(30) NOT NULL,
  entity_id           INT UNSIGNED NULL,
  action              VARCHAR(40) NOT NULL,
  details             VARCHAR(500) NULL,
  user_id             INT UNSIGNED NULL,
  portal_customer_id  INT UNSIGNED NULL,
  ip                  VARCHAR(45) NULL,
  created_at          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_stal_design (design_id, id),
  KEY idx_stal_entity (entity, entity_id),
  KEY idx_stal_created (created_at),
  CONSTRAINT fk_stal_design FOREIGN KEY (design_id) REFERENCES stationery_designs (id) ON DELETE CASCADE,
  CONSTRAINT fk_stal_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Catalogue de départ : familles, secteurs, types de documents
-- ---------------------------------------------------------------------
INSERT IGNORE INTO stationery_categories (code, kind, name, name_ar, icon, sort_order) VALUES
('business', 'family', 'Papeterie d''entreprise', 'مطبوعات الشركات', 'bi-building', 1),
('medical', 'family', 'Papeterie médicale', 'مطبوعات طبية', 'bi-heart-pulse', 2),
('accounting', 'family', 'Comptabilité & administration', 'المحاسبة والإدارة', 'bi-calculator', 3),
('carnets', 'family', 'Carnets numérotés & multi-copies', 'دفاتر مرقمة ومتعددة النسخ', 'bi-journal-bookmark', 4),
('sector_school', 'sector', 'Écoles & établissements', 'المدارس والمؤسسات التعليمية', 'bi-mortarboard', 10),
('sector_restaurant', 'sector', 'Restaurants & cafés', 'المطاعم والمقاهي', 'bi-cup-hot', 11),
('sector_hotel', 'sector', 'Hôtellerie', 'الفنادق والضيافة', 'bi-building-check', 12),
('sector_construction', 'sector', 'BTP & construction', 'البناء والأشغال', 'bi-cone-striped', 13),
('sector_transport', 'sector', 'Transport & logistique', 'النقل واللوجستيك', 'bi-truck', 14),
('sector_legal', 'sector', 'Avocats & fiduciaires', 'المحامون ومكاتب المحاسبة', 'bi-briefcase', 15),
('sector_retail', 'sector', 'Commerce de détail', 'تجارة التقسيط', 'bi-shop', 16),
('sector_beauty', 'sector', 'Instituts & salons de beauté', 'صالونات التجميل', 'bi-scissors', 17),
('sector_realestate', 'sector', 'Agences immobilières', 'الوكالات العقارية', 'bi-house-door', 18),
('sector_association', 'sector', 'Associations & coopératives', 'الجمعيات والتعاونيات', 'bi-people', 19),
('sector_reseller', 'sector', 'Revendeurs & agences de pub', 'الموزعون ووكالات الإشهار', 'bi-megaphone', 20),
('sector_health', 'sector', 'Santé (cabinets, laboratoires)', 'الصحة (العيادات والمختبرات)', 'bi-hospital', 21);

INSERT IGNORE INTO stationery_document_types (code, category_id, name, name_ar, page_format, width_mm, height_mm, sides, is_numbered, is_carnet, is_medical, default_qty, sort_order)
SELECT v.code, c.id, v.name, v.name_ar, v.fmt, v.w, v.h, v.sides, v.num, v.carnet, v.med, v.qty, v.so FROM stationery_categories c JOIN (
  SELECT 'business' cat, 'letterhead' code, 'En-tête professionnel' name, 'ورق رأسية' name_ar, 'A4' fmt, 210 w, 297 h, 1 sides, 0 num, 0 carnet, 0 med, 1000 qty, 1 so
  UNION ALL SELECT 'business', 'letter_paper', 'Papier à lettres', 'ورق المراسلات', 'A4', 210, 297, 1, 0, 0, 0, 1000, 2
  UNION ALL SELECT 'business', 'envelope_dl', 'Enveloppe DL', 'ظرف DL', 'DL', 220, 110, 1, 0, 0, 0, 1000, 3
  UNION ALL SELECT 'business', 'envelope_c5', 'Enveloppe C5', 'ظرف C5', 'C5', 229, 162, 1, 0, 0, 0, 500, 4
  UNION ALL SELECT 'business', 'envelope_c4', 'Enveloppe C4', 'ظرف C4', 'C4', 324, 229, 1, 0, 0, 0, 500, 5
  UNION ALL SELECT 'business', 'folder', 'Chemise à rabats', 'ملف بأجنحة', 'custom', 440, 310, 1, 0, 0, 0, 250, 6
  UNION ALL SELECT 'business', 'business_card', 'Carte de visite', 'بطاقة زيارة', 'custom', 85, 55, 2, 0, 0, 0, 500, 7
  UNION ALL SELECT 'business', 'invoice', 'Facture', 'فاتورة', 'A4', 210, 297, 1, 1, 0, 0, 500, 8
  UNION ALL SELECT 'business', 'quote', 'Devis', 'عرض أسعار', 'A4', 210, 297, 1, 1, 0, 0, 500, 9
  UNION ALL SELECT 'business', 'purchase_order', 'Bon de commande', 'سند طلب', 'A5', 148, 210, 1, 1, 0, 0, 500, 10
  UNION ALL SELECT 'business', 'delivery_note', 'Bon de livraison', 'سند تسليم', 'A5', 148, 210, 1, 1, 0, 0, 500, 11
  UNION ALL SELECT 'business', 'receiving_note', 'Bon de réception', 'سند استلام', 'A5', 148, 210, 1, 1, 0, 0, 500, 12
  UNION ALL SELECT 'business', 'payment_receipt', 'Reçu de paiement', 'وصل أداء', 'A6', 105, 148, 1, 1, 0, 0, 500, 13
  UNION ALL SELECT 'business', 'cash_voucher', 'Bon de caisse', 'سند صندوق', 'A6', 105, 148, 1, 1, 0, 0, 500, 14
  UNION ALL SELECT 'business', 'admin_form', 'Formulaire administratif', 'استمارة إدارية', 'A4', 210, 297, 1, 0, 0, 0, 500, 15
  UNION ALL SELECT 'business', 'invoice_book', 'Carnet de facturation', 'دفتر الفواتير', 'A5', 148, 210, 1, 1, 1, 0, 10, 16
  UNION ALL SELECT 'medical', 'prescription', 'Ordonnance', 'وصفة طبية', 'A5', 148, 210, 1, 0, 0, 1, 1000, 1
  UNION ALL SELECT 'medical', 'medical_letterhead', 'En-tête médical', 'ورق رأسية طبي', 'A4', 210, 297, 1, 0, 0, 1, 1000, 2
  UNION ALL SELECT 'medical', 'lab_request', 'Demande d''analyses', 'طلب تحاليل', 'A5', 148, 210, 1, 0, 0, 1, 500, 3
  UNION ALL SELECT 'medical', 'consultation_sheet', 'Fiche de consultation', 'بطاقة الاستشارة', 'A4', 210, 297, 1, 0, 0, 1, 500, 4
  UNION ALL SELECT 'medical', 'appointment_card', 'Carte de rendez-vous', 'بطاقة موعد', 'custom', 85, 55, 2, 0, 0, 1, 500, 5
  UNION ALL SELECT 'medical', 'patient_file', 'Dossier patient', 'ملف المريض', 'A4', 210, 297, 2, 0, 0, 1, 250, 6
  UNION ALL SELECT 'medical', 'followup_book', 'Carnet de suivi', 'دفتر المتابعة', 'A5', 148, 210, 1, 0, 1, 1, 20, 7
  UNION ALL SELECT 'medical', 'care_sheet', 'Fiche de soins', 'بطاقة العلاج', 'A4', 210, 297, 1, 0, 0, 1, 500, 8
  UNION ALL SELECT 'medical', 'lab_document', 'Document de laboratoire', 'وثيقة مختبر', 'A4', 210, 297, 1, 0, 0, 1, 500, 9
  UNION ALL SELECT 'accounting', 'entry_voucher', 'Bon d''entrée', 'سند دخول', 'A5', 148, 210, 1, 1, 0, 0, 500, 1
  UNION ALL SELECT 'accounting', 'exit_voucher', 'Bon de sortie', 'سند خروج', 'A5', 148, 210, 1, 1, 0, 0, 500, 2
  UNION ALL SELECT 'accounting', 'acc_cash_voucher', 'Bon de caisse (comptabilité)', 'سند صندوق (محاسبة)', 'A6', 105, 148, 1, 1, 0, 0, 500, 3
  UNION ALL SELECT 'accounting', 'acc_receiving', 'Bon de réception (magasin)', 'سند استلام (مخزن)', 'A5', 148, 210, 1, 1, 0, 0, 500, 4
  UNION ALL SELECT 'accounting', 'acc_delivery', 'Bon de livraison (magasin)', 'سند تسليم (مخزن)', 'A5', 148, 210, 1, 1, 0, 0, 500, 5
  UNION ALL SELECT 'accounting', 'supplier_sheet', 'Fiche fournisseur', 'بطاقة المورد', 'A4', 210, 297, 1, 0, 0, 0, 250, 6
  UNION ALL SELECT 'accounting', 'customer_sheet', 'Fiche client', 'بطاقة الزبون', 'A4', 210, 297, 1, 0, 0, 0, 250, 7
  UNION ALL SELECT 'accounting', 'stock_sheet', 'Fiche de stock', 'بطاقة المخزون', 'A4', 210, 297, 1, 0, 0, 0, 250, 8
  UNION ALL SELECT 'accounting', 'receipt', 'Reçu', 'وصل', 'A6', 105, 148, 1, 1, 0, 0, 500, 9
  UNION ALL SELECT 'accounting', 'tracking_book', 'Carnet de suivi', 'دفتر التتبع', 'A5', 148, 210, 1, 0, 1, 0, 20, 10
  UNION ALL SELECT 'accounting', 'accounting_doc', 'Document de comptabilité', 'وثيقة محاسبية', 'A4', 210, 297, 1, 0, 0, 0, 500, 11
  UNION ALL SELECT 'carnets', 'carnet_vouchers', 'Carnet de bons', 'دفتر السندات', 'A5', 148, 210, 1, 1, 1, 0, 10, 1
  UNION ALL SELECT 'carnets', 'carnet_receipts', 'Carnet de reçus', 'دفتر الوصولات', 'A6', 105, 148, 1, 1, 1, 0, 10, 2
  UNION ALL SELECT 'carnets', 'carnet_orders', 'Carnet de commandes', 'دفتر الطلبيات', 'A5', 148, 210, 1, 1, 1, 0, 10, 3
  UNION ALL SELECT 'carnets', 'carnet_delivery', 'Carnet de livraison', 'دفتر التسليم', 'A5', 148, 210, 1, 1, 1, 0, 10, 4
  UNION ALL SELECT 'carnets', 'carnet_cash', 'Carnet de caisse', 'دفتر الصندوق', 'A6', 105, 148, 1, 1, 1, 0, 10, 5
  UNION ALL SELECT 'carnets', 'carnet_tickets', 'Carnet de tickets', 'دفتر التذاكر', 'custom', 100, 60, 1, 1, 1, 0, 10, 6
  UNION ALL SELECT 'carnets', 'carnet_ncr', 'Carnet NCR', 'دفتر NCR', 'A5', 148, 210, 1, 1, 1, 0, 10, 7
  UNION ALL SELECT 'carnets', 'carnet_carbonless', 'Carnet autocopiant', 'دفتر ذاتي النسخ', 'A5', 148, 210, 1, 1, 1, 0, 10, 8
  UNION ALL SELECT 'carnets', 'carnet_stub', 'Carnet à souche', 'دفتر بأرومة', 'custom', 210, 99, 1, 1, 1, 0, 10, 9
  UNION ALL SELECT 'carnets', 'carnet_numbered', 'Carnet numéroté', 'دفتر مرقم', 'A6', 105, 148, 1, 1, 1, 0, 10, 10
) v ON v.cat = c.code;

-- ---------------------------------------------------------------------
-- Numérotation, permissions, réglages, notifications
-- ---------------------------------------------------------------------
INSERT IGNORE INTO document_sequences (doc_type, label, prefix, format, padding, reset_policy) VALUES
('stationery_design', 'Création papeterie', 'PAP', '{PREFIX}-{YYYY}-{SEQ}', 5, 'yearly'),
('stationery_request', 'Demande papeterie (portail B2B)', 'PAPW', '{PREFIX}-{YYYY}-{SEQ}', 5, 'yearly');

INSERT IGNORE INTO permissions (code, module, name) VALUES
('stationery.view', 'stationery', 'Voir la papeterie : catalogue, créations, tableau de bord'),
('stationery.create', 'stationery', 'Créer des documents et des profils de marque client'),
('stationery.edit', 'stationery', 'Modifier les créations dans le studio'),
('stationery.delete', 'stationery', 'Supprimer ou annuler des créations'),
('stationery.templates.manage', 'stationery', 'Gérer la bibliothèque de modèles, les types de documents et les polices'),
('stationery.pricing.view', 'stationery', 'Voir les coûts et les marges'),
('stationery.pricing.edit', 'stationery', 'Chiffrer, imposer un prix et créer devis / commandes'),
('stationery.numbering.manage', 'stationery', 'Gérer les séries et réserver des plages de numéros'),
('stationery.approvals.manage', 'stationery', 'Envoyer les BAT et suivre les accords clients'),
('stationery.production.manage', 'stationery', 'Faire avancer la production et la check-list'),
('stationery.export', 'stationery', 'Exporter les PDF d''impression, impositions et rapports'),
('stationery.portal.manage', 'stationery', 'Traiter les demandes du portail B2B et ouvrir des modèles aux clients'),
('stationery.medical.verify', 'stationery', 'Vérifier la qualité de professionnel de santé d''un client');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON p.module = 'stationery' WHERE r.code IN ('admin', 'manager');
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON p.code IN ('stationery.view', 'stationery.create', 'stationery.edit', 'stationery.templates.manage',
  'stationery.numbering.manage', 'stationery.approvals.manage', 'stationery.export', 'stationery.portal.manage') WHERE r.code = 'designer';
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON p.code IN ('stationery.view', 'stationery.production.manage', 'stationery.export') WHERE r.code = 'production';
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON p.code IN ('stationery.view', 'stationery.create', 'stationery.pricing.view') WHERE r.code = 'cashier';

INSERT IGNORE INTO settings (setting_group, setting_key, setting_value, value_type) VALUES
('stationery', 'st_margin_percent', '45', 'decimal'),
('stationery', 'st_waste_percent', '5', 'decimal'),
('stationery', 'st_design_fee', '150', 'decimal'),
('stationery', 'st_labor_hour', '60', 'decimal'),
('stationery', 'st_minutes_per_100_sheets', '6', 'decimal'),
('stationery', 'st_cut_cost_per_sheet', '0.05', 'decimal'),
('stationery', 'st_perforation_per_sheet', '0.08', 'decimal'),
('stationery', 'st_numbering_per_set', '0.03', 'decimal'),
('stationery', 'st_ncr_sheet_cost', '0.45', 'decimal'),
('stationery', 'st_cover_cost', '1.50', 'decimal'),
('stationery', 'st_lamination_cost', '1.20', 'decimal'),
('stationery', 'st_binding_glued_head', '2.00', 'decimal'),
('stationery', 'st_binding_stapled', '1.00', 'decimal'),
('stationery', 'st_binding_stitched', '1.50', 'decimal'),
('stationery', 'st_binding_wire', '6.00', 'decimal'),
('stationery', 'st_packaging_per_100', '2.00', 'decimal'),
('stationery', 'st_default_paper_id', '1', 'int'),
('stationery', 'st_proof_days', '7', 'int'),
('stationery', 'st_require_medical_verification', '1', 'bool'),
('stationery', 'st_portal_enabled', '1', 'bool'),
('stationery', 'st_low_stock_alert', '1', 'bool');

INSERT IGNORE INTO notification_settings (type, label, is_enabled, send_email, notify_role_id) VALUES
('stationery_request', 'Papeterie : nouvelle demande du portail B2B', 1, 1, 2),
('stationery_status', 'Papeterie : changement d''étape d''une création', 1, 0, 2),
('stationery_stock', 'Papeterie : stock papier insuffisant', 1, 1, 2);

INSERT IGNORE INTO wa_automations (code, name, message_text, template_params, delay_days) VALUES
('stationery_ready', 'Papeterie : commande prête', 'Salam {customer_name}, votre commande {number} ({title}) est prête. Merci pour votre confiance.', 'customer_name,number,title', 0);
