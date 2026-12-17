-- Cost of each sold line, so the profit of the past does not change when a supplier
-- changes a price. NULL = unknown (no purchase of the product).
-- Old sales take the last purchase up to their day or, if there is none, the first one.
-- Also replaces the standard charts of the page Informes with the new summary.
-- Idempotent: safe to run more than once. Apply it before deploying the CMS and the API.
-- Apply (back up first: ~/docker-templates/mysql-shared/backup.sh):
--   docker exec -i mysql-dev mysql -uroot -proot --default-character-set=utf8mb4 u590035688_pos2 < migrations/2026-12-22-sale-cost.sql

SET @has_col := (SELECT COUNT(*) FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'sales' AND COLUMN_NAME = 'cost_sale');
SET @ddl := IF(@has_col = 0, 'ALTER TABLE sales ADD COLUMN cost_sale DOUBLE NULL DEFAULT NULL', 'SELECT 1');
PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- The timestamp is written back as it is: it changes by itself on update
UPDATE sales
SET cost_sale = ROUND(qty_sale * COALESCE(
        (SELECT cost_purchase FROM purchases
         WHERE id_product_purchase = id_product_sale AND date_created_purchase <= date_created_sale
         ORDER BY id_purchase DESC LIMIT 1),
        (SELECT cost_purchase FROM purchases
         WHERE id_product_purchase = id_product_sale
         ORDER BY id_purchase LIMIT 1)), 2),
    date_updated_sale = date_updated_sale
WHERE cost_sale IS NULL;

-- The lines of a finished sale take the buyer and the date of their order, as the CMS
-- does when charging since this version: the reports add up both tables
UPDATE sales JOIN orders ON id_order = id_order_sale
SET id_client_sale = id_client_order,
    date_created_sale = COALESCE(date_created_order, date_created_sale),
    date_updated_sale = date_updated_sale
WHERE status_sale = 'Completada' AND status_order = 'Completada'
  AND (NOT (id_client_sale <=> id_client_order) OR NOT (date_created_sale <=> COALESCE(date_created_order, date_created_sale)));

SET @page := (SELECT id_page FROM pages WHERE url_page = 'informes' LIMIT 1);

INSERT INTO modules (id_page_module, type_module, title_module, suffix_module, content_module, width_module, editable_module, date_created_module)
SELECT @page, 'custom', 'resumen', '', '', 100, 1, CURDATE() FROM DUAL
WHERE @page IS NOT NULL
  AND NOT EXISTS (SELECT 1 FROM (SELECT * FROM modules) m WHERE m.id_page_module = @page AND m.type_module = 'custom' AND m.title_module = 'resumen');

DELETE FROM modules
WHERE id_page_module = @page
  AND (type_module, title_module) IN (
    ('metrics', 'ventas'), ('metrics', 'compras'), ('metrics', 'productos'), ('metrics', 'clientes'),
    ('graphics', 'gráfico de ventas diarias'), ('graphics', 'gráfico de ventas mensuales'),
    ('graphics', 'ventas por sucursal'), ('graphics', 'compras por sucursal'),
    ('custom', 'clientes mas activos'), ('custom', 'productos mas vendidos'));
