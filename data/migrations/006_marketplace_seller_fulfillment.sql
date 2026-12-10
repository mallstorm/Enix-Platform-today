CREATE TABLE IF NOT EXISTS `{prefix}marketplace_fulfillment_sellers` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `seller_id` INT UNSIGNED NOT NULL,
  `payment_details` TEXT NOT NULL,
  PRIMARY KEY (`id`), UNIQUE KEY `uq_market_fulfillment_seller` (`seller_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS `{prefix}marketplace_fulfillment_payment_notes` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `order_id` INT UNSIGNED NOT NULL,
  `payment_details` TEXT NOT NULL,
  PRIMARY KEY (`id`), UNIQUE KEY `uq_market_fulfillment_notes` (`order_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
