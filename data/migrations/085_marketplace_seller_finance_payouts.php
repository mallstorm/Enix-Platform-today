<?php
// EnixCMS 2.3.24 — Marketplace Seller Center: Finance & Payouts.
// Добавляет таблицы заявок на выплаты и финансового журнала продавца. Таблицы
// не удаляют существующие данные и используются только кабинетом seller finance.
try {
    $db->query("CREATE TABLE IF NOT EXISTS {marketplace_seller_payouts} (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        seller_user_id INT UNSIGNED NOT NULL DEFAULT 0,
        amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
        currency VARCHAR(12) NOT NULL DEFAULT 'RUB',
        status ENUM('pending','approved','processing','paid','rejected','cancelled') NOT NULL DEFAULT 'pending',
        payout_method VARCHAR(80) NOT NULL DEFAULT 'manual',
        payout_details TEXT NULL,
        seller_comment TEXT NULL,
        admin_comment TEXT NULL,
        requested_at DATETIME NOT NULL,
        processed_at DATETIME NULL,
        updated_at DATETIME NULL,
        INDEX idx_seller (seller_user_id),
        INDEX idx_status (status),
        INDEX idx_requested (requested_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
} catch (Throwable $e) {
    // Повторное применение или другой SQL-режим не должны ломать цепочку миграций.
}

try {
    $db->query("CREATE TABLE IF NOT EXISTS {marketplace_seller_ledger} (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        seller_user_id INT UNSIGNED NOT NULL DEFAULT 0,
        order_id INT UNSIGNED NOT NULL DEFAULT 0,
        product_id INT UNSIGNED NOT NULL DEFAULT 0,
        payout_id INT UNSIGNED NOT NULL DEFAULT 0,
        type ENUM('sale','commission','payout','refund','adjustment') NOT NULL DEFAULT 'sale',
        amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
        currency VARCHAR(12) NOT NULL DEFAULT 'RUB',
        status VARCHAR(40) NOT NULL DEFAULT 'posted',
        details TEXT NULL,
        created_at DATETIME NOT NULL,
        INDEX idx_seller (seller_user_id),
        INDEX idx_order (order_id),
        INDEX idx_payout (payout_id),
        INDEX idx_type (type)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
} catch (Throwable $e) {
    // Ledger нужен для следующих этапов и не должен блокировать текущий релиз.
}

return true;
