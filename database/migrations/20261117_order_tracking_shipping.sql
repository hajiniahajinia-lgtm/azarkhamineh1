-- مرحله اول: پیگیری سفارش و اطلاعات ارسال
-- این اسکریپت را فقط یک‌بار روی پایگاه داده فعال if0_43442206_azarkhamineh اجرا کنید.
-- قبل از اجرا از پایگاه داده نسخه پشتیبان بگیرید.
-- این تغییرات فقط ستون‌ها و جدول جدید اضافه می‌کنند و سفارش‌های قبلی را حذف/بازنویسی نمی‌کنند.

ALTER TABLE orders
  ADD COLUMN shipping_status VARCHAR(40) NOT NULL DEFAULT 'در انتظار آماده‌سازی',
  ADD COLUMN shipping_method VARCHAR(80) DEFAULT NULL,
  ADD COLUMN shipping_cost DECIMAL(15,2) NOT NULL DEFAULT 0,
  ADD COLUMN shipping_carrier VARCHAR(120) DEFAULT NULL,
  ADD COLUMN tracking_code VARCHAR(120) DEFAULT NULL,
  ADD COLUMN shipped_at DATETIME DEFAULT NULL,
  ADD COLUMN delivered_at DATETIME DEFAULT NULL;

CREATE TABLE IF NOT EXISTS order_status_history (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  order_id INT(11) NOT NULL,
  event_type VARCHAR(30) NOT NULL,
  old_value VARCHAR(255) DEFAULT NULL,
  new_value VARCHAR(255) DEFAULT NULL,
  note TEXT DEFAULT NULL,
  changed_by INT(11) DEFAULT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_order_status_history_order_created (order_id, created_at),
  KEY idx_order_status_history_changed_by (changed_by)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ثبت وضعیت اولیه برای سفارش‌های قبلی، بدون تغییر وضعیت یا سایر اطلاعات آنها.
INSERT INTO order_status_history (order_id, event_type, old_value, new_value, note, changed_by, created_at)
SELECT o.id, 'shipping', NULL, o.shipping_status, 'ثبت اولیه وضعیت ارسال برای سازگاری با سامانه پیگیری', NULL, NOW()
FROM orders o
WHERE NOT EXISTS (
  SELECT 1 FROM order_status_history h
  WHERE h.order_id = o.id AND h.event_type = 'shipping'
);
