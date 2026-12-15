-- Refund method of credit notes (efectivo / tarjeta / transferencia).
--   bills.method_bill
--     how the money left (or was returned): every refund is recorded in the caja as a
--     bills row, but only 'efectivo' rows reduce the expected cash of the caja close.
--     Existing rows (manual expenses, earlier refunds) are cash: default 'efectivo'.
--   credit_notes.refund_method_credit_note
--     the method chosen when the note was issued ('' on notes issued before this column).
-- Idempotent: safe to run more than once.
-- Apply (back up first: ~/docker-templates/mysql-shared/backup.sh):
--   docker exec -i mysql-dev mysql -uroot -proot u590035688_pos2 < migrations/2026-12-18-refund-method.sql

SET @has_col := (SELECT COUNT(*) FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'bills' AND COLUMN_NAME = 'method_bill');
SET @ddl := IF(@has_col = 0,
               'ALTER TABLE bills ADD COLUMN method_bill VARCHAR(20) NOT NULL DEFAULT ''efectivo''',
               'SELECT 1');
PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @has_col := (SELECT COUNT(*) FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'credit_notes' AND COLUMN_NAME = 'refund_method_credit_note');
SET @ddl := IF(@has_col = 0,
               'ALTER TABLE credit_notes ADD COLUMN refund_method_credit_note VARCHAR(20) NOT NULL DEFAULT ''''',
               'SELECT 1');
PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
