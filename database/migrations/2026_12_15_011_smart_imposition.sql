-- Smart imposition : imposition automatique de visuels sur feuilles (cartes de visite, flyers,
-- étiquettes, recto / verso…), repères d'impression, exports, coûts et liaison aux commandes.
-- Toutes les dimensions sont en millimètres.
SET NAMES utf8mb4;

-- Papiers / formats de feuille et tarifs (paramétrage de l'imposition)
CREATE TABLE IF NOT EXISTS imposition_papers (
  id                  INT UNSIGNED NOT NULL AUTO_INCREMENT,
  name                VARCHAR(120)  NOT NULL,
  sheet_w_mm          DECIMAL(7,2)  NOT NULL,
  sheet_h_mm          DECIMAL(7,2)  NOT NULL,
  grammage            SMALLINT UNSIGNED NULL COMMENT 'g/m²',
  material_id         INT UNSIGNED  NULL COMMENT 'matière de stock consommée (feuilles)',
  price_per_sheet     DECIMAL(12,4) NOT NULL DEFAULT 0 COMMENT 'prix d''achat d''une feuille (si pas de paquet)',
  pack_size           INT UNSIGNED  NOT NULL DEFAULT 0 COMMENT 'feuilles par paquet (0 = prix à la feuille)',
  pack_price          DECIMAL(12,2) NOT NULL DEFAULT 0,
  print_cost_per_side DECIMAL(12,4) NOT NULL DEFAULT 0 COMMENT 'coût machine (clic) par face imprimée',
  ink_cost_per_side   DECIMAL(12,4) NOT NULL DEFAULT 0 COMMENT 'encre / toner par face imprimée',
  is_default          TINYINT(1)    NOT NULL DEFAULT 0,
  is_active           TINYINT(1)    NOT NULL DEFAULT 1,
  created_at          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at          DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_ipa_active (is_active, is_default),
  CONSTRAINT fk_ipa_material FOREIGN KEY (material_id) REFERENCES materials (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS imposition_projects (
  id                       INT UNSIGNED NOT NULL AUTO_INCREMENT,
  number                   VARCHAR(30)  NOT NULL,
  mode                     ENUM('single','multi','business_cards','flyers','stickers','invitations','certificates','posters','custom','duplex') NOT NULL DEFAULT 'multi',
  name                     VARCHAR(190) NOT NULL,
  customer_id              INT UNSIGNED NULL,
  sale_id                  INT UNSIGNED NULL,
  sale_item_id             INT UNSIGNED NULL,
  production_order_id      INT UNSIGNED NULL,
  production_order_item_id INT UNSIGNED NULL,
  paper_id                 INT UNSIGNED NULL,
  sheet_w_mm               DECIMAL(7,2) NOT NULL DEFAULT 320,
  sheet_h_mm               DECIMAL(7,2) NOT NULL DEFAULT 450,
  margin_top_mm            DECIMAL(6,2) NOT NULL DEFAULT 10,
  margin_bottom_mm         DECIMAL(6,2) NOT NULL DEFAULT 10,
  margin_left_mm           DECIMAL(6,2) NOT NULL DEFAULT 10,
  margin_right_mm          DECIMAL(6,2) NOT NULL DEFAULT 10,
  gutter_mm                DECIMAL(6,2) NOT NULL DEFAULT 0,
  bleed_mm                 DECIMAL(6,2) NOT NULL DEFAULT 2 COMMENT 'fond perdu par défaut des nouveaux visuels',
  crop_offset_mm           DECIMAL(6,2) NOT NULL DEFAULT 3,
  crop_length_mm           DECIMAL(6,2) NOT NULL DEFAULT 5,
  mark_crop                TINYINT(1)   NOT NULL DEFAULT 1,
  mark_bleed               TINYINT(1)   NOT NULL DEFAULT 0,
  mark_registration        TINYINT(1)   NOT NULL DEFAULT 1,
  registration_position    ENUM('sides','corners') NOT NULL DEFAULT 'sides',
  mark_colorbar            TINYINT(1)   NOT NULL DEFAULT 0,
  mark_slug                TINYINT(1)   NOT NULL DEFAULT 1 COMMENT 'identification feuille, n° de travail, page',
  mark_cut_guides          TINYINT(1)   NOT NULL DEFAULT 0,
  strategy                 ENUM('fast','balanced','max') NOT NULL DEFAULT 'balanced',
  allow_rotation           TINYINT(1)   NOT NULL DEFAULT 1,
  exact_quantities         TINYINT(1)   NOT NULL DEFAULT 0 COMMENT '1 = pas d''exemplaires en plus (feuilles de reliquat)',
  duplex                   TINYINT(1)   NOT NULL DEFAULT 0,
  flip                     ENUM('long','short','none') NOT NULL DEFAULT 'long',
  back_offset_x_mm         DECIMAL(5,2) NOT NULL DEFAULT 0 COMMENT 'calage verso (décalage machine)',
  back_offset_y_mm         DECIMAL(5,2) NOT NULL DEFAULT 0,
  cut_mode                 ENUM('none','kiss','die','kiss_die') NOT NULL DEFAULT 'none',
  cut_offset_mm            DECIMAL(5,2) NOT NULL DEFAULT 0,
  paper_cost_per_sheet     DECIMAL(12,4) NOT NULL DEFAULT 0,
  print_cost_per_side      DECIMAL(12,4) NOT NULL DEFAULT 0,
  ink_cost_per_side        DECIMAL(12,4) NOT NULL DEFAULT 0,
  setup_cost               DECIMAL(12,2) NOT NULL DEFAULT 0,
  labor_cost               DECIMAL(12,2) NOT NULL DEFAULT 0,
  finishing_cost_per_item  DECIMAL(12,4) NOT NULL DEFAULT 0,
  waste_percent            DECIMAL(5,2)  NOT NULL DEFAULT 0,
  margin_percent           DECIMAL(5,2)  NOT NULL DEFAULT 35,
  sale_price               DECIMAL(12,2) NULL COMMENT 'prix imposé (sinon prix conseillé)',
  sheets_net               INT UNSIGNED NOT NULL DEFAULT 0,
  sheets_waste             INT UNSIGNED NOT NULL DEFAULT 0,
  layouts                  INT UNSIGNED NOT NULL DEFAULT 0,
  total_copies             INT UNSIGNED NOT NULL DEFAULT 0,
  placed_copies            INT UNSIGNED NOT NULL DEFAULT 0,
  utilization              DECIMAL(6,2) NOT NULL DEFAULT 0,
  total_cost               DECIMAL(12,2) NOT NULL DEFAULT 0,
  total_price              DECIMAL(12,2) NOT NULL DEFAULT 0,
  status                   ENUM('draft','processing','ready_approval','approved','exported','in_production','completed','cancelled') NOT NULL DEFAULT 'draft',
  approved_by              INT UNSIGNED NULL,
  approved_at              DATETIME NULL,
  consumed_sheets          INT UNSIGNED NULL COMMENT 'feuilles déduites du stock (une seule fois)',
  material_consumption_id  BIGINT UNSIGNED NULL,
  version                  INT UNSIGNED NOT NULL DEFAULT 1,
  notes                    TEXT NULL,
  created_by               INT UNSIGNED NULL,
  updated_by               INT UNSIGNED NULL,
  created_at               DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at               DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  deleted_at               DATETIME NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_ip_number (number),
  KEY idx_ip_status (status, deleted_at),
  KEY idx_ip_customer (customer_id),
  KEY idx_ip_prod (production_order_id),
  KEY idx_ip_sale (sale_id),
  CONSTRAINT fk_ip_customer FOREIGN KEY (customer_id) REFERENCES customers (id) ON DELETE SET NULL,
  CONSTRAINT fk_ip_sale FOREIGN KEY (sale_id) REFERENCES sales (id) ON DELETE SET NULL,
  CONSTRAINT fk_ip_sale_item FOREIGN KEY (sale_item_id) REFERENCES sale_items (id) ON DELETE SET NULL,
  CONSTRAINT fk_ip_prod FOREIGN KEY (production_order_id) REFERENCES production_orders (id) ON DELETE SET NULL,
  CONSTRAINT fk_ip_prod_item FOREIGN KEY (production_order_item_id) REFERENCES production_order_items (id) ON DELETE SET NULL,
  CONSTRAINT fk_ip_paper FOREIGN KEY (paper_id) REFERENCES imposition_papers (id) ON DELETE SET NULL,
  CONSTRAINT fk_ip_consumption FOREIGN KEY (material_consumption_id) REFERENCES material_consumption (id) ON DELETE SET NULL,
  CONSTRAINT fk_ip_approver FOREIGN KEY (approved_by) REFERENCES users (id) ON DELETE SET NULL,
  CONSTRAINT fk_ip_creator FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL,
  CONSTRAINT fk_ip_updater FOREIGN KEY (updated_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Visuels : fichier recto (et verso), format fini, fond perdu, quantité
CREATE TABLE IF NOT EXISTS imposition_items (
  id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
  project_id       INT UNSIGNED NOT NULL,
  name             VARCHAR(190) NOT NULL,
  original_name    VARCHAR(255) NULL,
  source_path      VARCHAR(255) NULL,
  source_mime      VARCHAR(60)  NULL,
  raster_path      VARCHAR(255) NULL COMMENT 'image d''impression (PNG ou JPEG)',
  px_width         INT UNSIGNED NOT NULL DEFAULT 0,
  px_height        INT UNSIGNED NOT NULL DEFAULT 0,
  has_alpha        TINYINT(1)   NOT NULL DEFAULT 0,
  file_size        INT UNSIGNED NOT NULL DEFAULT 0,
  back_original_name VARCHAR(255) NULL,
  back_source_path VARCHAR(255) NULL,
  back_source_mime VARCHAR(60)  NULL,
  back_raster_path VARCHAR(255) NULL,
  back_px_width    INT UNSIGNED NOT NULL DEFAULT 0,
  back_px_height   INT UNSIGNED NOT NULL DEFAULT 0,
  back_file_size   INT UNSIGNED NOT NULL DEFAULT 0,
  width_mm         DECIMAL(7,2) NOT NULL COMMENT 'format fini (coupe)',
  height_mm        DECIMAL(7,2) NOT NULL,
  bleed_mm         DECIMAL(5,2) NOT NULL DEFAULT 0,
  bleed_mode       ENUM('file','extend','none') NOT NULL DEFAULT 'file' COMMENT 'file = le fichier contient le fond perdu',
  quantity         INT UNSIGNED NOT NULL DEFAULT 1,
  allow_rotation   TINYINT(1)   NOT NULL DEFAULT 1,
  per_sheet_max    SMALLINT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'poses maximum par feuille (0 = automatique)',
  spacing_mm       DECIMAL(5,2) NULL COMMENT 'espacement propre au visuel (NULL = gouttière du projet)',
  shape            ENUM('rect','contour','rounded','ellipse') NOT NULL DEFAULT 'rect',
  sort_order       SMALLINT NOT NULL DEFAULT 0,
  created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at       DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_ii_project (project_id, sort_order),
  CONSTRAINT fk_ii_project FOREIGN KEY (project_id) REFERENCES imposition_projects (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Feuilles (montages) : une disposition imprimée « runs » fois
CREATE TABLE IF NOT EXISTS imposition_sheets (
  id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  project_id   INT UNSIGNED NOT NULL,
  sheet_index  SMALLINT UNSIGNED NOT NULL,
  runs         INT UNSIGNED NOT NULL DEFAULT 1 COMMENT 'nombre de feuilles imprimées avec ce montage',
  copies       INT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'poses sur la feuille',
  utilization  DECIMAL(6,2) NOT NULL DEFAULT 0,
  PRIMARY KEY (id),
  UNIQUE KEY uq_is_index (project_id, sheet_index),
  CONSTRAINT fk_is_project FOREIGN KEY (project_id) REFERENCES imposition_projects (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Poses : coin haut-gauche de l'encombrement (fond perdu inclus) sur la feuille
CREATE TABLE IF NOT EXISTS imposition_positions (
  id        INT UNSIGNED NOT NULL AUTO_INCREMENT,
  sheet_id  INT UNSIGNED NOT NULL,
  item_id   INT UNSIGNED NOT NULL,
  x_mm      DECIMAL(8,3) NOT NULL,
  y_mm      DECIMAL(8,3) NOT NULL,
  rotation  SMALLINT NOT NULL DEFAULT 0,
  locked    TINYINT(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (id),
  KEY idx_ipos_sheet (sheet_id),
  KEY idx_ipos_item (item_id),
  CONSTRAINT fk_ipos_sheet FOREIGN KEY (sheet_id) REFERENCES imposition_sheets (id) ON DELETE CASCADE,
  CONSTRAINT fk_ipos_item FOREIGN KEY (item_id) REFERENCES imposition_items (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS imposition_exports (
  id                 INT UNSIGNED NOT NULL AUTO_INCREMENT,
  project_id         INT UNSIGNED NOT NULL,
  format             ENUM('pdf','pdf_cut','png','tiff','svg','svg_cut') NOT NULL,
  side               ENUM('front','back','both') NOT NULL DEFAULT 'both',
  sheet_index        SMALLINT UNSIGNED NULL COMMENT 'NULL = toutes les feuilles',
  dpi                SMALLINT UNSIGNED NULL,
  width_mm           DECIMAL(8,2) NOT NULL,
  height_mm          DECIMAL(8,2) NOT NULL,
  pages              SMALLINT UNSIGNED NOT NULL DEFAULT 1,
  file_size          BIGINT UNSIGNED NOT NULL DEFAULT 0,
  production_file_id INT UNSIGNED NULL COMMENT 'fichier enregistré dans l''ordre de production',
  user_id            INT UNSIGNED NULL,
  created_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_iex_project (project_id, created_at),
  CONSTRAINT fk_iex_project FOREIGN KEY (project_id) REFERENCES imposition_projects (id) ON DELETE CASCADE,
  CONSTRAINT fk_iex_file FOREIGN KEY (production_file_id) REFERENCES production_files (id) ON DELETE SET NULL,
  CONSTRAINT fk_iex_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Langue d'interface par utilisateur (français / arabe)
ALTER TABLE users ADD COLUMN locale ENUM('fr','ar') NOT NULL DEFAULT 'fr' AFTER theme;

-- Formats standard. Les tarifs reprennent les paramètres du calculateur Konica (Paramètres › Calculateur) ;
-- à 0 tant qu'ils ne sont pas renseignés : aucun coût n'est inventé.
INSERT INTO imposition_papers (name, sheet_w_mm, sheet_h_mm, price_per_sheet, print_cost_per_side, ink_cost_per_side, is_default)
SELECT t.name, t.w, t.h,
       COALESCE((SELECT value FROM cost_parameters WHERE calculator = 'konica' AND param_key = t.paper_key LIMIT 1), 0),
       COALESCE((SELECT value FROM cost_parameters WHERE calculator = 'konica' AND param_key = 'click_cost_color' LIMIT 1), 0),
       COALESCE((SELECT value FROM cost_parameters WHERE calculator = 'konica' AND param_key = 'toner_cost_color' LIMIT 1), 0),
       t.is_default
FROM (SELECT 'SRA3 (320 × 450 mm)' AS name, 320 AS w, 450 AS h, 'paper_a3_sheet' AS paper_key, 1 AS is_default
      UNION ALL SELECT 'A3 (297 × 420 mm)', 297, 420, 'paper_a3_sheet', 0
      UNION ALL SELECT 'A4 (210 × 297 mm)', 210, 297, 'paper_a4_sheet', 0
      UNION ALL SELECT 'A2 (420 × 594 mm)', 420, 594, 'paper_a3_sheet', 0) t
WHERE NOT EXISTS (SELECT 1 FROM imposition_papers);

INSERT IGNORE INTO document_sequences (doc_type, label, prefix, format, padding, reset_policy) VALUES
('imposition_project', 'Projet d''imposition', 'IMP', '{PREFIX}-{YYYY}-{SEQ}', 4, 'yearly');

INSERT IGNORE INTO permissions (code, module, name) VALUES
('imposition.view',     'imposition', 'Voir les projets d''imposition'),
('imposition.manage',   'imposition', 'Créer et modifier les impositions, envoyer les visuels, exporter'),
('imposition.approve',  'imposition', 'Approuver une imposition (bon à tirer)'),
('imposition.produce',  'imposition', 'Passer une imposition en production (déduction des feuilles du stock)'),
('imposition.settings', 'imposition', 'Gérer les papiers, formats et tarifs d''imposition');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT rp.role_id, p.id FROM role_permissions rp
JOIN permissions pa ON pa.id = rp.permission_id AND pa.code = 'production.view'
JOIN permissions p ON p.code IN ('imposition.view', 'imposition.manage');
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT rp.role_id, p.id FROM role_permissions rp
JOIN permissions pa ON pa.id = rp.permission_id AND pa.code = 'production.status'
JOIN permissions p ON p.code = 'imposition.produce';
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON p.code = 'imposition.approve' WHERE r.code IN ('admin', 'manager', 'production');
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT rp.role_id, p.id FROM role_permissions rp
JOIN permissions pa ON pa.id = rp.permission_id AND pa.code = 'stock.materials'
JOIN permissions p ON p.code = 'imposition.settings';

INSERT IGNORE INTO settings (setting_group, setting_key, setting_value, value_type) VALUES
('imposition', 'imposition_default_dpi', '300', 'int'),
('imposition', 'imposition_min_dpi', '250', 'int'),
('imposition', 'imposition_max_upload_mb', '60', 'int'),
('imposition', 'imposition_time_budget', '4', 'int');
