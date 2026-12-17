-- Schema only, no data: the base of every new client and of the CI database.
-- migrations/*.sql run on top of it: change the schema there, never here.

/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!50503 SET NAMES utf8mb4 */;
/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0 */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;
CREATE TABLE `admins` (
  `id_admin` int NOT NULL AUTO_INCREMENT,
  `email_admin` text CHARACTER SET utf8mb3 COLLATE utf8mb3_spanish_ci,
  `password_admin` text CHARACTER SET utf8mb3 COLLATE utf8mb3_spanish_ci,
  `rol_admin` text CHARACTER SET utf8mb3 COLLATE utf8mb3_spanish_ci,
  `permissions_admin` text CHARACTER SET utf8mb3 COLLATE utf8mb3_spanish_ci,
  `token_admin` text CHARACTER SET utf8mb3 COLLATE utf8mb3_spanish_ci,
  `token_exp_admin` text CHARACTER SET utf8mb3 COLLATE utf8mb3_spanish_ci,
  `status_admin` int DEFAULT '1',
  `title_admin` text CHARACTER SET utf8mb3 COLLATE utf8mb3_spanish_ci,
  `symbol_admin` text CHARACTER SET utf8mb3 COLLATE utf8mb3_spanish_ci,
  `font_admin` text CHARACTER SET utf8mb3 COLLATE utf8mb3_spanish_ci,
  `color_admin` text CHARACTER SET utf8mb3 COLLATE utf8mb3_spanish_ci,
  `back_admin` text CHARACTER SET utf8mb3 COLLATE utf8mb3_spanish_ci,
  `scode_admin` text CHARACTER SET utf8mb3 COLLATE utf8mb3_spanish_ci,
  `name_admin` text CHARACTER SET utf8mb3 COLLATE utf8mb3_spanish_ci,
  `id_office_admin` int DEFAULT '0',
  `cash_admin` int DEFAULT '1',
  `chatgpt_admin` text CHARACTER SET utf8mb3 COLLATE utf8mb3_spanish_ci,
  `date_created_admin` date DEFAULT NULL,
  `date_updated_admin` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_admin`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_spanish_ci;
CREATE TABLE `bills` (
  `id_bill` int NOT NULL AUTO_INCREMENT,
  `concept_bill` text CHARACTER SET utf8mb3 COLLATE utf8mb3_spanish_ci,
  `cost_bill` double DEFAULT '0',
  `date_bill` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `id_admin_bill` int DEFAULT '0',
  `id_office_bill` int DEFAULT '0',
  `date_created_bill` date DEFAULT NULL,
  `date_updated_bill` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `method_bill` varchar(20) COLLATE utf8mb3_spanish_ci NOT NULL DEFAULT 'efectivo',
  PRIMARY KEY (`id_bill`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_spanish_ci;
CREATE TABLE `cashs` (
  `id_cash` int NOT NULL AUTO_INCREMENT,
  `start_cash` double DEFAULT '0',
  `bills_cash` double DEFAULT '0',
  `money_cash` double DEFAULT '0',
  `diff_cash` double DEFAULT '0',
  `end_cash` double DEFAULT '0',
  `gap_cash` double DEFAULT '0',
  `status_cash` int DEFAULT '1',
  `date_start_cash` datetime DEFAULT NULL,
  `date_end_cash` datetime DEFAULT NULL,
  `id_admin_cash` int DEFAULT '0',
  `id_office_cash` int DEFAULT '0',
  `date_created_cash` date DEFAULT NULL,
  `date_updated_cash` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_cash`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_spanish_ci;
CREATE TABLE `categories` (
  `id_category` int NOT NULL AUTO_INCREMENT,
  `title_category` text CHARACTER SET utf8mb3 COLLATE utf8mb3_spanish_ci,
  `img_category` text CHARACTER SET utf8mb3 COLLATE utf8mb3_spanish_ci,
  `order_category` int DEFAULT '0',
  `status_category` int DEFAULT '1',
  `id_office_category` int DEFAULT '0',
  `date_created_category` date DEFAULT NULL,
  `date_updated_category` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_category`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_spanish_ci;
CREATE TABLE `clients` (
  `id_client` int NOT NULL AUTO_INCREMENT,
  `dni_client` text CHARACTER SET utf8mb3 COLLATE utf8mb3_spanish_ci,
  `name_client` text CHARACTER SET utf8mb3 COLLATE utf8mb3_spanish_ci,
  `surname_client` text CHARACTER SET utf8mb3 COLLATE utf8mb3_spanish_ci,
  `email_client` text CHARACTER SET utf8mb3 COLLATE utf8mb3_spanish_ci,
  `address_client` text CHARACTER SET utf8mb3 COLLATE utf8mb3_spanish_ci,
  `phone_client` text CHARACTER SET utf8mb3 COLLATE utf8mb3_spanish_ci,
  `id_office_client` int DEFAULT '0',
  `dni_type_client` text CHARACTER SET utf8mb3 COLLATE utf8mb3_spanish_ci,
  `date_created_client` date DEFAULT NULL,
  `date_updated_client` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_client`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_spanish_ci;
CREATE TABLE `columns` (
  `id_column` int NOT NULL AUTO_INCREMENT,
  `id_module_column` int DEFAULT '0',
  `title_column` text CHARACTER SET utf8mb3 COLLATE utf8mb3_spanish_ci,
  `alias_column` text CHARACTER SET utf8mb3 COLLATE utf8mb3_spanish_ci,
  `type_column` text CHARACTER SET utf8mb3 COLLATE utf8mb3_spanish_ci,
  `matrix_column` text CHARACTER SET utf8mb3 COLLATE utf8mb3_spanish_ci,
  `visible_column` int DEFAULT '1',
  `date_created_column` date DEFAULT NULL,
  `date_updated_column` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_column`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_spanish_ci;
CREATE TABLE `credit_items` (
  `id_credit_item` int NOT NULL AUTO_INCREMENT,
  `id_credit_note_credit_item` int NOT NULL DEFAULT '0',
  `id_sale_credit_item` int NOT NULL DEFAULT '0',
  `id_product_credit_item` int NOT NULL DEFAULT '0',
  `qty_credit_item` int NOT NULL DEFAULT '0',
  `price_credit_item` double NOT NULL DEFAULT '0',
  `discount_credit_item` double NOT NULL DEFAULT '0',
  `subtotal_credit_item` double NOT NULL DEFAULT '0',
  `tax_code_credit_item` varchar(2) COLLATE utf8mb3_spanish_ci DEFAULT NULL,
  `tax_credit_item` double NOT NULL DEFAULT '0',
  `date_created_credit_item` date DEFAULT NULL,
  `date_updated_credit_item` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_credit_item`),
  KEY `idx_credit_items_note` (`id_credit_note_credit_item`),
  KEY `idx_credit_items_sale` (`id_sale_credit_item`),
  KEY `idx_credit_items_product` (`id_product_credit_item`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_spanish_ci;
CREATE TABLE `credit_notes` (
  `id_credit_note` int NOT NULL AUTO_INCREMENT,
  `id_invoice_credit_note` int NOT NULL DEFAULT '0',
  `id_order_credit_note` int NOT NULL DEFAULT '0',
  `id_office_credit_note` int NOT NULL DEFAULT '0',
  `id_admin_credit_note` int NOT NULL DEFAULT '0',
  `secuencial_credit_note` varchar(20) COLLATE utf8mb3_spanish_ci DEFAULT NULL,
  `access_key_credit_note` varchar(49) COLLATE utf8mb3_spanish_ci DEFAULT NULL,
  `status_credit_note` varchar(30) COLLATE utf8mb3_spanish_ci DEFAULT NULL,
  `motive_credit_note` text COLLATE utf8mb3_spanish_ci,
  `subtotal_credit_note` double NOT NULL DEFAULT '0',
  `tax_credit_note` double NOT NULL DEFAULT '0',
  `total_credit_note` double NOT NULL DEFAULT '0',
  `id_bill_credit_note` int NOT NULL DEFAULT '0',
  `authorization_date_credit_note` datetime DEFAULT NULL,
  `pdf_credit_note` text COLLATE utf8mb3_spanish_ci,
  `date_created_credit_note` date DEFAULT NULL,
  `date_updated_credit_note` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `attempts_credit_note` int NOT NULL DEFAULT '0',
  `last_attempt_credit_note` datetime DEFAULT NULL,
  `last_error_credit_note` text COLLATE utf8mb3_spanish_ci,
  `queued_at_credit_note` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `effects_pending_credit_note` tinyint NOT NULL DEFAULT '0',
  `recipient_email_credit_note` varchar(254) COLLATE utf8mb3_spanish_ci NOT NULL DEFAULT '',
  `refund_method_credit_note` varchar(20) COLLATE utf8mb3_spanish_ci NOT NULL DEFAULT '',
  PRIMARY KEY (`id_credit_note`),
  UNIQUE KEY `uq_credit_notes_access_key` (`access_key_credit_note`),
  KEY `idx_credit_notes_invoice` (`id_invoice_credit_note`),
  KEY `idx_credit_notes_office` (`id_office_credit_note`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_spanish_ci;
CREATE TABLE `files` (
  `id_file` int NOT NULL AUTO_INCREMENT,
  `id_folder_file` int DEFAULT '0',
  `name_file` text CHARACTER SET utf8mb3 COLLATE utf8mb3_spanish_ci,
  `extension_file` text CHARACTER SET utf8mb3 COLLATE utf8mb3_spanish_ci,
  `type_file` text CHARACTER SET utf8mb3 COLLATE utf8mb3_spanish_ci,
  `size_file` double DEFAULT '0',
  `link_file` text CHARACTER SET utf8mb3 COLLATE utf8mb3_spanish_ci,
  `thumbnail_vimeo_file` text CHARACTER SET utf8mb3 COLLATE utf8mb3_spanish_ci,
  `id_mailchimp_file` text CHARACTER SET utf8mb3 COLLATE utf8mb3_spanish_ci,
  `date_created_file` date DEFAULT NULL,
  `date_updated_file` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_file`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_spanish_ci;
CREATE TABLE `folders` (
  `id_folder` int NOT NULL AUTO_INCREMENT,
  `name_folder` text CHARACTER SET utf8mb3 COLLATE utf8mb3_spanish_ci,
  `size_folder` text CHARACTER SET utf8mb3 COLLATE utf8mb3_spanish_ci,
  `total_folder` double DEFAULT '0',
  `max_upload_folder` text CHARACTER SET utf8mb3 COLLATE utf8mb3_spanish_ci,
  `url_folder` text CHARACTER SET utf8mb3 COLLATE utf8mb3_spanish_ci,
  `keys_folder` text CHARACTER SET utf8mb3 COLLATE utf8mb3_spanish_ci,
  `date_created_folder` date DEFAULT NULL,
  `date_updated_folder` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_folder`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_spanish_ci;
CREATE TABLE `informations` (
  `id_information` int NOT NULL AUTO_INCREMENT,
  `name_information` text CHARACTER SET utf8mb3 COLLATE utf8mb3_spanish_ci,
  `ruc_information` text CHARACTER SET utf8mb3 COLLATE utf8mb3_spanish_ci,
  `address_matriz_information` text CHARACTER SET utf8mb3 COLLATE utf8mb3_spanish_ci,
  `address_establishment_information` text CHARACTER SET utf8mb3 COLLATE utf8mb3_spanish_ci,
  `name_comercial_information` text CHARACTER SET utf8mb3 COLLATE utf8mb3_spanish_ci,
  `email_information` text CHARACTER SET utf8mb3 COLLATE utf8mb3_spanish_ci,
  `phone_information` text CHARACTER SET utf8mb3 COLLATE utf8mb3_spanish_ci,
  `id_office_information` int DEFAULT '0',
  `certificationp12_information` text CHARACTER SET utf8mb3 COLLATE utf8mb3_spanish_ci,
  `logo_information` text CHARACTER SET utf8mb3 COLLATE utf8mb3_spanish_ci,
  `password_certification_information` text CHARACTER SET utf8mb3 COLLATE utf8mb3_spanish_ci,
  `date_created_information` date DEFAULT NULL,
  `date_updated_information` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_information`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_spanish_ci;
CREATE TABLE `invoices` (
  `id_invoice` int NOT NULL AUTO_INCREMENT,
  `id_order_invoce` int DEFAULT '0',
  `access_key_invoice` text CHARACTER SET utf8mb3 COLLATE utf8mb3_spanish_ci,
  `status_invoice` text CHARACTER SET utf8mb3 COLLATE utf8mb3_spanish_ci,
  `authorization_date_invoice` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `pdf_invoice` text CHARACTER SET utf8mb3 COLLATE utf8mb3_spanish_ci,
  `date_created_invoice` date DEFAULT NULL,
  `date_updated_invoice` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `attempts_invoice` int NOT NULL DEFAULT '0',
  `last_attempt_invoice` datetime DEFAULT NULL,
  `last_error_invoice` text COLLATE utf8mb3_spanish_ci,
  `queued_at_invoice` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `recipient_email_invoice` varchar(254) COLLATE utf8mb3_spanish_ci NOT NULL DEFAULT '',
  PRIMARY KEY (`id_invoice`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_spanish_ci;
CREATE TABLE `modules` (
  `id_module` int NOT NULL AUTO_INCREMENT,
  `id_page_module` int DEFAULT '0',
  `type_module` text CHARACTER SET utf8mb3 COLLATE utf8mb3_spanish_ci,
  `title_module` text CHARACTER SET utf8mb3 COLLATE utf8mb3_spanish_ci,
  `suffix_module` text CHARACTER SET utf8mb3 COLLATE utf8mb3_spanish_ci,
  `content_module` text CHARACTER SET utf8mb3 COLLATE utf8mb3_spanish_ci,
  `width_module` int DEFAULT '100',
  `editable_module` int DEFAULT '1',
  `date_created_module` date DEFAULT NULL,
  `date_updated_module` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_module`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_spanish_ci;
CREATE TABLE `offices` (
  `id_office` int NOT NULL AUTO_INCREMENT,
  `title_office` text CHARACTER SET utf8mb3 COLLATE utf8mb3_spanish_ci,
  `address_office` text CHARACTER SET utf8mb3 COLLATE utf8mb3_spanish_ci,
  `phone_office` text CHARACTER SET utf8mb3 COLLATE utf8mb3_spanish_ci,
  `dni_office` text CHARACTER SET utf8mb3 COLLATE utf8mb3_spanish_ci,
  `id_local_office` int DEFAULT '0',
  `address_matriz_office` text CHARACTER SET utf8mb3 COLLATE utf8mb3_spanish_ci,
  `company_name_office` text CHARACTER SET utf8mb3 COLLATE utf8mb3_spanish_ci,
  `email_office` text CHARACTER SET utf8mb3 COLLATE utf8mb3_spanish_ci,
  `date_created_office` date DEFAULT NULL,
  `date_updated_office` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_office`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_spanish_ci;
CREATE TABLE `orders` (
  `id_order` int NOT NULL AUTO_INCREMENT,
  `transaction_order` text CHARACTER SET utf8mb3 COLLATE utf8mb3_spanish_ci,
  `id_admin_order` int DEFAULT '0',
  `id_client_order` int DEFAULT '0',
  `subtotal_order` double DEFAULT '0',
  `discount_order` double DEFAULT '0',
  `tax_order` double DEFAULT '0',
  `total_order` double DEFAULT '0',
  `method_order` text CHARACTER SET utf8mb3 COLLATE utf8mb3_spanish_ci,
  `transfer_order` text CHARACTER SET utf8mb3 COLLATE utf8mb3_spanish_ci,
  `status_order` text CHARACTER SET utf8mb3 COLLATE utf8mb3_spanish_ci,
  `date_order` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `id_office_order` int DEFAULT '0',
  `date_created_order` date DEFAULT NULL,
  `date_updated_order` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `secuencial_order` varchar(20) COLLATE utf8mb3_spanish_ci DEFAULT NULL,
  PRIMARY KEY (`id_order`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_spanish_ci;
CREATE TABLE `pages` (
  `id_page` int NOT NULL AUTO_INCREMENT,
  `title_page` text CHARACTER SET utf8mb3 COLLATE utf8mb3_spanish_ci,
  `url_page` text CHARACTER SET utf8mb3 COLLATE utf8mb3_spanish_ci,
  `icon_page` text CHARACTER SET utf8mb3 COLLATE utf8mb3_spanish_ci,
  `type_page` text CHARACTER SET utf8mb3 COLLATE utf8mb3_spanish_ci,
  `order_page` int DEFAULT '1',
  `date_created_page` date DEFAULT NULL,
  `date_updated_page` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_page`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_spanish_ci;
CREATE TABLE `products` (
  `id_product` int NOT NULL AUTO_INCREMENT,
  `title_product` text CHARACTER SET utf8mb3 COLLATE utf8mb3_spanish_ci,
  `img_product` text CHARACTER SET utf8mb3 COLLATE utf8mb3_spanish_ci,
  `id_category_product` int DEFAULT '0',
  `sku_product` text CHARACTER SET utf8mb3 COLLATE utf8mb3_spanish_ci,
  `unit_product` text CHARACTER SET utf8mb3 COLLATE utf8mb3_spanish_ci,
  `tax_product` text CHARACTER SET utf8mb3 COLLATE utf8mb3_spanish_ci,
  `rte_product` text CHARACTER SET utf8mb3 COLLATE utf8mb3_spanish_ci,
  `stock_product` int DEFAULT '0',
  `discount_product` double DEFAULT '0',
  `status_product` int DEFAULT '1',
  `id_office_product` int DEFAULT '0',
  `date_created_product` date DEFAULT NULL,
  `date_updated_product` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_product`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_spanish_ci;
CREATE TABLE `purchases` (
  `id_purchase` int NOT NULL AUTO_INCREMENT,
  `supplier_purchase` text CHARACTER SET utf8mb3 COLLATE utf8mb3_spanish_ci,
  `id_product_purchase` int DEFAULT '0',
  `cost_purchase` double DEFAULT '0',
  `utility_purchase` text CHARACTER SET utf8mb3 COLLATE utf8mb3_spanish_ci,
  `price_purchase` double DEFAULT '0',
  `qty_purchase` int DEFAULT '0',
  `invest_purchase` double DEFAULT '0',
  `contact_purchase` text CHARACTER SET utf8mb3 COLLATE utf8mb3_spanish_ci,
  `id_office_purchase` int DEFAULT '0',
  `date_created_purchase` date DEFAULT NULL,
  `date_updated_purchase` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_purchase`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_spanish_ci;
CREATE TABLE `sales` (
  `id_sale` int NOT NULL AUTO_INCREMENT,
  `id_order_sale` int DEFAULT '0',
  `id_product_sale` int DEFAULT '0',
  `tax_type_sale` text CHARACTER SET utf8mb3 COLLATE utf8mb3_spanish_ci,
  `tax_sale` double DEFAULT '0',
  `discount_sale` double DEFAULT '0',
  `qty_sale` int DEFAULT '0',
  `subtotal_sale` double DEFAULT '0',
  `status_sale` text CHARACTER SET utf8mb3 COLLATE utf8mb3_spanish_ci,
  `id_admin_sale` int DEFAULT '0',
  `id_client_sale` int DEFAULT '0',
  `id_office_sale` int DEFAULT '0',
  `date_created_sale` date DEFAULT NULL,
  `date_updated_sale` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_sale`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_spanish_ci;
CREATE TABLE `secuencials` (
  `id_secuencial` int NOT NULL AUTO_INCREMENT,
  `ultimo_numero_secuencial` int DEFAULT '0',
  `oficina_secuencial` int DEFAULT '0',
  `caja_secuencial` int DEFAULT '0',
  `office_secuencial` int DEFAULT '0',
  `date_created_secuencial` date DEFAULT NULL,
  `date_updated_secuencial` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `doc_type_secuencial` varchar(2) COLLATE utf8mb3_spanish_ci NOT NULL DEFAULT '01',
  PRIMARY KEY (`id_secuencial`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_spanish_ci;
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;

