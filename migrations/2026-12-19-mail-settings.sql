-- SMTP accounts of the business for the electronic document emails.
--   mail_settings  one main account (main_mail_setting = 1) used by every office, and
--                  optional extra ones for the offices listed in offices_mail_setting
--                  ("3,8"). Without rows, cms/config/facturacion.config.php is used.
--                  password_mail_setting only holds SecretController ciphertext (enc:v1:)
--   pages          "Correo" page (custom, superadmin/general admin)
-- Idempotent: safe to run more than once.
-- Apply: docker exec -i mysql-dev mysql -uroot -proot u590035688_pos2 < migrations/2026-12-19-mail-settings.sql

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS mail_settings (
  id_mail_setting INT NOT NULL AUTO_INCREMENT,
  main_mail_setting TINYINT DEFAULT NULL,
  offices_mail_setting VARCHAR(1000) NOT NULL DEFAULT '',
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
  UNIQUE KEY uq_mail_settings_main (main_mail_setting)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO pages (title_page, url_page, icon_page, type_page, order_page, date_created_page)
SELECT 'Correo', 'correo', 'bi bi-envelope', 'custom', 17, CURDATE() FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM pages WHERE url_page = 'correo');
