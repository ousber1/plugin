-- =====================================================================
-- HO CREATIVE — Client Proof Approval Pro (validation des maquettes / BAT)
-- Épreuves liées aux ordres de production et bons de commande, versions immuables
-- (empreinte SHA-256), lien client sécurisé sans compte, annotations visuelles,
-- accord du client avec certificat PDF, relances et blocage de la production.
-- Réutilise : clients, utilisateurs, ordres de production, bons de commande,
-- notifications internes, e-mails clients, automatisations WhatsApp, séquences.
-- =====================================================================

CREATE TABLE IF NOT EXISTS client_proofs (
  id                   INT UNSIGNED NOT NULL AUTO_INCREMENT,
  number               VARCHAR(40)  NOT NULL,
  title                VARCHAR(190) NOT NULL,
  category             VARCHAR(30)  NOT NULL DEFAULT 'custom_design',
  customer_id          INT UNSIGNED NOT NULL,
  production_order_id  INT UNSIGNED NULL,
  sales_order_id       INT UNSIGNED NULL,
  designer_id          INT UNSIGNED NULL COMMENT 'designer averti des demandes de modification',
  status               ENUM('draft','proof_generated','sent','viewed','under_review','changes_requested','revision_in_progress','resubmitted','approved','rejected','expired','cancelled') NOT NULL DEFAULT 'draft',
  current_version_id   INT UNSIGNED NULL,
  approved_version_id  INT UNSIGNED NULL,
  approved_at          DATETIME NULL,
  deadline             DATETIME NULL,
  instructions         TEXT NULL COMMENT 'consignes affichées au client',
  internal_notes       TEXT NULL,
  allow_download       TINYINT(1) NOT NULL DEFAULT 0,
  require_otp          TINYINT(1) NOT NULL DEFAULT 0,
  lang                 CHAR(2)    NOT NULL DEFAULT 'fr',
  sent_at              DATETIME NULL,
  first_viewed_at      DATETIME NULL,
  last_viewed_at       DATETIME NULL,
  closed_at            DATETIME NULL,
  override_version_id  INT UNSIGNED NULL COMMENT 'dérogation du responsable (version concernée)',
  override_by          INT UNSIGNED NULL,
  override_at          DATETIME NULL,
  override_reason      VARCHAR(500) NULL,
  created_by           INT UNSIGNED NULL,
  created_at           DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at           DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  deleted_at           DATETIME NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_cp_number (number),
  KEY idx_cp_status (status, deadline),
  KEY idx_cp_customer (customer_id),
  KEY idx_cp_production (production_order_id),
  KEY idx_cp_sales_order (sales_order_id),
  KEY idx_cp_designer (designer_id),
  CONSTRAINT fk_bat_cp_customer FOREIGN KEY (customer_id) REFERENCES customers (id) ON DELETE RESTRICT,
  CONSTRAINT fk_bat_cp_production FOREIGN KEY (production_order_id) REFERENCES production_orders (id) ON DELETE SET NULL,
  CONSTRAINT fk_bat_cp_sales_order FOREIGN KEY (sales_order_id) REFERENCES sales_orders (id) ON DELETE SET NULL,
  CONSTRAINT fk_bat_cp_designer FOREIGN KEY (designer_id) REFERENCES users (id) ON DELETE SET NULL,
  CONSTRAINT fk_bat_cp_override_by FOREIGN KEY (override_by) REFERENCES users (id) ON DELETE SET NULL,
  CONSTRAINT fk_bat_cp_creator FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Versions : une fois envoyée au client, une version n'est plus modifiable (fichiers verrouillés)
CREATE TABLE IF NOT EXISTS client_proof_versions (
  id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  proof_id     INT UNSIGNED NOT NULL,
  version_no   SMALLINT UNSIGNED NOT NULL,
  label        VARCHAR(120) NOT NULL,
  note         TEXT NULL COMMENT 'modifications apportées (visible par le client)',
  status       ENUM('draft','current','superseded','approved','rejected') NOT NULL DEFAULT 'draft',
  checksum     CHAR(64) NULL COMMENT 'SHA-256 de la liste des fichiers (nom + empreinte)',
  locked_at    DATETIME NULL,
  sent_at      DATETIME NULL,
  created_by   INT UNSIGNED NULL,
  created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_cpv_no (proof_id, version_no),
  CONSTRAINT fk_bat_cpv_proof FOREIGN KEY (proof_id) REFERENCES client_proofs (id) ON DELETE CASCADE,
  CONSTRAINT fk_bat_cpv_user FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS client_proof_files (
  id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  proof_id       INT UNSIGNED NOT NULL,
  version_id     INT UNSIGNED NOT NULL,
  public_key     CHAR(24)     NOT NULL COMMENT 'identifiant non séquentiel utilisé par le portail',
  original_name  VARCHAR(255) NOT NULL,
  stored_path    VARCHAR(80)  NOT NULL,
  file_type      ENUM('pdf','png','jpg','tiff','svg') NOT NULL,
  mime           VARCHAR(60)  NOT NULL,
  size_bytes     INT UNSIGNED NOT NULL,
  sha256         CHAR(64)     NOT NULL,
  width_px       INT UNSIGNED NULL,
  height_px      INT UNSIGNED NULL,
  page_count     SMALLINT UNSIGNED NULL,
  thumb_path     VARCHAR(80)  NULL,
  source_production_file_id INT UNSIGNED NULL,
  sort_order     SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  uploaded_by    INT UNSIGNED NULL,
  created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_cpf_key (public_key),
  KEY idx_cpf_version (version_id, sort_order),
  KEY idx_cpf_proof (proof_id),
  CONSTRAINT fk_bat_cpf_proof FOREIGN KEY (proof_id) REFERENCES client_proofs (id) ON DELETE CASCADE,
  CONSTRAINT fk_bat_cpf_version FOREIGN KEY (version_id) REFERENCES client_proof_versions (id) ON DELETE CASCADE,
  CONSTRAINT fk_bat_cpf_user FOREIGN KEY (uploaded_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Liens client : seul le hachage SHA-256 sert à la recherche ; le jeton complet est chiffré (re-copie du lien)
CREATE TABLE IF NOT EXISTS client_proof_tokens (
  id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
  proof_id        INT UNSIGNED NOT NULL,
  token_hash      CHAR(64)     NOT NULL,
  token_enc       VARCHAR(255) NULL,
  token_hint      VARCHAR(12)  NOT NULL,
  expires_at      DATETIME     NOT NULL,
  revoked_at      DATETIME     NULL,
  otp_hash        CHAR(64)     NULL,
  otp_expires_at  DATETIME     NULL,
  otp_attempts    TINYINT UNSIGNED NOT NULL DEFAULT 0,
  otp_verified_at DATETIME     NULL,
  use_count       INT UNSIGNED NOT NULL DEFAULT 0,
  last_used_at    DATETIME     NULL,
  created_by      INT UNSIGNED NULL,
  created_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_cpt_hash (token_hash),
  KEY idx_cpt_proof (proof_id, revoked_at),
  CONSTRAINT fk_bat_cpt_proof FOREIGN KEY (proof_id) REFERENCES client_proofs (id) ON DELETE CASCADE,
  CONSTRAINT fk_bat_cpt_user FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Annotations : coordonnées normalisées (0–1) sur la page du fichier, toujours liées à la version
CREATE TABLE IF NOT EXISTS client_proof_annotations (
  id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  proof_id     INT UNSIGNED NOT NULL,
  version_id   INT UNSIGNED NOT NULL,
  file_id      INT UNSIGNED NOT NULL,
  page_no      SMALLINT UNSIGNED NOT NULL DEFAULT 1,
  kind         ENUM('pin','rect','highlight','arrow') NOT NULL DEFAULT 'pin',
  x            DECIMAL(7,5) NOT NULL,
  y            DECIMAL(7,5) NOT NULL,
  w            DECIMAL(7,5) NULL,
  h            DECIMAL(7,5) NULL,
  color        VARCHAR(9)   NOT NULL DEFAULT '#e11d48',
  author_type  ENUM('customer','staff') NOT NULL,
  author_name  VARCHAR(120) NULL,
  user_id      INT UNSIGNED NULL,
  status       ENUM('open','resolved') NOT NULL DEFAULT 'open',
  created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_cpa_version (version_id, file_id, page_no),
  KEY idx_cpa_proof (proof_id),
  CONSTRAINT fk_bat_cpa_proof FOREIGN KEY (proof_id) REFERENCES client_proofs (id) ON DELETE CASCADE,
  CONSTRAINT fk_bat_cpa_version FOREIGN KEY (version_id) REFERENCES client_proof_versions (id) ON DELETE CASCADE,
  CONSTRAINT fk_bat_cpa_file FOREIGN KEY (file_id) REFERENCES client_proof_files (id) ON DELETE CASCADE,
  CONSTRAINT fk_bat_cpa_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS client_proof_comments (
  id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  proof_id       INT UNSIGNED NOT NULL,
  version_id     INT UNSIGNED NOT NULL,
  parent_id      INT UNSIGNED NULL,
  annotation_id  INT UNSIGNED NULL,
  author_type    ENUM('customer','staff','system') NOT NULL,
  author_name    VARCHAR(120) NULL,
  user_id        INT UNSIGNED NULL,
  body           TEXT NOT NULL,
  is_internal    TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'note interne, jamais visible par le client',
  status         ENUM('open','resolved') NOT NULL DEFAULT 'open',
  resolved_by    INT UNSIGNED NULL,
  resolved_at    DATETIME NULL,
  created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_cpc_version (version_id, created_at),
  KEY idx_cpc_proof (proof_id),
  KEY idx_cpc_parent (parent_id),
  CONSTRAINT fk_bat_cpc_proof FOREIGN KEY (proof_id) REFERENCES client_proofs (id) ON DELETE CASCADE,
  CONSTRAINT fk_bat_cpc_version FOREIGN KEY (version_id) REFERENCES client_proof_versions (id) ON DELETE CASCADE,
  CONSTRAINT fk_bat_cpc_parent FOREIGN KEY (parent_id) REFERENCES client_proof_comments (id) ON DELETE CASCADE,
  CONSTRAINT fk_bat_cpc_annotation FOREIGN KEY (annotation_id) REFERENCES client_proof_annotations (id) ON DELETE CASCADE,
  CONSTRAINT fk_bat_cpc_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL,
  CONSTRAINT fk_bat_cpc_resolver FOREIGN KEY (resolved_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Décisions du client (accord, modifications, refus) : enregistrement permanent, jamais modifié
CREATE TABLE IF NOT EXISTS client_proof_approvals (
  id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
  proof_id         INT UNSIGNED NOT NULL,
  version_id       INT UNSIGNED NOT NULL,
  decision         ENUM('approved','changes_requested','rejected') NOT NULL,
  certificate_no   VARCHAR(40)  NULL,
  reviewer_name    VARCHAR(120) NOT NULL,
  reviewer_contact VARCHAR(190) NULL,
  statement_text   TEXT NULL,
  statement_lang   CHAR(2) NULL,
  checksum         CHAR(64) NOT NULL COMMENT 'empreinte de la version au moment de la décision',
  method           ENUM('portal','portal_otp','staff_recorded') NOT NULL DEFAULT 'portal',
  token_id         INT UNSIGNED NULL,
  ip_address       VARCHAR(45) NULL,
  user_agent       VARCHAR(255) NULL,
  comment          TEXT NULL,
  recorded_by      INT UNSIGNED NULL,
  record_hash      CHAR(64) NOT NULL,
  created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_cpap_cert (certificate_no),
  KEY idx_cpap_proof (proof_id, created_at),
  KEY idx_cpap_version (version_id),
  CONSTRAINT fk_bat_cpap_proof FOREIGN KEY (proof_id) REFERENCES client_proofs (id) ON DELETE RESTRICT,
  CONSTRAINT fk_bat_cpap_version FOREIGN KEY (version_id) REFERENCES client_proof_versions (id) ON DELETE RESTRICT,
  CONSTRAINT fk_bat_cpap_token FOREIGN KEY (token_id) REFERENCES client_proof_tokens (id) ON DELETE SET NULL,
  CONSTRAINT fk_bat_cpap_user FOREIGN KEY (recorded_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Demandes de modification → travail du designer → nouvelle version
CREATE TABLE IF NOT EXISTS client_proof_revisions (
  id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
  proof_id         INT UNSIGNED NOT NULL,
  from_version_id  INT UNSIGNED NOT NULL,
  to_version_id    INT UNSIGNED NULL,
  approval_id      INT UNSIGNED NULL,
  summary          TEXT NULL,
  assigned_to      INT UNSIGNED NULL,
  status           ENUM('open','in_progress','done','cancelled') NOT NULL DEFAULT 'open',
  started_at       DATETIME NULL,
  completed_at     DATETIME NULL,
  created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_cpr_proof (proof_id, status),
  KEY idx_cpr_assigned (assigned_to, status),
  CONSTRAINT fk_bat_cpr_proof FOREIGN KEY (proof_id) REFERENCES client_proofs (id) ON DELETE CASCADE,
  CONSTRAINT fk_bat_cpr_from FOREIGN KEY (from_version_id) REFERENCES client_proof_versions (id) ON DELETE CASCADE,
  CONSTRAINT fk_bat_cpr_to FOREIGN KEY (to_version_id) REFERENCES client_proof_versions (id) ON DELETE SET NULL,
  CONSTRAINT fk_bat_cpr_approval FOREIGN KEY (approval_id) REFERENCES client_proof_approvals (id) ON DELETE SET NULL,
  CONSTRAINT fk_bat_cpr_user FOREIGN KEY (assigned_to) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Avis envoyés (WhatsApp, e-mail, interne) : une seule fois par évènement et par canal
CREATE TABLE IF NOT EXISTS client_proof_notifications (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  proof_id    INT UNSIGNED NOT NULL,
  version_id  INT UNSIGNED NULL,
  event       VARCHAR(40) NOT NULL,
  channel     ENUM('whatsapp','email','internal') NOT NULL,
  ref         VARCHAR(80) NOT NULL,
  recipient   VARCHAR(190) NULL,
  status      ENUM('sent','queued','skipped','failed') NOT NULL,
  detail      VARCHAR(255) NULL,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_cpn_ref (proof_id, channel, ref),
  KEY idx_cpn_proof (proof_id, created_at),
  CONSTRAINT fk_bat_cpn_proof FOREIGN KEY (proof_id) REFERENCES client_proofs (id) ON DELETE CASCADE,
  CONSTRAINT fk_bat_cpn_version FOREIGN KEY (version_id) REFERENCES client_proof_versions (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Relances planifiées (une par version et par type) : annulées dès l'accord, le refus ou une nouvelle version
CREATE TABLE IF NOT EXISTS client_proof_reminders (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  proof_id    INT UNSIGNED NOT NULL,
  version_id  INT UNSIGNED NOT NULL,
  kind        VARCHAR(30) NOT NULL COMMENT 'reminder_24, reminder_48…, deadline, escalation, expire',
  due_at      DATETIME NOT NULL,
  status      ENUM('pending','sent','cancelled','skipped') NOT NULL DEFAULT 'pending',
  result      VARCHAR(255) NULL,
  done_at     DATETIME NULL,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_cprm (proof_id, version_id, kind),
  KEY idx_cprm_due (status, due_at),
  CONSTRAINT fk_bat_cprm_proof FOREIGN KEY (proof_id) REFERENCES client_proofs (id) ON DELETE CASCADE,
  CONSTRAINT fk_bat_cprm_version FOREIGN KEY (version_id) REFERENCES client_proof_versions (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Journal d'audit chaîné (chaque ligne contient l'empreinte de la précédente : toute retouche se voit)
CREATE TABLE IF NOT EXISTS client_proof_audit_logs (
  id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  proof_id    INT UNSIGNED NOT NULL,
  version_id  INT UNSIGNED NULL,
  action      VARCHAR(40) NOT NULL,
  actor_type  ENUM('staff','customer','system') NOT NULL,
  user_id     INT UNSIGNED NULL,
  actor_name  VARCHAR(120) NULL,
  ip_address  VARCHAR(45) NULL,
  details     TEXT NULL,
  prev_hash   CHAR(64) NULL,
  hash        CHAR(64) NOT NULL,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_cpal_proof (proof_id, id),
  KEY idx_cpal_action (action, created_at),
  CONSTRAINT fk_bat_cpal_proof FOREIGN KEY (proof_id) REFERENCES client_proofs (id) ON DELETE RESTRICT,
  CONSTRAINT fk_bat_cpal_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Numérotation, automatisations WhatsApp, notifications, permissions, réglages
-- ---------------------------------------------------------------------
INSERT IGNORE INTO document_sequences (doc_type, label, prefix, format, padding, reset_policy) VALUES
('client_proof', 'Épreuve client (BAT)', 'BAT', '{PREFIX}-{YYYY}-{SEQ}', 4, 'yearly'),
('proof_certificate', 'Certificat d''accord BAT', 'CERT', '{PREFIX}-{YYYY}-{SEQ}', 4, 'yearly');

INSERT IGNORE INTO wa_automations (code, name, message_text, template_params, delay_days) VALUES
('proof_ready', 'BAT : maquette prête pour validation', 'Bonjour {customer_name}, votre design {company} est prêt pour validation ({number}).\nVeuillez consulter votre maquette et confirmer votre approbation avant le lancement de la production.\nLien de validation : {proof_url}', 'customer_name,company,number,proof_url', 0),
('proof_new_version', 'BAT : nouvelle version disponible', 'Bonjour {customer_name}, une nouvelle version ({version}) de votre maquette {number} est disponible.\nMerci de la consulter et de la valider : {proof_url}', 'customer_name,number,version,proof_url', 0),
('proof_reminder', 'BAT : rappel de validation', 'Bonjour {customer_name}, votre maquette {number} attend toujours votre validation.\nSans votre accord, nous ne pouvons pas lancer l''impression : {proof_url}', 'customer_name,number,proof_url', 0),
('proof_deadline', 'BAT : échéance de validation proche', 'Bonjour {customer_name}, la validation de votre maquette {number} est attendue avant le {deadline}.\nLien : {proof_url}', 'customer_name,number,deadline,proof_url', 0),
('proof_changes', 'BAT : demande de modification bien reçue', 'Bonjour {customer_name}, nous avons bien reçu vos demandes de modification pour {number}. Notre designer prépare une nouvelle version.', 'customer_name,number', 0),
('proof_approved', 'BAT : accord du client enregistré', 'Merci {customer_name} ! Votre accord sur la maquette {number} ({version}) est enregistré. Nous lançons la production.', 'customer_name,number,version', 0),
('proof_rejected', 'BAT : refus du client enregistré', 'Bonjour {customer_name}, nous avons bien noté votre refus de la maquette {number}. Un conseiller vous contacte rapidement.', 'customer_name,number', 0);

INSERT IGNORE INTO notification_settings (type, label, is_enabled, send_email, notify_role_id) VALUES
('proof_viewed', 'BAT consulté par le client', 1, 0, NULL),
('proof_changes', 'BAT : modifications demandées par le client', 1, 1, 5),
('proof_approved', 'BAT approuvé par le client', 1, 1, NULL),
('proof_rejected', 'BAT refusé par le client', 1, 1, 2),
('proof_escalation', 'BAT sans réponse (escalade responsable)', 1, 1, 2),
('proof_expired', 'BAT expiré', 1, 0, 2),
('proof_override', 'Dérogation de production sans BAT', 1, 1, 2);

INSERT IGNORE INTO permissions (code, module, name) VALUES
('proofs.view', 'proofs', 'Voir les épreuves clients (BAT) et l''historique des accords'),
('proofs.manage', 'proofs', 'Créer des BAT, déposer des versions, envoyer les liens et répondre aux commentaires'),
('proofs.override', 'proofs', 'Autoriser la production sans accord du client (dérogation motivée)'),
('proofs.settings', 'proofs', 'Réglages des BAT (relances, déclaration d''accord, sécurité)');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON p.module = 'proofs' WHERE r.code IN ('admin', 'manager');
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON p.code IN ('proofs.view', 'proofs.manage') WHERE r.code = 'designer';
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON p.code = 'proofs.view' WHERE r.code = 'production';

INSERT IGNORE INTO settings (setting_group, setting_key, setting_value, value_type) VALUES
('proofs', 'proof_link_days', '14', 'int'),
('proofs', 'proof_reminder_hours', '24,48', 'string'),
('proofs', 'proof_escalate_hours', '72', 'int'),
('proofs', 'proof_deadline_warn_hours', '24', 'int'),
('proofs', 'proof_expire_on_deadline', '1', 'bool'),
('proofs', 'proof_block_production', '1', 'bool'),
('proofs', 'proof_require_for_production', '0', 'bool'),
('proofs', 'proof_otp_default', '0', 'bool'),
('proofs', 'proof_download_default', '0', 'bool'),
('proofs', 'proof_max_mb', '100', 'int'),
('proofs', 'proof_store_ip', '1', 'bool'),
('proofs', 'proof_statement_fr', 'J''ai examiné cette maquette et je l''approuve pour la production. Je confirme que le contenu affiché, l''orthographe, les dimensions, les couleurs et les autres informations fournies sont corrects dans la mesure où ils apparaissent sur l''épreuve.', 'string'),
('proofs', 'proof_statement_ar', 'لقد راجعت هذا التصميم وأوافق عليه للإنتاج. وأؤكد أن المحتوى المعروض والإملاء والأبعاد والألوان وباقي المعلومات المقدمة صحيحة في حدود ما يظهر في النموذج.', 'string');

-- Limitation des tentatives sur le portail public (liens invalides, codes OTP faux, envois répétés)
CREATE TABLE IF NOT EXISTS client_proof_access_attempts (
  id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  ip_address  VARCHAR(45) NOT NULL,
  kind        ENUM('bad_token','otp_fail','otp_send','action') NOT NULL,
  token_id    INT UNSIGNED NULL,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_cpaa (ip_address, kind, created_at),
  KEY idx_cpaa_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
