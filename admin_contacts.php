<?php
session_start();
require_once __DIR__ . '/db.php';
if (($_SESSION['role'] ?? '') !== 'admin') {
    header('Location: login.php');
    exit;
}
if (empty($_SESSION['admin_contacts_csrf'])) {
    $_SESSION['admin_contacts_csrf'] = bin2hex(random_bytes(32));
}
$csrf = $_SESSION['admin_contacts_csrf'];
$notice = '';
function e($value) { return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); }
$labels = ['new' => 'جدید', 'in_progress' => 'در حال پیگیری', 'closed' => 'بسته‌شده'];
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_status'])) {
    $token = (string)($_POST['csrf_token'] ?? '');
    $id = filter_var($_POST['message_id'] ?? null, FILTER_VALIDATE_INT);
    $status = (string)($_POST['status'] ?? '');
    if (!hash_equals($csrf, $token) || !$id || $id < 1 || !isset($labels[$status])) {
        $notice = 'درخواست معتبر نیست.';
    } else {
        $stmt = $conn->prepare('UPDATE contact_messages SET status=? WHERE id=?');
        if ($stmt) {
            $stmt->bind_param('si', $status, $id);
            $notice = $stmt->execute() ? 'وضعیت پیام به‌روزرسانی شد.' : 'به‌روزرسانی انجام نشد.';
            $stmt->close();
        } else {
            $notice = 'جدول پیام‌ها در دسترس نیست؛ ابتدا فایل مهاجرت پایگاه داده را اجرا کنید.';
        }
    }
}
$filter = (string)($_GET['status'] ?? 'all');
$where = '';
if (isset($labels[$filter])) $where = " WHERE status='" . $conn->real_escape_string($filter) . "'";
$result = $conn->query('SELECT id,name,phone,message,status,created_at FROM contact_messages' . $where . ' ORDER BY id DESC LIMIT 200');
$counts = ['new'=>0,'in_progress'=>0,'closed'=>0];
$countResult = $conn->query('SELECT status, COUNT(*) AS total FROM contact_messages GROUP BY status');
if ($countResult) while ($row = $countResult->fetch_assoc()) if (isset($counts[$row['status']])) $counts[$row['status']] = (int)$row['total'];
?>
<!doctype html>
<html lang="fa" dir="rtl">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>پیام‌های مشتریان | آذر خمینه</title>
<style>
*{box-sizing:border-box}body{margin:0;padding:14px;background:#dceeff;color:#263746;font:14px Tahoma,Arial;line-height:1.8}
.wrap{max-width:1100px;margin:18px auto}.panel{background:#ffe6f0;border:1px solid #efcada;border-radius:14px;padding:16px;margin-bottom:14px}
h1{margin:0 0 12px;color:#75445b;font-size:22px}.top{display:flex;gap:8px;flex-wrap:wrap}.top a,.action{display:inline-block;padding:8px 12px;border-radius:8px;background:#315879;color:#fff;text-decoration:none;border:0;font:inherit}
.stats{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:10px;margin:12px 0}.stat{background:#fff;border-radius:10px;padding:12px;text-align:center}.stat strong{display:block;font-size:21px;color:#75445b}
.notice{background:#fff;padding:10px;border-radius:8px;margin:10px 0}.filters{display:flex;gap:8px;flex-wrap:wrap}.filters a{padding:7px 11px;border-radius:8px;background:#fff;color:#315879;text-decoration:none}.filters a.active{background:#315879;color:#fff}
.message{background:#fff;border:1px solid #e7d5de;border-radius:12px;padding:14px;margin:12px 0}.meta{color:#647586;font-size:12px}.body{white-space:pre-wrap;overflow-wrap:anywhere;margin:12px 0}
form{display:flex;gap:8px;flex-wrap:wrap;align-items:center}select{padding:8px;border:1px solid #cbd7e2;border-radius:8px;font:inherit}.empty{text-align:center;background:#fff;padding:24px;border-radius:10px;color:#647586}
@media(max-width:520px){.stats{grid-template-columns:1fr}.message form{align-items:stretch}.message select,.message button{flex:1}}
</style></head>
<body><main class="wrap">
<section class="panel"><h1>پیام‌های مشتریان</h1><div class="top"><a href="dashboard.php">بازگشت به داشبورد</a><a href="index.php#contact">مشاهده فرم تماس</a></div>
<?php if ($notice !== ''): ?><p class="notice"><?=e($notice)?></p><?php endif; ?>
<div class="stats"><div class="stat">پیام‌های جدید<strong><?=number_format($counts['new'])?></strong></div><div class="stat">در حال پیگیری<strong><?=number_format($counts['in_progress'])?></strong></div><div class="stat">بسته‌شده<strong><?=number_format($counts['closed'])?></strong></div></div>
<nav class="filters"><a class="<?= $filter==='all'?'active':'' ?>" href="admin_contacts.php">همه</a><?php foreach($labels as $key=>$label): ?><a class="<?= $filter===$key?'active':'' ?>" href="admin_contacts.php?status=<?=e($key)?>"><?=e($label)?></a><?php endforeach; ?></nav></section>
<section class="panel">
<?php if ($result && $result->num_rows): while($row=$result->fetch_assoc()): ?>
<article class="message"><strong><?=e($row['name'])?></strong><div class="meta">شماره تماس: <?=e($row['phone'])?> | تاریخ: <?=e($row['created_at'])?> | وضعیت: <?=e($labels[$row['status']] ?? $row['status'])?></div>
<div class="body"><?=e($row['message'])?></div>
<form method="post"><input type="hidden" name="csrf_token" value="<?=e($csrf)?>"><input type="hidden" name="message_id" value="<?=(int)$row['id']?>"><select name="status" aria-label="وضعیت رسیدگی"><?php foreach($labels as $key=>$label): ?><option value="<?=e($key)?>" <?=$row['status']===$key?'selected':''?>><?=e($label)?></option><?php endforeach; ?></select><button class="action" type="submit" name="update_status" value="1">ذخیره وضعیت</button></form></article>
<?php endwhile; else: ?><div class="empty">پیامی برای نمایش وجود ندارد.</div><?php endif; ?>
</section></main><script src="assets/js/site-locale.js?v=1"></script>
</body></html>
