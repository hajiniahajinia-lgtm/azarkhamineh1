-- مرحله دوم پرداخت و تخفیف آذر خمینه
-- MariaDB 10.0+ / MySQL سازگار با ADD COLUMN IF NOT EXISTS در MariaDB.
-- این مهاجرت را فقط روی پایگاه داده فعال اجرا کنید. هیچ سفارش قدیمی بازنویسی یا حذف نمی‌شود.

ALTER TABLE orders
  ADD COLUMN IF NOT EXISTS payment_status VARCHAR(24) NULL DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS discount_code VARCHAR(50) NULL DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS discount_amount DECIMAL(15,2) NOT NULL DEFAULT 0,
  ADD COLUMN IF NOT EXISTS subtotal_amount DECIMAL(15,2) NULL DEFAULT NULL;

CREATE TABLE IF NOT EXISTS discount_codes (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  code VARCHAR(50) NOT NULL,
  discount_type ENUM('percent','fixed') NOT NULL,
  discount_value DECIMAL(15,2) NOT NULL,
  min_subtotal DECIMAL(15,2) NOT NULL DEFAULT 0,
  max_discount DECIMAL(15,2) DEFAULT NULL,
  usage_limit INT UNSIGNED DEFAULT NULL,
  per_user_limit INT UNSIGNED DEFAULT NULL,
  starts_at DATETIME DEFAULT NULL,
  expires_at DATETIME DEFAULT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_by INT(11) DEFAULT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_discount_codes_code (code),
  KEY idx_discount_codes_active_dates (is_active, starts_at, expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS discount_redemptions (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  discount_code_id BIGINT UNSIGNED NOT NULL,
  order_id INT(11) NOT NULL,
  user_id INT(11) NOT NULL,
  discount_amount DECIMAL(15,2) NOT NULL,
  status ENUM('reserved','consumed','released') NOT NULL DEFAULT 'reserved',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME DEFAULT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_discount_redemption_order (order_id),
  KEY idx_discount_redemption_code_user (discount_code_id, user_id, status),
  KEY idx_discount_redemption_code_status (discount_code_id, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS payment_transactions (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  order_id INT(11) NOT NULL,
  gateway VARCHAR(30) NOT NULL DEFAULT 'mellat',
  idempotency_key CHAR(64) NOT NULL,
  amount_toman DECIMAL(15,2) NOT NULL,
  amount_rial BIGINT UNSIGNED DEFAULT NULL,
  status ENUM('pending','redirected','paid','failed','cancelled','verification_failed') NOT NULL DEFAULT 'pending',
  gateway_token VARCHAR(150) DEFAULT NULL,
  gateway_reference VARCHAR(150) DEFAULT NULL,
  gateway_sale_reference VARCHAR(150) DEFAULT NULL,
  response_code VARCHAR(30) DEFAULT NULL,
  response_message VARCHAR(255) DEFAULT NULL,
  verified_at DATETIME DEFAULT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME DEFAULT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_payment_idempotency (idempotency_key),
  UNIQUE KEY uq_payment_gateway_reference (gateway, gateway_reference),
  KEY idx_payment_order_status (order_id, status),
  KEY idx_payment_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- payment_status سفارش‌های قدیمی NULL باقی می‌ماند؛ یعنی هیچ پرداختی به‌صورت ساختگی برای آنها ثبت نمی‌شود.
-- کد checkout در مرحله بعد هنگام ایجاد سفارش جدید مقدار pending را صریحاً ثبت خواهد کرد.
