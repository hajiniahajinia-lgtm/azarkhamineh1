-- بررسی فقط‌خواندنی پیش از مهاجرت مهمان‌پذیری
-- سازگار با ساختار dump کامل phpMyAdmin مورخ 2026-12-06
-- این فایل هیچ تغییری در داده یا ساختار ایجاد نمی‌کند.
--
-- نتیجه orphaned_order_user_ids باید صفر باشد.
-- اگر مقدار غیرصفر بود، مهاجرت اصلی را اجرا نکنید؛ ابتدا ارتباط سفارش‌های قدیمی
-- با جدول users و users_old باید بررسی و تعیین تکلیف شود.

SELECT COUNT(*) AS orphaned_order_user_ids
FROM orders AS o
LEFT JOIN users AS u ON u.id = o.user_id
WHERE o.user_id IS NOT NULL
  AND u.id IS NULL;

-- شمارش وضعیت فعلی برای ثبت در گزارش پیش از مهاجرت
SELECT
  (SELECT COUNT(*) FROM orders) AS total_orders,
  (SELECT COUNT(*) FROM users) AS active_users,
  (SELECT COUNT(*) FROM users_old) AS legacy_users,
  (SELECT COUNT(*) FROM custom_order_requests) AS custom_requests,
  (SELECT COUNT(*) FROM custom_order_contracts) AS custom_contracts,
  (SELECT COUNT(*) FROM discount_redemptions) AS discount_redemptions;
