-- نرخ ارز و قیمت پایه دلاری محصولات آذر خمینه
-- اجرا فقط یک‌بار در دیتابیس اصلی

ALTER TABLE products
  ADD COLUMN base_price_usd DECIMAL(15,4) NULL AFTER price;

CREATE TABLE IF NOT EXISTS exchange_rate_settings (
  id TINYINT UNSIGNED NOT NULL PRIMARY KEY,
  rate_irr_per_usd BIGINT UNSIGNED NOT NULL,
  updated_by INT NULL,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS exchange_rate_history (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  old_rate_irr_per_usd BIGINT UNSIGNED NOT NULL,
  new_rate_irr_per_usd BIGINT UNSIGNED NOT NULL,
  changed_by INT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_exchange_rate_history_created_at (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO exchange_rate_settings (id, rate_irr_per_usd, updated_by)
VALUES (1, 2700000, NULL)
ON DUPLICATE KEY UPDATE id = VALUES(id);
