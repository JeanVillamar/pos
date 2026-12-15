-- Credit notes: durable "side effects unfinished" flag.
--   effects_pending_credit_note = 1 when the stock refresh (at creation) or the
--   reversal of a rejected note (stock + cash) could not be completed. The
--   reprocessor (cms/workers/reprocesar_facturas.php) finishes them on its next
--   run and clears the flag; the note itself is never re-created.
-- Idempotent: safe to run more than once.
-- Apply: docker exec -i mysql-dev mysql -uroot -proot u590035688_pos2 < migrations/2026-12-16-credit-note-effects.sql

SET @has_col := (SELECT COUNT(*) FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'credit_notes' AND COLUMN_NAME = 'effects_pending_credit_note');
SET @ddl := IF(@has_col = 0,
               'ALTER TABLE credit_notes ADD COLUMN effects_pending_credit_note TINYINT NOT NULL DEFAULT 0',
               'SELECT 1');
PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
