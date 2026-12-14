-- =====================================================================
-- HO CREATIVE — Smart File Preflight (contrôle automatique des fichiers d'impression)
-- Profils de production, contrôles, résultats versionnés, anomalies, corrections, historique.
-- Réutilise : customers, quotations, production_orders, production_files, users.
-- =====================================================================

-- ---------------------------------------------------------------------
-- Profils de production (un par procédé / type de produit)
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS preflight_profiles (
  id                  INT UNSIGNED NOT NULL AUTO_INCREMENT,
  code                VARCHAR(40)  NOT NULL,
  name                VARCHAR(120) NOT NULL,
  process             VARCHAR(40)  NOT NULL DEFAULT 'digital',
  description         VARCHAR(255) NULL,
  min_dpi             SMALLINT UNSIGNED NOT NULL DEFAULT 150,
  recommended_dpi     SMALLINT UNSIGNED NOT NULL DEFAULT 300,
  bleed_mm            DECIMAL(6,2) NOT NULL DEFAULT 3.00,
  safe_mm             DECIMAL(6,2) NOT NULL DEFAULT 3.00,
  tolerance_mm        DECIMAL(6,2) NOT NULL DEFAULT 1.00,
  color_mode          ENUM('cmyk','rgb','any') NOT NULL DEFAULT 'any',
  rgb_policy          ENUM('ignore','warning','error') NOT NULL DEFAULT 'warning',
  spot_policy         ENUM('ignore','warning','error') NOT NULL DEFAULT 'warning',
  font_policy         ENUM('ignore','warning','error') NOT NULL DEFAULT 'error',
  transparency_policy ENUM('ignore','warning','error') NOT NULL DEFAULT 'warning',
  overprint_policy    ENUM('ignore','warning','error') NOT NULL DEFAULT 'warning',
  require_alpha       TINYINT(1) NOT NULL DEFAULT 0,
  vector_required     TINYINT(1) NOT NULL DEFAULT 0,
  cut_required        TINYINT(1) NOT NULL DEFAULT 0,
  cut_spot_name       VARCHAR(60)  NOT NULL DEFAULT 'CutContour',
  hairline_max_mm     DECIMAL(6,3) NULL,
  min_line_mm         DECIMAL(6,3) NULL,
  max_pages           SMALLINT UNSIGNED NULL,
  allowed_types       VARCHAR(60)  NOT NULL DEFAULT 'pdf,png,jpg,tiff,svg',
  max_file_mb         SMALLINT UNSIGNED NOT NULL DEFAULT 100,
  is_active           TINYINT(1) NOT NULL DEFAULT 1,
  is_default          TINYINT(1) NOT NULL DEFAULT 0,
  sort_order          SMALLINT NOT NULL DEFAULT 0,
  created_at          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at          DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_pf_profile_code (code),
  KEY idx_pf_profile_active (is_active, sort_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Dossiers de contrôle (un fichier client et ses versions)
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS preflight_jobs (
  id                   INT UNSIGNED NOT NULL AUTO_INCREMENT,
  number               VARCHAR(40)  NOT NULL,
  title                VARCHAR(190) NOT NULL,
  customer_id          INT UNSIGNED NULL,
  quotation_id         INT UNSIGNED NULL,
  production_order_id  INT UNSIGNED NULL,
  profile_id           INT UNSIGNED NOT NULL,
  expected_w_mm        DECIMAL(10,2) NULL,
  expected_h_mm        DECIMAL(10,2) NULL,
  status               ENUM('inspected','approved','rejected','correction_requested','cancelled') NOT NULL DEFAULT 'inspected',
  current_result_id    INT UNSIGNED NULL,
  approved_result_id   INT UNSIGNED NULL,
  approved_by          INT UNSIGNED NULL,
  approved_at          DATETIME NULL,
  decision_note        TEXT NULL,
  override_errors      TINYINT(1) NOT NULL DEFAULT 0,
  created_by           INT UNSIGNED NULL,
  created_at           DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at           DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_pf_job_number (number),
  KEY idx_pf_job_status (status, created_at),
  KEY idx_pf_job_customer (customer_id),
  KEY idx_pf_job_quotation (quotation_id),
  KEY idx_pf_job_production (production_order_id),
  CONSTRAINT fk_pf_job_customer FOREIGN KEY (customer_id) REFERENCES customers (id) ON DELETE SET NULL,
  CONSTRAINT fk_pf_job_quotation FOREIGN KEY (quotation_id) REFERENCES quotations (id) ON DELETE SET NULL,
  CONSTRAINT fk_pf_job_production FOREIGN KEY (production_order_id) REFERENCES production_orders (id) ON DELETE SET NULL,
  CONSTRAINT fk_pf_job_profile FOREIGN KEY (profile_id) REFERENCES preflight_profiles (id) ON DELETE RESTRICT,
  CONSTRAINT fk_pf_job_approver FOREIGN KEY (approved_by) REFERENCES users (id) ON DELETE SET NULL,
  CONSTRAINT fk_pf_job_user FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Résultats : une ligne par version de fichier inspectée (jamais écrasée)
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS preflight_results (
  id                INT UNSIGNED NOT NULL AUTO_INCREMENT,
  job_id            INT UNSIGNED NOT NULL,
  version           SMALLINT UNSIGNED NOT NULL DEFAULT 1,
  origin            ENUM('upload','replacement','correction','production_file') NOT NULL DEFAULT 'upload',
  parent_result_id  INT UNSIGNED NULL,
  file_path         VARCHAR(255) NOT NULL,
  original_name     VARCHAR(255) NOT NULL,
  file_type         ENUM('pdf','png','jpg','tiff','svg') NOT NULL,
  mime_type         VARCHAR(100) NOT NULL,
  file_size         INT UNSIGNED NOT NULL DEFAULT 0,
  sha256            CHAR(64) NOT NULL,
  page_count        SMALLINT UNSIGNED NOT NULL DEFAULT 1,
  width_mm          DECIMAL(10,2) NULL,
  height_mm         DECIMAL(10,2) NULL,
  analysis          MEDIUMTEXT NULL,
  profile_snapshot  TEXT NULL,
  score             TINYINT UNSIGNED NOT NULL DEFAULT 0,
  status            ENUM('pass','warning','fail') NOT NULL DEFAULT 'fail',
  errors_count      SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  warnings_count    SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  passed_count      SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  preview_path      VARCHAR(255) NULL,
  duration_ms       INT UNSIGNED NOT NULL DEFAULT 0,
  inspected_by      INT UNSIGNED NULL,
  inspected_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_pf_result_version (job_id, version),
  KEY idx_pf_result_sha (sha256),
  CONSTRAINT fk_pf_result_job FOREIGN KEY (job_id) REFERENCES preflight_jobs (id) ON DELETE CASCADE,
  CONSTRAINT fk_pf_result_parent FOREIGN KEY (parent_result_id) REFERENCES preflight_results (id) ON DELETE SET NULL,
  CONSTRAINT fk_pf_result_user FOREIGN KEY (inspected_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE preflight_jobs
  ADD CONSTRAINT fk_pf_job_current FOREIGN KEY (current_result_id) REFERENCES preflight_results (id) ON DELETE SET NULL,
  ADD CONSTRAINT fk_pf_job_approved FOREIGN KEY (approved_result_id) REFERENCES preflight_results (id) ON DELETE SET NULL;

-- ---------------------------------------------------------------------
-- Anomalies et contrôles réussis (le texte est traduit à l'affichage : code + paramètres)
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS preflight_issues (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  result_id   INT UNSIGNED NOT NULL,
  severity    ENUM('error','warning','info','pass') NOT NULL,
  category    VARCHAR(30)  NOT NULL,
  code        VARCHAR(60)  NOT NULL,
  page        SMALLINT UNSIGNED NULL,
  params      TEXT NULL,
  fixable     VARCHAR(40)  NULL,
  PRIMARY KEY (id),
  KEY idx_pf_issue_result (result_id, severity),
  CONSTRAINT fk_pf_issue_result FOREIGN KEY (result_id) REFERENCES preflight_results (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Corrections automatiques (toujours une nouvelle copie)
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS preflight_corrections (
  id                INT UNSIGNED NOT NULL AUTO_INCREMENT,
  job_id            INT UNSIGNED NOT NULL,
  source_result_id  INT UNSIGNED NOT NULL,
  output_result_id  INT UNSIGNED NULL,
  type              VARCHAR(40)  NOT NULL,
  params            TEXT NULL,
  confirmed         TINYINT(1) NOT NULL DEFAULT 0,
  status            ENUM('done','failed','unavailable') NOT NULL,
  message           VARCHAR(500) NULL,
  user_id           INT UNSIGNED NULL,
  created_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_pf_corr_job (job_id),
  CONSTRAINT fk_pf_corr_job FOREIGN KEY (job_id) REFERENCES preflight_jobs (id) ON DELETE CASCADE,
  CONSTRAINT fk_pf_corr_source FOREIGN KEY (source_result_id) REFERENCES preflight_results (id) ON DELETE CASCADE,
  CONSTRAINT fk_pf_corr_output FOREIGN KEY (output_result_id) REFERENCES preflight_results (id) ON DELETE SET NULL,
  CONSTRAINT fk_pf_corr_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Historique des actions sur un dossier
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS preflight_history (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  job_id      INT UNSIGNED NOT NULL,
  result_id   INT UNSIGNED NULL,
  action      VARCHAR(40)  NOT NULL,
  details     VARCHAR(1000) NULL,
  user_id     INT UNSIGNED NULL,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_pf_hist_job (job_id, created_at),
  CONSTRAINT fk_pf_hist_job FOREIGN KEY (job_id) REFERENCES preflight_jobs (id) ON DELETE CASCADE,
  CONSTRAINT fk_pf_hist_result FOREIGN KEY (result_id) REFERENCES preflight_results (id) ON DELETE SET NULL,
  CONSTRAINT fk_pf_hist_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Profil par défaut d'un produit (ex. « Carte de visite » → profil Cartes & flyers)
ALTER TABLE products ADD COLUMN preflight_profile_id INT UNSIGNED NULL,
  ADD CONSTRAINT fk_products_pf_profile FOREIGN KEY (preflight_profile_id) REFERENCES preflight_profiles (id) ON DELETE SET NULL;

-- ---------------------------------------------------------------------
-- 9 profils de départ (modifiables dans Paramètres › Profils de contrôle)
-- ---------------------------------------------------------------------
INSERT IGNORE INTO preflight_profiles
(code, name, process, description, min_dpi, recommended_dpi, bleed_mm, safe_mm, tolerance_mm, color_mode, rgb_policy, spot_policy, font_policy, transparency_policy, overprint_policy, require_alpha, vector_required, cut_required, cut_spot_name, hairline_max_mm, min_line_mm, max_pages, allowed_types, max_file_mb, is_default, sort_order) VALUES
('digital', 'Impression numérique', 'digital', 'Documents, affiches A4–A3 sur presse numérique', 200, 300, 3, 3, 1, 'cmyk', 'warning', 'warning', 'error', 'warning', 'warning', 0, 0, 0, 'CutContour', NULL, 0.1, NULL, 'pdf,png,jpg,tiff,svg', 100, 1, 10),
('cards_flyers', 'Cartes de visite & flyers', 'digital', 'Petits formats massicotés : fond perdu et marge de sécurité obligatoires', 250, 300, 3, 4, 0.5, 'cmyk', 'warning', 'warning', 'error', 'warning', 'warning', 0, 0, 0, 'CutContour', NULL, 0.1, 2, 'pdf,png,jpg,tiff', 100, 0, 20),
('stickers_labels', 'Stickers & étiquettes', 'digital', 'Planches d''étiquettes, stickers découpés à la forme', 250, 300, 2, 2, 0.5, 'cmyk', 'warning', 'warning', 'error', 'warning', 'warning', 0, 0, 0, 'CutContour', NULL, 0.1, NULL, 'pdf,png,jpg,tiff,svg', 100, 0, 30),
('eco_solvent', 'Éco-solvant (vinyle, bâche)', 'eco_solvent', 'Impression grand format éco-solvant, vue à distance', 72, 150, 5, 10, 5, 'any', 'ignore', 'warning', 'error', 'warning', 'warning', 0, 0, 0, 'CutContour', NULL, 0.3, 1, 'pdf,png,jpg,tiff', 300, 0, 40),
('large_banner', 'Bâches & banderoles grand format', 'eco_solvent', 'Bâches avec ourlets / œillets : grande marge de sécurité', 50, 100, 30, 50, 10, 'any', 'ignore', 'warning', 'error', 'ignore', 'warning', 0, 0, 0, 'CutContour', NULL, 0.5, 1, 'pdf,png,jpg,tiff', 300, 0, 50),
('dtf', 'DTF (transfert textile)', 'dtf', 'Visuels détourés sur fond transparent, sans fond perdu', 200, 300, 0, 0, 2, 'rgb', 'ignore', 'warning', 'error', 'ignore', 'error', 1, 0, 0, 'CutContour', NULL, 0.5, NULL, 'pdf,png,tiff', 150, 0, 60),
('wall_art', 'Tableaux & décoration murale', 'digital', 'Toiles, plexi, alu : retour sur cadre / fond perdu large', 120, 200, 20, 25, 3, 'any', 'ignore', 'warning', 'error', 'warning', 'warning', 0, 0, 0, 'CutContour', NULL, 0.2, 1, 'pdf,png,jpg,tiff', 300, 0, 70),
('laser_cut', 'Découpe / gravure laser', 'laser', 'Fichier vectoriel : traits fins = découpe, aplats = gravure', 300, 600, 0, 0, 0.5, 'any', 'ignore', 'ignore', 'warning', 'warning', 'ignore', 0, 1, 1, 'CutContour', 0.1, NULL, 1, 'pdf,svg', 50, 0, 80),
('contour_cut', 'Impression + découpe à la forme', 'contour_cut', 'Impression avec tracé de découpe en ton direct (CutContour)', 200, 300, 2, 2, 0.5, 'cmyk', 'warning', 'ignore', 'error', 'warning', 'warning', 0, 0, 1, 'CutContour', NULL, 0.1, NULL, 'pdf,svg', 100, 0, 90);

-- ---------------------------------------------------------------------
-- Numérotation, permissions, réglages, notifications
-- ---------------------------------------------------------------------
INSERT IGNORE INTO document_sequences (doc_type, label, prefix, format, padding, reset_policy) VALUES
('preflight', 'Contrôle de fichier (preflight)', 'PF', '{PREFIX}-{YYYY}-{SEQ}', 4, 'yearly');

INSERT IGNORE INTO permissions (code, module, name) VALUES
('preflight.view', 'preflight', 'Voir les contrôles de fichiers'),
('preflight.inspect', 'preflight', 'Déposer et contrôler des fichiers, appliquer les corrections'),
('preflight.approve', 'preflight', 'Valider, refuser ou demander une correction'),
('preflight.override', 'preflight', 'Valider un fichier malgré des erreurs bloquantes (avec motif)'),
('preflight.settings', 'preflight', 'Gérer les profils de contrôle');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON p.module = 'preflight' WHERE r.code IN ('admin', 'manager');
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT DISTINCT rp.role_id, p.id FROM role_permissions rp
JOIN permissions pa ON pa.id = rp.permission_id AND pa.code IN ('production.view', 'pos.access')
JOIN permissions p ON p.code IN ('preflight.view', 'preflight.inspect');
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT DISTINCT rp.role_id, p.id FROM role_permissions rp
JOIN permissions pa ON pa.id = rp.permission_id AND pa.code = 'production.edit'
JOIN permissions p ON p.code = 'preflight.approve';

INSERT IGNORE INTO settings (setting_group, setting_key, setting_value, value_type) VALUES
('preflight', 'preflight_block_production', '1', 'bool'),
('preflight', 'preflight_require_for_production', '0', 'bool'),
('preflight', 'preflight_max_mb', '100', 'int');

INSERT IGNORE INTO notification_settings (type, label, is_enabled) VALUES
('preflight_failed', 'Preflight : fichier avec erreurs bloquantes', 1),
('preflight_approved', 'Preflight : fichier validé pour la production', 1);
