-- مرحله تکمیلی پرداخت: وضعیت رزرو موجودی و انقضای رزرو تخفیف
-- فقط ستون‌ها/جدول‌های لازم را اضافه می‌کند؛ سفارش‌های قدیمی دست‌نخورده می‌مانند.

ALTER TABLE orders
  ADD COLUMN IF NOT EXISTS inventory_status VARCHAR(20) NULL DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS payment_expires_at DATETIME DEFAULT NULL;

ALTER TABLE discount_redemptions
  ADD COLUMN IF NOT EXISTS expires_at DATETIME DEFAULT NULL;

CREATE INDEX IF NOT EXISTS idx_discount_redemptions_expiry
  ON discount_redemptions (status, expires_at);
