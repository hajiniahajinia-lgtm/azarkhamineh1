<?php
session_start();
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/inventory_movements.php';

if (($_SESSION['role'] ?? '') !== 'admin') {
    header('Location: login.php');
    exit;
}
function e($value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}
if (empty($_SESSION['stock_adjustment_csrf'])) {
    $_SESSION['stock_adjustment_csrf'] = bin2hex(random_bytes(32));
}
$error = '';
$success = '';
$selectedId = (int)($_POST['product_id'] ?? $_GET['product_id'] ?? 0);
$newStockValue = (string)($_POST['new_stock'] ?? '');
$reasonValue = (string)($_POST['reason'] ?? '');

if (!empty($_SESSION['stock_adjustment_flash'])) {
    $success = (string)$_SESSION['stock_adjustment_flash'];
    unset($_SESSION['stock_adjustment_flash']);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['stock_adjustment_csrf'], (string)($_POST['csrf_token'] ?? ''))) {
        http_response_code(403);
        exit('درخواست معتبر نیست؛ صفحه را تازه‌سازی کنید.');
    }
    $productId = filter_var($_POST['product_id'] ?? null, FILTER_VALIDATE_INT);
    $newStock = filter_var($_POST['new_stock'] ?? null, FILTER_VALIDATE_INT);
    $reason = trim((string)($_POST['reason'] ?? ''));

    if ($productId === false || $productId === null || $productId < 1) {
        $error = 'لطفاً محصول معتبری انتخاب کنید.';
    } elseif ($newStock === false || $newStock === null || $newStock < 0 || $newStock > 100000000) {
        $error = 'موجودی جدید باید عدد صحیح بین صفر تا صد میلیون باشد.';
    } elseif ($reason === '' || strlen($reason) > 255) {
        $error = 'علت اصلاح موجودی را وارد کنید (حداکثر ۲۵۵ نویسه).';
    } else {
        try {
            if (!$conn->begin_transaction()) throw new RuntimeException('شروع عملیات اصلاح موجودی ممکن نشد.');
            $lock = $conn->prepare("SELECT id,name,sku,stock FROM products WHERE id=? AND type='ready' LIMIT 1 FOR UPDATE");
            if (!$lock) throw new RuntimeException('آماده‌سازی دریافت محصول ناموفق بود.');
            $lock->bind_param('i', $productId);
            if (!$lock->execute()) throw new RuntimeException('دریافت اطلاعات محصول ناموفق بود.');
            $product = $lock->get_result()->fetch_assoc();
            $lock->close();
            if (!$product) throw new RuntimeException('محصول آماده‌ارسال پیدا نشد.');
            $before = (int)$product['stock'];
            $change = $newStock - $before;
            if ($change === 0) {
                $conn->commit();
                $_SESSION['stock_adjustment_flash'] = 'موجودی محصول تغییری نکرد؛ مقدار واردشده با موجودی فعلی برابر بود.';
            } else {
                $update = $conn->prepare("UPDATE products SET stock=? WHERE id=? AND type='ready'");
                if (!$update) throw new RuntimeException('آماده‌سازی به‌روزرسانی موجودی ناموفق بود.');
                $update->bind_param('ii', $newStock, $productId);
                if (!$update->execute() || $update->affected_rows !== 1) throw new RuntimeException('به‌روزرسانی موجودی انجام نشد.');
                $update->close();
                recordInventoryMovement(
                    $conn,
                    $productId,
                    'manual_adjustment',
                    $change,
                    $before,
                    $newStock,
                    null,
                    $reason,
                    (int)($_SESSION['user_id'] ?? 0)
                );
                if (!$conn->commit()) throw new RuntimeException('ثبت نهایی اصلاح موجودی ناموفق بود.');
                $_SESSION['stock_adjustment_flash'] = 'موجودی «' . $product['name'] . '» با موفقیت اصلاح و در تاریخچه ثبت شد.';
            }
            $_SESSION['stock_adjustment_csrf'] = bin2hex(random_bytes(32));
            header('Location: admin_stock_adjustment.php');
            exit;
        } catch (Throwable $ex) {
            $conn->rollback();
            $error = $ex instanceof RuntimeException ? $ex->getMessage() : 'اصلاح موجودی با خطای غیرمنتظره روبه‌رو شد.';
            error_log('admin_stock_adjustment: ' . $ex->getMessage());
        }
    }
}

