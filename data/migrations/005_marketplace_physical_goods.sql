CREATE TABLE IF NOT EXISTS `{prefix}marketplace_fulfillment_products` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `product_id` INT UNSIGNED NOT NULL,
  `stock_quantity` INT UNSIGNED NOT NULL DEFAULT 0,
  `shipping_mode` VARCHAR(12) NOT NULL,
  `shipping_price` DECIMAL(12,2) NOT NULL DEFAULT 0,
  `pickup_address` VARCHAR(500) NOT NULL DEFAULT '',
  `physical_delivery_label` VARCHAR(180) NOT NULL DEFAULT '',
  `physical_unit` VARCHAR(80) NOT NULL DEFAULT '',
  PRIMARY KEY (`id`), UNIQUE KEY `uq_market_fulfillment_product` (`product_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `{prefix}marketplace_fulfillment_orders` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `order_id` INT UNSIGNED NOT NULL,
  `seller_id` INT UNSIGNED NOT NULL,
  `method` VARCHAR(12) NOT NULL,
  `fulfillment_status` VARCHAR(24) NOT NULL,
  `subtotal` DECIMAL(12,2) NOT NULL,
  `shipping_amount` DECIMAL(12,2) NOT NULL,
  `total` DECIMAL(12,2) NOT NULL,
  `currency` VARCHAR(12) NOT NULL,
  `recipient_name` VARCHAR(150) NOT NULL,
  `recipient_phone` VARCHAR(40) NOT NULL,
  `delivery_address` VARCHAR(500) NOT NULL DEFAULT '',
  `pickup_address` VARCHAR(500) NOT NULL DEFAULT '',
  `buyer_note` VARCHAR(500) NOT NULL DEFAULT '',
  `tracking_code` VARCHAR(100) NOT NULL DEFAULT '',
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  `reservation_expires_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`), UNIQUE KEY `uq_market_fulfillment_order` (`order_id`),
  KEY `idx_market_fulfillment_seller` (`seller_id`), KEY `idx_market_fulfillment_expiry` (`fulfillment_status`,`reservation_expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `{prefix}marketplace_fulfillment_lines` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `order_id` INT UNSIGNED NOT NULL,
  `product_id` INT UNSIGNED NOT NULL,
  `quantity` INT UNSIGNED NOT NULL,
  `unit_price` DECIMAL(12,2) NOT NULL,
  `physical_unit` VARCHAR(80) NOT NULL DEFAULT '',
  PRIMARY KEY (`id`), UNIQUE KEY `uq_market_fulfillment_line` (`order_id`,`product_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
