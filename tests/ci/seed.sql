-- Invented rows: the minimum the test suite reads. Never copy real data here.
INSERT INTO offices (id_office, title_office, address_office, date_created_office)
VALUES (1, 'Sucursal de prueba', 'Calle Falsa 123', '2026-01-01');

INSERT INTO admins (id_admin, email_admin, password_admin, rol_admin, permissions_admin, token_admin, token_exp_admin, status_admin, id_office_admin, date_created_admin)
VALUES (1, 'superadmin@example.test', 'not-a-hash', 'superadmin', '{"todo":"on"}', 'ci-token', '1', 1, 1, '2026-01-01');

INSERT INTO categories (id_category, title_category, id_office_category, date_created_category)
VALUES (1, 'Bebidas', 1, '2026-01-01');

INSERT INTO products (id_product, title_product, id_category_product, sku_product, stock_product, id_office_product, date_created_product)
VALUES (1, 'Agua sin gas', 1, 'CI-001', 10, 1, '2026-01-01');

INSERT INTO clients (id_client, dni_client, name_client, surname_client, email_client, id_office_client, date_created_client)
VALUES (1, '9999999999999', 'Consumidor', 'Final', 'cliente@example.test', 1, '2026-01-01');

INSERT INTO orders (id_order, transaction_order, id_admin_order, id_client_order, subtotal_order, total_order, status_order, id_office_order, date_created_order)
VALUES (1, 'CI-ORDER-1', 1, 1, 1, 1, 'Completada', 1, '2026-01-01');

INSERT INTO sales (id_sale, id_order_sale, id_product_sale, qty_sale, subtotal_sale, status_sale, id_admin_sale, id_client_sale, id_office_sale, date_created_sale)
VALUES (1, 1, 1, 1, 1, 'Completada', 1, 1, 1, '2026-01-01');

INSERT INTO informations (id_information, name_information, ruc_information, id_office_information, password_certification_information, date_created_information)
VALUES (1, 'Empresa de prueba', '9999999999001', 1, 'not-a-password', '2026-01-01');
