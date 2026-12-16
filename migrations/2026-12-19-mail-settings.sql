-- Own SMTP account per office (issuer) for the electronic document emails.
--   mail_settings  one row per office; an office without a row uses the general
--                  account of cms/config/facturacion.config.php
--                  password_mail_setting only holds SecretController ciphertext (enc:v1:)
--   pages          "Correo" page (custom, superadmin/admin)
-- Idempotent: safe to run more than once.
-- Apply: docker exec -i mysql-dev mysql -uroot -proot u590035688_pos2 < migrations/2026-12-19-mail-settings.sql

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS mail_settings (
  id_mail_setting INT NOT NULL AUTO_INCREMENT,
  id_office_mail_setting INT NOT NULL,
  provider_mail_setting VARCHAR(10) NOT NULL,
  host_mail_setting VARCHAR(253) NOT NULL,
  port_mail_setting INT NOT NULL,
  user_mail_setting VARCHAR(254) NOT NULL,
  from_mail_setting VARCHAR(254) NOT NULL,
  password_mail_setting TEXT NOT NULL,
  last_error_mail_setting VARCHAR(300) NOT NULL DEFAULT '',
  date_created_mail_setting DATE DEFAULT NULL,
  date_updated_mail_setting TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id_mail_setting),
  UNIQUE KEY uq_mail_settings_office (id_office_mail_setting)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO pages (title_page, url_page, icon_page, type_page, order_page, date_created_page)
SELECT 'Correo', 'correo', 'bi bi-envelope', 'custom', 17, CURDATE() FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM pages WHERE url_page = 'correo');
