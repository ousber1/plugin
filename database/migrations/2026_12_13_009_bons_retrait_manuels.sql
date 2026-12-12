-- Bons de retrait manuels : établis sans ticket ni facture (montants saisis, encaissements suivis sur le bon)
SET NAMES utf8mb4;

ALTER TABLE order_slips
  ADD COLUMN is_manual          TINYINT(1)    NOT NULL DEFAULT 0 AFTER invoice_id,
  ADD COLUMN deposit_method_id  INT UNSIGNED  NULL AFTER balance,
  ADD COLUMN final_payment      DECIMAL(15,2) NOT NULL DEFAULT 0 AFTER deposit_method_id,
  ADD COLUMN final_method_id    INT UNSIGNED  NULL AFTER final_payment,
  ADD CONSTRAINT fk_os_dep_method FOREIGN KEY (deposit_method_id) REFERENCES payment_methods (id) ON DELETE SET NULL,
  ADD CONSTRAINT fk_os_fin_method FOREIGN KEY (final_method_id) REFERENCES payment_methods (id) ON DELETE SET NULL;
