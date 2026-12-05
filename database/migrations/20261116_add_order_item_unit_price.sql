-- آذر خمینه: ثبت قیمت واحد کالا در لحظه ثبت سفارش
-- این دستور را فقط یک بار در phpMyAdmin و روی دیتابیس فعال اجرا کنید.
-- داده‌های قبلی حفظ می‌شوند؛ unit_price سفارش‌های قدیمی NULL باقی می‌ماند
-- چون قیمت تاریخی آن‌ها در ساختار قبلی ذخیره نشده است.
ALTER TABLE order_items
  ADD COLUMN unit_price DECIMAL(15,2) NULL AFTER quantity;