$products = $conn->query("SELECT id,name,sku,stock FROM products WHERE type='ready' ORDER BY name ASC");
if (!$products) {
    http_response_code(500);
    exit('دریافت فهرست محصولات ناموفق بود.');
}
?>
<!doctype html>
<html lang="fa" dir="rtl">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>اصلاح موجودی محصولات | آذر خمینه</title>
<style>
*{box-sizing:border-box}
body{margin:0;padding:14px;background:#dceeff;color:#25364a;font-family:Tahoma,sans-serif;line-height:1.8}
.wrap{width:100%;max-width:760px;margin:18px auto;background:#ffe6f0;border:1px solid #e8c3d2;border-radius:14px;padding:20px;box-shadow:0 3px 12px #36516b12}
h2{margin-top:0;color:#75445b}
nav{display:flex;gap:9px;flex-wrap:wrap;margin-bottom:18px}
a,button{display:inline-block;padding:10px 15px;border:0;border-radius:8px;background:#527fa4;color:#fff;text-decoration:none;font:inherit;cursor:pointer}
button{background:#087f75}
label{display:block;margin:13px 0 5px;font-weight:bold}
input,select,textarea{width:100%;padding:11px;border:1px solid #d9b7c6;border-radius:8px;background:#fffafd;font:inherit}
.hint{font-size:13px;color:#65515b}
.alert{padding:11px;border-radius:8px;margin:12px 0}
.success{background:#e4f5e8;color:#145c2b}
.error{background:#ffe5e5;color:#8a1717}
.actions{display:flex;gap:9px;flex-wrap:wrap;margin-top:18px}
@media(max-width:520px){body{padding:7px}.wrap{padding:14px;margin:5px auto}h2{font-size:19px}}
</style>
</head>
<body>
<main class="wrap">
<nav><a href="admin_inventory.php">بازگشت به گردش موجودی</a><a href="dashboard.php">داشبورد</a></nav>
<h2>اصلاح موجودی محصولات آماده ارسال</h2>
<p class="hint">موجودی جدید را وارد کنید. اختلاف مقدار قبلی و جدید به‌صورت خودکار در تاریخچه گردش موجودی ثبت می‌شود. این عملیات فقط موجودی محصولات آماده ارسال را تغییر می‌دهد و سفارش‌ها را دست‌کاری نمی‌کند.</p>
<?php if ($success !== ''): ?><div class="alert success" role="status"><?=e($success)?></div><?php endif; ?>
<?php if ($error !== ''): ?><div class="alert error" role="alert"><?=e($error)?></div><?php endif; ?>
<form method="post">
<input type="hidden" name="csrf_token" value="<?=e($_SESSION['stock_adjustment_csrf'])?>">
<label for="product_id">محصول</label>
<select id="product_id" name="product_id" required>
<option value="">انتخاب محصول</option>
<?php while($p=$products->fetch_assoc()): ?>
<option value="<?= (int)$p['id'] ?>" <?= $selectedId===(int)$p['id']?'selected':'' ?>><?=e($p['name'])?> — <?=e($p['sku'])?> (موجودی فعلی: <?=number_format((int)$p['stock'])?>)</option>
<?php endwhile; ?>
</select>
<label for="new_stock">موجودی جدید</label>
<input id="new_stock" type="number" name="new_stock" min="0" max="100000000" step="1" required value="<?=e($newStockValue)?>" inputmode="numeric">
<label for="reason">علت اصلاح موجودی</label>
<textarea id="reason" name="reason" rows="3" maxlength="255" required><?=e($reasonValue)?></textarea>
<div class="actions"><button type="submit">ثبت اصلاح موجودی</button></div>
</form>
</main>
<script src="assets/js/site-locale.js?v=1"></script>
</body>
</html>
