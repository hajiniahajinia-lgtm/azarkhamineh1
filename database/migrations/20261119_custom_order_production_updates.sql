-- مراحل ساخت سفارش اختصاصی؛ فقط جدول جدید ایجاد می‌شود و داده‌های قبلی تغییر نمی‌کنند.
CREATE TABLE IF NOT EXISTS custom_order_production_updates (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  order_id INT NOT NULL,
  stage VARCHAR(40) NOT NULL,
  note TEXT DEFAULT NULL,
  changed_by INT DEFAULT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_custom_production_order (order_id, created_at, id),
  KEY idx_custom_production_stage (stage)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
