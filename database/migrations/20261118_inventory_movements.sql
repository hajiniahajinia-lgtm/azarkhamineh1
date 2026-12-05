-- مرحله پنجم: زیرساخت تاریخچه گردش موجودی کالا
-- پیش از اجرا از پایگاه داده نسخه پشتیبان بگیرید.
-- این مهاجرت فقط جدول جدید می‌سازد و برای هر محصول یک مانده افتتاحیه ثبت می‌کند.
-- هیچ موجودی یا سفارش موجودی تغییر نمی‌کند.

CREATE TABLE IF NOT EXISTS inventory_movements (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  product_id INT(11) NOT NULL,
  movement_type VARCHAR(30) NOT NULL,
  quantity_change INT NOT NULL DEFAULT 0,
  stock_before INT NOT NULL DEFAULT 0,
  stock_after INT NOT NULL DEFAULT 0,
  order_id INT(11) DEFAULT NULL,
  reason VARCHAR(255) NOT NULL,
  changed_by INT(11) DEFAULT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_inventory_product_created (product_id, created_at),
  KEY idx_inventory_order (order_id),
  KEY idx_inventory_type_created (movement_type, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ثبت موجودی فعلی به‌عنوان نقطه شروع تاریخچه؛ اجرای دوباره باعث تکرار آن نمی‌شود.
INSERT INTO inventory_movements
  (product_id, movement_type, quantity_change, stock_before, stock_after, reason, changed_by, created_at)
SELECT p.id, 'opening_balance', p.stock, 0, p.stock,
       'ثبت مانده موجودی هنگام فعال‌سازی تاریخچه', NULL, NOW()
FROM products p
WHERE NOT EXISTS (
  SELECT 1
  FROM inventory_movements m
  WHERE m.product_id = p.id AND m.movement_type = 'opening_balance'
);
