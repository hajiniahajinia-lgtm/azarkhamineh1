<?php
session_start();
require_once __DIR__ . '/db.php';
if (($_SESSION['role'] ?? '') !== 'admin') { header('Location: login.php'); exit; }
function e($v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
if (empty($_SESSION['cost_price_csrf'])) $_SESSION['cost_price_csrf'] = bin2hex(random_bytes(32));
$error = ''; $success = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['cost_price_csrf'], (string)($_POST['csrf_token'] ?? ''))) {
        http_response_code(403); exit('درخواست معتبر نیست؛ صفحه را تازه‌سازی کنید.');
    }
    $id = filter_var($_POST['product_id'] ?? null, FILTER_VALIDATE_INT);
    $raw = trim((string)($_POST['cost_price'] ?? ''));
    if (!$id || $id < 1) $error = 'محصول انتخاب‌شده معتبر نیست.';
    elseif ($raw !== '' && (!is_numeric($raw) || !is_finite((float)$raw) || (float)$raw < 0 || (float)$raw > 999999999999.99)) $error = 'بهای تمام‌شده باید عددی معتبر و غیرمنفی باشد.';
    else {
        $stmt = $conn->prepare("UPDATE products SET cost_price = NULLIF(?, '') WHERE id=?");
        if (!$stmt) { http_response_code(500); exit('آماده‌سازی ذخیره بهای تمام‌شده ناموفق بود.'); }
        $stmt->bind_param('si', $raw, $id);
        if ($stmt->execute() && $stmt->affected_rows >= 0) $success = 'بهای تمام‌شده محصول ذخیره شد. سفارش‌های قبلی تغییر نمی‌کنند.';
        else $error = 'ذخیره بهای تمام‌شده انجام نشد.';
        $stmt->close();
    }
}
$result = $conn->query("SELECT id,sku,name,type,price,cost_price FROM products ORDER BY type,name");
if (!$result) {
    error_log('admin_cost_prices query failed: '.$conn->error);
    http_response_code(500); exit('ساختار بهای تمام‌شده هنوز آماده نیست. ابتدا دستور SQL مهاجرت را اجرا کنید.');
}
?>
<!doctype html>
<html lang="fa" dir="rtl"><head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>بهای تمام‌شده محصولات | آذر خمینه</title>
<style>
*{box-sizing:border-box}body{margin:0;padding:12px;background:#dceeff;color:#26384a;font-family:Tahoma,sans-serif;line-height:1.8}
.wrap{max-width:1100px;margin:14px auto;background:#ffe6f0;border:1px solid #e8c3d2;border-radius:14px;padding:18px}
h2{color:#75445b;margin-top:0}.top{display:flex;gap:8px;flex-wrap:wrap;margin-bottom:14px}
a,.save{display:inline-block;padding:9px 12px;border-radius:8px;background:#527fa4;color:white;text-decoration:none;border:0;font:inherit}
.save{background:#087f75;cursor:pointer}.notice,.alert{padding:10px 12px;border-radius:8px;margin:10px 0}.notice{background:#fff8df;color:#695523}.success{background:#e4f5e8;color:#145c2b}.error{background:#ffe5e5;color:#8a1717}
.table-wrap{overflow-x:auto}table{width:100%;border-collapse:collapse;background:#fffafd;min-width:720px}
th,td{padding:9px;border:1px solid #ead7df;text-align:center}th{background:#e9bcd0;color:#56394a}
input{width:150px;max-width:100%;padding:8px;border:1px solid #d8b9c8;border-radius:7px;font:inherit}
form.inline{display:flex;gap:7px;justify-content:center;align-items:center}
small{color:#65515b}
@media(max-width:550px){.wrap{padding:12px;margin:4px auto}h2{font-size:19px}}
</style></head><body><main class="wrap">
<div class="top"><a href="admin_inventory.php">گردش موجودی</a><a href="admin_report.php">گزارش‌های مدیریتی</a><a href="dashboard.php">داشبورد</a></div>
<h2>ثبت بهای تمام‌شده محصولات</h2>
<div class="notice">بهای تمام‌شده هر محصول را به ریال وارد کنید. این مقدار برای سفارش‌های جدید در لحظه ثبت سفارش ذخیره می‌شود؛ سفارش‌های قدیمی به‌صورت خودکار حدس زده یا بازنویسی نمی‌شوند. خالی گذاشتن فیلد یعنی بهای محصول هنوز مشخص نیست.</div>
<?php if($success!==''): ?><div class="alert success" role="status"><?=e($success)?></div><?php endif; ?>
<?php if($error!==''): ?><div class="alert error" role="alert"><?=e($error)?></div><?php endif; ?>
<div class="table-wrap"><table><tr><th>محصول</th><th>نوع</th><th>قیمت فروش (ریال)</th><th>بهای تمام‌شده (ریال)</th><th>ذخیره</th></tr>
<?php while($p=$result->fetch_assoc()): ?>
<tr><td><?=e($p['name'])?><br><small><?=e($p['sku'])?></small></td><td><?=($p['type']==='ready'?'آماده ارسال':'قابل سفارش')?></td><td><?=number_format((float)$p['price'])?></td><td>
<form class="inline" method="post"><input type="hidden" name="csrf_token" value="<?=e($_SESSION['cost_price_csrf'])?>"><input type="hidden" name="product_id" value="<?=(int)$p['id']?>"><input type="number" name="cost_price" min="0" step="0.01" inputmode="decimal" placeholder="نامشخص" value="<?= $p['cost_price']===null?'':e($p['cost_price']) ?>"><button class="save" type="submit">ذخیره</button></form>
</td><td><small><?= $p['cost_price']===null?'ثبت نشده':'ثبت شده' ?></small></td></tr>
<?php endwhile; ?>
<?php if($result->num_rows===0): ?><tr><td colspan="5">محصولی ثبت نشده است.</td></tr><?php endif; ?>
</table></div></main><script src="assets/js/site-locale.js?v=1"></script>
</body></html>
