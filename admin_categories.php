<?php
session_start();
require_once __DIR__ . '/db.php';

// فقط مدیر سامانه اجازه دسترسی دارد.
if (($_SESSION['role'] ?? '') !== 'admin') {
    header('Location: login.php');
    exit;
}

if (empty($_SESSION['categories_csrf'])) {
    $_SESSION['categories_csrf'] = bin2hex(random_bytes(32));
}
$csrf = $_SESSION['categories_csrf'];
$message = '';

function category_admin_e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

// همه عملیات تغییردهنده فقط با POST و توکن CSRF انجام می‌شوند.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($csrf, (string)($_POST['csrf_token'] ?? ''))) {
        http_response_code(403);
        exit('درخواست نامعتبر است. صفحه را تازه‌سازی کنید.');
    }

    if (isset($_POST['add_category'])) {
        $name = trim((string)($_POST['name'] ?? ''));
        if ($name !== '') {
            $stmt = $conn->prepare('INSERT INTO categories (name) VALUES (?)');
            $stmt->bind_param('s', $name);
            if ($stmt->execute()) {
                header('Location: admin_categories.php?added=1');
                exit;
            }
            $message = 'افزودن دسته انجام نشد. لطفاً دوباره تلاش کنید.';
        } else {
            $message = 'نام دسته را وارد کنید.';
        }
    } elseif (isset($_POST['edit_category'])) {
        $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT) ?: 0;
        $name = trim((string)($_POST['name'] ?? ''));
        if ($id > 0 && $name !== '') {
            $stmt = $conn->prepare('UPDATE categories SET name=? WHERE id=?');
            $stmt->bind_param('si', $name, $id);
            if ($stmt->execute()) {
                header('Location: admin_categories.php?updated=1');
                exit;
            }
            $message = 'ویرایش دسته انجام نشد. لطفاً دوباره تلاش کنید.';
        } else {
            $message = 'نام دسته معتبر نیست.';
        }
    } elseif (isset($_POST['delete_category'])) {
        $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT) ?: 0;
        if ($id > 0) {
            $stmt = $conn->prepare('DELETE FROM categories WHERE id=?');
            $stmt->bind_param('i', $id);
            if ($stmt->execute()) {
                header('Location: admin_categories.php?deleted=1');
                exit;
            }
            $message = 'حذف دسته انجام نشد؛ ممکن است محصولی به آن وابسته باشد.';
        }
    }
}

if (isset($_GET['added'])) $message = 'دسته جدید با موفقیت اضافه شد.';
if (isset($_GET['updated'])) $message = 'نام دسته با موفقیت ویرایش شد.';
if (isset($_GET['deleted'])) $message = 'دسته حذف شد.';

