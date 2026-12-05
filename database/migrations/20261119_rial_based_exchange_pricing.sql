-- تغییر مبنای قیمت‌گذاری محصولات به ریال
-- مقدار قبلی base_price_usd طبق توضیح مدیر، مبلغی بوده که به ریال وارد شده است.
-- برای حفظ همان مبلغ، آن را به قیمت پایه ریالی منتقل و نرخ فعلی را نرخ مبنا می‌کنیم.

ALTER TABLE products
  ADD COLUMN base_price_irr DECIMAL(15,2) NULL AFTER price,
  ADD COLUMN base_price_rate_irr_per_usd BIGINT UNSIGNED NULL AFTER base_price_irr;

UPDATE products p
JOIN exchange_rate_settings r ON r.id = 1
SET
  p.base_price_irr = CASE
    WHEN p.base_price_usd IS NOT NULL THEN p.base_price_usd
    ELSE p.price
  END,
  p.base_price_rate_irr_per_usd = r.rate_irr_per_usd
WHERE p.base_price_irr IS NULL;

-- قیمت فعلی را به همان مبلغ ریالی واردشده برمی‌گردانیم.
UPDATE products
SET price = base_price_irr
WHERE base_price_irr IS NOT NULL;
