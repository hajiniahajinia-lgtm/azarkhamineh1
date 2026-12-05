-- مرحله سوم تکمیلی: تبدیل پیش‌فاکتور پذیرفته‌شده به سفارش
-- سفارش‌های قبلی تغییر داده نمی‌شوند؛ فقط امکان ثبت سفارش سفارشی بدون محصول کاتالوگی فراهم می‌شود.

ALTER TABLE custom_order_requests
  ADD COLUMN IF NOT EXISTS customer_name VARCHAR(255) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS customer_phone VARCHAR(50) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS customer_address TEXT DEFAULT NULL;

ALTER TABLE orders
  MODIFY COLUMN product_id INT(11) NULL,
  ADD COLUMN IF NOT EXISTS custom_order_request_id BIGINT UNSIGNED DEFAULT NULL;

ALTER TABLE order_items
  MODIFY COLUMN product_id INT(11) NULL;