$categories = $conn->query("SELECT c.id, c.name, (SELECT COUNT(*) FROM products p WHERE p.category_id=c.id) AS product_count FROM categories c ORDER BY c.id ASC");
if (!$categories) {
    http_response_code(500);
    exit('دریافت فهرست دسته‌ها با خطا مواجه شد.');
}
?>
<!doctype html>
<html lang="fa" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>مدیریت دسته‌ها | آذر خمینه</title>
<style>
:root{--blue:#dceeff;--pink:#ffe6f0;--pink-soft:#fff7fa;--ink:#26384a;--navy:#315879;--line:#e7cbd7;--rose:#75445b}
*{box-sizing:border-box}
body{font-family:Tahoma,Arial,sans-serif;direction:rtl;margin:0;background:var(--blue);color:var(--ink);line-height:1.8}
.header{background:var(--navy);color:#fff;padding:20px 15px;text-align:center;font-size:clamp(20px,3vw,27px);font-weight:bold}
.page{width:min(1100px,95%);margin:22px auto 40px}
.toolbar{display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;background:#c8e2f8;border:1px solid #b7d5ef;border-radius:14px;padding:12px 15px;margin-bottom:18px}
a.button{display:inline-flex;align-items:center;justify-content:center;text-decoration:none;background:#527fa4;color:#fff;padding:9px 15px;border-radius:9px;font-size:13px}
a.button:hover,button:hover{background:#315879}
.section{background:var(--pink);border:1px solid var(--line);border-radius:15px;padding:17px;margin:0 0 18px;box-shadow:0 3px 10px #75445b0d}
h2{font-size:20px;color:var(--rose);margin:0 0 12px}
.add-form{display:flex;gap:10px;flex-wrap:wrap}
input[type=text]{font-family:inherit;font-size:14px;padding:10px 12px;border:1px solid #d8b9c8;border-radius:9px;background:#fff;min-width:0;flex:1}
button{font-family:inherit;font-size:13px;border:0;border-radius:9px;padding:9px 14px;background:#527fa4;color:#fff;cursor:pointer}
.notice{padding:10px 13px;background:#fff7df;border:1px solid #ead9a8;color:#725b25;border-radius:10px;margin-bottom:15px}
.table-wrap{overflow-x:auto;-webkit-overflow-scrolling:touch;background:var(--pink);padding:8px;border:1px solid var(--line);border-radius:13px}
table{width:100%;min-width:640px;border-collapse:separate;border-spacing:0;background:var(--pink-soft);border-radius:9px;overflow:hidden}
th,td{text-align:center;padding:10px 9px;border-left:1px solid #ead7df;border-bottom:1px solid #ead7df;font-size:13px}
th{background:#e9bcd0;color:#56394a;white-space:nowrap}
tbody tr:nth-child(even){background:#fffafd}
tbody tr:hover{background:#fceaf1}
tbody tr:last-child td{border-bottom:0}
.edit-form{display:flex;align-items:center;gap:7px;min-width:270px}
.edit-form input{width:100%;flex:1}
.delete-form{display:inline}
.delete-button{background:#a94c68}
.empty{padding:18px;text-align:center;color:#765365}
@media(max-width:600px){.page{width:calc(100% - 16px);margin:13px auto 25px}.section{padding:13px}.toolbar{align-items:stretch}.toolbar a{flex:1}.add-form{flex-direction:column}.add-form button{width:100%}h2{font-size:18px}th,td{font-size:12px;padding:8px 7px}}
</style>
</head>
<body>
<div class="header">مدیریت دسته‌بندی‌های آذر خمینه</div>
<main class="page">
<nav class="toolbar">
<strong>افزودن، ویرایش و مدیریت دسته‌ها</strong>
<a class="button" href="dashboard.php">بازگشت به داشبورد</a>
</nav>

<?php if ($message !== ''): ?><div class="notice"><?=category_admin_e($message)?></div><?php endif;?>

<section class="section">
<h2>➕ افزودن دسته جدید</h2>
<form class="add-form" method="post">
<input type="hidden" name="csrf_token" value="<?=category_admin_e($csrf)?>">
<input type="text" name="name" maxlength="150" placeholder="نام دسته جدید را وارد کنید" required>
<button type="submit" name="add_category" value="1">افزودن دسته</button>
</form>
</section>

<section class="section">
<h2>📁 دسته‌های ثبت‌شده</h2>
<div class="table-wrap">
<table>
<thead><tr><th>شناسه</th><th>نام دسته</th><th>تعداد محصولات</th><th>ویرایش نام</th><th>حذف</th></tr></thead>
<tbody>
<?php if ($categories->num_rows > 0): ?>
<?php while ($cat = $categories->fetch_assoc()): ?>
<tr>
<td><?= (int)$cat['id'] ?></td>
<td><strong><?=category_admin_e($cat['name'])?></strong></td>
<td><?=number_format((int)$cat['product_count'])?></td>
<td>
<form class="edit-form" method="post">
<input type="hidden" name="csrf_token" value="<?=category_admin_e($csrf)?>">
<input type="hidden" name="id" value="<?=(int)$cat['id']?>">
<input type="text" name="name" maxlength="150" value="<?=category_admin_e($cat['name'])?>" required>
<button type="submit" name="edit_category" value="1">ذخیره</button>
</form>
</td>
<td>
<form class="delete-form" method="post" onsubmit="return confirm('آیا از حذف این دسته مطمئن هستید؟ اگر محصولی به آن وابسته باشد، حذف انجام نمی‌شود.');">
<input type="hidden" name="csrf_token" value="<?=category_admin_e($csrf)?>">
<input type="hidden" name="id" value="<?=(int)$cat['id']?>">
<button class="delete-button" type="submit" name="delete_category" value="1">حذف دسته</button>
</form>
</td>
</tr>
<?php endwhile; ?>
<?php else: ?>
<tr><td class="empty" colspan="5">هنوز دسته‌ای ثبت نشده است.</td></tr>
<?php endif; ?>
</tbody>
</table>
</div>
</section>
</main>
</body>
</html>