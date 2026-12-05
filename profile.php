<?php
session_start();
require_once __DIR__ . '/db.php';

if (empty($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$userId = (int)$_SESSION['user_id'];
$message = '';
$messageType = 'success';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

function e($value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function normalizeIranianMobile(string $value): string {
    $value = strtr($value, ['۰'=>'0','۱'=>'1','۲'=>'2','۳'=>'3','۴'=>'4','۵'=>'5','۶'=>'6','۷'=>'7','۸'=>'8','۹'=>'9','٠'=>'0','١'=>'1','٢'=>'2','٣'=>'3','٤'=>'4','٥'=>'5','٦'=>'6','٧'=>'7','٨'=>'8','٩'=>'9']);
    $value = preg_replace('/[\\s\\-()]+/u', '', trim($value));
    if (strpos($value, '+98') === 0) $value = '0' . substr($value, 3);
    elseif (strpos($value, '0098') === 0) $value = '0' . substr($value, 4);
    return $value;
}

function paymentLabel($status): string {
    $labels = [
        'pending' => 'در انتظار پرداخت',
        'paid' => 'پرداخت‌شده',
        'failed' => 'پرداخت ناموفق',
        'cancelled' => 'لغوشده',
        'expired' => 'منقضی‌شده',
        'refunded' => 'بازپرداخت‌شده'
    ];
    $key = strtolower(trim((string)$status));
    return $labels[$key] ?? ($key !== '' ? (string)$status : 'قدیمی/نامشخص');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_phone'])) {
    $token = (string)($_POST['csrf_token'] ?? '');
    $phone = normalizeIranianMobile((string)($_POST['phone'] ?? ''));
    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        $message = 'درخواست معتبر نیست. صفحه را تازه‌سازی کنید.';
        $messageType = 'error';
    } elseif (!preg_match('/^09[0-9]{9}$/', $phone)) {
        $message = 'شماره موبایل باید ۱۱ رقم و با ۰۹ شروع شود.';
        $messageType = 'error';
    } else {
        $checkPhone = $conn->prepare('SELECT id FROM users WHERE phone = ? AND id <> ? LIMIT 1');
        if (!$checkPhone) {
            error_log('Profile phone lookup prepare failed: ' . $conn->error);
            $message = 'برای ثبت شماره موبایل، به‌روزرسانی پایگاه داده لازم است.';
            $messageType = 'error';
        } else {
            $checkPhone->bind_param('si', $phone, $userId);
            if (!$checkPhone->execute()) {
                $message = 'بررسی شماره موبایل انجام نشد.';
                $messageType = 'error';
            } else {
                $checkPhone->store_result();
                if ($checkPhone->num_rows > 0) {
                    $message = 'این شماره موبایل قبلاً برای حساب دیگری ثبت شده است.';
                    $messageType = 'error';
                } else {
                    $savePhone = $conn->prepare('UPDATE users SET phone = ? WHERE id = ?');
                    if (!$savePhone) {
                        $message = 'ذخیره شماره موبایل انجام نشد.';
                        $messageType = 'error';
                    } else {
                        $savePhone->bind_param('si', $phone, $userId);
                        if ($savePhone->execute()) $message = 'شماره موبایل با موفقیت ذخیره شد.';
                        else { $message = 'ذخیره شماره موبایل انجام نشد.'; $messageType = 'error'; }
                        $savePhone->close();
                    }
                }
            }
            $checkPhone->close();
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['change_password'])) {
    $token = (string)($_POST['csrf_token'] ?? '');
    $current = (string)($_POST['current_password'] ?? '');
    $new = (string)($_POST['new_password'] ?? '');
    $confirm = (string)($_POST['confirm_password'] ?? '');

    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        $message = 'درخواست معتبر نیست. صفحه را تازه‌سازی کنید.';
        $messageType = 'error';
    } elseif ($new === '' || strlen($new) < 8) {
        $message = 'رمز جدید باید حداقل ۸ نویسه داشته باشد.';
        $messageType = 'error';
    } elseif ($new !== $confirm) {
        $message = 'رمز جدید با تکرار آن یکسان نیست.';
        $messageType = 'error';
    } else {
        $check = $conn->prepare('SELECT password FROM users WHERE id = ? LIMIT 1');
        if (!$check) {
            error_log('Profile password lookup prepare failed: ' . $conn->error);
            $message = 'در حال حاضر امکان بررسی رمز وجود ندارد.';
            $messageType = 'error';
        } else {
            $check->bind_param('i', $userId);
            $check->execute();
            $row = $check->get_result()->fetch_assoc();
            $check->close();

            $stored = (string)($row['password'] ?? '');
            $verified = $row && password_verify($current, $stored);
            // پشتیبانی موقت از حساب قدیمی تا زمان مهاجرت رمز در ورود بعدی.
            if ($row && !$verified && hash_equals($stored, $current)) {
                $verified = true;
            }

            if (!$verified) {
                $message = 'رمز فعلی اشتباه است.';
                $messageType = 'error';
            } else {
                $hash = password_hash($new, PASSWORD_DEFAULT);
                $update = $conn->prepare('UPDATE users SET password = ? WHERE id = ?');
                if (!$update) {
                    error_log('Profile password update prepare failed: ' . $conn->error);
                    $message = 'ذخیره رمز جدید انجام نشد.';
                    $messageType = 'error';
                } else {
                    $update->bind_param('si', $hash, $userId);
                    if ($update->execute()) {
                        $message = 'رمز عبور با موفقیت تغییر کرد.';
                    } else {
                        $message = 'خطا در ذخیره رمز جدید.';
                        $messageType = 'error';
                        error_log('Profile password update failed: ' . $update->error);
                    }
                    $update->close();
                }
            }
        }
    }
}

$contractCount = 0;
$contractCountStmt = $conn->prepare('SELECT COUNT(*) AS total FROM custom_order_contracts WHERE user_id = ?');
if ($contractCountStmt) {
    $contractCountStmt->bind_param('i', $userId);
    if ($contractCountStmt->execute()) {
        $contractCountRow = $contractCountStmt->get_result()->fetch_assoc();
        $contractCount = (int)($contractCountRow['total'] ?? 0);
    }
    $contractCountStmt->close();
}

$userStmt = $conn->prepare('SELECT username, email, phone FROM users WHERE id = ? LIMIT 1');
if (!$userStmt) {
    // تا پیش از اجرای مهاجرت شماره موبایل، پروفایل حساب‌های قدیمی همچنان قابل مشاهده می‌ماند.
    $userStmt = $conn->prepare('SELECT username, email, NULL AS phone FROM users WHERE id = ? LIMIT 1');
}
if (!$userStmt) {
    error_log('Profile user lookup prepare failed: ' . $conn->error);
    http_response_code(500);
    exit('خطا در دریافت اطلاعات حساب کاربری.');
}
$userStmt->bind_param('i', $userId);
$userStmt->execute();
$user = $userStmt->get_result()->fetch_assoc();
$userStmt->close();

if (!$user) {
    session_unset();
    session_destroy();
    header('Location: login.php');
    exit;
}

$orderStmt = $conn->prepare('SELECT id, total_price, status, payment_status, created_at FROM orders WHERE user_id = ? ORDER BY id DESC');
if (!$orderStmt) {
    error_log('Profile orders lookup prepare failed: ' . $conn->error);
    $orders = false;
} else {
    $orderStmt->bind_param('i', $userId);
    $orderStmt->execute();
    $orders = $orderStmt->get_result();
}
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>پروفایل کاربری | آذر خمینه</title>
<style>
*{box-sizing:border-box}body{font-family:Tahoma,Arial,sans-serif;background:#dceeff;direction:rtl;padding:14px;margin:0;color:#263746;line-height:1.9}.box{background:#fff;width:100%;max-width:850px;margin:14px auto 18px;padding:20px;border:1px solid #d9e2eb;border-radius:15px;box-shadow:0 8px 24px rgba(36,65,90,.10)}.box:nth-of-type(2){background:#ffe6f0;border-color:#f3cadb}h2{margin:0 0 12px;font-size:21px;color:#24577d}.box:nth-of-type(2) h2{color:#713d55}input,button{width:100%;padding:11px;margin-top:10px;border-radius:9px;border:1px solid #cbd7e2;font:inherit}input{background:#fff;color:#263746}button{background:#245f88;color:white;border:0;cursor:pointer;font-weight:bold}.msg{padding:11px;border-radius:8px}.success{background:#e5f7e9;color:#145c2b}.error{background:#ffe7e7;color:#941d1d}.logout{background:#a83c58;display:inline-block;padding:9px 14px;color:white;text-decoration:none;border-radius:8px;margin-top:10px}table{width:100%;border-collapse:collapse;margin-top:16px;min-width:650px}.track-link{display:inline-block;padding:7px 10px;background:#527fa4;color:#fff;text-decoration:none;border-radius:7px;white-space:nowrap}.contract-card{background:#ffe6f0!important;border:2px solid #e8b8cc!important}.contract-action{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;background:#fff;padding:14px;border-radius:12px;text-decoration:none;color:#713d55;font-weight:bold;border:1px solid #e8b8cc}.contract-action .count{background:#713d55;color:#fff;border-radius:20px;padding:3px 12px;font-size:14px}th,td{padding:11px;border-bottom:1px solid #e5edf4;text-align:center}th{background:#ffe6f0;color:#713d55}.table-wrap{overflow-x:auto;border:1px solid #d9e2eb;border-radius:10px}.box p{overflow-wrap:anywhere}@media(max-width:520px){body{padding:8px}.box{padding:14px;margin:9px auto 13px}h2{font-size:19px}th,td{padding:8px;font-size:13px}}
</style>
</head>
<body>
<div class="box">
<h2>مشخصات کاربری</h2>
<p>نام کاربری: <?= e($user['username']) ?></p>
<p>شماره موبایل: <?= e($user['phone'] ?? '') ?: 'ثبت نشده' ?></p>
<?php if (!empty($user['email'])): ?><p>ایمیل قدیمی حساب: <?= e($user['email']) ?></p><?php endif; ?>
<?php if ($message !== ''): ?><p class="msg <?= e($messageType) ?>"><?= e($message) ?></p><?php endif; ?>
<form method="post" action="profile.php">
<input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
<input type="tel" name="phone" inputmode="tel" autocomplete="tel" maxlength="16" placeholder="شماره موبایل 09123456789" value="<?= e($user['phone'] ?? '') ?>" required>
<button type="submit" name="save_phone" value="1">ذخیره شماره موبایل</button>
</form>
<p><a class="track-link" href="favorites.php">❤️ علاقه‌مندی‌های من</a></p>
<a class="logout" href="logout.php">خروج از حساب</a>
</div>

<div class="box contract-card">
<h2>📄 قراردادهای من</h2>
<p>قراردادهای مربوط به سفارش‌های ساخت اختصاصی خود را از این بخش مشاهده و بررسی کنید.</p>
<a class="contract-action" href="contracts.php"><span>مشاهده و مدیریت قراردادهای من</span><span class="count"><?= number_format($contractCount) ?> قرارداد</span></a>
</div>

<div class="box">
<h2>تغییر رمز عبور</h2>
<?php if ($message !== ''): ?><p class="msg <?= e($messageType) ?>"><?= e($message) ?></p><?php endif; ?>
<form method="post" action="profile.php">
<input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
<input type="password" name="current_password" placeholder="رمز فعلی" autocomplete="current-password" required>
<input type="password" name="new_password" placeholder="رمز جدید (حداقل ۸ نویسه)" autocomplete="new-password" minlength="8" required>
<input type="password" name="confirm_password" placeholder="تکرار رمز جدید" autocomplete="new-password" minlength="8" required>
<button type="submit" name="change_password" value="1">تغییر رمز عبور</button>
</form>
</div>

<div class="box">
<h2>سفارش‌های من</h2>
<p><a class="track-link" href="custom_order_request.php">ثبت و پیگیری درخواست ساخت اختصاصی</a></p>
<div class="table-wrap">
<table>
<thead><tr><th>شماره سفارش</th><th>مبلغ کل</th><th>وضعیت سفارش</th><th>پرداخت</th><th>تاریخ ثبت</th><th>پیگیری</th></tr></thead>
<tbody>
<?php if ($orders && $orders->num_rows > 0): ?>
<?php while ($order = $orders->fetch_assoc()): ?>
<tr>
<td><?= (int)$order['id'] ?></td>
<td><?= number_format((float)$order['total_price']) ?> ریال</td>
<td><?= e($order['status']) ?></td>
<td><?= e(paymentLabel($order['payment_status'] ?? '')) ?></td>
<td><?= e($order['created_at']) ?></td>
<td><a class="track-link" href="order_tracking.php?id=<?= (int)$order['id'] ?>">پیگیری سفارش</a></td>
</tr>
<?php endwhile; ?>
<?php else: ?>
<tr><td colspan="6">هنوز سفارشی ثبت نشده است.</td></tr>
<?php endif; ?>
</tbody>
</table>
</div>
</div>
<script src="assets/js/site-locale.js?v=1"></script>
</body>
</html>
<?php
if (isset($orderStmt) && $orderStmt instanceof mysqli_stmt) {
    $orderStmt->close();
}
?>
