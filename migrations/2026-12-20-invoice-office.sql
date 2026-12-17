-- Office that issued each invoice (credit_notes already stores its own).
--   id_office_invoice  decides the email account of the document, even if its order
--                      is deleted later. 0 = unknown (the order was already gone)
-- The timestamps are written back as they are: both change by themselves on update.
-- Idempotent: safe to run more than once. Apply it before deploying the CMS, which
-- writes the column when it creates an invoice.
-- Apply (back up first: ~/docker-templates/mysql-shared/backup.sh):
--   docker exec -i mysql-dev mysql -uroot -proot u590035688_pos2 < migrations/2026-12-20-invoice-office.sql

SET @has_col := (SELECT COUNT(*) FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'invoices' AND COLUMN_NAME = 'id_office_invoice');
SET @ddl := IF(@has_col = 0,
               'ALTER TABLE invoices ADD COLUMN id_office_invoice INT NOT NULL DEFAULT 0',
               'SELECT 1');
PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

UPDATE invoices JOIN orders ON id_order = id_order_invoce
SET id_office_invoice = id_office_order,
    authorization_date_invoice = authorization_date_invoice,
    date_updated_invoice = date_updated_invoice
WHERE id_office_invoice = 0 AND id_office_order > 0;
