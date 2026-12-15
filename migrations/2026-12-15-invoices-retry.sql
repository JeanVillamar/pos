-- Retry bookkeeping for the SRI reprocessor (cms/workers/reprocesar_facturas.php).
--   attempts_invoice      number of SRI submissions/queries tried so far
--   last_attempt_invoice  UTC time of the last attempt (same clock as date_updated_invoice)
--   last_error_invoice    last SRI/transport message, used to classify DEVUELTA
--   queued_at_invoice     UTC time the row was created; unlike date_updated_invoice it
--                         does not move on every update, so it measures how long an
--                         invoice has really been stuck
-- Idempotent: safe to run more than once.
-- Apply: docker exec -i mysql-dev mysql -uroot -proot u590035688_pos2 < migrations/2026-12-15-invoices-retry.sql

DROP PROCEDURE IF EXISTS add_invoice_column;
DELIMITER //
CREATE PROCEDURE add_invoice_column(IN col VARCHAR(64), IN ddl VARCHAR(255))
BEGIN
  IF (SELECT COUNT(*) FROM information_schema.COLUMNS
      WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'invoices' AND COLUMN_NAME = col) = 0 THEN
    SET @stmt := CONCAT('ALTER TABLE invoices ADD COLUMN ', ddl);
    PREPARE s FROM @stmt;
    EXECUTE s;
    DEALLOCATE PREPARE s;
  END IF;
END//
DELIMITER ;

CALL add_invoice_column('attempts_invoice', 'attempts_invoice INT NOT NULL DEFAULT 0');
CALL add_invoice_column('last_attempt_invoice', 'last_attempt_invoice DATETIME NULL DEFAULT NULL');
CALL add_invoice_column('last_error_invoice', 'last_error_invoice TEXT NULL');
CALL add_invoice_column('queued_at_invoice', 'queued_at_invoice TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP');

DROP PROCEDURE add_invoice_column;
