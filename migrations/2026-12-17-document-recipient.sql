-- Recipient email bound to each electronic document.
--   recipient_email_invoice / recipient_email_credit_note
--     the buyer's email at the moment the document was created. Retries (cron and
--     manual resend) deliver to this address, never to whatever client the order
--     points at later. Rows created before this column keep '' and fall back to the
--     order's client only while that client is still the buyer in the signed XML.
-- Idempotent: safe to run more than once.
-- Apply (back up first: ~/docker-templates/mysql-shared/backup.sh):
--   docker exec -i mysql-dev mysql -uroot -proot u590035688_pos2 < migrations/2026-12-17-document-recipient.sql

SET @has_col := (SELECT COUNT(*) FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'invoices' AND COLUMN_NAME = 'recipient_email_invoice');
SET @ddl := IF(@has_col = 0,
               'ALTER TABLE invoices ADD COLUMN recipient_email_invoice VARCHAR(254) NOT NULL DEFAULT ''''',
               'SELECT 1');
PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @has_col := (SELECT COUNT(*) FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'credit_notes' AND COLUMN_NAME = 'recipient_email_credit_note');
SET @ddl := IF(@has_col = 0,
               'ALTER TABLE credit_notes ADD COLUMN recipient_email_credit_note VARCHAR(254) NOT NULL DEFAULT ''''',
               'SELECT 1');
PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
