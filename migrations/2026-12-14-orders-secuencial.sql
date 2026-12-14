-- Stores the invoice sequential reserved for an order ("estab-pto-sequential",
-- e.g. 001-002-000000123) so a retry of the same order can reuse it instead
-- of consuming a new number. Idempotent: safe to run more than once.
-- Apply: docker exec -i mysql-dev mysql -uroot -proot u590035688_pos2 < migrations/2026-12-14-orders-secuencial.sql
SET @has_col := (SELECT COUNT(*) FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'orders' AND COLUMN_NAME = 'secuencial_order');
SET @ddl := IF(@has_col = 0,
               'ALTER TABLE orders ADD COLUMN secuencial_order VARCHAR(20) NULL DEFAULT NULL',
               'SELECT 1');
PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
