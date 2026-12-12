-- Auto nesting DTF & sticker : imbrication automatique des visuels sur rouleau,
-- calcul de production, exports à l'échelle et liaison stock / ordres de production.
SET NAMES utf8mb4;

-- Supports (film DTF, vinyle…) et tarifs utilisés par le calcul de production
CREATE TABLE IF NOT EXISTS nesting_materials (
  id                INT UNSIGNED NOT NULL AUTO_INCREMENT,
  type              ENUM('dtf','sticker') NOT NULL,
  name              VARCHAR(120)  NOT NULL,
  roll_width_cm     DECIMAL(8,2)  NOT NULL,
  material_id       INT UNSIGNED  NULL COMMENT 'matière de stock consommée à la production',
  cost_per_m        DECIMAL(12,2) NOT NULL DEFAULT 0.00 COMMENT 'achat du support, par mètre linéaire',
  ink_cost_per_m2   DECIMAL(12,2) NOT NULL DEFAULT 0.00 COMMENT 'encre (+ poudre DTF) par m² imprimé',
  print_cost_per_m  DECIMAL(12,2) NOT NULL DEFAULT 0.00 COMMENT 'machine, énergie, main-d''œuvre par mètre',
  sale_price_per_m  DECIMAL(12,2) NOT NULL DEFAULT 0.00 COMMENT 'prix de vente par mètre linéaire',
  is_default        TINYINT(1)    NOT NULL DEFAULT 0,
  is_active         TINYINT(1)    NOT NULL DEFAULT 1,
  created_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at        DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_nm_type (type, is_active),
  CONSTRAINT fk_nm_material FOREIGN KEY (material_id) REFERENCES materials (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS nesting_projects (
  id                  INT UNSIGNED NOT NULL AUTO_INCREMENT,
  number              VARCHAR(40)   NOT NULL,
  type                ENUM('dtf','sticker') NOT NULL,
  name                VARCHAR(190)  NOT NULL,
  customer_id         INT UNSIGNED  NULL,
  sale_id             INT UNSIGNED  NULL,
  production_order_id INT UNSIGNED  NULL,
  nesting_material_id INT UNSIGNED  NULL,
  roll_width_cm       DECIMAL(8,2)  NOT NULL,
  margin_left_cm      DECIMAL(6,2)  NOT NULL DEFAULT 0.50,
  margin_right_cm     DECIMAL(6,2)  NOT NULL DEFAULT 0.50,
  margin_top_cm       DECIMAL(6,2)  NOT NULL DEFAULT 1.00,
  margin_bottom_cm    DECIMAL(6,2)  NOT NULL DEFAULT 1.00,
  spacing_cm          DECIMAL(6,2)  NOT NULL DEFAULT 0.30,
  max_length_cm       DECIMAL(10,2) NOT NULL DEFAULT 0.00 COMMENT '0 = rouleau continu',
  allow_rotation      TINYINT(1)    NOT NULL DEFAULT 1,
  keep_order          TINYINT(1)    NOT NULL DEFAULT 0,
  strategy            ENUM('fast','balanced','max') NOT NULL DEFAULT 'balanced',
  cut_mode            ENUM('none','kiss','die','kiss_die') NOT NULL DEFAULT 'none',
  bleed_cm            DECIMAL(6,2)  NOT NULL DEFAULT 0.00,
  cut_offset_cm       DECIMAL(6,2)  NOT NULL DEFAULT 0.00,
  cost_per_m          DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  ink_cost_per_m2     DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  print_cost_per_m    DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  extra_cost          DECIMAL(12,2) NOT NULL DEFAULT 0.00 COMMENT 'frais fixes du travail',
  sale_price_per_m    DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  sale_price          DECIMAL(12,2) NULL COMMENT 'prix de vente imposé (sinon prix au mètre)',
  used_length_cm      DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  printed_area_m2     DECIMAL(12,4) NOT NULL DEFAULT 0.0000,
  utilization         DECIMAL(6,2)  NOT NULL DEFAULT 0.00,
  total_copies        INT UNSIGNED  NOT NULL DEFAULT 0,
  placed_copies       INT UNSIGNED  NOT NULL DEFAULT 0,
  total_cost          DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  total_price         DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  status              ENUM('draft','ready','produced','archived') NOT NULL DEFAULT 'draft',
  version             INT UNSIGNED  NOT NULL DEFAULT 1 COMMENT 'verrou optimiste des enregistrements',
  notes               TEXT NULL,
  created_by          INT UNSIGNED  NULL,
  updated_by          INT UNSIGNED  NULL,
  created_at          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at          DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  deleted_at          DATETIME NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_np_number (number),
  KEY idx_np_type (type, status, deleted_at),
  KEY idx_np_customer (customer_id),
  KEY idx_np_prod (production_order_id),
  CONSTRAINT fk_np_customer FOREIGN KEY (customer_id) REFERENCES customers (id) ON DELETE SET NULL,
  CONSTRAINT fk_np_sale FOREIGN KEY (sale_id) REFERENCES sales (id) ON DELETE SET NULL,
  CONSTRAINT fk_np_prod FOREIGN KEY (production_order_id) REFERENCES production_orders (id) ON DELETE SET NULL,
  CONSTRAINT fk_np_material FOREIGN KEY (nesting_material_id) REFERENCES nesting_materials (id) ON DELETE SET NULL,
  CONSTRAINT fk_np_creator FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL,
  CONSTRAINT fk_np_updater FOREIGN KEY (updated_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Visuels du projet. Les positions de chaque exemplaire sont dans « placements » :
-- JSON [{"x":cm,"y":cm,"r":0|90}] = coin haut-gauche de l'encombrement sur le rouleau.
CREATE TABLE IF NOT EXISTS nesting_items (
  id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  project_id     INT UNSIGNED NOT NULL,
  name           VARCHAR(190) NOT NULL,
  original_name  VARCHAR(255) NULL,
  source_path    VARCHAR(255) NULL COMMENT 'fichier d''origine (PNG, SVG, PDF)',
  source_mime    VARCHAR(60)  NULL,
  raster_path    VARCHAR(255) NULL COMMENT 'PNG d''impression (identique au source pour un PNG)',
  px_width       INT UNSIGNED NOT NULL DEFAULT 0,
  px_height      INT UNSIGNED NOT NULL DEFAULT 0,
  has_alpha      TINYINT(1)   NOT NULL DEFAULT 0,
  file_size      INT UNSIGNED NOT NULL DEFAULT 0,
  width_cm       DECIMAL(8,2) NOT NULL,
  height_cm      DECIMAL(8,2) NOT NULL,
  quantity       INT UNSIGNED NOT NULL DEFAULT 1,
  allow_rotation TINYINT(1)   NOT NULL DEFAULT 1,
  shape          ENUM('contour','rect','rounded','ellipse') NOT NULL DEFAULT 'contour',
  placements     LONGTEXT NULL,
  sort_order     SMALLINT NOT NULL DEFAULT 0,
  created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at     DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_ni_project (project_id, sort_order),
  CONSTRAINT fk_ni_project FOREIGN KEY (project_id) REFERENCES nesting_projects (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS nesting_exports (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  project_id  INT UNSIGNED NOT NULL,
  format      ENUM('pdf','pdf_cut','png','tiff','svg','svg_cut') NOT NULL,
  scope       ENUM('all','selection') NOT NULL DEFAULT 'all',
  dpi         SMALLINT UNSIGNED NULL,
  width_cm    DECIMAL(10,2) NOT NULL,
  length_cm   DECIMAL(10,2) NOT NULL,
  px_width    INT UNSIGNED NULL,
  px_height   INT UNSIGNED NULL,
  copies      INT UNSIGNED NOT NULL DEFAULT 0,
  file_size   BIGINT UNSIGNED NOT NULL DEFAULT 0,
  user_id     INT UNSIGNED NULL,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_ne_project (project_id, created_at),
  CONSTRAINT fk_ne_project FOREIGN KEY (project_id) REFERENCES nesting_projects (id) ON DELETE CASCADE,
  CONSTRAINT fk_ne_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS nesting_production_logs (
  id                      BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  project_id              INT UNSIGNED NOT NULL,
  action                  ENUM('produced','cancelled') NOT NULL DEFAULT 'produced',
  copies                  INT UNSIGNED NOT NULL DEFAULT 0,
  length_cm               DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  material_area_m2        DECIMAL(12,4) NOT NULL DEFAULT 0.0000,
  printed_area_m2         DECIMAL(12,4) NOT NULL DEFAULT 0.0000,
  material_id             INT UNSIGNED NULL,
  material_qty            DECIMAL(15,3) NULL,
  material_consumption_id BIGINT UNSIGNED NULL,
  production_order_id     INT UNSIGNED NULL,
  cost                    DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  price                   DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  notes                   VARCHAR(255) NULL,
  user_id                 INT UNSIGNED NULL,
  created_at              DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_npl_project (project_id, created_at),
  KEY idx_npl_date (created_at),
  CONSTRAINT fk_npl_project FOREIGN KEY (project_id) REFERENCES nesting_projects (id) ON DELETE CASCADE,
  CONSTRAINT fk_npl_material FOREIGN KEY (material_id) REFERENCES materials (id) ON DELETE SET NULL,
  CONSTRAINT fk_npl_consumption FOREIGN KEY (material_consumption_id) REFERENCES material_consumption (id) ON DELETE SET NULL,
  CONSTRAINT fk_npl_prod FOREIGN KEY (production_order_id) REFERENCES production_orders (id) ON DELETE SET NULL,
  CONSTRAINT fk_npl_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Supports par défaut (tarifs indicatifs à ajuster dans Production › Calculateur matière › Supports & tarifs)
INSERT INTO nesting_materials (type, name, roll_width_cm, cost_per_m, ink_cost_per_m2, print_cost_per_m, sale_price_per_m, is_default)
SELECT 'dtf', 'Film DTF 30 cm', 30.00, 18.00, 35.00, 6.00, 90.00, 1 FROM DUAL
 WHERE NOT EXISTS (SELECT 1 FROM nesting_materials WHERE type = 'dtf');
INSERT INTO nesting_materials (type, name, roll_width_cm, cost_per_m, ink_cost_per_m2, print_cost_per_m, sale_price_per_m, is_default)
SELECT 'sticker', 'Vinyle adhésif 100 cm', 100.00, 35.00, 20.00, 10.00, 160.00, 1 FROM DUAL
 WHERE NOT EXISTS (SELECT 1 FROM nesting_materials WHERE type = 'sticker');

INSERT IGNORE INTO document_sequences (doc_type, label, prefix, format, padding, reset_policy) VALUES
('nesting_project', 'Projet d''imbrication (auto nesting)', 'NST', '{PREFIX}-{YYYY}-{SEQ}', 4, 'yearly');

INSERT IGNORE INTO permissions (code, module, name) VALUES
('nesting.view',    'nesting', 'Voir les projets d''imbrication (auto nesting DTF / sticker)'),
('nesting.manage',  'nesting', 'Créer et modifier les projets d''imbrication, envoyer les visuels, exporter'),
('nesting.produce', 'nesting', 'Valider une production d''imbrication (déduction du stock, coût vers l''ordre)'),
('nesting.settings','nesting', 'Gérer les supports et tarifs de l''imbrication');

-- Rôles de production : consultation et édition ; avancement de production : validation
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT rp.role_id, p.id FROM role_permissions rp
JOIN permissions pa ON pa.id = rp.permission_id AND pa.code = 'production.view'
JOIN permissions p ON p.code IN ('nesting.view', 'nesting.manage');
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT rp.role_id, p.id FROM role_permissions rp
JOIN permissions pa ON pa.id = rp.permission_id AND pa.code = 'production.status'
JOIN permissions p ON p.code = 'nesting.produce';
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT rp.role_id, p.id FROM role_permissions rp
JOIN permissions pa ON pa.id = rp.permission_id AND pa.code = 'stock.materials'
JOIN permissions p ON p.code = 'nesting.settings';

INSERT IGNORE INTO settings (setting_group, setting_key, setting_value, value_type) VALUES
('nesting', 'nesting_default_dpi', '300', 'int'),
('nesting', 'nesting_min_dpi', '150', 'int'),
('nesting', 'nesting_max_upload_mb', '40', 'int'),
('nesting', 'nesting_time_budget', '4', 'int'),
('nesting', 'nesting_spot_kiss', 'CutContour', 'string'),
('nesting', 'nesting_spot_die', 'Thru-cut', 'string');
