-- افزودن شماره تماس اختصاصی برای هر محصول
-- این مهاجرت فقط ستون جدید اضافه می‌کند و اطلاعات محصولات قبلی را تغییر نمی‌دهد.
SET @seller_phone_column_exists = (
  SELECT COUNT(*)
  FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'products'
    AND COLUMN_NAME = 'seller_phone'
);
SET @seller_phone_ddl = IF(
  @seller_phone_column_exists = 0,
  'ALTER TABLE products ADD COLUMN seller_phone VARCHAR(20) NULL DEFAULT NULL',
  'SELECT 1'
);
PREPARE seller_phone_stmt FROM @seller_phone_ddl;
EXECUTE seller_phone_stmt;
DEALLOCATE PREPARE seller_phone_stmt;
