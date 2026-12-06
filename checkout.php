<?php
session_start();
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/payment_maintenance.php';
require_once __DIR__ . '/inventory_movements.php';
require_once __DIR__ . '/customer_access.php';
if (empty($_SESSION['checkout_csrf'])) $_SESSION['checkout_csrf'] = bin2hex(random_bytes(32));
$checkoutCsrf = $_SESSION['checkout_csrf'];
// خرید مهمان بدون ثبت‌نام و ورود مجاز است؛ user_id سفارش مهمان NULL خواهد بود.
expirePendingPaymentOrders($conn);
if (empty($_SESSION['cart']) || !is_array($_SESSION['cart'])) { header('Location: cart.php'); exit; }
$cart = [];
foreach ($_SESSION['cart'] as $id => $qty) {
    $id = filter_var($id, FILTER_VALIDATE_INT);
    $qty = filter_var($qty, FILTER_VALIDATE_INT);
    if ($id && $id > 0 && $qty && $qty > 0) $cart[$id] = min($qty, 999);
}
if (!$cart) { unset($_SESSION['cart'], $_SESSION['checkout_customer']); header('Location: cart.php'); exit; }
$ids = array_keys($cart);
$marks = implode(',', array_fill(0, count($ids), '?'));
$types = str_repeat('i', count($ids));
$stmt = $conn->prepare("SELECT id,name,price,cost_price,stock,type FROM products WHERE id IN ($marks)");
$stmt->bind_param($types, ...$ids);
$stmt->execute();
$res = $stmt->get_result();
$items = []; $total = 0; $stockIssues = 0;
while ($p = $res->fetch_assoc()) {
    $p['quantity'] = $cart[(int)$p['id']];
    $p['stock'] = (int)($p['stock'] ?? 0);
    $p['is_ready'] = ($p['type'] ?? '') === 'ready';
    $p['stock_ok'] = !$p['is_ready'] || $p['quantity'] <= $p['stock'];
    if (!$p['stock_ok']) $stockIssues++;
    $p['subtotal'] = (float)$p['price'] * $p['quantity'];
    $total += $p['subtotal']; $items[] = $p;
}
if (count($items) !== count($cart) || !$items) { http_response_code(400); exit('یکی از محصولات سبد خرید موجود نیست؛ سبد را بررسی کنید.'); }
$error = '';
$submittedCode = strtoupper(trim((string)($_POST['discount_code'] ?? '')));
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($checkoutCsrf, (string)($_POST['csrf_token'] ?? ''))) {
        http_response_code(403); exit('درخواست نامعتبر است؛ صفحه را تازه‌سازی کنید.');
    }
    $name = trim((string)($_POST['customer_name'] ?? ''));
    $phone = trim((string)($_POST['phone'] ?? ''));
    $address = trim((string)($_POST['address'] ?? ''));
    $notes = trim((string)($_POST['notes'] ?? ''));
    if ($name === '' || $phone === '' || $address === '') {
        $error = 'نام، تلفن و نشانی را کامل کنید.';
    } else {
        $user = !empty($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null;
        $guestAccessToken = $user === null ? guestAccessCreateToken() : '';
        $guestAccessHash = $guestAccessToken !== '' ? guestAccessTokenHash($guestAccessToken) : null;
        try {
            $conn->begin_transaction();
            $lock = $conn->prepare("SELECT id,name,price,cost_price,stock,type FROM products WHERE id IN ($marks) ORDER BY id FOR UPDATE");
            $lock->bind_param($types, ...$ids);
            $lock->execute();
            $lockedResult = $lock->get_result();
            $locked = []; $subtotal = 0;
            while ($p = $lockedResult->fetch_assoc()) {
                $pid = (int)$p['id']; $qty = (int)$cart[$pid];
                if (($p['type'] ?? '') === 'ready' && $qty > (int)$p['stock']) {
                    throw new RuntimeException('موجودی محصول «' . $p['name'] . '» برای تعداد درخواستی کافی نیست.');
                }
                $p['quantity'] = $qty;
                $p['subtotal'] = (float)$p['price'] * $qty;
                $subtotal += $p['subtotal'];
                $locked[] = $p;
            }
            if (count($locked) !== count($cart)) throw new RuntimeException('یکی از محصولات دیگر موجود نیست؛ سبد خرید را بررسی کنید.');
            $discount = 0.0; $discountId = 0; $discountCode = null;
            if ($submittedCode !== '') {
                if (!preg_match('/^[A-Z0-9_-]{3,50}$/', $submittedCode)) throw new RuntimeException('فرمت کد تخفیف معتبر نیست.');
                $d = $conn->prepare('SELECT * FROM discount_codes WHERE code=? FOR UPDATE');
                $d->bind_param('s', $submittedCode); $d->execute();
                $discountRow = $d->get_result()->fetch_assoc();
                if (!$discountRow || !(int)$discountRow['is_active']) throw new RuntimeException('کد تخفیف معتبر یا فعال نیست.');
                if ($discountRow['starts_at'] && strtotime($discountRow['starts_at']) > time()) throw new RuntimeException('زمان استفاده از این کد تخفیف هنوز شروع نشده است.');
                if ($discountRow['expires_at'] && strtotime($discountRow['expires_at']) < time()) throw new RuntimeException('اعتبار این کد تخفیف به پایان رسیده است.');
                if ($subtotal < (float)$discountRow['min_subtotal']) throw new RuntimeException('مبلغ خرید به حداقل لازم برای این کد تخفیف نمی‌رسد.');
                $discountId = (int)$discountRow['id'];
                $releaseExpired = $conn->prepare("UPDATE discount_redemptions SET status='released',updated_at=NOW() WHERE discount_code_id=? AND status='reserved' AND expires_at IS NOT NULL AND expires_at<=NOW()");
                $releaseExpired->bind_param('i', $discountId); $releaseExpired->execute();
                $usage = $conn->prepare("SELECT COUNT(*) AS cnt FROM discount_redemptions WHERE discount_code_id=? AND (status='consumed' OR (status='reserved' AND (expires_at IS NULL OR expires_at>NOW())))");
                $usage->bind_param('i', $discountId); $usage->execute();
                $usedCount = (int)$usage->get_result()->fetch_assoc()['cnt'];
                if ($discountRow['usage_limit'] !== null && $usedCount >= (int)$discountRow['usage_limit']) throw new RuntimeException('ظرفیت استفاده از این کد تخفیف تکمیل شده است.');
                if ($user !== null) {
                    $perUser = $conn->prepare("SELECT COUNT(*) AS cnt FROM discount_redemptions WHERE discount_code_id=? AND user_id=? AND (status='consumed' OR (status='reserved' AND (expires_at IS NULL OR expires_at>NOW())))");
                    $perUser->bind_param('ii', $discountId, $user);
                } else {
                    $guestPhoneHash = hash('sha256', preg_replace('/\\s+/', '', $phone));
                    $perUser = $conn->prepare("SELECT COUNT(*) AS cnt FROM discount_redemptions WHERE discount_code_id=? AND guest_phone_hash=? AND (status='consumed' OR (status='reserved' AND (expires_at IS NULL OR expires_at>NOW())))");
                    $perUser->bind_param('is', $discountId, $guestPhoneHash);
                }
                $perUser->execute();
                $userUsed = (int)$perUser->get_result()->fetch_assoc()['cnt'];
                if ($discountRow['per_user_limit'] !== null && $userUsed >= (int)$discountRow['per_user_limit']) throw new RuntimeException('سقف استفاده شما از این کد تخفیف تکمیل شده است.');
                if ($discountRow['discount_type'] === 'percent') {
                    $discount = $subtotal * ((float)$discountRow['discount_value'] / 100);
                } else {
                    $discount = (float)$discountRow['discount_value'];
                }
                if ($discountRow['max_discount'] !== null) $discount = min($discount, (float)$discountRow['max_discount']);
                $discount = min($subtotal, max(0, round($discount, 2)));
                $discountCode = $submittedCode;
            }
            $payable = max(0, round($subtotal - $discount, 2));
            $decrease = $conn->prepare("UPDATE products SET stock = stock - ? WHERE id = ? AND type = 'ready' AND stock >= ?");
            foreach ($locked as $it) {
                if (($it['type'] ?? '') === 'ready') {
                    $pid = (int)$it['id']; $qty = (int)$it['quantity'];
                    $decrease->bind_param('iii', $qty, $pid, $qty);
                    if (!$decrease->execute() || $decrease->affected_rows !== 1) throw new RuntimeException('موجودی یکی از محصولات تغییر کرده است؛ دوباره سبد خرید را بررسی کنید.');
                }
            }
            $first = (int)$locked[0]['id'];
            $qtyTotal = array_sum(array_column($locked, 'quantity'));
            $o = $conn->prepare("INSERT INTO orders(user_id,access_token_hash,product_id,quantity,total_price,customer_name,phone,address,notes,subtotal_amount,discount_amount,discount_code,payment_status,inventory_status,payment_expires_at,status,created_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,'pending','reserved',DATE_ADD(NOW(),INTERVAL 30 MINUTE),'در حال بررسی',NOW())");
            $o->bind_param('isiidssssdds', $user, $guestAccessHash, $first, $qtyTotal, $payable, $name, $phone, $address, $notes, $subtotal, $discount, $discountCode);
            if (!$o->execute()) throw new RuntimeException('ثبت سفارش اصلی ناموفق بود.');
            $orderId = (int)$o->insert_id;
            foreach ($locked as $it) {
                if (($it['type'] ?? '') === 'ready') {
                    $pid = (int)$it['id']; $qty = (int)$it['quantity']; $before = (int)$it['stock'];
                    recordInventoryMovement($conn, $pid, 'order_reservation', -$qty, $before, $before - $qty, $orderId, 'رزرو موجودی برای سفارش', $user);
                }
            }
            // ثبت دفتر تراکنش برای پیگیری؛ تا زمان تنظیم پذیرندگی هیچ درخواست واقعی به بانک ارسال نمی‌شود.
            $idempotencyKey = hash('sha256', random_bytes(32) . ':' . $orderId);
            $payment = $conn->prepare("INSERT INTO payment_transactions(order_id,idempotency_key,amount_toman,status) VALUES(?,?,?,'pending')");
            $payment->bind_param('isd', $orderId, $idempotencyKey, $payable);
            if (!$payment->execute()) throw new RuntimeException('ثبت سابقه تراکنش پرداخت ناموفق بود.');
            $line = $conn->prepare("INSERT INTO order_items(order_id,product_id,quantity,unit_price,unit_cost) VALUES(?,?,?,?,NULLIF(?,''))");
            foreach ($locked as $it) {
                $pid = (int)$it['id']; $qty = (int)$it['quantity']; $unitPrice = (float)$it['price'];
                $unitCost = $it['cost_price'] === null ? '' : (string)$it['cost_price'];
                $line->bind_param('iiids', $orderId, $pid, $qty, $unitPrice, $unitCost);
                if (!$line->execute()) throw new RuntimeException('ثبت اقلام سفارش ناموفق بود.');
            }
            if ($discountId > 0) {
                $guestPhoneHash = $user === null ? hash('sha256', preg_replace('/\\s+/', '', $phone)) : null;
                $redemption = $conn->prepare("INSERT INTO discount_redemptions(discount_code_id,order_id,user_id,guest_phone_hash,discount_amount,status,expires_at) VALUES(?,?,?,?,?,'reserved',DATE_ADD(NOW(),INTERVAL 30 MINUTE))");
                $redemption->bind_param('iiisd', $discountId, $orderId, $user, $guestPhoneHash, $discount);
                if (!$redemption->execute()) throw new RuntimeException('رزرو کد تخفیف انجام نشد.');
            }
            $conn->commit();
            unset($_SESSION['cart'], $_SESSION['checkout_customer']);
            $successUrl = 'order_success.php?id=' . $orderId;
            if ($user === null) $successUrl .= '&access=' . rawurlencode($guestAccessToken);
            header('Location: ' . $successUrl); exit;
        } catch (Throwable $e) {
            $conn->rollback();
            $error = $e instanceof RuntimeException ? $e->getMessage() : 'ثبت سفارش انجام نشد؛ لطفاً دوباره تلاش کنید.';
        }
    }
}
function e($v){return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}
?><!doctype html>
<html lang="fa" dir="rtl">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="theme-color" content="#dceeff">
<title>تکمیل سفارش | آذر خمینه</title>
<style>
:root{--blue:#dceeff;--deep:#24577d;--pink:#ffe6f0;--ink:#263746;--muted:#647586;--line:#d9e2eb}
*{box-sizing:border-box}
body{margin:0;padding:16px;font-family:Tahoma,Arial,sans-serif;direction:rtl;background:var(--blue);color:var(--ink);line-height:1.9}
.wrap{width:min(850px,100%);margin:20px auto}
.top{display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;margin-bottom:14px}
.brand{font-weight:800;color:var(--deep);text-decoration:none}
.top a:last-child{background:#fff;border:1px solid var(--line);border-radius:9px;padding:7px 12px;color:var(--deep);text-decoration:none;font-size:13px}
.card{background:#fff;border:1px solid var(--line);border-radius:17px;padding:22px;box-shadow:0 8px 24px rgba(36,65,90,.10)}
h1{margin:0 0 12px;color:var(--deep);font-size:23px}
.notice{background:#fff7df;border:1px solid #f0dfaa;padding:12px 14px;border-radius:10px;color:#705b26;font-size:13px;margin:12px 0 18px}
.error{background:#fff0f2;border:1px solid #efc5ce;color:#a12e48;padding:11px 13px;border-radius:9px;margin:12px 0}
.table-wrap{overflow-x:auto;border:1px solid var(--line);border-radius:11px}
table{width:100%;min-width:420px;border-collapse:collapse}
th{background:var(--pink);color:#713d55}
td,th{padding:11px 10px;text-align:right;border-bottom:1px solid #e9eef3;font-size:14px}
tr:last-child td{border-bottom:0}
.stock-state{font-size:12px;color:var(--muted);white-space:nowrap}.stock-state.bad{color:#a13c5e;font-weight:bold}
.stock-warning{background:#fff0f2;border:1px solid #efc5ce;color:#a12e48;padding:11px 13px;border-radius:9px;margin:12px 0;font-size:13px}
.summary{background:#f5f9fc;border:1px solid var(--line);border-radius:11px;padding:13px 15px;margin:14px 0 20px}
.summary-line{display:flex;justify-content:space-between;gap:10px;align-items:center}
.summary strong{font-size:19px;color:var(--deep)}
.form-grid{display:grid;grid-template-columns:1fr 1fr;gap:0 14px}
.field{min-width:0}
.field.full{grid-column:1/-1}
label{display:block;font-size:13px;font-weight:bold;margin:10px 0 4px}
input,textarea{width:100%;padding:11px 12px;border:1px solid #cbd7e2;border-radius:9px;font:inherit;background:#fff;color:var(--ink)}
textarea{min-height:90px;resize:vertical}
input:focus,textarea:focus{outline:2px solid #9bc6e3;outline-offset:1px}
.actions{display:flex;gap:10px;flex-wrap:wrap;margin-top:17px}
button,.back{display:inline-flex;align-items:center;justify-content:center;padding:11px 18px;border:0;border-radius:9px;font:inherit;text-decoration:none;cursor:pointer}
button{background:#245f88;color:#fff;font-weight:bold}
button:disabled{background:#aab7c2;cursor:not-allowed}
.back{background:var(--pink);color:#713d55}
.small{font-size:12px;color:var(--muted);margin:14px 0 0}
@media(max-width:560px){body{padding:9px}.wrap{margin:8px auto}.card{padding:13px}h1{font-size:20px}.form-grid{grid-template-columns:1fr}.field.full{grid-column:auto}.actions>*{width:100%}}
</style>
</head>
<body>
<main class="wrap">
<header class="top"><a class="brand" href="index.php">آذر خمینه</a><a href="cart.php">بازگشت به سبد خرید</a></header>
<section class="card">
<h1>تکمیل سفارش</h1>
<div class="notice">پرداخت آنلاین ملت هنوز فعال نشده است. با ثبت این فرم، سفارش با وضعیت «در انتظار پرداخت» ثبت می‌شود و تا زمان اتصال امن درگاه، پرداخت واقعی انجام نخواهد شد. هزینه ارسال نیز فعلاً جداگانه محاسبه می‌شود و در مبلغ زیر لحاظ نشده است.</div>
<?php if($error):?><div class="error"><?=e($error)?></div><?php endif;?>
<?php if($stockIssues > 0):?><div class="stock-warning">موجودی فعلی برای تعداد درخواستی <?=$stockIssues?> محصول کافی نیست. برای اصلاح تعداد به سبد خرید برگردید؛ ثبت سفارش تا اصلاح موجودی غیرفعال است.</div><?php endif;?>
<h2 style="font-size:17px;margin:18px 0 10px">خلاصه سبد خرید</h2>
<div class="table-wrap"><table>
<thead><tr><th>محصول</th><th>تعداد</th><th>وضعیت موجودی</th><th>مبلغ</th></tr></thead>
<tbody><?php foreach($items as $it):?><tr><td><?=e($it['name'])?></td><td><?=$it['quantity']?></td><td><span class="stock-state <?=$it['stock_ok'] ? '' : 'bad'?>"><?=$it['is_ready'] ? ($it['stock'] . ' عدد موجود') : 'قابل سفارش'?></span></td><td><?=number_format($it['subtotal'])?> ریال</td></tr><?php endforeach;?></tbody>
</table></div>
<div class="summary"><div class="summary-line"><span>جمع کالاها (پیش از تخفیف)</span><strong><?=number_format($total)?> ریال</strong></div></div>
<form method="post">
<input type="hidden" name="csrf_token" value="<?=e($checkoutCsrf)?>">
<div class="form-grid">
<div class="field full"><label for="discount_code">کد تخفیف (اختیاری)</label><input id="discount_code" name="discount_code" maxlength="50" value="<?=e($submittedCode)?>" placeholder="کد تخفیف خود را وارد کنید"></div>
<div class="field"><label for="customer_name">نام مشتری</label><input id="customer_name" name="customer_name" required autocomplete="name" value="<?=e($_POST['customer_name']??($_SESSION['checkout_customer']['customer_name']??''))?>"></div>
<div class="field"><label for="phone">شماره تماس</label><input id="phone" name="phone" required inputmode="tel" autocomplete="tel" value="<?=e($_POST['phone']??($_SESSION['checkout_customer']['phone']??''))?>"></div>
<div class="field full"><label for="address">نشانی تحویل</label><textarea id="address" name="address" required autocomplete="street-address"><?=e($_POST['address']??($_SESSION['checkout_customer']['address']??''))?></textarea></div>
<div class="field full"><label for="notes">توضیحات (اختیاری)</label><textarea id="notes" name="notes"><?=e($_POST['notes']??($_SESSION['checkout_customer']['notes']??''))?></textarea></div>
</div>
<div class="actions"><button type="submit" <?=$stockIssues > 0 ? 'disabled aria-disabled="true"' : ''?>>ثبت سفارش و رزرو موجودی</button><a class="back" href="cart.php">ویرایش سبد خرید</a></div>
</form>
<p class="small">مبلغ نهایی و تخفیف معتبر هنگام ثبت سفارش در سرور محاسبه می‌شوند.</p>
</section>
</main>
<script src="assets/js/site-locale.js?v=1"></script>
</body>
</html>