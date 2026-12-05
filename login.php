<?php
// Hardened login: migrate legacy plaintext credentials after successful authentication.
session_start();
require_once __DIR__ . '/db.php';

$error = '';
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function normalizeIranianMobile(string $value): string {
    $value = strtr($value, ['۰'=>'0','۱'=>'1','۲'=>'2','۳'=>'3','۴'=>'4','۵'=>'5','۶'=>'6','۷'=>'7','۸'=>'8','۹'=>'9','٠'=>'0','١'=>'1','٢'=>'2','٣'=>'3','٤'=>'4','٥'=>'5','٦'=>'6','٧'=>'7','٨'=>'8','٩'=>'9']);
    $value = preg_replace('/[\\s\\-()]+/u', '', trim($value));
    if (strpos($value, '+98') === 0) $value = '0' . substr($value, 3);
    elseif (strpos($value, '0098') === 0) $value = '0' . substr($value, 4);
    return $value;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['csrf_token'] ?? '';
    if (!is_string($token) || !hash_equals($_SESSION['csrf_token'], $token)) {
        $error = 'درخواست نامعتبر است. صفحه را تازه‌سازی کنید و دوباره تلاش کنید.';
    } else {
        $identifier = trim((string)($_POST['phone'] ?? ''));
        $mobile = normalizeIranianMobile($identifier);
        $isMobile = (bool)preg_match('/^09[0-9]{9}$/', $mobile);
        $password = (string)($_POST['password'] ?? '');

        if ((!$isMobile && !filter_var($identifier, FILTER_VALIDATE_EMAIL)) || $password === '') {
            $error = 'شماره موبایل یا رمز عبور معتبر نیست.';
        } else {
            // برای حساب‌های قدیمی که هنوز شماره موبایل ثبت نکرده‌اند، ورود با ایمیل قبلی نیز موقتاً حفظ می‌شود.
            $lookup = $isMobile
                ? $conn->prepare('SELECT id, username, password, role FROM users WHERE phone = ? LIMIT 1')
                : $conn->prepare('SELECT id, username, password, role FROM users WHERE email = ? LIMIT 1');
            $stmt = $lookup;
            if (!$stmt) {
                error_log('Login prepare failed: ' . $conn->error);
                $error = 'در حال حاضر ورود امکان‌پذیر نیست. لطفاً بعداً تلاش کنید.';
            } else {
                $loginValue = $isMobile ? $mobile : $identifier;
                $stmt->bind_param('s', $loginValue);
                if (!$stmt->execute()) {
                    error_log('Login execute failed: ' . $stmt->error);
                    $error = 'در حال حاضر ورود امکان‌پذیر نیست. لطفاً بعداً تلاش کنید.';
                } else {
                    $result = $stmt->get_result();
                    $user = $result ? $result->fetch_assoc() : null;
                    if ($user) {
                        $storedPassword = (string)$user['password'];
                        $verified = password_verify($password, $storedPassword);

                        // سازگاری موقت با حساب‌های قدیمی: پس از ورود موفق، رمز خام فوراً هش می‌شود.
                        if (!$verified && hash_equals($storedPassword, $password)) {
                            $newHash = password_hash($password, PASSWORD_DEFAULT);
                            if ($newHash !== false) {
                                $update = $conn->prepare('UPDATE users SET password = ? WHERE id = ?');
                                if ($update) {
                                    $userId = (int)$user['id'];
                                    $update->bind_param('si', $newHash, $userId);
                                    if (!$update->execute()) {
                                        error_log('Legacy password upgrade failed for user ID ' . $userId);
                                    }
                                    $update->close();
                                    $verified = true;
                                }
                            }
                        }

                        if ($verified) {
                            session_regenerate_id(true);
                            $_SESSION['user_id'] = (int)$user['id'];
                            $_SESSION['username'] = $user['username'];
                            $_SESSION['role'] = $user['role'];
                            unset($_SESSION['csrf_token']);

                            $next = (string)($_GET['next'] ?? '');
                            $destination = in_array($next, ['checkout.php', 'favorites.php'], true) ? $next : ($user['role'] === 'admin' ? 'dashboard.php' : 'index.php');
                            header('Location: ' . $destination);
                            exit;
                        }
                    }
                    $error = 'شماره موبایل یا رمز عبور اشتباه است.';
                }
                $stmt->close();
            }
        }
    }
}
$loginNext = in_array((string)($_GET['next'] ?? ''), ['checkout.php', 'favorites.php'], true) ? (string)$_GET['next'] : '';
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>ورود کاربران</title>
<style>
:root{--blue:#dceeff;--deep:#24577d;--pink:#ffe6f0;--ink:#263746;--line:#d9e2eb;--muted:#647586}
*{box-sizing:border-box}
body{margin:0;min-height:100vh;display:flex;flex-direction:column;justify-content:center;padding:16px;font-family:Tahoma,Arial,sans-serif;direction:rtl;background:var(--blue);color:var(--ink);line-height:1.9}
h2{color:var(--deep);margin:0 0 16px}
form{width:100%;max-width:420px;margin:0 auto;background:#fff;padding:22px;border:1px solid var(--line);border-radius:16px;box-shadow:0 8px 24px rgba(36,65,90,.10)}
label{display:block;font-size:13px;font-weight:bold;margin:10px 0 4px}
input{width:100%;min-width:0;padding:12px;border:1px solid #cbd7e2;border-radius:9px;font:inherit;background:#fff;color:var(--ink)}
input:focus{outline:2px solid #9bc6e3;outline-offset:1px}
button{width:100%;margin-top:16px;padding:11px 14px;background:#245f88;color:#fff;border:0;border-radius:9px;font:inherit;font-weight:bold;cursor:pointer}
p.error{width:100%;max-width:420px;margin:0 auto 12px;padding:10px 12px;background:#fff0f2;border:1px solid #efc5ce;border-radius:9px;color:#a12e48}
body>p{margin:14px auto 0}
body>p a{color:var(--deep)}
@media(max-width:420px){body{padding:10px}form{padding:15px}}
</style>
</head>
<body>
<h2 style="text-align:center;">ورود به سایت</h2>
<?php if ($error !== ''): ?><p class="error"><?= e($error) ?></p><?php endif; ?>
<form method="post" action="login.php<?= $loginNext !== '' ? '?next=' . rawurlencode($loginNext) : '' ?>">
    <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
    <label for="phone">شماره موبایل:</label>
    <input id="phone" type="tel" name="phone" inputmode="tel" autocomplete="username" required>
    <label for="password">رمز عبور:</label>
    <input id="password" type="password" name="password" autocomplete="current-password" required>
    <button type="submit">ورود</button>
</form>
<p style="text-align:center;"><a href="register.php">ثبت‌نام کاربر جدید</a></p>
<script src="assets/js/site-locale.js?v=1"></script>
</body>
</html>
