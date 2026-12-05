<?php
session_start();
require_once __DIR__ . '/db.php';

if (($_SESSION['role'] ?? '') !== 'admin') {
    header('Location: login.php');
    exit;
}

function e($value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

$orderId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$orderId && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $orderId = filter_input(INPUT_POST, 'order_id', FILTER_VALIDATE_INT);
}
if (!$orderId || $orderId < 1) {
    http_response_code(400);
    exit('شناسه سفارش نامعتبر است.');
}

if (empty($_SESSION['edit_order_csrf'])) {
    $_SESSION['edit_order_csrf'] = bin2hex(random_bytes(32));
}
$csrf = $_SESSION['edit_order_csrf'];
$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($csrf, (string)($_POST['csrf_token'] ?? ''))) {
        http_response_code(403);
        exit('درخواست نامعتبر است؛ صفحه را تازه‌سازی کنید.');
    }

    $customerName = trim((string)($_POST['customer_name'] ?? ''));
    $phone = trim((string)($_POST['phone'] ?? ''));
    $address = trim((string)($_POST['address'] ?? ''));
    $notes = trim((string)($_POST['notes'] ?? ''));

    if ($customerName === '' || $phone === '' || $address === '') {
        $error = 'نام مشتری، تلفن و نشانی الزامی هستند.';
    } elseif (mb_strlen($customerName) > 190 || mb_strlen($phone) > 50 || mb_strlen($address) > 5000 || mb_strlen($notes) > 5000) {
        $error = 'یکی از اطلاعات واردشده بیش از حد طولانی است.';
    } else {
        try {
            $conn->begin_transaction();
            $lock = $conn->prepare('SELECT id FROM orders WHERE id=? FOR UPDATE');
            $lock->bind_param('i', $orderId);
            $lock->execute();
            if (!$lock->get_result()->fetch_assoc()) {
                throw new RuntimeException('سفارش پیدا نشد.');
            }

            // Only customer/contact notes are editable here.
            // Product lines, quantities, prices, totals, status and inventory remain unchanged.
            $update = $conn->prepare('UPDATE orders SET customer_name=?, phone=?, address=?, notes=? WHERE id=?');
            $update->bind_param('ssssi', $customerName, $phone, $address, $notes, $orderId);
            if (!$update->execute()) {
                throw new RuntimeException('ذخیره اطلاعات سفارش انجام نشد.');
            }
            $conn->commit();
            $success = 'اطلاعات مشتری و نشانی سفارش ذخیره شد.';
        } catch (Throwable $ex) {
            $conn->rollback();
            $error = $ex instanceof RuntimeException ? $ex->getMessage() : 'خطا در ذخیره اطلاعات.';
        }
    }
}

$stmt = $conn->prepare('SELECT id, customer_name, phone, address, notes, status, total_price FROM orders WHERE id=?');
$stmt->bind_param('i', $orderId);
$stmt->execute();
$order = $stmt->get_result()->fetch_assoc();
if (!$order) {
    http_response_code(404);
    exit('سفارش پیدا نشد.');
}
?>
<!doctype html>
<html lang="fa" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>ویرایش اطلاعات سفارش #<?= (int)$orderId ?></title>
<style>
body{font-family:tahoma,sans-serif;background:#f5f5f5;padding:16px;color:#292929}
.box{max-width:620px;margin:20px auto;background:#fff;padding:20px;border-radius:9px}
label{display:block;margin-top:13px}input,textarea{box-sizing:border-box;width:100%;padding:11px;margin-top:6px;border:1px solid #ccc;border-radius:5px;font:inherit}
button,.link{display:inline-block;margin-top:16px;padding:10px 16px;border:0;border-radius:5px;background:#087f75;color:white;text-decoration:none;font:inherit}
.notice{padding:10px;background:#eef7ee;border-radius:5px}.error{padding:10px;background:#fff0f0;border-radius:5px}
small{color:#666;line-height:1.9}
</style>
</head>
<body>
<main class="box">
<a href="order_detail.php?id=<?= (int)$orderId ?>">بازگشت به جزئیات سفارش</a>
<h2>ویرایش اطلاعات سفارش #<?= (int)$orderId ?></h2>
<p><small>این صفحه فقط اطلاعات مشتری، تلفن، نشانی و توضیحات را تغییر می‌دهد. محصولات، تعداد، قیمت، مبلغ کل، وضعیت سفارش و موجودی کالا تغییر نمی‌کنند.</small></p>
<?php if ($success): ?><p class="notice"><?= e($success) ?></p><?php endif; ?>
<?php if ($error): ?><p class="error"><?= e($error) ?></p><?php endif; ?>
<p>وضعیت فعلی: <?= e($order['status']) ?> | مبلغ ثبت‌شده: <?= number_format((float)$order['total_price']) ?> تومان</p>
<form method="post">
<input type="hidden" name="order_id" value="<?= (int)$orderId ?>">
<input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
<label>نام مشتری</label>
<input name="customer_name" maxlength="190" required value="<?= e($order['customer_name']) ?>">
<label>شماره تلفن</label>
<input name="phone" maxlength="50" required value="<?= e($order['phone']) ?>">
<label>نشانی</label>
<textarea name="address" rows="4" maxlength="5000" required><?= e($order['address']) ?></textarea>
<label>توضیحات</label>
<textarea name="notes" rows="4" maxlength="5000"><?= e($order['notes']) ?></textarea>
<button type="submit">ذخیره اطلاعات مشتری</button>
</form>
</main>
<script src="assets/js/site-locale.js?v=1"></script>
</body>
</html>
