-- Bons de retrait / reçus d'acompte : remis au client quand la commande demande un délai ou qu'un acompte est versé
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS order_slips (
  id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
  number           VARCHAR(40)  NOT NULL,
  pickup_code      CHAR(6)      NOT NULL COMMENT 'code de retrait à présenter',
  customer_id      INT UNSIGNED NOT NULL,
  sale_id          INT UNSIGNED NULL,
  invoice_id       INT UNSIGNED NULL,
  contact_name     VARCHAR(150) NULL,
  contact_phone    VARCHAR(30)  NULL,
  description      TEXT NULL COMMENT 'travaux commandés',
  total            DECIMAL(15,2) NOT NULL DEFAULT 0.00 COMMENT 'prix total TTC à l''émission',
  deposit          DECIMAL(15,2) NOT NULL DEFAULT 0.00 COMMENT 'acompte versé à l''émission',
  balance          DECIMAL(15,2) NOT NULL DEFAULT 0.00 COMMENT 'reste à payer à l''émission',
  expected_date    DATE NULL COMMENT 'date de retrait prévue',
  delay_reason     VARCHAR(255) NULL,
  notes            TEXT NULL,
  status           ENUM('open','collected','cancelled') NOT NULL DEFAULT 'open',
  collected_at     DATETIME NULL,
  collected_by     INT UNSIGNED NULL,
  collected_name   VARCHAR(150) NULL,
  cancel_reason    VARCHAR(255) NULL,
  created_by       INT UNSIGNED NULL,
  created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at       DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_slip_number (number),
  KEY idx_slip_status (status, expected_date),
  KEY idx_slip_customer (customer_id),
  KEY idx_slip_sale (sale_id),
  KEY idx_slip_invoice (invoice_id),
  CONSTRAINT fk_slip_customer FOREIGN KEY (customer_id) REFERENCES customers (id),
  CONSTRAINT fk_slip_sale FOREIGN KEY (sale_id) REFERENCES sales (id) ON DELETE SET NULL,
  CONSTRAINT fk_slip_invoice FOREIGN KEY (invoice_id) REFERENCES invoices (id) ON DELETE SET NULL,
  CONSTRAINT fk_slip_collector FOREIGN KEY (collected_by) REFERENCES users (id) ON DELETE SET NULL,
  CONSTRAINT fk_slip_creator FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO document_sequences (doc_type, label, prefix, format, padding, reset_policy) VALUES
('order_slip', 'Bon de retrait / reçu d''acompte', 'BR', '{PREFIX}-{YYYY}-{SEQ}', 4, 'yearly');

INSERT IGNORE INTO settings (setting_group, setting_key, setting_value, value_type) VALUES
('documents', 'order_slip_days', '3', 'int'),
('documents', 'order_slip_terms', 'Merci de présenter ce bon (ou son code de retrait) pour récupérer votre commande. Le reste à payer est réglé au moment du retrait. L''acompte versé reste acquis en cas d''annulation de la commande par le client. Les commandes non retirées dans un délai de 90 jours ne sont plus garanties.', 'string');
