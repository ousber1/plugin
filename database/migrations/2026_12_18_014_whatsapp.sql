-- =====================================================================
-- Messagerie WhatsApp unifiée (API WhatsApp Cloud de Meta)
-- Étend le système existant : clients, devis, commandes, factures, production.
-- =====================================================================

CREATE TABLE wa_accounts (
  id                INT UNSIGNED NOT NULL AUTO_INCREMENT,
  name              VARCHAR(100) NOT NULL,
  phone_number_id   VARCHAR(40)  NOT NULL,
  waba_id           VARCHAR(40)  NOT NULL,
  display_phone     VARCHAR(30)  NULL,
  verified_name     VARCHAR(150) NULL,
  access_token      TEXT NULL COMMENT 'chiffré (Crypto)',
  app_secret        TEXT NULL COMMENT 'chiffré (Crypto) — signature X-Hub-Signature-256',
  verify_token      VARCHAR(64)  NOT NULL,
  api_version       VARCHAR(10)  NOT NULL DEFAULT 'v21.0',
  graph_base_url    VARCHAR(190) NOT NULL DEFAULT 'https://graph.facebook.com',
  is_active         TINYINT(1)   NOT NULL DEFAULT 1,
  is_default        TINYINT(1)   NOT NULL DEFAULT 0,
  last_check_at     DATETIME NULL,
  last_check_ok     TINYINT(1) NULL,
  last_error        VARCHAR(500) NULL,
  last_webhook_at   DATETIME NULL,
  created_by        INT UNSIGNED NULL,
  created_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at        DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_wa_acc_phone (phone_number_id),
  CONSTRAINT fk_wa_acc_creator FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE wa_contacts (
  id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
  account_id       INT UNSIGNED NOT NULL,
  wa_id            VARCHAR(20)  NOT NULL COMMENT 'numéro international, chiffres seulement',
  profile_name     VARCHAR(150) NULL,
  customer_id      INT UNSIGNED NULL,
  consent          ENUM('unknown','opted_in','opted_out') NOT NULL DEFAULT 'unknown',
  consent_at       DATETIME NULL,
  consent_source   VARCHAR(100) NULL,
  last_inbound_at  DATETIME NULL COMMENT 'fenêtre de service client de 24 h',
  created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at       DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_wa_contact (account_id, wa_id),
  KEY idx_wa_contact_customer (customer_id),
  CONSTRAINT fk_wa_contact_account FOREIGN KEY (account_id) REFERENCES wa_accounts (id) ON DELETE CASCADE,
  CONSTRAINT fk_wa_contact_customer FOREIGN KEY (customer_id) REFERENCES customers (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE wa_conversations (
  id                  INT UNSIGNED NOT NULL AUTO_INCREMENT,
  account_id          INT UNSIGNED NOT NULL,
  contact_id          INT UNSIGNED NOT NULL,
  status              ENUM('open','pending','closed') NOT NULL DEFAULT 'open',
  priority            ENUM('low','normal','high','urgent') NOT NULL DEFAULT 'normal',
  assigned_to         INT UNSIGNED NULL,
  unread_count        INT UNSIGNED NOT NULL DEFAULT 0,
  last_message_at     DATETIME NULL,
  last_message_preview VARCHAR(190) NULL,
  last_direction      ENUM('in','out') NULL,
  awaiting_reply_since DATETIME NULL COMMENT 'premier message client sans réponse',
  closed_at           DATETIME NULL,
  closed_by           INT UNSIGNED NULL,
  created_at          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at          DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_wa_conv_contact (contact_id),
  KEY idx_wa_conv_list (status, last_message_at),
  KEY idx_wa_conv_assigned (assigned_to, status),
  CONSTRAINT fk_wa_conv_account FOREIGN KEY (account_id) REFERENCES wa_accounts (id) ON DELETE CASCADE,
  CONSTRAINT fk_wa_conv_contact FOREIGN KEY (contact_id) REFERENCES wa_contacts (id) ON DELETE CASCADE,
  CONSTRAINT fk_wa_conv_assignee FOREIGN KEY (assigned_to) REFERENCES users (id) ON DELETE SET NULL,
  CONSTRAINT fk_wa_conv_closer FOREIGN KEY (closed_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE wa_messages (
  id                INT UNSIGNED NOT NULL AUTO_INCREMENT,
  conversation_id   INT UNSIGNED NOT NULL,
  wamid             VARCHAR(190) NULL COMMENT 'identifiant Meta (unique : anti-doublon webhook)',
  direction         ENUM('in','out') NOT NULL,
  type              VARCHAR(20) NOT NULL DEFAULT 'text',
  body              TEXT NULL,
  reply_to_id       INT UNSIGNED NULL,
  reply_to_wamid    VARCHAR(190) NULL,
  is_forwarded      TINYINT(1) NOT NULL DEFAULT 0,
  template_name     VARCHAR(100) NULL,
  status            ENUM('queued','sent','delivered','read','failed','received') NOT NULL DEFAULT 'queued',
  error_code        VARCHAR(20) NULL,
  error_message     VARCHAR(500) NULL,
  attempts          TINYINT UNSIGNED NOT NULL DEFAULT 0,
  next_attempt_at   DATETIME NULL,
  payload           TEXT NULL COMMENT 'requête à rejouer (nouvel essai)',
  sent_by           INT UNSIGNED NULL,
  automation_code   VARCHAR(40) NULL,
  automation_ref    VARCHAR(80) NULL,
  sent_at           DATETIME NULL,
  delivered_at      DATETIME NULL,
  read_at           DATETIME NULL,
  created_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_wa_msg_wamid (wamid),
  UNIQUE KEY uq_wa_msg_auto (automation_code, automation_ref),
  KEY idx_wa_msg_conv (conversation_id, id),
  KEY idx_wa_msg_retry (status, next_attempt_at),
  KEY idx_wa_msg_sender (sent_by, created_at),
  CONSTRAINT fk_wa_msg_conv FOREIGN KEY (conversation_id) REFERENCES wa_conversations (id) ON DELETE CASCADE,
  CONSTRAINT fk_wa_msg_reply FOREIGN KEY (reply_to_id) REFERENCES wa_messages (id) ON DELETE SET NULL,
  CONSTRAINT fk_wa_msg_sender FOREIGN KEY (sent_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE wa_attachments (
  id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
  message_id      INT UNSIGNED NOT NULL,
  media_id        VARCHAR(100) NULL COMMENT 'identifiant média Meta',
  mime_type       VARCHAR(100) NULL,
  filename        VARCHAR(190) NULL,
  file_size       INT UNSIGNED NULL,
  sha256          CHAR(64) NULL,
  path            VARCHAR(255) NULL COMMENT 'relatif à storage/whatsapp',
  download_status ENUM('pending','done','failed','local') NOT NULL DEFAULT 'pending',
  attempts        TINYINT UNSIGNED NOT NULL DEFAULT 0,
  error           VARCHAR(255) NULL,
  created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_wa_att_msg (message_id),
  KEY idx_wa_att_dl (download_status),
  CONSTRAINT fk_wa_att_msg FOREIGN KEY (message_id) REFERENCES wa_messages (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE wa_templates (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  account_id    INT UNSIGNED NOT NULL,
  meta_id       VARCHAR(40) NULL,
  name          VARCHAR(100) NOT NULL,
  language      VARCHAR(15) NOT NULL,
  category      VARCHAR(30) NULL,
  status        VARCHAR(20) NOT NULL DEFAULT 'APPROVED',
  body_text     TEXT NULL,
  param_count   TINYINT UNSIGNED NOT NULL DEFAULT 0,
  components    TEXT NULL,
  synced_at     DATETIME NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_wa_tpl (account_id, name, language),
  CONSTRAINT fk_wa_tpl_account FOREIGN KEY (account_id) REFERENCES wa_accounts (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE wa_message_status (
  id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  message_id   INT UNSIGNED NOT NULL,
  status       VARCHAR(20) NOT NULL,
  error_code   VARCHAR(20) NULL,
  error_title  VARCHAR(255) NULL,
  occurred_at  DATETIME NOT NULL,
  created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_wa_ms (message_id, status),
  CONSTRAINT fk_wa_ms_msg FOREIGN KEY (message_id) REFERENCES wa_messages (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE wa_agents (
  user_id        INT UNSIGNED NOT NULL,
  is_available   TINYINT(1) NOT NULL DEFAULT 1,
  auto_assign    TINYINT(1) NOT NULL DEFAULT 1 COMMENT 'reçoit les nouvelles conversations (tourniquet)',
  max_open       SMALLINT UNSIGNED NOT NULL DEFAULT 30,
  signature      VARCHAR(100) NULL,
  last_assigned_at DATETIME NULL,
  last_seen_at   DATETIME NULL,
  updated_at     DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id),
  CONSTRAINT fk_wa_agent_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE wa_tags (
  id      INT UNSIGNED NOT NULL AUTO_INCREMENT,
  name    VARCHAR(50) NOT NULL,
  color   VARCHAR(7) NOT NULL DEFAULT '#6c757d',
  PRIMARY KEY (id),
  UNIQUE KEY uq_wa_tag_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE wa_conversation_tags (
  conversation_id INT UNSIGNED NOT NULL,
  tag_id          INT UNSIGNED NOT NULL,
  PRIMARY KEY (conversation_id, tag_id),
  KEY idx_wa_ct_tag (tag_id),
  CONSTRAINT fk_wa_ct_conv FOREIGN KEY (conversation_id) REFERENCES wa_conversations (id) ON DELETE CASCADE,
  CONSTRAINT fk_wa_ct_tag FOREIGN KEY (tag_id) REFERENCES wa_tags (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE wa_notes (
  id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
  conversation_id  INT UNSIGNED NOT NULL,
  user_id          INT UNSIGNED NULL,
  body             TEXT NOT NULL,
  created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_wa_note_conv (conversation_id),
  CONSTRAINT fk_wa_note_conv FOREIGN KEY (conversation_id) REFERENCES wa_conversations (id) ON DELETE CASCADE,
  CONSTRAINT fk_wa_note_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE wa_automations (
  id                 INT UNSIGNED NOT NULL AUTO_INCREMENT,
  code               VARCHAR(40) NOT NULL,
  name               VARCHAR(120) NOT NULL,
  is_enabled         TINYINT(1) NOT NULL DEFAULT 0,
  message_text       TEXT NULL COMMENT 'texte libre (réponse dans la fenêtre de 24 h)',
  template_name      VARCHAR(100) NULL COMMENT 'modèle approuvé (hors fenêtre de 24 h)',
  template_language  VARCHAR(15) NULL,
  template_params    VARCHAR(255) NULL COMMENT 'variables {{1}}, {{2}}… séparées par des virgules',
  delay_days         SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  last_run_at        DATETIME NULL,
  updated_by         INT UNSIGNED NULL,
  updated_at         DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_wa_auto_code (code),
  CONSTRAINT fk_wa_auto_user FOREIGN KEY (updated_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE wa_followups (
  id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
  conversation_id  INT UNSIGNED NOT NULL,
  user_id          INT UNSIGNED NULL,
  due_at           DATETIME NOT NULL,
  note             VARCHAR(255) NULL,
  status           ENUM('pending','done','cancelled') NOT NULL DEFAULT 'pending',
  notified_at      DATETIME NULL,
  done_at          DATETIME NULL,
  created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_wa_fu_due (status, due_at),
  KEY idx_wa_fu_conv (conversation_id),
  CONSTRAINT fk_wa_fu_conv FOREIGN KEY (conversation_id) REFERENCES wa_conversations (id) ON DELETE CASCADE,
  CONSTRAINT fk_wa_fu_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE wa_webhook_events (
  id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
  event_hash       CHAR(64) NOT NULL COMMENT 'SHA-256 du corps : idempotence',
  account_id       INT UNSIGNED NULL,
  payload          MEDIUMTEXT NOT NULL,
  status           ENUM('received','processed','failed','ignored') NOT NULL DEFAULT 'received',
  error            VARCHAR(500) NULL,
  attempts         TINYINT UNSIGNED NOT NULL DEFAULT 0,
  processed_at     DATETIME NULL,
  created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_wa_evt_hash (event_hash),
  KEY idx_wa_evt_status (status, created_at),
  CONSTRAINT fk_wa_evt_account FOREIGN KEY (account_id) REFERENCES wa_accounts (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Historique de la conversation et journal d'activité des agents
CREATE TABLE wa_conversation_events (
  id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
  conversation_id  INT UNSIGNED NOT NULL,
  user_id          INT UNSIGNED NULL,
  action           VARCHAR(40) NOT NULL,
  details          VARCHAR(255) NULL,
  created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_wa_ce_conv (conversation_id, id),
  KEY idx_wa_ce_user (user_id, created_at),
  CONSTRAINT fk_wa_ce_conv FOREIGN KEY (conversation_id) REFERENCES wa_conversations (id) ON DELETE CASCADE,
  CONSTRAINT fk_wa_ce_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Documents du POS liés à une conversation (statistiques « ventes via WhatsApp »)
CREATE TABLE wa_conversation_documents (
  id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
  conversation_id  INT UNSIGNED NOT NULL,
  entity_type      VARCHAR(30) NOT NULL,
  entity_id        INT UNSIGNED NOT NULL,
  created_by       INT UNSIGNED NULL,
  created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_wa_cd (conversation_id, entity_type, entity_id),
  KEY idx_wa_cd_entity (entity_type, entity_id),
  CONSTRAINT fk_wa_cd_conv FOREIGN KEY (conversation_id) REFERENCES wa_conversations (id) ON DELETE CASCADE,
  CONSTRAINT fk_wa_cd_user FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Automatisations (désactivées par défaut : à configurer avec des modèles approuvés)
-- ---------------------------------------------------------------------
INSERT IGNORE INTO wa_automations (code, name, message_text, template_params, delay_days) VALUES
('welcome', 'Message de bienvenue (premier message d''un nouveau contact)', 'Bonjour et bienvenue chez HO CREATIVE ! Merci pour votre message, un conseiller vous répond très vite.', NULL, 0),
('business_hours', 'Réponse hors horaires d''ouverture', 'Merci pour votre message. Nous sommes actuellement fermés ; nous vous répondrons dès la réouverture.', NULL, 0),
('new_customer', 'Notification interne : nouveau contact inconnu', NULL, NULL, 0),
('quotation_followup', 'Relance des devis envoyés sans réponse', NULL, 'customer_name,number,total', 3),
('order_confirmation', 'Confirmation de commande', NULL, 'customer_name,number,total', 0),
('production_status', 'Avancement de la production', NULL, 'customer_name,number,status,tracking_url', 0),
('ready_pickup', 'Commande prête à retirer', NULL, 'customer_name,number,tracking_url', 0),
('payment_reminder', 'Rappel de paiement (facture en retard)', NULL, 'customer_name,number,balance,due_date', 3),
('feedback', 'Demande d''avis après livraison', NULL, 'customer_name,number', 2);

INSERT IGNORE INTO wa_tags (name, color) VALUES
('Nouveau prospect', '#0d6efd'), ('Devis demandé', '#fd7e14'), ('Client fidèle', '#198754'), ('Réclamation', '#dc3545'), ('Urgent', '#d63384');

-- ---------------------------------------------------------------------
-- Permissions
-- ---------------------------------------------------------------------
INSERT IGNORE INTO permissions (code, module, name) VALUES
('whatsapp.view', 'whatsapp', 'Voir la messagerie WhatsApp (conversations non attribuées et les siennes)'),
('whatsapp.reply', 'whatsapp', 'Répondre aux clients sur WhatsApp'),
('whatsapp.assign', 'whatsapp', 'Voir toutes les conversations, attribuer et transférer'),
('whatsapp.manage', 'whatsapp', 'Configurer WhatsApp (compte, modèles, automatisations, étiquettes)'),
('whatsapp.analytics', 'whatsapp', 'Voir le tableau de bord WhatsApp');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON p.module = 'whatsapp' WHERE r.code IN ('admin', 'manager');
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT DISTINCT rp.role_id, p.id FROM role_permissions rp
JOIN permissions pa ON pa.id = rp.permission_id AND pa.code IN ('pos.access', 'quotations.create')
JOIN permissions p ON p.code IN ('whatsapp.view', 'whatsapp.reply');

-- ---------------------------------------------------------------------
-- Réglages
-- ---------------------------------------------------------------------
INSERT IGNORE INTO settings (setting_group, setting_key, setting_value, value_type) VALUES
('whatsapp', 'wa_enabled', '0', 'bool'),
('whatsapp', 'wa_business_hours', '{"1":["09:00","19:00"],"2":["09:00","19:00"],"3":["09:00","19:00"],"4":["09:00","19:00"],"5":["09:00","19:00"],"6":["09:00","13:00"]}', 'json'),
('whatsapp', 'wa_auto_assign', '1', 'bool'),
('whatsapp', 'wa_inbound_consent', '0', 'bool'),
('whatsapp', 'wa_poll_seconds', '5', 'int'),
('whatsapp', 'wa_media_max_mb', '16', 'int'),
('whatsapp', 'wa_ai_enabled', '1', 'bool'),
('whatsapp', 'wa_event_retention_days', '30', 'int');

INSERT IGNORE INTO notification_settings (type, label, is_enabled) VALUES
('wa_new_contact', 'WhatsApp : nouveau contact inconnu', 1),
('wa_assigned', 'WhatsApp : conversation attribuée', 1),
('wa_followup_due', 'WhatsApp : relance programmée à faire', 1),
('wa_send_failed', 'WhatsApp : message non envoyé', 1);

