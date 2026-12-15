-- Electronic credit notes (SRI codDoc 04).
--   credit_notes   one row per credit note (header, SRI state and retry bookkeeping,
--                  same columns as invoices so the SRI pipeline treats both alike)
--   credit_items   the invoice lines (sales) and quantities each credit note returns
--   secuencials    new doc_type_secuencial column: separate counter per document type
--                  ('01' invoices, the default so existing rows keep working; '04' credit notes)
--   pages          "Notas de crédito" page (custom, listed in the sidebar for admins)
-- Idempotent: safe to run more than once.
-- Apply: docker exec -i mysql-dev mysql -uroot -proot u590035688_pos2 < migrations/2026-12-15-credit-notes.sql

SET NAMES utf8mb3;

CREATE TABLE IF NOT EXISTS credit_notes (
  id_credit_note INT NOT NULL AUTO_INCREMENT,
  id_invoice_credit_note INT NOT NULL DEFAULT 0,
  id_order_credit_note INT NOT NULL DEFAULT 0,
  id_office_credit_note INT NOT NULL DEFAULT 0,
  id_admin_credit_note INT NOT NULL DEFAULT 0,
  secuencial_credit_note VARCHAR(20) DEFAULT NULL,
  access_key_credit_note VARCHAR(49) DEFAULT NULL,
  status_credit_note VARCHAR(30) DEFAULT NULL,
  motive_credit_note TEXT,
  subtotal_credit_note DOUBLE NOT NULL DEFAULT 0,
  tax_credit_note DOUBLE NOT NULL DEFAULT 0,
  total_credit_note DOUBLE NOT NULL DEFAULT 0,
  id_bill_credit_note INT NOT NULL DEFAULT 0,
  authorization_date_credit_note DATETIME DEFAULT NULL,
  pdf_credit_note TEXT,
  date_created_credit_note DATE DEFAULT NULL,
  date_updated_credit_note TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  attempts_credit_note INT NOT NULL DEFAULT 0,
  last_attempt_credit_note DATETIME DEFAULT NULL,
  last_error_credit_note TEXT,
  queued_at_credit_note TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id_credit_note),
  UNIQUE KEY uq_credit_notes_access_key (access_key_credit_note),
  KEY idx_credit_notes_invoice (id_invoice_credit_note),
  KEY idx_credit_notes_office (id_office_credit_note)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_spanish_ci;

CREATE TABLE IF NOT EXISTS credit_items (
  id_credit_item INT NOT NULL AUTO_INCREMENT,
  id_credit_note_credit_item INT NOT NULL DEFAULT 0,
  id_sale_credit_item INT NOT NULL DEFAULT 0,
  id_product_credit_item INT NOT NULL DEFAULT 0,
  qty_credit_item INT NOT NULL DEFAULT 0,
  price_credit_item DOUBLE NOT NULL DEFAULT 0,
  discount_credit_item DOUBLE NOT NULL DEFAULT 0,
  subtotal_credit_item DOUBLE NOT NULL DEFAULT 0,
  tax_code_credit_item VARCHAR(2) DEFAULT NULL,
  tax_credit_item DOUBLE NOT NULL DEFAULT 0,
  date_created_credit_item DATE DEFAULT NULL,
  date_updated_credit_item TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id_credit_item),
  KEY idx_credit_items_note (id_credit_note_credit_item),
  KEY idx_credit_items_sale (id_sale_credit_item),
  KEY idx_credit_items_product (id_product_credit_item)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_spanish_ci;

SET @has_col := (SELECT COUNT(*) FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'secuencials' AND COLUMN_NAME = 'doc_type_secuencial');
SET @ddl := IF(@has_col = 0,
               'ALTER TABLE secuencials ADD COLUMN doc_type_secuencial VARCHAR(2) NOT NULL DEFAULT ''01''',
               'SELECT 1');
PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

INSERT INTO pages (title_page, url_page, icon_page, type_page, order_page, date_created_page)
SELECT 'Notas de crédito', 'notas-credito', 'bi bi-receipt', 'custom', 16, CURDATE() FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM pages WHERE url_page = 'notas-credito');
