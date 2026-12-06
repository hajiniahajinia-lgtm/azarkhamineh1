-- مرحله مهمان‌پذیر کردن خرید و سفارش اختصاصی آذر خمینه
-- این فایل فقط ساختار را آماده می‌کند؛ هیچ داده‌ای حذف یا بازنویسی نمی‌شود.
-- پیش از اجرای کد مهمان‌پذیر، این مهاجرت را روی دیتابیس فعال اجرا کنید.
-- MariaDB: از ADD COLUMN IF NOT EXISTS و CREATE INDEX IF NOT EXISTS استفاده می‌شود.

-- تطبیق با dump کامل 2026-12-06:
-- ورود/ثبت‌نام سایت از جدول users انجام می‌شود، اما FK فعلی orders.user_id به users_old اشاره می‌کند.
-- در dump ارسالی، orders و users_old فاقد ردیف هستند؛ پیش از اجرا، preflight زیر را اجرا کنید
-- و فقط در صورت صفر بودن orphaned_order_user_ids ادامه دهید:
-- database/migrations/20261206_guest_checkout_preflight.sql
-- ابتدا FK صحیح به users افزوده می‌شود؛ سپس FK قدیمی حذف می‌شود تا در صورت ناسازگاری، FK فعلی حفظ شود.
ALTER TABLE orders
  ADD CONSTRAINT fk_orders_user
  FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL;

ALTER TABLE orders
  DROP FOREIGN KEY orders_ibfk_1;

-- orders.user_id از قبل در دیتابیس فعال nullable است.
-- هش توکن دسترسی مشتری مهمان؛ مقدار خام توکن هرگز در دیتابیس ذخیره نمی‌شود.
ALTER TABLE orders
  ADD COLUMN IF NOT EXISTS access_token_hash CHAR(64)
    CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL;

CREATE INDEX IF NOT EXISTS idx_orders_access_token_hash
  ON orders (access_token_hash);

-- درخواست ساخت باید هم برای حساب کاربری و هم برای مشتری مهمان قابل ثبت باشد.
ALTER TABLE custom_order_requests
  MODIFY COLUMN user_id INT(11) NULL DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS access_token_hash CHAR(64)
    CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL;

CREATE INDEX IF NOT EXISTS idx_custom_requests_access_token_hash
  ON custom_order_requests (access_token_hash);

-- قرارداد مهمان به درخواست متصل می‌ماند و از همان کلید محرمانه درخواست استفاده می‌کند.
ALTER TABLE custom_order_contracts
  MODIFY COLUMN user_id INT(11) NULL DEFAULT NULL,
  MODIFY COLUMN custom_order_request_id BIGINT(20) UNSIGNED NULL DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS access_token_hash CHAR(64)
    CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL;

CREATE INDEX IF NOT EXISTS idx_custom_contracts_access_token_hash
  ON custom_order_contracts (access_token_hash);

-- خرید مهمان user_id ندارد؛ محدودیت عمومی کد تخفیف همچنان در کد برنامه اعمال می‌شود.
ALTER TABLE discount_redemptions
  MODIFY COLUMN user_id INT(11) NULL DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS guest_phone_hash CHAR(64)
    CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL;

CREATE INDEX IF NOT EXISTS idx_discount_guest_phone
  ON discount_redemptions (discount_code_id, guest_phone_hash);

-- هیچ تغییری در custom_order_contract_versions لازم نیست:
-- این جدول فقط با contract_id به قرارداد متصل است.
