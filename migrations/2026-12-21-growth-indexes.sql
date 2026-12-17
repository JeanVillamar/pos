-- Indexes for the searches of every screen, so they take the same with one month of
-- sales as with several years. Without them MySQL reads the whole table each time.
-- Only adds indexes: no row changes. Idempotent: safe to run more than once.
-- Apply (back up first: ~/docker-templates/mysql-shared/backup.sh):
--   docker exec -i mysql-dev mysql -uroot -proot u590035688_pos2 < migrations/2026-12-21-growth-indexes.sql

DROP PROCEDURE IF EXISTS pos_add_index;

DELIMITER //
CREATE PROCEDURE pos_add_index(IN tabla VARCHAR(64), IN indice VARCHAR(64), IN columnas VARCHAR(200))
BEGIN
    IF NOT EXISTS (SELECT 1 FROM information_schema.STATISTICS
                   WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = tabla AND INDEX_NAME = indice) THEN
        SET @ddl := CONCAT('ALTER TABLE `', tabla, '` ADD INDEX `', indice, '` (', columnas, ')');
        PREPARE stmt FROM @ddl;
        EXECUTE stmt;
        DEALLOCATE PREPARE stmt;
    END IF;
END //
DELIMITER ;

-- Sale in progress, checkout and recalculated stock
CALL pos_add_index('orders', 'idx_order_transaction', 'transaction_order(20)');
CALL pos_add_index('orders', 'idx_order_status', 'status_order(15), id_office_order');
CALL pos_add_index('sales', 'idx_sale_order', 'id_order_sale, id_product_sale');
CALL pos_add_index('sales', 'idx_sale_product', 'id_product_sale, qty_sale');
CALL pos_add_index('purchases', 'idx_purchase_product', 'id_product_purchase, qty_purchase');
CALL pos_add_index('products', 'idx_product_office', 'id_office_product, status_product, id_category_product');
CALL pos_add_index('cashs', 'idx_cash_date', 'date_created_cash, id_office_cash');
CALL pos_add_index('bills', 'idx_bill_date', 'date_created_bill, id_office_bill');

-- Electronic invoices: by order, by access key and the ones waiting for the SRI
CALL pos_add_index('invoices', 'idx_invoice_order', 'id_order_invoce');
CALL pos_add_index('invoices', 'idx_invoice_key', 'access_key_invoice(49)');
CALL pos_add_index('invoices', 'idx_invoice_status', 'status_invoice(20), queued_at_invoice');

-- Lists of one office and between two dates
CALL pos_add_index('orders', 'idx_order_office', 'id_office_order');
CALL pos_add_index('orders', 'idx_order_date', 'date_created_order, id_office_order');
CALL pos_add_index('sales', 'idx_sale_date', 'date_created_sale, id_office_sale');
CALL pos_add_index('invoices', 'idx_invoice_date', 'date_created_invoice');

-- Reports: best products and most active clients of an office, answered by the index alone
CALL pos_add_index('sales', 'idx_sale_office_product', 'id_office_sale, id_product_sale, qty_sale');
CALL pos_add_index('sales', 'idx_sale_office_client', 'id_office_sale, id_client_sale, qty_sale');

DROP PROCEDURE pos_add_index;
