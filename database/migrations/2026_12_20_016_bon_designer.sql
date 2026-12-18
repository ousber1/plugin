-- =====================================================================
-- HO CREATIVE — Bon Designer Pro (bons A5 numérotés en deux pages : original société + duplicata client)
-- Modèles, pages, éléments, champs, séries de numérotation, documents générés, pages, impressions, journaux.
-- Le profil société réutilise les paramètres « Entreprise » existants (aucune table en double).
-- =====================================================================

CREATE TABLE IF NOT EXISTS bon_templates (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  name          VARCHAR(150) NOT NULL,
  doc_type      VARCHAR(30)  NOT NULL DEFAULT 'commande',
  description   VARCHAR(255) NULL,
  paper         CHAR(2)      NOT NULL DEFAULT 'A5' COMMENT 'toujours A5 portrait 148 × 210 mm',
  settings      TEXT         NULL COMMENT 'JSON : marge de sécurité, grille, police',
  version       INT UNSIGNED NOT NULL DEFAULT 1,
  is_archived   TINYINT(1)   NOT NULL DEFAULT 0,
  created_by    INT UNSIGNED NULL,
  updated_by    INT UNSIGNED NULL,
  created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at    DATETIME     NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_bon_tpl_type (doc_type, is_archived),
  CONSTRAINT fk_bon_tpl_creator FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL,
  CONSTRAINT fk_bon_tpl_editor FOREIGN KEY (updated_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Exactement deux pages par modèle : 1 = ORIGINAL (copie société), 2 = DUPLICATA (copie client)
CREATE TABLE IF NOT EXISTS bon_template_pages (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  template_id   INT UNSIGNED NOT NULL,
  page_no       TINYINT UNSIGNED NOT NULL,
  copy_type     ENUM('original','duplicate') NOT NULL,
  label         VARCHAR(120) NOT NULL,
  label_ar      VARCHAR(120) NULL,
  accent        VARCHAR(20)  NOT NULL DEFAULT 'brand',
  footer_text   VARCHAR(255) NULL,
  settings      TEXT         NULL COMMENT 'JSON : filigrane, fond',
  PRIMARY KEY (id),
  UNIQUE KEY uq_bon_page (template_id, page_no),
  CONSTRAINT chk_bon_page_no CHECK (page_no IN (1, 2)),
  CONSTRAINT fk_bon_page_tpl FOREIGN KEY (template_id) REFERENCES bon_templates (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS bon_template_elements (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  page_id       INT UNSIGNED NOT NULL,
  uid           VARCHAR(24)  NOT NULL COMMENT 'identifiant partagé par les deux pages (synchronisation)',
  type          VARCHAR(20)  NOT NULL,
  name          VARCHAR(80)  NULL,
  sort_order    SMALLINT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'ordre d''empilement',
  x             DECIMAL(7,2) NOT NULL DEFAULT 0,
  y             DECIMAL(7,2) NOT NULL DEFAULT 0,
  w             DECIMAL(7,2) NOT NULL DEFAULT 10,
  h             DECIMAL(7,2) NOT NULL DEFAULT 10,
  show_on       ENUM('both','original','duplicate') NOT NULL DEFAULT 'both',
  copy_specific TINYINT(1)   NOT NULL DEFAULT 0 COMMENT 'propre à cette copie : non écrasé par la synchronisation',
  locked        TINYINT(1)   NOT NULL DEFAULT 0,
  hidden        TINYINT(1)   NOT NULL DEFAULT 0,
  props         MEDIUMTEXT   NOT NULL COMMENT 'JSON des propriétés (texte, couleurs, colonnes…)',
  PRIMARY KEY (id),
  UNIQUE KEY uq_bon_el (page_id, uid),
  KEY idx_bon_el_order (page_id, sort_order),
  CONSTRAINT fk_bon_el_page FOREIGN KEY (page_id) REFERENCES bon_template_pages (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS bon_custom_fields (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  template_id   INT UNSIGNED NOT NULL,
  field_key     VARCHAR(40)  NOT NULL,
  type          VARCHAR(20)  NOT NULL,
  label         VARCHAR(150) NOT NULL,
  required      TINYINT(1)   NOT NULL DEFAULT 0,
  visible       TINYINT(1)   NOT NULL DEFAULT 1,
  default_value TEXT         NULL,
  options       TEXT         NULL COMMENT 'JSON : choix d''une liste',
  show_on       ENUM('both','original','duplicate') NOT NULL DEFAULT 'both',
  config        TEXT         NULL COMMENT 'JSON : lignes des blocs, contenu QR / code-barres, décimales',
  sort_order    SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (id),
  UNIQUE KEY uq_bon_field (template_id, field_key),
  CONSTRAINT fk_bon_field_tpl FOREIGN KEY (template_id) REFERENCES bon_templates (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS bon_numbering_series (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  name          VARCHAR(100) NOT NULL,
  prefix        VARCHAR(20)  NOT NULL DEFAULT '',
  suffix        VARCHAR(20)  NOT NULL DEFAULT '',
  digits        TINYINT UNSIGNED NOT NULL DEFAULT 4,
  start_number  INT UNSIGNED NOT NULL DEFAULT 1,
  next_number   INT UNSIGNED NOT NULL DEFAULT 1 COMMENT 'compteur persistant',
  template_id   INT UNSIGNED NULL COMMENT 'modèle proposé par défaut',
  is_active     TINYINT(1)   NOT NULL DEFAULT 1,
  created_by    INT UNSIGNED NULL,
  created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at    DATETIME     NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_bon_series_format (prefix, suffix, digits),
  CONSTRAINT fk_bon_series_tpl FOREIGN KEY (template_id) REFERENCES bon_templates (id) ON DELETE SET NULL,
  CONSTRAINT fk_bon_series_user FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Une génération (lot ou bon rempli) : copie figée du modèle et du profil société pour des réimpressions identiques
CREATE TABLE IF NOT EXISTS bon_generation_logs (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  kind          ENUM('batch','single') NOT NULL DEFAULT 'batch',
  series_id     INT UNSIGNED NOT NULL,
  template_id   INT UNSIGNED NULL,
  template_name VARCHAR(150) NOT NULL,
  template_version INT UNSIGNED NOT NULL DEFAULT 1,
  snapshot      MEDIUMTEXT   NOT NULL COMMENT 'JSON : modèle complet + profil société au moment de la génération',
  from_seq      INT UNSIGNED NOT NULL,
  to_seq        INT UNSIGNED NOT NULL,
  first_number  VARCHAR(50)  NOT NULL,
  last_number   VARCHAR(50)  NOT NULL,
  documents     INT UNSIGNED NOT NULL,
  pages         INT UNSIGNED NOT NULL,
  status        ENUM('completed','failed') NOT NULL DEFAULT 'completed',
  duration_ms   INT UNSIGNED NULL,
  options       TEXT         NULL,
  created_by    INT UNSIGNED NULL,
  created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_bon_log_series (series_id, created_at),
  CONSTRAINT fk_bon_log_series FOREIGN KEY (series_id) REFERENCES bon_numbering_series (id) ON DELETE RESTRICT,
  CONSTRAINT fk_bon_log_tpl FOREIGN KEY (template_id) REFERENCES bon_templates (id) ON DELETE SET NULL,
  CONSTRAINT fk_bon_log_user FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS bon_generated_documents (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  series_id     INT UNSIGNED NOT NULL,
  seq_no        INT UNSIGNED NOT NULL,
  number        VARCHAR(50)  NOT NULL,
  log_id        INT UNSIGNED NOT NULL,
  template_id   INT UNSIGNED NULL,
  status        ENUM('generated','printed','cancelled') NOT NULL DEFAULT 'generated',
  data          MEDIUMTEXT   NULL COMMENT 'JSON des valeurs saisies (bon rempli) ; NULL = bon vierge',
  customer_id   INT UNSIGNED NULL,
  source_type   VARCHAR(30)  NULL,
  source_id     INT UNSIGNED NULL,
  print_count   INT UNSIGNED NOT NULL DEFAULT 0,
  last_printed_at DATETIME   NULL,
  cancel_reason VARCHAR(255) NULL,
  created_by    INT UNSIGNED NULL,
  created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at    DATETIME     NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_bon_doc_seq (series_id, seq_no),
  UNIQUE KEY uq_bon_doc_number (number),
  KEY idx_bon_doc_log (log_id),
  KEY idx_bon_doc_status (status, created_at),
  CONSTRAINT fk_bon_doc_series FOREIGN KEY (series_id) REFERENCES bon_numbering_series (id) ON DELETE RESTRICT,
  CONSTRAINT fk_bon_doc_log FOREIGN KEY (log_id) REFERENCES bon_generation_logs (id) ON DELETE RESTRICT,
  CONSTRAINT fk_bon_doc_tpl FOREIGN KEY (template_id) REFERENCES bon_templates (id) ON DELETE SET NULL,
  CONSTRAINT fk_bon_doc_customer FOREIGN KEY (customer_id) REFERENCES customers (id) ON DELETE SET NULL,
  CONSTRAINT fk_bon_doc_user FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Les deux pages de chaque bon (même numéro) : 1 = original, 2 = duplicata
CREATE TABLE IF NOT EXISTS bon_generated_pages (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  document_id   INT UNSIGNED NOT NULL,
  page_no       TINYINT UNSIGNED NOT NULL,
  copy_type     ENUM('original','duplicate') NOT NULL,
  label         VARCHAR(120) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_bon_gen_page (document_id, page_no),
  CONSTRAINT chk_bon_gen_page CHECK (page_no IN (1, 2)),
  CONSTRAINT fk_bon_gen_page_doc FOREIGN KEY (document_id) REFERENCES bon_generated_documents (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS bon_print_history (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  scope         ENUM('batch','selection','series','document','range') NOT NULL,
  mode          ENUM('both','original','duplicate') NOT NULL DEFAULT 'both',
  imposition    ENUM('none','a4_2up') NOT NULL DEFAULT 'none',
  output        ENUM('pdf','print') NOT NULL DEFAULT 'pdf',
  log_id        INT UNSIGNED NULL,
  series_id     INT UNSIGNED NULL,
  first_number  VARCHAR(50)  NULL,
  last_number   VARCHAR(50)  NULL,
  documents     INT UNSIGNED NOT NULL DEFAULT 0,
  pages         INT UNSIGNED NOT NULL DEFAULT 0,
  user_id       INT UNSIGNED NULL,
  created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_bon_print_date (created_at),
  CONSTRAINT fk_bon_print_log FOREIGN KEY (log_id) REFERENCES bon_generation_logs (id) ON DELETE SET NULL,
  CONSTRAINT fk_bon_print_series FOREIGN KEY (series_id) REFERENCES bon_numbering_series (id) ON DELETE SET NULL,
  CONSTRAINT fk_bon_print_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Série par défaut, profil société complété, réglages, permissions
-- ---------------------------------------------------------------------
INSERT IGNORE INTO bon_numbering_series (name, prefix, suffix, digits, start_number, next_number) VALUES
('Bons de commande (carnets)', 'BC-', '', 4, 1, 1);

INSERT IGNORE INTO settings (setting_group, setting_key, setting_value, value_type) VALUES
('business', 'business_name_ar', '', 'string'),
('business', 'business_activity_ar', '', 'string'),
('business', 'business_address_ar', '', 'string'),
('business', 'business_phone2', '', 'string'),
('business', 'business_slogan', '', 'string'),
('business', 'brand_color_primary', '#1f3a93', 'string'),
('business', 'brand_color_secondary', '#f39c12', 'string'),
('bon_designer', 'bon_default_print_mode', 'both', 'string'),
('bon_designer', 'bon_max_batch', '2000', 'int'),
('bon_designer', 'bon_safe_margin', '5', 'int');

INSERT IGNORE INTO permissions (code, module, name) VALUES
('bon.view', 'bon_designer', 'Voir les bons générés, imprimer et exporter en PDF'),
('bon.generate', 'bon_designer', 'Générer des bons numérotés (lots et bons remplis)'),
('bon.design', 'bon_designer', 'Créer et modifier les modèles de bons'),
('bon.settings', 'bon_designer', 'Profil société, séries de numérotation et réglages des bons');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON p.module = 'bon_designer' WHERE r.code IN ('admin', 'manager');
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT DISTINCT rp.role_id, p.id FROM role_permissions rp
JOIN permissions pa ON pa.id = rp.permission_id AND pa.code = 'pos.access'
JOIN permissions p ON p.code IN ('bon.view', 'bon.generate');
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON p.code IN ('bon.view', 'bon.design') WHERE r.code = 'designer';
