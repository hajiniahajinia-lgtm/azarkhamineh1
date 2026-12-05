<?php
// New registrations always store a password hash and validate CSRF tokens.
session_start();
require_once __DIR__ . '/db.php';

$error = '';
$success = '';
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
        $username = trim((string)($_POST['username'] ?? ''));
        $phone = normalizeIranianMobile((string)($_POST['phone'] ?? ''));
        $password = (string)($_POST['password'] ?? '');

        if ($username === '' || strlen($username) > 50) {
            $error = 'نام کاربری الزامی است و نباید بیشتر از ۵۰ نویسه باشد.';
        } elseif (!preg_match('/^09[0-9]{9}$/', $phone)) {
            $error = 'شماره موبایل باید ۱۱ رقم و با ۰۹ شروع شود.';
        } elseif ($password === '' || strlen($password) > 72) {
            $error = 'رمز عبور باید وارد شود و حداکثر ۷۲ بایت باشد.';
        } else {
            $check = $conn->prepare('SELECT id FROM users WHERE phone = ? LIMIT 1');
            if (!$check) {
                error_log('Registration lookup prepare failed: ' . $conn->error);
                $error = 'در حال حاضر ثبت‌نام امکان‌پذیر نیست. لطفاً بعداً تلاش کنید.';
            } else {
                $check->bind_param('s', $phone);
                if (!$check->execute()) {
                    error_log('Registration lookup failed: ' . $check->error);
                    $error = 'در حال حاضر ثبت‌نام امکان‌پذیر نیست. لطفاً بعداً تلاش کنید.';
                } else {
                    $check->store_result();
                    if ($check->num_rows > 0) {
                        $error = 'این شماره موبایل قبلاً ثبت شده است.';
                    } else {
                        $hash = password_hash($password, PASSWORD_DEFAULT);
                        if ($hash === false) {
                            $error = 'ساخت رمز امن ناموفق بود. دوباره تلاش کنید.';
                        } else {
                            $role = 'user';
                            $insert = $conn->prepare('INSERT INTO users (username, phone, email, password, role) VALUES (?, ?, NULL, ?, ?)');
                            if (!$insert) {
                                error_log('Registration insert prepare failed: ' . $conn->error);
                                $error = 'در حال حاضر ثبت‌نام امکان‌پذیر نیست. لطفاً بعداً تلاش کنید.';
                            } else {
                                $insert->bind_param('ssss', $username, $phone, $hash, $role);
                                if ($insert->execute()) {
                                    $success = 'ثبت‌نام با موفقیت انجام شد. اکنون می‌توانید وارد شوید.';
                                    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
                                } else {
                                    error_log('Registration insert failed: ' . $insert->error);
                                    $error = 'ثبت‌نام انجام نشد. ممکن است این شماره موبایل قبلاً ثبت شده باشد.';
                                }
                                $insert->close();
                            }
                        }
                    }
                }
                $check->close();
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>ثبت‌نام کاربر</title>
<style>
:root{--blue:#dceeff;--deep:#24577d;--pink:#ffe6f0;--ink:#263746;--line:#d9e2eb}
*{box-sizing:border-box}
body{margin:0;min-height:100vh;display:flex;flex-direction:column;justify-content:center;padding:16px;font-family:Tahoma,Arial,sans-serif;direction:rtl;background:var(--blue);color:var(--ink);line-height:1.9}
h2{color:var(--deep);margin:0 0 14px}
form{width:100%;max-width:420px;margin:0 auto;background:#fff;padding:22px;border:1px solid var(--line);border-radius:16px;box-shadow:0 8px 24px rgba(36,65,90,.10)}
label{display:block;font-size:13px;font-weight:bold;margin:10px 0 4px}
input{width:100%;min-width:0;padding:12px;border:1px solid #cbd7e2;border-radius:9px;margin:5px 0 10px;font:inherit;background:#fff;color:var(--ink)}
input:focus{outline:2px solid #9bc6e3;outline-offset:1px}
button{width:100%;padding:11px 14px;margin-top:8px;background:#245f88;color:#fff;border:0;border-radius:9px;font:inherit;font-weight:bold;cursor:pointer}
.message{width:100%;max-width:420px;margin:0 auto 12px;padding:10px 12px;border-radius:9px}
.error{background:#fff0f2;border:1px solid #efc5ce;color:#a12e48}
.success{background:#eaf8f0;border:1px solid #c7e8d4;color:#17633c}
body>p{margin:14px auto 0}
body>p a{color:var(--deep)}
@media(max-width:420px){body{padding:10px}form{padding:15px}}
</style>
</head>
<body>
<h2 style="text-align:center;">ثبت‌نام کاربران</h2>
<?php if ($error !== ''): ?><p class="message error"><?= e($error) ?></p><?php endif; ?>
<?php if ($success !== ''): ?><p class="message success"><?= e($success) ?></p><?php endif; ?>
<form method="post" action="register.php">
    <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
    <label for="username">نام کاربری:</label>
    <input id="username" type="text" name="username" maxlength="50" autocomplete="username" required>
    <label for="phone">شماره موبایل:</label>
    <input id="phone" type="tel" name="phone" inputmode="tel" maxlength="16" autocomplete="tel" required>
    <label for="password">رمز عبور:</label>
    <input id="password" type="password" name="password" maxlength="72" autocomplete="new-password" required>
    <button type="submit">ثبت‌نام</button>
</form>
<p style="text-align:center;"><a href="login.php">ورود به حساب کاربری</a></p>
<script src="assets/js/site-locale.js?v=1"></script>
</body>
</html>
