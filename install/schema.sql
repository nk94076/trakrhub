-- Adzvio database schema (fresh install). Generated 2026-11-30.
SET NAMES utf8mb4;
CREATE TABLE IF NOT EXISTS `account_settings` (
  `user_id` int(11) NOT NULL,
  `k` varchar(40) NOT NULL,
  `v` text DEFAULT NULL,
  PRIMARY KEY (`user_id`,`k`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
CREATE TABLE IF NOT EXISTS `advertisers` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(150) NOT NULL,
  `company` varchar(150) DEFAULT NULL,
  `email` varchar(150) DEFAULT NULL,
  `website` varchar(255) DEFAULT NULL,
  `manager_id` int(11) DEFAULT NULL,
  `status` varchar(20) NOT NULL DEFAULT 'active',
  `notes` text DEFAULT NULL,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
CREATE TABLE IF NOT EXISTS `campaign_access` (
  `campaign_id` int(11) NOT NULL,
  `pub_id` int(11) NOT NULL,
  `status` varchar(20) NOT NULL DEFAULT 'pending',
  `message` text DEFAULT NULL,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`campaign_id`,`pub_id`),
  KEY `k_pub` (`pub_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
CREATE TABLE IF NOT EXISTS `campaigns` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) DEFAULT NULL,
  `campaign_name` varchar(255) DEFAULT NULL,
  `description` text DEFAULT NULL,
  `main_url` text DEFAULT NULL,
  `safe_url` text NOT NULL,
  `google_pixel` text DEFAULT NULL,
  `facebook_pixel` text DEFAULT NULL,
  `blocked_params` text DEFAULT NULL,
  `note` text DEFAULT NULL,
  `category` varchar(100) DEFAULT NULL,
  `kpi` text DEFAULT NULL,
  `terms_conditions` text DEFAULT NULL,
  `require_tnc` tinyint(4) NOT NULL DEFAULT 0,
  `devices` varchar(100) NOT NULL DEFAULT 'all',
  `os` varchar(100) NOT NULL DEFAULT 'all',
  `redirect_type` varchar(20) NOT NULL DEFAULT '302',
  `custom_url` text DEFAULT NULL,
  `gclid_param` varchar(50) DEFAULT NULL,
  `status` enum('active','pending','paused') NOT NULL DEFAULT 'pending',
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `objective` varchar(20) NOT NULL DEFAULT 'conversions',
  `advertiser_id` int(11) DEFAULT NULL,
  `preview_url` text DEFAULT NULL,
  `tracking_method` varchar(10) NOT NULL DEFAULT 's2s',
  `visibility` varchar(12) NOT NULL DEFAULT 'public',
  `revenue_type` varchar(10) NOT NULL DEFAULT 'fixed',
  `currency` varchar(8) NOT NULL DEFAULT 'INR',
  `revenue` decimal(12,2) NOT NULL DEFAULT 0.00,
  `payout` decimal(12,2) NOT NULL DEFAULT 0.00,
  `goal_name` varchar(80) NOT NULL DEFAULT 'Default',
  `geo_coverage` varchar(255) DEFAULT NULL,
  `allowed_channels` varchar(255) DEFAULT NULL,
  `external_offer_id` varchar(100) DEFAULT NULL,
  `app_name` varchar(150) DEFAULT NULL,
  `conversion_flow` text DEFAULT NULL,
  `unique_click_hours` int(11) NOT NULL DEFAULT 168,
  `hold_days` int(11) NOT NULL DEFAULT 0,
  `hold_status` varchar(10) NOT NULL DEFAULT 'approved',
  `start_at` datetime DEFAULT NULL,
  `end_at` datetime DEFAULT NULL,
  `fallback_url` text DEFAULT NULL,
  `network_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
CREATE TABLE IF NOT EXISTS `caps` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `campaign_id` int(11) NOT NULL,
  `pub_id` int(11) DEFAULT NULL,
  `metric` varchar(12) NOT NULL DEFAULT 'conversions',
  `period` varchar(10) NOT NULL DEFAULT 'daily',
  `cap_value` decimal(14,2) NOT NULL DEFAULT 0.00,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `k_camp` (`campaign_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
CREATE TABLE IF NOT EXISTS `click_logs` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `campaign_id` int(11) DEFAULT NULL,
  `user_id` int(11) DEFAULT NULL,
  `ip_address` text DEFAULT NULL,
  `user_agent` text DEFAULT NULL,
  `referrer` text DEFAULT NULL,
  `language` text DEFAULT NULL,
  `gclid` text DEFAULT NULL,
  `fbclid` text DEFAULT NULL,
  `utm_source` text DEFAULT NULL,
  `utm_medium` text DEFAULT NULL,
  `utm_campaign` text DEFAULT NULL,
  `utm_term` text DEFAULT NULL,
  `utm_content` text DEFAULT NULL,
  `session_id` text DEFAULT NULL,
  `click_id` text DEFAULT NULL,
  `campaign_code` text DEFAULT NULL,
  `custom_event` text DEFAULT NULL,
  `timestamp` datetime DEFAULT NULL,
  `browser` text DEFAULT NULL,
  `os` text DEFAULT NULL,
  `device_type` text DEFAULT NULL,
  `location` text DEFAULT NULL,
  `is_bot` int(11) DEFAULT NULL,
  `is_real` int(11) DEFAULT NULL,
  `pub_id` int(11) DEFAULT NULL,
  `source` varchar(150) DEFAULT NULL,
  `p1` varchar(255) DEFAULT NULL,
  `p2` varchar(255) DEFAULT NULL,
  `p3` varchar(255) DEFAULT NULL,
  `p4` varchar(255) DEFAULT NULL,
  `p5` varchar(255) DEFAULT NULL,
  `is_unique` tinyint(1) NOT NULL DEFAULT 1,
  `reject_reason` varchar(40) DEFAULT NULL,
  `smart_link_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `k_pub` (`pub_id`),
  KEY `k_camp_time` (`campaign_id`,`timestamp`),
  KEY `k_ip_time` (`ip_address`(45),`timestamp`),
  KEY `k_gclid` (`gclid`(64))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
CREATE TABLE IF NOT EXISTS `conversions` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `click_log_id` int(11) DEFAULT NULL,
  `campaign_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `payout` decimal(12,2) NOT NULL DEFAULT 0.00,
  `revenue` decimal(12,2) NOT NULL DEFAULT 0.00,
  `sale_amount` decimal(12,2) NOT NULL DEFAULT 0.00,
  `currency` varchar(8) NOT NULL DEFAULT 'INR',
  `txn_id` varchar(120) DEFAULT NULL,
  `status` varchar(20) NOT NULL DEFAULT 'approved',
  `ip` varchar(45) DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `pub_id` int(11) DEFAULT NULL,
  `pub_payout` decimal(12,2) NOT NULL DEFAULT 0.00,
  `goal` varchar(80) DEFAULT NULL,
  `note` varchar(255) DEFAULT NULL,
  `method` varchar(10) NOT NULL DEFAULT 's2s',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_txn` (`campaign_id`,`txn_id`),
  KEY `k_click` (`click_log_id`),
  KEY `k_user_time` (`user_id`,`created_at`),
  KEY `k_camp_time` (`campaign_id`,`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
CREATE TABLE IF NOT EXISTS `coupons` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `campaign_id` int(11) NOT NULL,
  `code` varchar(60) NOT NULL,
  `pub_id` int(11) DEFAULT NULL,
  `description` varchar(255) DEFAULT NULL,
  `status` varchar(10) NOT NULL DEFAULT 'active',
  `starts_at` date DEFAULT NULL,
  `ends_at` date DEFAULT NULL,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_code` (`campaign_id`,`code`),
  KEY `k_pub` (`pub_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
CREATE TABLE IF NOT EXISTS `creatives` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `campaign_id` int(11) NOT NULL,
  `type` varchar(10) NOT NULL DEFAULT 'image',
  `name` varchar(150) NOT NULL,
  `file` varchar(255) DEFAULT NULL,
  `width` int(11) DEFAULT NULL,
  `height` int(11) DEFAULT NULL,
  `body` text DEFAULT NULL,
  `status` varchar(10) NOT NULL DEFAULT 'active',
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `k_camp` (`campaign_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
CREATE TABLE IF NOT EXISTS `dashboard_widgets` (
  `user_id` int(11) NOT NULL,
  `widget` varchar(40) NOT NULL,
  `position` int(11) NOT NULL DEFAULT 0,
  `enabled` tinyint(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (`user_id`,`widget`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
CREATE TABLE IF NOT EXISTS `invoice_items` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `invoice_id` int(11) NOT NULL,
  `description` varchar(255) NOT NULL,
  `qty` decimal(14,2) NOT NULL DEFAULT 1.00,
  `rate` decimal(14,4) NOT NULL DEFAULT 0.0000,
  `amount` decimal(14,2) NOT NULL DEFAULT 0.00,
  PRIMARY KEY (`id`),
  KEY `k_inv` (`invoice_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
CREATE TABLE IF NOT EXISTS `invoices` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `party_type` varchar(12) NOT NULL,
  `party_id` int(11) NOT NULL,
  `number` varchar(30) NOT NULL,
  `period_from` date NOT NULL,
  `period_to` date NOT NULL,
  `currency` varchar(8) NOT NULL DEFAULT 'INR',
  `subtotal` decimal(14,2) NOT NULL DEFAULT 0.00,
  `tax_pct` decimal(5,2) NOT NULL DEFAULT 0.00,
  `tax` decimal(14,2) NOT NULL DEFAULT 0.00,
  `total` decimal(14,2) NOT NULL DEFAULT 0.00,
  `status` varchar(10) NOT NULL DEFAULT 'draft',
  `notes` text DEFAULT NULL,
  `issued_at` date NOT NULL,
  `due_at` date DEFAULT NULL,
  `paid_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `k_user` (`user_id`),
  KEY `k_party` (`party_type`,`party_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
CREATE TABLE IF NOT EXISTS `network_connections` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `type` varchar(12) NOT NULL,
  `name` varchar(120) NOT NULL,
  `api_url` varchar(255) DEFAULT NULL,
  `api_key` text DEFAULT NULL,
  `affiliate_id` varchar(80) DEFAULT NULL,
  `extra` text DEFAULT NULL,
  `advertiser_id` int(11) DEFAULT NULL,
  `last_sync` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `k_user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
CREATE TABLE IF NOT EXISTS `postback_logs` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `direction` varchar(4) NOT NULL,
  `conversion_id` int(11) DEFAULT NULL,
  `campaign_id` int(11) DEFAULT NULL,
  `pub_id` int(11) DEFAULT NULL,
  `url` text DEFAULT NULL,
  `http_code` int(11) DEFAULT NULL,
  `response` varchar(500) DEFAULT NULL,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `k_time` (`created_at`),
  KEY `k_pub` (`pub_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
CREATE TABLE IF NOT EXISTS `postback_tokens` (
  `user_id` int(11) NOT NULL,
  `token` char(32) NOT NULL,
  PRIMARY KEY (`user_id`),
  UNIQUE KEY `token` (`token`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
CREATE TABLE IF NOT EXISTS `publisher_settings` (
  `user_id` int(11) NOT NULL,
  `postback_url` text DEFAULT NULL,
  `postback_status` varchar(20) NOT NULL DEFAULT 'approved',
  `traffic_source` varchar(255) DEFAULT NULL,
  `manager_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
CREATE TABLE IF NOT EXISTS `smart_link_offers` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `smart_link_id` int(11) NOT NULL,
  `campaign_id` int(11) NOT NULL,
  `weight` int(11) NOT NULL DEFAULT 1,
  `countries` varchar(255) DEFAULT NULL,
  `devices` varchar(20) NOT NULL DEFAULT 'all',
  PRIMARY KEY (`id`),
  KEY `k_sl` (`smart_link_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
CREATE TABLE IF NOT EXISTS `smart_links` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `name` varchar(150) NOT NULL,
  `token` varchar(16) NOT NULL,
  `fallback_url` text DEFAULT NULL,
  `status` varchar(10) NOT NULL DEFAULT 'active',
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `token` (`token`),
  KEY `k_user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
CREATE TABLE IF NOT EXISTS `users` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(100) DEFAULT NULL,
  `username` varchar(100) DEFAULT NULL,
  `email` varchar(150) DEFAULT NULL,
  `password` varchar(255) DEFAULT NULL,
  `phone` varchar(30) DEFAULT NULL,
  `address` text DEFAULT NULL,
  `city` varchar(50) DEFAULT NULL,
  `postal_code` varchar(20) DEFAULT NULL,
  `company_name` varchar(100) DEFAULT NULL,
  `position` varchar(50) DEFAULT NULL,
  `role` varchar(20) DEFAULT 'client',
  `status` tinyint(4) DEFAULT 1,
  `about_me` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `plan` varchar(20) NOT NULL DEFAULT 'free',
  `plan_until` date DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;


