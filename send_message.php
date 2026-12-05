<?php
session_start();
if (empty($_SESSION['contact_csrf'])) {
    $_SESSION['contact_csrf'] = bin2hex(random_bytes(32));
}
$contactNotices = [
    'sent' => 'پیام شما با موفقیت ثبت شد. در اولین فرصت با شما تماس می‌گیریم.',
    'invalid' => 'اطلاعات واردشده معتبر نیست؛ لطفاً فرم را بررسی کنید.',
    'wait' => 'لطفاً پیش از ارسال پیام دیگری کمی صبر کنید.',
    'error' => 'ثبت پیام انجام نشد. لطفاً بعداً دوباره تلاش کنید.'
];
$contactNotice = $contactNotices[(string)($_GET['status'] ?? '')] ?? '';
function e($value) { return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); }
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="theme-color" content="#dceeff">
<title>ارسال پیام | آذر خمینه</title>
<style>
:root{--blue:#dceeff;--deep:#24577d;--pink:#ffe6f0;--ink:#263746;--line:#d9e2eb}
*{box-sizing:border-box}
html,body{width:100%!important;max-width:100%!important;min-width:0!important;margin:0!important;overflow-x:hidden}
body{display:block;position:relative;inset-inline:auto;transform:none;background:var(--blue);color:var(--ink);font-family:Tahoma,Arial,sans-serif;line-height:1.9}
body>header,body>nav,body>main,body>footer{display:block;width:100%;max-width:100%;min-width:0}
img,video,iframe{max-width:100%}
header{background:linear-gradient(135deg,#24577d,#397da7);color:#fff;text-align:center;padding:24px 15px}header a{color:#fff;text-decoration:none}header h1{font-size:clamp(23px,4vw,34px);margin:0}
nav{background:#173e5d;padding:10px;text-align:center}nav a{display:inline-block;color:#fff;text-decoration:none;padding:6px 12px;border-radius:8px}nav a:hover{background:#ffffff25}
main{width:100%;max-width:none;min-width:0;margin:24px 0;padding:0 12px}h2{background:var(--pink);border:1px solid #f3cadb;border-radius:12px;color:#67364d;padding:11px 15px;font-size:20px}
.card{background:#fff;border:1px solid var(--line);border-radius:15px;padding:20px;box-shadow:0 8px 24px #24415a18}
label{display:block;margin:12px 0 5px}input,textarea{width:100%;padding:11px;border:1px solid #cbd7e2;border-radius:9px;font:inherit}
button{width:100%;border:0;border-radius:9px;padding:12px;margin-top:14px;background:#397da7;color:#fff;font:inherit;cursor:pointer}
.notice{padding:10px;background:#e9f3fb;border-radius:8px;color:#24577d}.honeypot{position:absolute;left:-10000px;width:1px;height:1px;overflow:hidden}
footer{text-align:center;background:#173e5d;color:#eaf5ff;padding:18px;margin-top:35px;font-size:13px}
</style>
</head>
<body>
<header><h1><a href="index.php">آذر خمینه</a></h1><div>ساخت و عرضه محصولات چوبی با هنر خم‌کاری</div></header>
<nav aria-label="ناوبری"><a href="index.php">صفحه اصلی</a><a href="rules.php">قوانین و مقررات</a><a href="contact.php">تماس با ما</a><a href="send_message.php">ارسال پیام</a></nav>
<main>
<h2>ارسال پیام</h2>
<div class="card" id="message-form">
<?php if ($contactNotice !== ''): ?><p class="notice" role="status"><?= e($contactNotice) ?></p><?php endif; ?>
<form action="save_contact.php" method="post">
<input type="hidden" name="csrf_token" value="<?= e($_SESSION['contact_csrf']) ?>">
<div class="honeypot" aria-hidden="true"><label for="contact-website">وب‌سایت</label><input id="contact-website" type="text" name="website" tabindex="-1" autocomplete="off"></div>
<label for="contact-name">نام</label><input id="contact-name" type="text" name="name" maxlength="120" required>
<label for="contact-phone">شماره تماس</label><input id="contact-phone" type="tel" name="phone" maxlength="30" required>
<label for="contact-message">پیام</label><textarea id="contact-message" name="message" rows="6" maxlength="5000" required></textarea>
<button type="submit">ارسال پیام</button>
</form>
</div>
</main>
<footer>© آذر خمینه - تمامی حقوق محفوظ است.</footer>
<script src="assets/js/site-locale.js?v=1"></script>
</body>
</html>
