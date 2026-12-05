<?php
session_start();
require_once __DIR__ . '/db.php';

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header('Location: login.php');
    exit;
}

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

$total_users = (int)($conn->query("SELECT COUNT(*) AS cnt FROM users")->fetch_assoc()['cnt'] ?? 0);
$columns = [];
$column_result = $conn->query("SHOW COLUMNS FROM users");
if ($column_result) {
    while ($column = $column_result->fetch_assoc()) $columns[] = $column['Field'];
}
$date_column = null;
foreach (['created_at', 'registered_at', 'registration_date', 'created_on'] as $candidate) {
    if (in_array($candidate, $columns, true)) { $date_column = $candidate; break; }
}
$page = max(1, (int)($_GET['page'] ?? 1));
$per_page = 50;
$total_pages = max(1, (int)ceil($total_users / $per_page));
$page = min($page, $total_pages);
$offset = ($page - 1) * $per_page;

$select = [];
foreach (['id', 'username', 'phone', 'email', 'role'] as $safe_column) {
    if (in_array($safe_column, $columns, true)) $select[] = "`" . $safe_column . "`";
}
if ($date_column !== null) $select[] = "`" . $date_column . "` AS registered_date";
$users = null;
if ($select) {
    $sql = "SELECT " . implode(', ', $select) . " FROM users ORDER BY id DESC LIMIT " . (int)$per_page . " OFFSET " . (int)$offset;
    $users = $conn->query($sql);
}
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>کاربران ثبت‌نام‌شده | مدیریت آذر خمینه</title>
<style>
:root{--blue:#dceeff;--pink:#ffe6f0;--soft:#fff5f9;--ink:#26384a;--navy:#315879;--line:#e7cbd7}
*{box-sizing:border-box}
body{font-family:Tahoma,Arial,sans-serif;direction:rtl;background:var(--blue);color:var(--ink);margin:0;line-height:1.8}
.header{background:var(--navy);color:#fff;padding:20px 14px;text-align:center;font-size:clamp(20px,3vw,27px);font-weight:bold}
main{width:min(1200px,96%);margin:22px auto 40px}
.actions{display:flex;flex-wrap:wrap;gap:10px;margin-bottom:18px}
.button{display:inline-flex;align-items:center;justify-content:center;padding:9px 15px;background:#527fa4;color:#fff;text-decoration:none;border-radius:9px;font-size:14px}
.button:hover{background:#315879}
.summary{background:var(--pink);border:1px solid var(--line);border-radius:12px;padding:12px 15px;margin-bottom:14px;font-weight:bold;color:#75445b}
.filter{display:flex;flex-wrap:wrap;gap:10px;background:var(--soft);border:1px solid var(--line);border-radius:12px;padding:12px;margin-bottom:12px}
input{flex:1;min-width:220px;padding:10px;border:1px solid #d7b6c5;border-radius:8px;font:inherit}
.count{align-self:center;font-size:13px;color:#765365}
.table-wrap{width:100%;overflow-x:auto;background:var(--pink);padding:9px;border:1px solid var(--line);border-radius:14px;-webkit-overflow-scrolling:touch}
table{width:100%;min-width:780px;border-collapse:collapse;background:var(--soft)}
th,td{border:1px solid #ead7df;padding:10px;text-align:center;white-space:normal}
th{background:#e9bcd0;color:#56394a}
tr:nth-child(even){background:#fffafd}
.pagination{display:flex;align-items:center;justify-content:center;flex-wrap:wrap;gap:14px;margin:18px 0}
@media(max-width:600px){main{width:96%}.button{flex:1 1 145px;font-size:12px}th,td{font-size:12px;padding:7px}}
</style>
</head>
<body>
<div class="header">فهرست کاربران ثبت‌نام‌شده</div>
<main>
<div class="actions">
<a class="button" href="dashboard.php">بازگشت به داشبورد</a>
<a class="button" href="logout.php">خروج</a>
</div>
<div class="summary">تعداد کل کاربران: <?= number_format($total_users) ?> — نمایش حداکثر ۵۰ کاربر در هر صفحه</div>
<div class="filter"><input type="search" id="user-search" placeholder="جست‌وجو در نام کاربری، شماره موبایل یا ایمیل" aria-label="جست‌وجوی کاربران"><span class="count" id="user-count" aria-live="polite"></span></div>
<div class="table-wrap"><table id="users-table">
<thead><tr><th>شناسه</th><th>نام کاربری</th><th>شماره موبایل</th><th>ایمیل</th><th>نوع حساب</th><th>تاریخ ثبت‌نام</th></tr></thead>
<tbody>
<?php if ($users && $users->num_rows > 0): while ($user = $users->fetch_assoc()): ?>
<tr data-user-row>
<td><?= (int)($user['id'] ?? 0) ?></td>
<td><?= e($user['username'] ?? '—') ?></td>
<td><?= e($user['phone'] ?? '—') ?></td>
<td><?= e($user['email'] ?? '—') ?></td>
<td><?= e($user['role'] ?? 'کاربر') ?></td>
<td><?= e($user['registered_date'] ?? '—') ?></td>
</tr>
<?php endwhile; else: ?><tr><td colspan="6">کاربری برای نمایش یافت نشد.</td></tr><?php endif; ?>
</tbody></table></div>
<?php if ($total_pages > 1): ?><div class="pagination">
<?php if ($page > 1): ?><a class="button" href="admin_registered_users.php?page=<?= $page - 1 ?>">صفحه قبل</a><?php endif; ?>
<span>صفحه <?= number_format($page) ?> از <?= number_format($total_pages) ?></span>
<?php if ($page < $total_pages): ?><a class="button" href="admin_registered_users.php?page=<?= $page + 1 ?>">صفحه بعد</a><?php endif; ?>
</div><?php endif; ?>
</main>
<script>
(function(){
const search=document.getElementById('user-search'),table=document.getElementById('users-table'),count=document.getElementById('user-count');
if(!search||!table||!count)return;
const rows=Array.from(table.querySelectorAll('tr[data-user-row]'));
function filterRows(){const query=search.value.trim().toLocaleLowerCase();let shown=0;rows.forEach(function(row){const visible=!query||row.textContent.toLocaleLowerCase().includes(query);row.hidden=!visible;if(visible)shown++;});count.textContent=shown+' نفر از '+rows.length+' نفر این صفحه';}
search.addEventListener('input',filterRows);filterRows();
})();
</script>
</body>
</html>
