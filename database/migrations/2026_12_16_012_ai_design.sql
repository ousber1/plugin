-- AI Design Assistant : fournisseurs d'IA (clés chiffrées), modèles et tarifs, tâches de génération
-- asynchrones, projets de design (versions, fichiers, validation client), modèles de mise en page,
-- journal d'utilisation et budgets. Dimensions d'impression en millimètres.
SET NAMES utf8mb4;

-- Fournisseurs (OpenAI, Anthropic, Replicate, remove.bg). La clé d'API est chiffrée (libsodium,
-- clé de l'application) et n'est jamais renvoyée au navigateur : seuls les 4 derniers caractères le sont.
CREATE TABLE IF NOT EXISTS ai_providers (
  id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
  code             VARCHAR(30)  NOT NULL,
  name             VARCHAR(80)  NOT NULL,
  api_key_enc      TEXT NULL,
  key_hint         VARCHAR(12)  NULL,
  base_url         VARCHAR(190) NULL COMMENT 'vide = URL officielle',
  is_active        TINYINT(1)   NOT NULL DEFAULT 0,
  status           ENUM('unknown','ok','error') NOT NULL DEFAULT 'unknown',
  last_check_at    DATETIME NULL,
  last_latency_ms  INT UNSIGNED NULL,
  last_error       VARCHAR(500) NULL,
  last_success_at  DATETIME NULL,
  failures_24h     INT UNSIGNED NOT NULL DEFAULT 0,
  updated_by       INT UNSIGNED NULL,
  created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at       DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_aip_code (code),
  CONSTRAINT fk_aip_user FOREIGN KEY (updated_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Modèles par opération. Coût en USD : par appel (per_call), par image (per_image) ou par million
-- de jetons (per_mtok : entrée / sortie), ou par seconde de calcul (per_second, Replicate).
CREATE TABLE IF NOT EXISTS ai_models (
  id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  provider_id    INT UNSIGNED NOT NULL,
  operation      VARCHAR(30)  NOT NULL,
  model          VARCHAR(160) NOT NULL,
  label          VARCHAR(120) NOT NULL,
  cost_mode      ENUM('per_call','per_image','per_mtok','per_second') NOT NULL DEFAULT 'per_call',
  cost_input     DECIMAL(12,6) NOT NULL DEFAULT 0 COMMENT 'USD (appel, image, MTok entrée ou seconde)',
  cost_output    DECIMAL(12,6) NOT NULL DEFAULT 0 COMMENT 'USD par MTok de sortie',
  options        TEXT NULL COMMENT 'JSON : qualité, taille… propres au modèle',
  is_default     TINYINT(1) NOT NULL DEFAULT 0,
  is_active      TINYINT(1) NOT NULL DEFAULT 1,
  created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at     DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_aim (provider_id, operation, model),
  KEY idx_aim_op (operation, is_active, is_default),
  CONSTRAINT fk_aim_provider FOREIGN KEY (provider_id) REFERENCES ai_providers (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Projets de design (générateur, éditeur d'images, identité, réseaux sociaux, photo produit,
-- rédaction, mise en page). Liés aux clients, ventes, ordres de production et demandes de design.
CREATE TABLE IF NOT EXISTS ai_design_projects (
  id                   INT UNSIGNED NOT NULL AUTO_INCREMENT,
  number               VARCHAR(40)  NOT NULL,
  title                VARCHAR(190) NOT NULL,
  kind                 ENUM('generator','image','branding','social','product','copy','design') NOT NULL DEFAULT 'design',
  category             VARCHAR(40)  NULL,
  status               ENUM('draft','in_progress','sent','changes','approved','production','cancelled') NOT NULL DEFAULT 'draft',
  customer_id          INT UNSIGNED NULL,
  sale_id              INT UNSIGNED NULL,
  production_order_id  INT UNSIGNED NULL,
  design_order_id      INT UNSIGNED NULL,
  unit                 ENUM('mm','px') NOT NULL DEFAULT 'mm',
  width                DECIMAL(9,2) NOT NULL DEFAULT 210,
  height               DECIMAL(9,2) NOT NULL DEFAULT 297,
  dpi                  SMALLINT UNSIGNED NOT NULL DEFAULT 300,
  bleed_mm             DECIMAL(5,2) NOT NULL DEFAULT 3,
  safe_mm              DECIMAL(5,2) NOT NULL DEFAULT 5,
  color_mode           ENUM('rgb','cmyk') NOT NULL DEFAULT 'cmyk' COMMENT 'mode attendu par l''imprimeur',
  brief                MEDIUMTEXT NULL COMMENT 'JSON : description, style, palette, cible, marque…',
  scene                MEDIUMTEXT NULL COMMENT 'JSON de l''éditeur (calques modifiables)',
  scene_version        INT UNSIGNED NOT NULL DEFAULT 0,
  main_asset_id        INT UNSIGNED NULL,
  approved_version_id  INT UNSIGNED NULL,
  share_token          CHAR(40) NULL,
  share_expires_at     DATETIME NULL,
  locked_at            DATETIME NULL,
  approved_at          DATETIME NULL,
  production_at        DATETIME NULL,
  production_file_id   INT UNSIGNED NULL,
  created_by           INT UNSIGNED NULL,
  updated_by           INT UNSIGNED NULL,
  created_at           DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at           DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  deleted_at           DATETIME NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_aid_number (number),
  UNIQUE KEY uq_aid_share (share_token),
  KEY idx_aid_status (status, deleted_at),
  KEY idx_aid_kind (kind, deleted_at),
  KEY idx_aid_customer (customer_id),
  KEY idx_aid_prod (production_order_id),
  KEY idx_aid_sale (sale_id),
  CONSTRAINT fk_aid_customer FOREIGN KEY (customer_id) REFERENCES customers (id) ON DELETE SET NULL,
  CONSTRAINT fk_aid_sale FOREIGN KEY (sale_id) REFERENCES sales (id) ON DELETE SET NULL,
  CONSTRAINT fk_aid_prod FOREIGN KEY (production_order_id) REFERENCES production_orders (id) ON DELETE SET NULL,
  CONSTRAINT fk_aid_design FOREIGN KEY (design_order_id) REFERENCES design_orders (id) ON DELETE SET NULL,
  CONSTRAINT fk_aid_pfile FOREIGN KEY (production_file_id) REFERENCES production_files (id) ON DELETE SET NULL,
  CONSTRAINT fk_aid_creator FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL,
  CONSTRAINT fk_aid_updater FOREIGN KEY (updated_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Tâches d'IA : créées en file, exécutées hors de la requête de l'utilisateur (requête détachée
-- du navigateur ou tâche planifiée cron), jamais deux fois (verrou sur le statut).
CREATE TABLE IF NOT EXISTS ai_generation_jobs (
  id               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  project_id       INT UNSIGNED NULL,
  user_id          INT UNSIGNED NULL,
  provider_id      INT UNSIGNED NULL,
  model            VARCHAR(160) NOT NULL,
  operation        VARCHAR(30)  NOT NULL,
  status           ENUM('queued','running','succeeded','failed','cancelled') NOT NULL DEFAULT 'queued',
  prompt           TEXT NULL,
  params           MEDIUMTEXT NULL COMMENT 'JSON',
  input_asset_id   INT UNSIGNED NULL,
  result           MEDIUMTEXT NULL COMMENT 'JSON : fichiers produits ou texte',
  error            VARCHAR(1000) NULL,
  attempts         TINYINT UNSIGNED NOT NULL DEFAULT 0,
  est_cost_usd     DECIMAL(12,6) NOT NULL DEFAULT 0,
  created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  started_at       DATETIME NULL,
  finished_at      DATETIME NULL,
  PRIMARY KEY (id),
  KEY idx_aij_status (status, created_at),
  KEY idx_aij_project (project_id, created_at),
  KEY idx_aij_user (user_id, created_at),
  CONSTRAINT fk_aij_project FOREIGN KEY (project_id) REFERENCES ai_design_projects (id) ON DELETE SET NULL,
  CONSTRAINT fk_aij_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL,
  CONSTRAINT fk_aij_provider FOREIGN KEY (provider_id) REFERENCES ai_providers (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Fichiers d'un projet : envois, références, logos, images générées / retouchées, rendus, exports.
-- Un original n'est jamais écrasé : chaque retouche crée un nouveau fichier lié à son parent.
CREATE TABLE IF NOT EXISTS ai_design_assets (
  id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  project_id     INT UNSIGNED NOT NULL,
  kind           ENUM('upload','reference','logo','generated','edited','render','export','vector') NOT NULL DEFAULT 'upload',
  label          VARCHAR(190) NULL,
  file_path      VARCHAR(255) NOT NULL,
  original_name  VARCHAR(200) NULL,
  mime           VARCHAR(60)  NOT NULL,
  bytes          INT UNSIGNED NOT NULL DEFAULT 0,
  width_px       INT UNSIGNED NULL,
  height_px      INT UNSIGNED NULL,
  has_alpha      TINYINT(1) NOT NULL DEFAULT 0,
  icc_profile    VARCHAR(80) NULL,
  parent_id      INT UNSIGNED NULL,
  job_id         BIGINT UNSIGNED NULL,
  operation      VARCHAR(30) NULL,
  prompt         TEXT NULL,
  is_favorite    TINYINT(1) NOT NULL DEFAULT 0,
  created_by     INT UNSIGNED NULL,
  created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  deleted_at     DATETIME NULL,
  PRIMARY KEY (id),
  KEY idx_aia_project (project_id, kind, deleted_at),
  KEY idx_aia_parent (parent_id),
  CONSTRAINT fk_aia_project FOREIGN KEY (project_id) REFERENCES ai_design_projects (id) ON DELETE CASCADE,
  CONSTRAINT fk_aia_parent FOREIGN KEY (parent_id) REFERENCES ai_design_assets (id) ON DELETE SET NULL,
  CONSTRAINT fk_aia_job FOREIGN KEY (job_id) REFERENCES ai_generation_jobs (id) ON DELETE SET NULL,
  CONSTRAINT fk_aia_user FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE ai_design_projects
  ADD CONSTRAINT fk_aid_main FOREIGN KEY (main_asset_id) REFERENCES ai_design_assets (id) ON DELETE SET NULL;

-- Versions soumises au client : aperçu (filigrané), scène figée, statut de validation.
CREATE TABLE IF NOT EXISTS ai_design_versions (
  id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
  project_id      INT UNSIGNED NOT NULL,
  version_no      SMALLINT UNSIGNED NOT NULL,
  preview_asset_id INT UNSIGNED NULL,
  scene           MEDIUMTEXT NULL,
  note            VARCHAR(1000) NULL,
  status          ENUM('draft','sent','changes_requested','approved','superseded') NOT NULL DEFAULT 'draft',
  customer_comment TEXT NULL,
  decided_by_name VARCHAR(120) NULL,
  created_by      INT UNSIGNED NULL,
  created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  sent_at         DATETIME NULL,
  decided_at      DATETIME NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_aiv (project_id, version_no),
  CONSTRAINT fk_aiv_project FOREIGN KEY (project_id) REFERENCES ai_design_projects (id) ON DELETE CASCADE,
  CONSTRAINT fk_aiv_asset FOREIGN KEY (preview_asset_id) REFERENCES ai_design_assets (id) ON DELETE SET NULL,
  CONSTRAINT fk_aiv_user FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE ai_design_projects
  ADD CONSTRAINT fk_aid_approved FOREIGN KEY (approved_version_id) REFERENCES ai_design_versions (id) ON DELETE SET NULL;

-- Historique de validation : envoi, consultation, accord, demande de modification, verrouillage, production.
CREATE TABLE IF NOT EXISTS ai_design_approvals (
  id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  project_id   INT UNSIGNED NOT NULL,
  version_id   INT UNSIGNED NULL,
  action       ENUM('sent','viewed','approved','changes_requested','locked','unlocked','production','production_override','cancelled') NOT NULL,
  channel      ENUM('internal','whatsapp','link','email') NOT NULL DEFAULT 'internal',
  actor_name   VARCHAR(120) NULL,
  comment      TEXT NULL,
  user_id      INT UNSIGNED NULL,
  ip_address   VARCHAR(45) NULL,
  created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_aiap_project (project_id, created_at),
  CONSTRAINT fk_aiap_project FOREIGN KEY (project_id) REFERENCES ai_design_projects (id) ON DELETE CASCADE,
  CONSTRAINT fk_aiap_version FOREIGN KEY (version_id) REFERENCES ai_design_versions (id) ON DELETE SET NULL,
  CONSTRAINT fk_aiap_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Bibliothèque de modèles (mises en page modifiables).
CREATE TABLE IF NOT EXISTS ai_design_templates (
  id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  name         VARCHAR(160) NOT NULL,
  category     VARCHAR(40)  NOT NULL,
  unit         ENUM('mm','px') NOT NULL DEFAULT 'mm',
  width        DECIMAL(9,2) NOT NULL,
  height       DECIMAL(9,2) NOT NULL,
  bleed_mm     DECIMAL(5,2) NOT NULL DEFAULT 3,
  safe_mm      DECIMAL(5,2) NOT NULL DEFAULT 5,
  dpi          SMALLINT UNSIGNED NOT NULL DEFAULT 300,
  scene        MEDIUMTEXT NULL,
  thumb_path   VARCHAR(255) NULL,
  tags         VARCHAR(255) NULL,
  is_company   TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'modèle maison (charte de l''agence)',
  is_favorite  TINYINT(1) NOT NULL DEFAULT 0,
  uses         INT UNSIGNED NOT NULL DEFAULT 0,
  created_by   INT UNSIGNED NULL,
  created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at   DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  deleted_at   DATETIME NULL,
  PRIMARY KEY (id),
  KEY idx_ait_cat (category, deleted_at),
  CONSTRAINT fk_ait_user FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Journal d'utilisation : chaque appel (réussi ou non) avec l'usage déclaré par le fournisseur.
-- est_cost_usd = tarif configuré ; actual_cost_usd = calculé sur l'usage réel renvoyé (jetons,
-- crédits, secondes) quand le fournisseur le communique. Le coût d'un projet se calcule ici.
CREATE TABLE IF NOT EXISTS ai_usage_logs (
  id               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  job_id           BIGINT UNSIGNED NULL,
  provider_id      INT UNSIGNED NULL,
  provider_code    VARCHAR(30) NOT NULL,
  model            VARCHAR(160) NOT NULL,
  operation        VARCHAR(30) NOT NULL,
  user_id          INT UNSIGNED NULL,
  customer_id      INT UNSIGNED NULL,
  project_id       INT UNSIGNED NULL,
  success          TINYINT(1) NOT NULL DEFAULT 1,
  images           SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  image_size       VARCHAR(20) NULL,
  input_tokens     INT UNSIGNED NULL,
  output_tokens    INT UNSIGNED NULL,
  units            DECIMAL(12,4) NULL COMMENT 'crédits ou secondes selon le fournisseur',
  est_cost_usd     DECIMAL(12,6) NOT NULL DEFAULT 0,
  actual_cost_usd  DECIMAL(12,6) NULL,
  cost_mad         DECIMAL(12,4) NOT NULL DEFAULT 0,
  duration_ms      INT UNSIGNED NULL,
  error_code       VARCHAR(60) NULL,
  created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_aiu_date (created_at),
  KEY idx_aiu_user (user_id, created_at),
  KEY idx_aiu_project (project_id),
  KEY idx_aiu_customer (customer_id),
  CONSTRAINT fk_aiu_job FOREIGN KEY (job_id) REFERENCES ai_generation_jobs (id) ON DELETE SET NULL,
  CONSTRAINT fk_aiu_provider FOREIGN KEY (provider_id) REFERENCES ai_providers (id) ON DELETE SET NULL,
  CONSTRAINT fk_aiu_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL,
  CONSTRAINT fk_aiu_customer FOREIGN KEY (customer_id) REFERENCES customers (id) ON DELETE SET NULL,
  CONSTRAINT fk_aiu_project FOREIGN KEY (project_id) REFERENCES ai_design_projects (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Fournisseurs livrés (inactifs tant qu'aucune clé n'est saisie)
INSERT IGNORE INTO ai_providers (code, name) VALUES
('openai',    'OpenAI (images)'),
('anthropic', 'Anthropic Claude (textes)'),
('replicate', 'Replicate (agrandissement, détourage, restauration)'),
('removebg',  'remove.bg (détourage)');

-- Modèles et tarifs indicatifs (USD) : à vérifier sur la page de tarifs de chaque fournisseur,
-- modifiables dans IA › Fournisseurs. Le coût réel est recalculé sur l'usage renvoyé.
INSERT IGNORE INTO ai_models (provider_id, operation, model, label, cost_mode, cost_input, cost_output, options, is_default)
SELECT p.id, m.op, m.model, m.label, m.mode, m.ci, m.co, m.opt, m.def FROM ai_providers p JOIN (
  SELECT 'openai' AS pc, 'text_to_image' AS op, 'gpt-image-2' AS model, 'GPT Image 2' AS label, 'per_image' AS mode, 0.040000 AS ci, 0 AS co, '{"quality":"medium"}' AS opt, 1 AS def
  UNION ALL SELECT 'openai', 'text_to_image', 'gpt-image-1.5', 'GPT Image 1.5', 'per_image', 0.040000, 0, '{"quality":"medium"}', 0
  UNION ALL SELECT 'openai', 'text_to_image', 'gpt-image-1-mini', 'GPT Image 1 mini (économique)', 'per_image', 0.011000, 0, '{"quality":"medium"}', 0
  UNION ALL SELECT 'openai', 'image_edit', 'gpt-image-1.5', 'GPT Image 1.5 (fidélité élevée)', 'per_image', 0.050000, 0, '{"quality":"medium","input_fidelity":"high"}', 1
  UNION ALL SELECT 'openai', 'image_edit', 'gpt-image-2', 'GPT Image 2', 'per_image', 0.050000, 0, '{"quality":"medium"}', 0
  UNION ALL SELECT 'anthropic', 'text', 'claude-opus-5-5', 'Claude Opus 5.5', 'per_mtok', 4.000000, 20.000000, '{"effort":"low"}', 1
  UNION ALL SELECT 'anthropic', 'text', 'claude-sonnet-5-5', 'Claude Sonnet 5.5', 'per_mtok', 2.000000, 10.000000, '{"effort":"low"}', 0
  UNION ALL SELECT 'anthropic', 'text', 'claude-haiku-5-5', 'Claude Haiku 5.5 (économique)', 'per_mtok', 0.100000, 0.500000, '{"effort":"low"}', 0
  UNION ALL SELECT 'replicate', 'upscale', 'nightmareai/real-esrgan', 'Real-ESRGAN (×2 / ×4)', 'per_second', 0.001400, 0, '{"input":"image","scale":4}', 1
  UNION ALL SELECT 'replicate', 'remove_bg', '851-labs/background-remover', 'Background remover', 'per_second', 0.001400, 0, '{"input":"image"}', 0
  UNION ALL SELECT 'replicate', 'restore', 'tencentarc/gfpgan', 'GFPGAN (restauration de photos)', 'per_second', 0.001400, 0, '{"input":"img","scale":2}', 1
  UNION ALL SELECT 'removebg', 'remove_bg', 'removebg', 'remove.bg', 'per_call', 0.200000, 0, '{"size":"auto"}', 1
) m ON m.pc = p.code;

INSERT IGNORE INTO document_sequences (doc_type, label, prefix, format, padding, reset_policy) VALUES
('ai_design_project', 'Projet de design IA', 'AID', '{PREFIX}-{YYYY}-{SEQ}', 4, 'yearly');

INSERT IGNORE INTO permissions (code, module, name) VALUES
('ai.view',      'ai', 'Voir l''assistant de design IA (projets, modèles, rédaction)'),
('ai.generate',  'ai', 'Créer et modifier les designs, lancer des générations et retouches IA (consomme le budget)'),
('ai.approve',   'ai', 'Envoyer au client, enregistrer la validation, verrouiller, passer en production'),
('ai.override',  'ai', 'Passer en production sans validation client (avec motif)'),
('ai.manage',    'ai', 'Gérer les fournisseurs, clés d''API, modèles, budgets et coûts IA');

-- Les rôles qui gèrent le design reçoivent l'assistant ; l'administration des clés reste à l'admin.
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT rp.role_id, p.id FROM role_permissions rp
JOIN permissions pa ON pa.id = rp.permission_id AND pa.code = 'design.manage'
JOIN permissions p ON p.code IN ('ai.view', 'ai.generate', 'ai.approve');
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON p.code IN ('ai.view', 'ai.generate', 'ai.approve', 'ai.override', 'ai.manage') WHERE r.code = 'admin';

INSERT IGNORE INTO settings (setting_group, setting_key, setting_value, value_type) VALUES
('ai', 'ai_usd_rate', '10.00', 'decimal'),
('ai', 'ai_daily_budget_mad', '100', 'decimal'),
('ai', 'ai_monthly_budget_mad', '1500', 'decimal'),
('ai', 'ai_user_daily_jobs', '60', 'int'),
('ai', 'ai_margin_pct', '100', 'decimal'),
('ai', 'ai_customer_price_mad', '0', 'decimal'),
('ai', 'ai_retention_days', '90', 'int'),
('ai', 'ai_max_upload_mb', '25', 'int'),
('ai', 'ai_min_dpi', '250', 'int'),
('ai', 'ai_watermark', 'APERÇU — HO CREATIVE', 'string');

INSERT IGNORE INTO notification_settings (type, label, is_enabled) VALUES
('design_feedback', 'Validation client d''un design (accord / modifications)', 1);
