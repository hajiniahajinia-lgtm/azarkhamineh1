<?php
session_start();
require_once __DIR__ . '/db.php';
if (empty($_SESSION['cart_csrf'])) $_SESSION['cart_csrf'] = bin2hex(random_bytes(32));
$csrf = $_SESSION['cart_csrf'];
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['remove'])) {
    if (!hash_equals($csrf, (string)($_POST['csrf_token'] ?? ''))) { http_response_code(403); exit('درخواست نامعتبر است؛ صفحه را تازه‌سازی کنید.'); }
    $id = (int)$_POST['remove'];
    if ($id > 0 && isset($_SESSION['cart'][$id])) unset($_SESSION['cart'][$id]);
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_qty'])) {
    if (!hash_equals($csrf, (string)($_POST['csrf_token'] ?? ''))) { http_response_code(403); exit('درخواست نامعتبر است؛ صفحه را تازه‌سازی کنید.'); }
    foreach (($_POST['qty'] ?? []) as $id => $q) {
        $id = (int)$id; $q = (int)$q;
        if ($id > 0 && isset($_SESSION['cart'][$id])) {
            if ($q < 1) {
                unset($_SESSION['cart'][$id]);
                continue;
            }
            $check = $conn->prepare("SELECT stock, type FROM products WHERE id = ? LIMIT 1");
            $check->bind_param('i', $id);
            $check->execute();
            $currentProduct = $check->get_result()->fetch_assoc();
            if (!$currentProduct) {
                continue;
            }
            $newQuantity = min($q, 999);
            if (($currentProduct['type'] ?? '') === 'ready') {
                $newQuantity = min($newQuantity, max(1, (int)($currentProduct['stock'] ?? 0)));
            }
            $_SESSION['cart'][$id] = $newQuantity;
        }
    }
}
$ids = [];
foreach (($_SESSION['cart'] ?? []) as $id => $q) {
    $id = (int)$id;
    if ($id > 0 && (int)$q > 0) $ids[$id] = min((int)$q, 999);
}
$items = []; $total = 0; $missingCount = 0; $missingIds = []; $stockWarnings = 0;
if ($ids) {
    $keys = array_keys($ids); $marks = implode(',', array_fill(0, count($keys), '?'));
    $stmt = $conn->prepare("SELECT id,name,price,stock,type FROM products WHERE id IN ($marks)");
    $types = str_repeat('i', count($keys)); $stmt->bind_param($types, ...$keys); $stmt->execute();
    $result = $stmt->get_result();
    while ($p = $result->fetch_assoc()) {
        $p['quantity'] = $ids[(int)$p['id']];
        $p['stock'] = (int)($p['stock'] ?? 0);
        $p['is_ready'] = ($p['type'] ?? '') === 'ready';
        $p['stock_ok'] = !$p['is_ready'] || $p['quantity'] <= $p['stock'];
        if (!$p['stock_ok']) $stockWarnings++;
        $p['subtotal'] = (float)$p['price'] * $p['quantity'];
        $total += $p['subtotal']; $items[] = $p;
    }
    $missingIds = array_values(array_diff(array_keys($ids), array_map(static fn($item) => (int)$item['id'], $items)));
    $missingCount = count($missingIds);
}
function e($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
?>
<!doctype html>
<html lang="fa" dir="rtl">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="theme-color" content="#dceeff">
<title>سبد خرید | آذر خمینه</title>
<style>
:root{--blue:#dceeff;--deep:#24577d;--pink:#ffe6f0;--ink:#263746;--muted:#647586;--line:#d9e2eb;--shadow:0 8px 24px rgba(36,65,90,.10)}
*{box-sizing:border-box}body{margin:0;padding:16px;font-family:Tahoma,Arial,sans-serif;direction:rtl;background:var(--blue);color:var(--ink);line-height:1.9}
.page{width:min(850px,100%);margin:22px auto}.header{display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap;margin-bottom:14px}
.brand{font-weight:800;color:var(--deep);text-decoration:none}.header a:last-child{background:#fff;border:1px solid var(--line);border-radius:9px;padding:7px 12px;text-decoration:none;color:var(--deep);font-size:13px}
.card{background:#fff;border:1px solid var(--line);border-radius:17px;padding:22px;box-shadow:var(--shadow)}h1{font-size:23px;color:var(--deep);margin:0 0 14px}
.notice{background:#f0f7fc;border:1px solid #d8e8f4;border-radius:10px;padding:10px 13px;margin:12px 0;color:#476276;font-size:13px}
.warning{background:#fff5e7;border:1px solid #f0d6a8;color:#80551d;border-radius:10px;padding:10px 13px;margin:12px 0;font-size:13px}
.table-wrap{width:100%;overflow-x:auto;border:1px solid var(--line);border-radius:11px}table{width:100%;border-collapse:collapse;min-width:650px}
th{background:var(--pink);color:#713d55;font-weight:700}td,th{padding:11px 9px;border-bottom:1px solid #e8edf2;text-align:center;font-size:14px}tr:last-child td{border-bottom:0}
input[type=number]{width:76px;padding:8px;border:1px solid #cbd7e2;border-radius:8px;font:inherit;text-align:center}
button,.btn{padding:9px 13px;border:0;border-radius:9px;font:inherit;cursor:pointer;text-decoration:none;display:inline-flex;align-items:center;justify-content:center}
.update{background:#eaf3fb;color:#24577d}.remove{background:#fff0f3;color:#a13c5e}.product-name{color:#24577d;text-decoration:none;font-weight:bold}.product-name:hover{text-decoration:underline}
.stock-note{display:block;font-size:11px;color:var(--muted);white-space:nowrap}.stock-bad{color:#a13c5e;font-weight:bold}
.total{display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;margin:18px 0;padding:14px;background:#f7fafd;border:1px solid var(--line);border-radius:11px}
.total strong{font-size:19px;color:var(--deep)}.actions{display:flex;gap:9px;flex-wrap:wrap;margin-top:14px}
.empty{text-align:center;padding:30px 12px;background:#f8fbfe;border:1px dashed #b8ccdc;border-radius:12px;color:var(--muted)}.empty a{display:inline-block;margin-top:12px;color:var(--deep)}
.primary{background:#245f88;color:#fff;padding:11px 20px}
@media(max-width:520px){body{padding:9px}.page{margin:8px auto}.card{padding:13px}h1{font-size:20px}.total{align-items:flex-start;flex-direction:column}.actions>*{flex:1}}
</style></head>
<body><main class="page">
<header class="header"><a class="brand" href="index.php">آذر خمینه</a><a href="index.php">ادامه خرید</a></header>
<section class="card"><h1>🛒 سبد خرید شما</h1>
<?php if (isset($_GET['added'])): ?><div class="notice">محصول به سبد خرید اضافه شد.</div><?php endif; ?>
<?php if ($missingCount > 0): ?><div class="warning"><?=$missingCount?> محصول از سبد دیگر در فروشگاه موجود نیست. می‌توانید هرکدام را از اینجا حذف کنید:</div><?php foreach ($missingIds as $missingId): ?><form method="post" class="actions"><input type="hidden" name="csrf_token" value="<?=e($csrf)?>"><button class="remove" type="submit" name="remove" value="<?=(int)$missingId?>">حذف محصول ناموجود از سبد</button></form><?php endforeach; ?><?php endif; ?>
<?php if ($stockWarnings > 0): ?><div class="warning">تعداد درخواستی برای <?=$stockWarnings?> محصول آماده از موجودی فعلی بیشتر است. تعداد را اصلاح کنید تا بتوانید ادامه دهید.</div><?php endif; ?>
<?php if ($items): ?>
<form method="post"><input type="hidden" name="csrf_token" value="<?=e($csrf)?>">
<div class="table-wrap"><table><thead><tr><th>محصول</th><th>قیمت واحد</th><th>موجودی</th><th>تعداد</th><th>جمع</th><th>حذف</th></tr></thead><tbody>
<?php foreach ($items as $it): ?><tr>
<td><a class="product-name" href="product_detail.php?id=<?=(int)$it['id']?>"><?=e($it['name'])?></a></td>
<td><?=number_format($it['price'])?> ریال</td>
<td><?php if ($it['is_ready']): ?><span class="stock-note <?=$it['stock_ok'] ? '' : 'stock-bad'?>"><?=$it['stock']?> عدد</span><?php else: ?><span class="stock-note">قابل سفارش</span><?php endif; ?></td>
<td><input type="number" min="1" max="<?=$it['is_ready'] ? max(1, $it['stock']) : 999?>" name="qty[<?=$it['id']?>]" value="<?=$it['quantity']?>" aria-label="تعداد <?=e($it['name'])?>"></td>
<td><?=number_format($it['subtotal'])?> ریال</td>
<td><button class="remove" type="submit" name="remove" value="<?=$it['id']?>" onclick="return confirm('این محصول از سبد حذف شود؟')">حذف</button></td>
</tr><?php endforeach; ?>
</tbody></table></div>
<div class="actions"><button class="update" name="update_qty" value="1">به‌روزرسانی تعداد</button></div>
<div class="total"><span>مجموع کالاها</span><strong><?=number_format($total)?> ریال</strong></div>
<?php if ($missingCount === 0 && $stockWarnings === 0): ?><div class="actions"><a class="btn primary" href="checkout.php">ادامه و تکمیل سفارش</a></div><?php else: ?><div class="warning">ابتدا وضعیت موجودی و اقلام سبد را اصلاح کنید؛ سپس تکمیل سفارش فعال می‌شود.</div><?php endif; ?>
</form>
<?php else: ?><div class="empty">سبد خرید شما خالی است.<br><a href="index.php">مشاهده محصولات فروشگاه</a></div><?php endif; ?>
<div class="notice">برای ثبت نهایی سفارش، ورود به حساب کاربری لازم است. هزینه ارسال در حال حاضر جداگانه محاسبه می‌شود و در مبلغ پرداخت وارد نشده است.</div>
</section></main><script src="assets/js/site-locale.js?v=1"></script>
</body></html>