-- MySQL dump 10.13  Distrib 8.0.30, for Win64 (x86_64)
--
-- Host: 127.0.0.1    Database: smarta_inventory
-- ------------------------------------------------------
-- Server version	8.0.30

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

--
-- Table structure for table `activity_logs`
--

DROP TABLE IF EXISTS `activity_logs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `activity_logs` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint unsigned DEFAULT NULL,
  `user_name` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'System',
  `action` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `module` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` varchar(500) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `entity_type` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `entity_id` bigint unsigned DEFAULT NULL,
  `ip_address` varchar(45) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `user_agent` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_logs_user` (`user_id`),
  KEY `idx_logs_action` (`action`),
  KEY `idx_logs_module` (`module`),
  KEY `idx_logs_created` (`created_at`),
  KEY `idx_logs_entity` (`entity_type`,`entity_id`),
  CONSTRAINT `fk_logs_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=13 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `activity_logs`
--

LOCK TABLES `activity_logs` WRITE;
/*!40000 ALTER TABLE `activity_logs` DISABLE KEYS */;
INSERT INTO `activity_logs` VALUES (1,1,'System (CLI)','stock.in','stock','Barang masuk IN-20260821-0001 — 20 jenis barang, total 752 unit. Saldo Awal Persediaan','transaction',1,'127.0.0.1','cli','2026-11-24 12:32:24'),(2,1,'System (CLI)','stock.out','stock','Barang keluar OUT-20260905-0001 — 20 jenis barang, total 103 unit. Pemakaian operasional kantor','transaction',2,'127.0.0.1','cli','2026-11-24 12:32:24'),(3,1,'System (CLI)','stock.in','stock','Barang masuk IN-20260919-0001 — 6 jenis barang, total 156 unit. Pembelian dari PT Sumber Makmur','transaction',3,'127.0.0.1','cli','2026-11-24 12:32:24'),(4,1,'System (CLI)','stock.out','stock','Barang keluar OUT-20260925-0001 — 20 jenis barang, total 103 unit. Permintaan divisi Marketing','transaction',4,'127.0.0.1','cli','2026-11-24 12:32:24'),(5,1,'System (CLI)','stock.out','stock','Barang keluar OUT-20261005-0001 — 20 jenis barang, total 103 unit. Pemakaian harian gudang','transaction',5,'127.0.0.1','cli','2026-11-24 12:32:24'),(6,1,'System (CLI)','stock.out','stock','Barang keluar OUT-20261010-0001 — 20 jenis barang, total 103 unit. Permintaan divisi Keuangan','transaction',6,'127.0.0.1','cli','2026-11-24 12:32:24'),(7,1,'System (CLI)','stock.out','stock','Barang keluar OUT-20261019-0001 — 18 jenis barang, total 98 unit. Pemakaian operasional kantor','transaction',7,'127.0.0.1','cli','2026-11-24 12:32:24'),(8,1,'System (CLI)','stock.out','stock','Barang keluar OUT-20261025-0001 — 16 jenis barang, total 88 unit. Permintaan divisi IT','transaction',8,'127.0.0.1','cli','2026-11-24 12:32:24'),(9,1,'System (CLI)','stock.in','stock','Barang masuk IN-20261102-0001 — 5 jenis barang, total 60 unit. Pembelian dari CV Mitra Elektronik','transaction',9,'127.0.0.1','cli','2026-11-24 12:32:24'),(10,1,'System (CLI)','stock.out','stock','Barang keluar OUT-20261115-0001 — 19 jenis barang, total 143 unit. Permintaan divisi Operasional','transaction',10,'127.0.0.1','cli','2026-11-24 12:32:24');
/*!40000 ALTER TABLE `activity_logs` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `categories`
--

DROP TABLE IF EXISTS `categories`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `categories` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(80) COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_categories_name` (`name`),
  KEY `idx_categories_active` (`is_active`)
) ENGINE=InnoDB AUTO_INCREMENT=6 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `categories`
--

LOCK TABLES `categories` WRITE;
/*!40000 ALTER TABLE `categories` DISABLE KEYS */;
INSERT INTO `categories` VALUES (1,'ATK','Kertas, pulpen, pensil, dan perlengkapan tulis lainnya.',1,'2026-11-24 12:32:24','2026-11-24 12:32:24'),(2,'Elektronik','Perangkat dan aksesoris elektronik kantor.',1,'2026-11-24 12:32:24','2026-11-24 12:32:24'),(3,'Peralatan Kantor','Perlengkapan kerja sehari-hari di kantor.',1,'2026-11-24 12:32:24','2026-11-24 12:32:24'),(4,'Kebersihan','Bahan dan alat kebersihan kantor.',1,'2026-11-24 12:32:24','2026-11-24 12:32:24'),(5,'Konsumsi','Persediaan makanan dan minuman kantor.',1,'2026-11-24 12:32:24','2026-11-24 12:32:24');
/*!40000 ALTER TABLE `categories` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `login_attempts`
--

DROP TABLE IF EXISTS `login_attempts`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `login_attempts` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `username` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `ip_address` varchar(45) COLLATE utf8mb4_unicode_ci NOT NULL,
  `user_agent` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `successful` tinyint(1) NOT NULL DEFAULT '0',
  `attempted_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_attempts_username_time` (`username`,`attempted_at`),
  KEY `idx_attempts_ip_time` (`ip_address`,`attempted_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `login_attempts`
--

LOCK TABLES `login_attempts` WRITE;
/*!40000 ALTER TABLE `login_attempts` DISABLE KEYS */;
/*!40000 ALTER TABLE `login_attempts` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `migrations`
--

DROP TABLE IF EXISTS `migrations`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `migrations` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `migration` varchar(191) COLLATE utf8mb4_unicode_ci NOT NULL,
  `batch` int unsigned NOT NULL,
  `executed_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_migrations_name` (`migration`)
) ENGINE=InnoDB AUTO_INCREMENT=7 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `migrations`
--

LOCK TABLES `migrations` WRITE;
/*!40000 ALTER TABLE `migrations` DISABLE KEYS */;
INSERT INTO `migrations` VALUES (1,'001_create_users_and_login_attempts',1,'2026-11-24 12:25:02'),(2,'002_create_categories',2,'2026-11-24 12:26:01'),(3,'003_create_stock_transactions',2,'2026-11-24 12:26:01'),(4,'004_create_products',2,'2026-11-24 12:26:01'),(5,'005_create_stock_transaction_items',2,'2026-11-24 12:26:01'),(6,'006_create_support_tables',2,'2026-11-24 12:26:01');
/*!40000 ALTER TABLE `migrations` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `notification_reads`
--

DROP TABLE IF EXISTS `notification_reads`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `notification_reads` (
  `notification_id` bigint unsigned NOT NULL,
  `user_id` bigint unsigned NOT NULL,
  `read_at` datetime NOT NULL,
  PRIMARY KEY (`notification_id`,`user_id`),
  KEY `idx_reads_user` (`user_id`),
  CONSTRAINT `fk_reads_notification` FOREIGN KEY (`notification_id`) REFERENCES `notifications` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_reads_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `notification_reads`
--

LOCK TABLES `notification_reads` WRITE;
/*!40000 ALTER TABLE `notification_reads` DISABLE KEYS */;
/*!40000 ALTER TABLE `notification_reads` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `notifications`
--

DROP TABLE IF EXISTS `notifications`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `notifications` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `type` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `product_id` bigint unsigned DEFAULT NULL,
  `title` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `message` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `dedupe_key` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `resolved_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_notifications_dedupe` (`dedupe_key`),
  KEY `idx_notifications_product` (`product_id`),
  KEY `idx_notifications_created` (`created_at`),
  CONSTRAINT `fk_notifications_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `notifications`
--

LOCK TABLES `notifications` WRITE;
/*!40000 ALTER TABLE `notifications` DISABLE KEYS */;
/*!40000 ALTER TABLE `notifications` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `products`
--

DROP TABLE IF EXISTS `products`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `products` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `sku` varchar(40) COLLATE utf8mb4_unicode_ci NOT NULL,
  `name` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `category_id` int unsigned NOT NULL,
  `description` text COLLATE utf8mb4_unicode_ci,
  `unit` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pcs',
  `stock_qty` int NOT NULL DEFAULT '0',
  `min_stock` int NOT NULL DEFAULT '0',
  `purchase_price` decimal(15,2) DEFAULT NULL,
  `selling_price` decimal(15,2) DEFAULT NULL,
  `storage_location` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `stock_status` varchar(10) COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS ((case when (`stock_qty` = 0) then _utf8mb4'out' when (`stock_qty` <= `min_stock`) then _utf8mb4'low' else _utf8mb4'in' end)) STORED,
  `opening_transaction_id` bigint unsigned DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_products_sku` (`sku`),
  KEY `idx_products_category` (`category_id`),
  KEY `idx_products_name` (`name`),
  KEY `idx_products_active` (`is_active`),
  KEY `idx_products_status` (`stock_status`),
  KEY `idx_products_location` (`storage_location`),
  KEY `idx_products_active_stock` (`is_active`,`stock_qty`),
  KEY `fk_products_opening_trx` (`opening_transaction_id`),
  CONSTRAINT `fk_products_category` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_products_opening_trx` FOREIGN KEY (`opening_transaction_id`) REFERENCES `stock_transactions` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `chk_products_min_stock` CHECK ((`min_stock` >= 0)),
  CONSTRAINT `chk_products_purchase` CHECK (((`purchase_price` is null) or (`purchase_price` >= 0))),
  CONSTRAINT `chk_products_selling` CHECK (((`selling_price` is null) or (`selling_price` >= 0))),
  CONSTRAINT `chk_products_stock` CHECK ((`stock_qty` >= 0))
) ENGINE=InnoDB AUTO_INCREMENT=21 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `products`
--

LOCK TABLES `products` WRITE;
/*!40000 ALTER TABLE `products` DISABLE KEYS */;
INSERT INTO `products` (`id`, `sku`, `name`, `category_id`, `description`, `unit`, `stock_qty`, `min_stock`, `purchase_price`, `selling_price`, `storage_location`, `is_active`, `opening_transaction_id`, `created_at`, `updated_at`) VALUES (1,'ATK-001','Kertas A4 80gsm',1,'Barang contoh untuk data demo SMARTA.','rim',5,10,45000.00,52000.00,'Rak A-01',1,1,'2026-11-24 12:32:24','2026-11-24 12:32:24'),(2,'ATK-002','Kertas F4 70gsm',1,'Barang contoh untuk data demo SMARTA.','rim',6,8,42000.00,48000.00,'Rak A-02',1,1,'2026-11-24 12:32:24','2026-11-24 12:32:24'),(3,'ATK-003','Pulpen Hitam',1,'Barang contoh untuk data demo SMARTA.','pcs',18,24,2500.00,3500.00,'Rak A-03',1,1,'2026-11-24 12:32:24','2026-11-24 12:32:24'),(4,'ATK-004','Pulpen Biru',1,'Barang contoh untuk data demo SMARTA.','pcs',40,24,2500.00,3500.00,'Rak A-03',1,1,'2026-11-24 12:32:24','2026-11-24 12:32:24'),(5,'ATK-005','Pensil 2B',1,'Barang contoh untuk data demo SMARTA.','pcs',0,20,2000.00,3000.00,'Rak A-04',1,1,'2026-11-24 12:32:24','2026-11-24 12:32:24'),(6,'ATK-006','Map Plastik',1,'Barang contoh untuk data demo SMARTA.','pcs',25,15,1500.00,2500.00,'Rak A-05',1,1,'2026-11-24 12:32:24','2026-11-24 12:32:24'),(7,'ATK-007','Stapler',1,'Barang contoh untuk data demo SMARTA.','unit',8,3,18000.00,25000.00,'Rak A-06',1,1,'2026-11-24 12:32:24','2026-11-24 12:32:24'),(8,'ATK-008','Isi Staples',1,'Barang contoh untuk data demo SMARTA.','box',12,5,5000.00,7500.00,'Rak A-06',1,1,'2026-11-24 12:32:24','2026-11-24 12:32:24'),(9,'ELK-001','Tinta Printer Hitam',2,'Barang contoh untuk data demo SMARTA.','pcs',9,4,85000.00,105000.00,'Rak B-01',1,1,'2026-11-24 12:32:24','2026-11-24 12:32:24'),(10,'ELK-002','Kabel HDMI 2m',2,'Barang contoh untuk data demo SMARTA.','pcs',2,3,55000.00,75000.00,'Rak B-02',1,1,'2026-11-24 12:32:24','2026-11-24 12:32:24'),(11,'ELK-003','Mouse Wireless',2,'Barang contoh untuk data demo SMARTA.','pcs',7,5,120000.00,165000.00,'Rak B-03',1,1,'2026-11-24 12:32:24','2026-11-24 12:32:24'),(12,'ELK-004','Keyboard USB',2,'Barang contoh untuk data demo SMARTA.','pcs',6,4,150000.00,195000.00,'Rak B-03',1,1,'2026-11-24 12:32:24','2026-11-24 12:32:24'),(13,'ELK-005','Flashdisk 32GB',2,'Barang contoh untuk data demo SMARTA.','pcs',14,5,65000.00,85000.00,'Rak B-04',1,1,'2026-11-24 12:32:24','2026-11-24 12:32:24'),(14,'PRK-001','Gunting',3,'Barang contoh untuk data demo SMARTA.','pcs',3,3,12000.00,18000.00,'Rak C-01',1,1,'2026-11-24 12:32:24','2026-11-24 12:32:24'),(15,'PRK-002','Lem Kertas',3,'Barang contoh untuk data demo SMARTA.','pcs',10,6,8000.00,12000.00,'Rak C-02',1,1,'2026-11-24 12:32:24','2026-11-24 12:32:24'),(16,'PRK-003','Penggaris 30cm',3,'Barang contoh untuk data demo SMARTA.','pcs',7,5,4000.00,6500.00,'Rak C-02',1,1,'2026-11-24 12:32:24','2026-11-24 12:32:24'),(17,'KBR-001','Sabun Cuci Tangan',4,'Barang contoh untuk data demo SMARTA.','pcs',15,10,15000.00,21000.00,'Rak D-01',1,1,'2026-11-24 12:32:24','2026-11-24 12:32:24'),(18,'KBR-002','Tisu Gulung',4,'Barang contoh untuk data demo SMARTA.','roll',20,12,6000.00,9000.00,'Rak D-02',1,1,'2026-11-24 12:32:24','2026-11-24 12:32:24'),(19,'KBR-003','Pembersih Lantai',4,'Barang contoh untuk data demo SMARTA.','pcs',11,8,22000.00,30000.00,'Rak D-03',1,1,'2026-11-24 12:32:24','2026-11-24 12:32:24'),(20,'KNS-001','Kopi Sachet',5,'Barang contoh untuk data demo SMARTA.','box',9,6,35000.00,45000.00,'Rak E-01',1,1,'2026-11-24 12:32:24','2026-11-24 12:32:24');
/*!40000 ALTER TABLE `products` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `settings`
--

DROP TABLE IF EXISTS `settings`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `settings` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `key` varchar(60) COLLATE utf8mb4_unicode_ci NOT NULL,
  `value` text COLLATE utf8mb4_unicode_ci,
  `type` enum('string','int','bool','json') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'string',
  `group` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'app',
  `updated_by` bigint unsigned DEFAULT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_settings_key` (`key`),
  KEY `fk_settings_user` (`updated_by`),
  CONSTRAINT `fk_settings_user` FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=8 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `settings`
--

LOCK TABLES `settings` WRITE;
/*!40000 ALTER TABLE `settings` DISABLE KEYS */;
INSERT INTO `settings` VALUES (1,'app.name','SMARTA Inventory Management System','string','app',NULL,'2026-11-24 12:32:24'),(2,'app.company','PT SMARTA Nusantara','string','app',NULL,'2026-11-24 12:32:24'),(3,'app.timezone','Asia/Jakarta','string','app',NULL,'2026-11-24 12:32:24'),(4,'inventory.low_stock_notify','1','bool','inventory',NULL,'2026-11-24 12:32:24'),(5,'security.session_lifetime','60','int','security',NULL,'2026-11-24 12:32:24'),(6,'security.max_login_attempts','5','int','security',NULL,'2026-11-24 12:32:24'),(7,'security.lockout_minutes','15','int','security',NULL,'2026-11-24 12:32:24');
/*!40000 ALTER TABLE `settings` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `stock_transaction_items`
--

DROP TABLE IF EXISTS `stock_transaction_items`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `stock_transaction_items` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `transaction_id` bigint unsigned NOT NULL,
  `product_id` bigint unsigned NOT NULL,
  `qty` int unsigned NOT NULL,
  `qty_change` int NOT NULL,
  `stock_before` int NOT NULL,
  `stock_after` int NOT NULL,
  `unit_cost` decimal(15,2) DEFAULT NULL,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_items_transaction_product` (`transaction_id`,`product_id`),
  KEY `idx_items_product` (`product_id`),
  KEY `idx_items_created` (`created_at`),
  CONSTRAINT `fk_items_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_items_transaction` FOREIGN KEY (`transaction_id`) REFERENCES `stock_transactions` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `chk_items_change` CHECK ((`qty_change` <> 0)),
  CONSTRAINT `chk_items_qty` CHECK ((`qty` > 0)),
  CONSTRAINT `chk_items_stock_after` CHECK ((`stock_after` >= 0)),
  CONSTRAINT `chk_items_stock_before` CHECK ((`stock_before` >= 0))
) ENGINE=InnoDB AUTO_INCREMENT=167 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `stock_transaction_items`
--

LOCK TABLES `stock_transaction_items` WRITE;
/*!40000 ALTER TABLE `stock_transaction_items` DISABLE KEYS */;
INSERT INTO `stock_transaction_items` VALUES (1,1,1,40,40,0,40,45000.00,'2026-11-24 12:32:24'),(2,1,2,30,30,0,30,42000.00,'2026-11-24 12:32:24'),(3,1,3,120,120,0,120,2500.00,'2026-11-24 12:32:24'),(4,1,4,100,100,0,100,2500.00,'2026-11-24 12:32:24'),(5,1,5,80,80,0,80,2000.00,'2026-11-24 12:32:24'),(6,1,6,90,90,0,90,1500.00,'2026-11-24 12:32:24'),(7,1,7,12,12,0,12,18000.00,'2026-11-24 12:32:24'),(8,1,8,25,25,0,25,5000.00,'2026-11-24 12:32:24'),(9,1,9,18,18,0,18,85000.00,'2026-11-24 12:32:24'),(10,1,10,10,10,0,10,55000.00,'2026-11-24 12:32:24'),(11,1,11,20,20,0,20,120000.00,'2026-11-24 12:32:24'),(12,1,12,15,15,0,15,150000.00,'2026-11-24 12:32:24'),(13,1,13,22,22,0,22,65000.00,'2026-11-24 12:32:24'),(14,1,14,9,9,0,9,12000.00,'2026-11-24 12:32:24'),(15,1,15,20,20,0,20,8000.00,'2026-11-24 12:32:24'),(16,1,16,14,14,0,14,4000.00,'2026-11-24 12:32:24'),(17,1,17,35,35,0,35,15000.00,'2026-11-24 12:32:24'),(18,1,18,48,48,0,48,6000.00,'2026-11-24 12:32:24'),(19,1,19,26,26,0,26,22000.00,'2026-11-24 12:32:24'),(20,1,20,18,18,0,18,35000.00,'2026-11-24 12:32:24'),(21,2,1,9,-9,40,31,NULL,'2026-11-24 12:32:24'),(22,2,2,3,-3,30,27,NULL,'2026-11-24 12:32:24'),(23,2,3,23,-23,120,97,NULL,'2026-11-24 12:32:24'),(24,2,4,8,-8,100,92,NULL,'2026-11-24 12:32:24'),(25,2,5,21,-21,80,59,NULL,'2026-11-24 12:32:24'),(26,2,6,9,-9,90,81,NULL,'2026-11-24 12:32:24'),(27,2,7,1,-1,12,11,NULL,'2026-11-24 12:32:24'),(28,2,8,2,-2,25,23,NULL,'2026-11-24 12:32:24'),(29,2,9,3,-3,18,15,NULL,'2026-11-24 12:32:24'),(30,2,10,1,-1,10,9,NULL,'2026-11-24 12:32:24'),(31,2,11,2,-2,20,18,NULL,'2026-11-24 12:32:24'),(32,2,12,1,-1,15,14,NULL,'2026-11-24 12:32:24'),(33,2,13,1,-1,22,21,NULL,'2026-11-24 12:32:24'),(34,2,14,3,-3,9,6,NULL,'2026-11-24 12:32:24'),(35,2,15,1,-1,20,19,NULL,'2026-11-24 12:32:24'),(36,2,16,1,-1,14,13,NULL,'2026-11-24 12:32:24'),(37,2,17,3,-3,35,32,NULL,'2026-11-24 12:32:24'),(38,2,18,6,-6,48,42,NULL,'2026-11-24 12:32:24'),(39,2,19,3,-3,26,23,NULL,'2026-11-24 12:32:24'),(40,2,20,2,-2,18,16,NULL,'2026-11-24 12:32:24'),(41,3,1,20,20,31,51,45000.00,'2026-11-24 12:32:24'),(42,3,3,60,60,97,157,2500.00,'2026-11-24 12:32:24'),(43,3,9,12,12,15,27,85000.00,'2026-11-24 12:32:24'),(44,3,5,40,40,59,99,2000.00,'2026-11-24 12:32:24'),(45,3,18,18,18,42,60,6000.00,'2026-11-24 12:32:24'),(46,3,14,6,6,6,12,12000.00,'2026-11-24 12:32:24'),(47,4,1,9,-9,51,42,NULL,'2026-11-24 12:32:24'),(48,4,2,3,-3,27,24,NULL,'2026-11-24 12:32:24'),(49,4,3,23,-23,157,134,NULL,'2026-11-24 12:32:24'),(50,4,4,8,-8,92,84,NULL,'2026-11-24 12:32:24'),(51,4,5,21,-21,99,78,NULL,'2026-11-24 12:32:24'),(52,4,6,9,-9,81,72,NULL,'2026-11-24 12:32:24'),(53,4,7,1,-1,11,10,NULL,'2026-11-24 12:32:24'),(54,4,8,2,-2,23,21,NULL,'2026-11-24 12:32:24'),(55,4,9,3,-3,27,24,NULL,'2026-11-24 12:32:24'),(56,4,10,1,-1,9,8,NULL,'2026-11-24 12:32:24'),(57,4,11,2,-2,18,16,NULL,'2026-11-24 12:32:24'),(58,4,12,1,-1,14,13,NULL,'2026-11-24 12:32:24'),(59,4,13,1,-1,21,20,NULL,'2026-11-24 12:32:24'),(60,4,14,3,-3,12,9,NULL,'2026-11-24 12:32:24'),(61,4,15,1,-1,19,18,NULL,'2026-11-24 12:32:24'),(62,4,16,1,-1,13,12,NULL,'2026-11-24 12:32:24'),(63,4,17,3,-3,32,29,NULL,'2026-11-24 12:32:24'),(64,4,18,6,-6,60,54,NULL,'2026-11-24 12:32:24'),(65,4,19,3,-3,23,20,NULL,'2026-11-24 12:32:24'),(66,4,20,2,-2,16,14,NULL,'2026-11-24 12:32:24'),(67,5,1,9,-9,42,33,NULL,'2026-11-24 12:32:24'),(68,5,2,3,-3,24,21,NULL,'2026-11-24 12:32:24'),(69,5,3,23,-23,134,111,NULL,'2026-11-24 12:32:24'),(70,5,4,8,-8,84,76,NULL,'2026-11-24 12:32:24'),(71,5,5,21,-21,78,57,NULL,'2026-11-24 12:32:24'),(72,5,6,9,-9,72,63,NULL,'2026-11-24 12:32:24'),(73,5,7,1,-1,10,9,NULL,'2026-11-24 12:32:24'),(74,5,8,2,-2,21,19,NULL,'2026-11-24 12:32:24'),(75,5,9,3,-3,24,21,NULL,'2026-11-24 12:32:24'),(76,5,10,1,-1,8,7,NULL,'2026-11-24 12:32:24'),(77,5,11,2,-2,16,14,NULL,'2026-11-24 12:32:24'),(78,5,12,1,-1,13,12,NULL,'2026-11-24 12:32:24'),(79,5,13,1,-1,20,19,NULL,'2026-11-24 12:32:24'),(80,5,14,3,-3,9,6,NULL,'2026-11-24 12:32:24'),(81,5,15,1,-1,18,17,NULL,'2026-11-24 12:32:24'),(82,5,16,1,-1,12,11,NULL,'2026-11-24 12:32:24'),(83,5,17,3,-3,29,26,NULL,'2026-11-24 12:32:24'),(84,5,18,6,-6,54,48,NULL,'2026-11-24 12:32:24'),(85,5,19,3,-3,20,17,NULL,'2026-11-24 12:32:24'),(86,5,20,2,-2,14,12,NULL,'2026-11-24 12:32:24'),(87,6,1,9,-9,33,24,NULL,'2026-11-24 12:32:24'),(88,6,2,3,-3,21,18,NULL,'2026-11-24 12:32:24'),(89,6,3,23,-23,111,88,NULL,'2026-11-24 12:32:24'),(90,6,4,8,-8,76,68,NULL,'2026-11-24 12:32:24'),(91,6,5,21,-21,57,36,NULL,'2026-11-24 12:32:24'),(92,6,6,9,-9,63,54,NULL,'2026-11-24 12:32:24'),(93,6,7,1,-1,9,8,NULL,'2026-11-24 12:32:24'),(94,6,8,2,-2,19,17,NULL,'2026-11-24 12:32:24'),(95,6,9,3,-3,21,18,NULL,'2026-11-24 12:32:24'),(96,6,10,1,-1,7,6,NULL,'2026-11-24 12:32:24'),(97,6,11,2,-2,14,12,NULL,'2026-11-24 12:32:24'),(98,6,12,1,-1,12,11,NULL,'2026-11-24 12:32:24'),(99,6,13,1,-1,19,18,NULL,'2026-11-24 12:32:24'),(100,6,14,3,-3,6,3,NULL,'2026-11-24 12:32:24'),(101,6,15,1,-1,17,16,NULL,'2026-11-24 12:32:24'),(102,6,16,1,-1,11,10,NULL,'2026-11-24 12:32:24'),(103,6,17,3,-3,26,23,NULL,'2026-11-24 12:32:24'),(104,6,18,6,-6,48,42,NULL,'2026-11-24 12:32:24'),(105,6,19,3,-3,17,14,NULL,'2026-11-24 12:32:24'),(106,6,20,2,-2,12,10,NULL,'2026-11-24 12:32:24'),(107,7,1,9,-9,24,15,NULL,'2026-11-24 12:32:24'),(108,7,2,3,-3,18,15,NULL,'2026-11-24 12:32:24'),(109,7,3,23,-23,88,65,NULL,'2026-11-24 12:32:24'),(110,7,4,8,-8,68,60,NULL,'2026-11-24 12:32:24'),(111,7,5,21,-21,36,15,NULL,'2026-11-24 12:32:24'),(112,7,6,9,-9,54,45,NULL,'2026-11-24 12:32:24'),(113,7,8,2,-2,17,15,NULL,'2026-11-24 12:32:24'),(114,7,9,3,-3,18,15,NULL,'2026-11-24 12:32:24'),(115,7,10,1,-1,6,5,NULL,'2026-11-24 12:32:24'),(116,7,11,2,-2,12,10,NULL,'2026-11-24 12:32:24'),(117,7,12,1,-1,11,10,NULL,'2026-11-24 12:32:24'),(118,7,13,1,-1,18,17,NULL,'2026-11-24 12:32:24'),(119,7,15,1,-1,16,15,NULL,'2026-11-24 12:32:24'),(120,7,16,1,-1,10,9,NULL,'2026-11-24 12:32:24'),(121,7,17,3,-3,23,20,NULL,'2026-11-24 12:32:24'),(122,7,18,6,-6,42,36,NULL,'2026-11-24 12:32:24'),(123,7,19,3,-3,14,11,NULL,'2026-11-24 12:32:24'),(124,7,20,1,-1,10,9,NULL,'2026-11-24 12:32:24'),(125,8,1,9,-9,15,6,NULL,'2026-11-24 12:32:24'),(126,8,2,3,-3,15,12,NULL,'2026-11-24 12:32:24'),(127,8,3,23,-23,65,42,NULL,'2026-11-24 12:32:24'),(128,8,4,8,-8,60,52,NULL,'2026-11-24 12:32:24'),(129,8,5,15,-15,15,0,NULL,'2026-11-24 12:32:24'),(130,8,6,9,-9,45,36,NULL,'2026-11-24 12:32:24'),(131,8,8,2,-2,15,13,NULL,'2026-11-24 12:32:24'),(132,8,9,3,-3,15,12,NULL,'2026-11-24 12:32:24'),(133,8,10,1,-1,5,4,NULL,'2026-11-24 12:32:24'),(134,8,11,2,-2,10,8,NULL,'2026-11-24 12:32:24'),(135,8,12,1,-1,10,9,NULL,'2026-11-24 12:32:24'),(136,8,13,1,-1,17,16,NULL,'2026-11-24 12:32:24'),(137,8,15,1,-1,15,14,NULL,'2026-11-24 12:32:24'),(138,8,16,1,-1,9,8,NULL,'2026-11-24 12:32:24'),(139,8,17,3,-3,20,17,NULL,'2026-11-24 12:32:24'),(140,8,18,6,-6,36,30,NULL,'2026-11-24 12:32:24'),(141,9,1,10,10,6,16,45000.00,'2026-11-24 12:32:24'),(142,9,5,30,30,0,30,2000.00,'2026-11-24 12:32:24'),(143,9,14,6,6,3,9,12000.00,'2026-11-24 12:32:24'),(144,9,20,8,8,9,17,35000.00,'2026-11-24 12:32:24'),(145,9,19,6,6,11,17,22000.00,'2026-11-24 12:32:24'),(146,10,1,11,-11,16,5,NULL,'2026-11-24 12:32:24'),(147,10,2,6,-6,12,6,NULL,'2026-11-24 12:32:24'),(148,10,3,24,-24,42,18,NULL,'2026-11-24 12:32:24'),(149,10,4,12,-12,52,40,NULL,'2026-11-24 12:32:24'),(150,10,5,30,-30,30,0,NULL,'2026-11-24 12:32:24'),(151,10,6,11,-11,36,25,NULL,'2026-11-24 12:32:24'),(152,10,8,1,-1,13,12,NULL,'2026-11-24 12:32:24'),(153,10,9,3,-3,12,9,NULL,'2026-11-24 12:32:24'),(154,10,10,2,-2,4,2,NULL,'2026-11-24 12:32:24'),(155,10,11,1,-1,8,7,NULL,'2026-11-24 12:32:24'),(156,10,12,3,-3,9,6,NULL,'2026-11-24 12:32:24'),(157,10,13,2,-2,16,14,NULL,'2026-11-24 12:32:24'),(158,10,14,6,-6,9,3,NULL,'2026-11-24 12:32:24'),(159,10,15,4,-4,14,10,NULL,'2026-11-24 12:32:24'),(160,10,16,1,-1,8,7,NULL,'2026-11-24 12:32:24'),(161,10,17,2,-2,17,15,NULL,'2026-11-24 12:32:24'),(162,10,18,10,-10,30,20,NULL,'2026-11-24 12:32:24'),(163,10,19,6,-6,17,11,NULL,'2026-11-24 12:32:24'),(164,10,20,8,-8,17,9,NULL,'2026-11-24 12:32:24');
/*!40000 ALTER TABLE `stock_transaction_items` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `stock_transactions`
--

DROP TABLE IF EXISTS `stock_transactions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `stock_transactions` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `trx_number` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `type` enum('in','out','adjustment','reversal') COLLATE utf8mb4_unicode_ci NOT NULL,
  `status` enum('posted','reversed') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'posted',
  `trx_date` datetime NOT NULL,
  `source_or_purpose` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `recipient` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `notes` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `total_lines` int unsigned NOT NULL DEFAULT '0',
  `total_qty` int unsigned NOT NULL DEFAULT '0',
  `created_by` bigint unsigned DEFAULT NULL,
  `reversed_by` bigint unsigned DEFAULT NULL,
  `reversed_at` datetime DEFAULT NULL,
  `reversal_reason` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `reversal_of_id` bigint unsigned DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_transactions_number` (`trx_number`),
  UNIQUE KEY `uk_transactions_reversal_of` (`reversal_of_id`),
  KEY `idx_transactions_type_date` (`type`,`trx_date`),
  KEY `idx_transactions_date` (`trx_date`),
  KEY `idx_transactions_user` (`created_by`),
  KEY `idx_transactions_status` (`status`),
  KEY `fk_transactions_reversed_by` (`reversed_by`),
  CONSTRAINT `fk_transactions_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_transactions_reversal_of` FOREIGN KEY (`reversal_of_id`) REFERENCES `stock_transactions` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_transactions_reversed_by` FOREIGN KEY (`reversed_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=13 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `stock_transactions`
--

LOCK TABLES `stock_transactions` WRITE;
/*!40000 ALTER TABLE `stock_transactions` DISABLE KEYS */;
INSERT INTO `stock_transactions` VALUES (1,'IN-20260821-0001','in','posted','2026-08-21 08:30:00','Saldo Awal Persediaan',NULL,'Pencatatan saldo awal barang saat migrasi data.',20,752,1,NULL,NULL,NULL,NULL,'2026-11-24 12:32:24','2026-11-24 12:32:24'),(2,'OUT-20260905-0001','out','posted','2026-09-05 09:15:00','Pemakaian operasional kantor','Divisi Umum','Data demo transaksi barang keluar.',20,103,1,NULL,NULL,NULL,NULL,'2026-11-24 12:32:24','2026-11-24 12:32:24'),(3,'IN-20260919-0001','in','posted','2026-09-19 08:45:00','Pembelian dari PT Sumber Makmur',NULL,'Restock barang untuk data demo.',6,156,1,NULL,NULL,NULL,NULL,'2026-11-24 12:32:24','2026-11-24 12:32:24'),(4,'OUT-20260925-0001','out','posted','2026-09-25 10:00:00','Permintaan divisi Marketing','Divisi Marketing','Data demo transaksi barang keluar.',20,103,1,NULL,NULL,NULL,NULL,'2026-11-24 12:32:24','2026-11-24 12:32:24'),(5,'OUT-20261005-0001','out','posted','2026-10-05 13:30:00','Pemakaian harian gudang','Gudang','Data demo transaksi barang keluar.',20,103,1,NULL,NULL,NULL,NULL,'2026-11-24 12:32:24','2026-11-24 12:32:24'),(6,'OUT-20261010-0001','out','posted','2026-10-10 14:10:00','Permintaan divisi Keuangan','Divisi Keuangan','Data demo transaksi barang keluar.',20,103,1,NULL,NULL,NULL,NULL,'2026-11-24 12:32:24','2026-11-24 12:32:24'),(7,'OUT-20261019-0001','out','posted','2026-10-19 09:45:00','Pemakaian operasional kantor','Divisi Umum','Data demo transaksi barang keluar.',18,98,1,NULL,NULL,NULL,NULL,'2026-11-24 12:32:24','2026-11-24 12:32:24'),(8,'OUT-20261025-0001','out','posted','2026-10-25 15:20:00','Permintaan divisi IT','Divisi IT','Data demo transaksi barang keluar.',16,88,1,NULL,NULL,NULL,NULL,'2026-11-24 12:32:24','2026-11-24 12:32:24'),(9,'IN-20261102-0001','in','posted','2026-11-02 08:45:00','Pembelian dari CV Mitra Elektronik',NULL,'Restock barang untuk data demo.',5,60,1,NULL,NULL,NULL,NULL,'2026-11-24 12:32:24','2026-11-24 12:32:24'),(10,'OUT-20261115-0001','out','posted','2026-11-15 11:40:00','Permintaan divisi Operasional','Divisi Operasional','Penyesuaian data demo agar stok akhir sesuai skenario.',19,143,1,NULL,NULL,NULL,NULL,'2026-11-24 12:32:24','2026-11-24 12:32:24');
/*!40000 ALTER TABLE `stock_transactions` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `users`
--

DROP TABLE IF EXISTS `users`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `users` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `full_name` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `username` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `email` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `password_hash` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `role` enum('admin','staff') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'staff',
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `last_login_at` datetime DEFAULT NULL,
  `password_changed_at` datetime DEFAULT NULL,
  `must_change_password` tinyint(1) NOT NULL DEFAULT '0',
  `sessions_invalidated_at` datetime(6) DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_users_username` (`username`),
  UNIQUE KEY `uk_users_email` (`email`),
  KEY `idx_users_role` (`role`),
  KEY `idx_users_active` (`is_active`)
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `users`
--

LOCK TABLES `users` WRITE;
/*!40000 ALTER TABLE `users` DISABLE KEYS */;
INSERT INTO `users` VALUES (1,'Super Admin','admin','admin@smarta.test','$2y$10$vVaveuCNAXBZiVlx7Yc1I.N7MAwVbpkHsQ..J.kjue6PjKMRe.i6e','admin',1,NULL,'2026-11-24 12:32:24',0,NULL,'2026-11-24 12:32:24','2026-11-24 12:32:24'),(2,'Manager Operasional','manager','manager@smarta.test','$2y$10$5fQeTUmMFvCRYSETsjRNCeud0LwPFGJczVYZfd4akrJ2ykZdQxLGO','admin',1,NULL,'2026-11-24 12:32:24',0,NULL,'2026-11-24 12:32:24','2026-11-24 12:32:24'),(3,'Staff Gudang','staff','staff@smarta.test','$2y$10$4j0I38118XD1GzkfeLi3NeJNcpKxT88Sw88NNZat0XqWCfDdG4XN.','staff',1,NULL,'2026-11-24 12:32:24',0,NULL,'2026-11-24 12:32:24','2026-11-24 12:32:24'),(4,'Staff Nonaktif','staff2','staff2@smarta.test','$2y$10$md7XFjCZKEKgMxrSe5vmkeRa/eWy4Fk7o1Etsx4RPWQAo6zUYK.S6','staff',0,NULL,'2026-11-24 12:32:24',0,NULL,'2026-11-24 12:32:24','2026-11-24 12:32:24');
/*!40000 ALTER TABLE `users` ENABLE KEYS */;
UNLOCK TABLES;
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;

-- Dump completed
