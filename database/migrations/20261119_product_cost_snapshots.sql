-- آذر خمینه: ثبت بهای تمام‌شده محصول و تصویر بهای خرید در لحظه سفارش
-- این دستور را یک بار در phpMyAdmin روی دیتابیس فعال اجرا کنید.
-- ستون‌های جدید NULL هستند تا برای محصولات و سفارش‌های قدیمی بهای ساختگی ثبت نشود.
ALTER TABLE products
  ADD COLUMN cost_price DECIMAL(15,2) NULL DEFAULT NULL AFTER price;

ALTER TABLE order_items
  ADD COLUMN unit_cost DECIMAL(15,2) NULL DEFAULT NULL AFTER unit_price;
