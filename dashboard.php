<?php
session_start();
include "db.php";

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header("Location: login.php");
    exit;
}
if (empty($_SESSION['product_delete_csrf'])) {
    $_SESSION['product_delete_csrf'] = bin2hex(random_bytes(32));
}

$categories = $conn->query("SELECT c.id, c.name, (SELECT COUNT(*) FROM products p WHERE p.category_id=c.id) AS total FROM categories c ORDER BY c.name ASC");
$slider = $conn->query("SELECT * FROM slider ORDER BY id DESC");
$ready_products = $conn->query("SELECT p.*, c.name AS category_name FROM products p LEFT JOIN categories c ON c.id=p.category_id WHERE p.type='ready' ORDER BY p.id DESC");
$custom_products = $conn->query("SELECT p.*, c.name AS category_name FROM products p LEFT JOIN categories c ON c.id=p.category_id WHERE p.type='order' ORDER BY p.id DESC");
$projects = $conn->query("SELECT * FROM projects ORDER BY id DESC");

$total_ready = $conn->query("SELECT COUNT(*) AS cnt FROM products WHERE type='ready'")->fetch_assoc()['cnt'];
$total_custom = $conn->query("SELECT COUNT(*) AS cnt FROM products WHERE type='order'")->fetch_assoc()['cnt'];
$total_orders = $conn->query("SELECT COUNT(*) AS cnt FROM orders")->fetch_assoc()['cnt'];
$total_users = $conn->query("SELECT COUNT(*) AS cnt FROM users")->fetch_assoc()['cnt'];

$total_sales = $conn->query("SELECT SUM(total_price) AS sum FROM orders WHERE status='تکمیل شد'")->fetch_assoc()['sum'];

$paid_order_stats = $conn->query("SELECT COUNT(*) AS cnt, COALESCE(SUM(total_price),0) AS total FROM orders WHERE payment_status='paid'")->fetch_assoc();
$pending_order_stats = $conn->query("SELECT COUNT(*) AS cnt, COALESCE(SUM(total_price),0) AS total FROM orders WHERE payment_status='pending'")->fetch_assoc();
$customer_repeat_stats = $conn->query("SELECT COUNT(*) AS cnt FROM (
    SELECT CASE
        WHEN user_id IS NOT NULL AND user_id > 0 THEN CONCAT('user:',user_id)
        WHEN COALESCE(phone,'') <> '' THEN CONCAT('phone:',phone)
        ELSE CONCAT('order:',id)
    END AS customer_key
    FROM orders
    WHERE payment_status='paid'
    GROUP BY customer_key
    HAVING COUNT(*) > 1
) repeat_customers")->fetch_assoc();
$unique_paid_customers = $conn->query("SELECT COUNT(*) AS cnt FROM (
    SELECT CASE
        WHEN user_id IS NOT NULL AND user_id > 0 THEN CONCAT('user:',user_id)
        WHEN COALESCE(phone,'') <> '' THEN CONCAT('phone:',phone)
        ELSE CONCAT('order:',id)
    END AS customer_key
    FROM orders
    WHERE payment_status='paid'
    GROUP BY customer_key
) paid_customers")->fetch_assoc();

$new_contact_messages = $conn->query("SELECT COUNT(*) AS cnt FROM contact_messages WHERE status='new'")->fetch_assoc();
$submitted_custom_requests = $conn->query("SELECT COUNT(*) AS cnt FROM custom_order_requests WHERE status='submitted'")->fetch_assoc();
$accepted_custom_requests = $conn->query("SELECT COUNT(*) AS cnt FROM custom_order_requests WHERE status='accepted' AND converted_order_id IS NULL")->fetch_assoc();

function getProductImages($conn, $product_id) {
    $stmt = $conn->prepare("SELECT image FROM product_images WHERE product_id=?");
    $stmt->bind_param("i", $product_id);
    $stmt->execute();
    return $stmt->get_result();
}
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>داشبورد مدیریت آذر خمینه</title>
<style>
:root{--blue:#dceeff;--pink:#ffe6f0;--pink-soft:#fff5f9;--ink:#26384a;--navy:#315879;--line:#e7cbd7}
*{box-sizing:border-box}
body{font-family:Tahoma,Arial,sans-serif;direction:rtl;background:var(--blue);color:var(--ink);margin:0;line-height:1.7}
.header{background:var(--navy);color:#fff;padding:22px 16px;text-align:center;font-size:clamp(20px,3vw,28px);font-weight:bold}
.top-buttons{display:flex;flex-wrap:wrap;justify-content:center;gap:10px;padding:18px 14px;margin:18px auto;max-width:1400px;background:#c8e2f8;border:1px solid #b7d5ef;border-radius:16px}
a.button{display:inline-flex;align-items:center;justify-content:center;padding:9px 15px;background:#527fa4;color:#fff;text-decoration:none;border-radius:9px;transition:.2s;font-size:14px;white-space:nowrap}
a.button:hover{background:#315879}
a.store-button{background:#17865b;color:#fff;font-weight:bold;border:2px solid #0e6b46;box-shadow:0 3px 0 #0e6b46}a.store-button:hover{background:#0e6b46;transform:translateY(-1px)}
main{width:min(1500px,96%);margin:0 auto 40px}
.section-title{font-size:21px;margin:28px 0 12px;padding:10px 15px;background:var(--pink);border:1px solid var(--line);border-radius:12px;color:#75445b}
.section-toggle{display:flex;align-items:center;justify-content:space-between;width:100%;margin:28px 0 12px;padding:12px 16px;background:var(--pink);border:1px solid var(--line);border-radius:12px;color:#75445b;font:700 21px Tahoma,Arial,sans-serif;text-align:right;cursor:pointer}.section-toggle:hover{background:#fbdde9}.section-toggle[aria-expanded="true"] .toggle-icon{transform:rotate(180deg)}.toggle-icon{font-size:22px;transition:transform .2s}.stats-panel[hidden]{display:none!important}.stats-panel{margin-bottom:24px}
.stats-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(175px,1fr));gap:12px;margin:12px 0 24px}
a.stat-card{display:block;color:inherit;text-decoration:none}.stat-card{background:var(--pink);border:1px solid var(--line);border-radius:14px;padding:16px;text-align:center;box-shadow:0 3px 10px #75445b10}
.stat-label{font-size:13px;color:#765365;margin-bottom:7px}.stat-value{font-size:22px;font-weight:bold;color:#75445b;overflow-wrap:anywhere}
.filter-bar{display:flex;flex-wrap:wrap;gap:9px;margin:10px 0;padding:12px;background:var(--pink-soft);border:1px solid var(--line);border-radius:12px}.filter-bar input,.filter-bar select{min-width:180px;flex:1;padding:10px;border:1px solid #d7b6c5;border-radius:8px;background:#fff;font:inherit;color:var(--ink)}.filter-count{align-self:center;font-size:13px;color:#765365}.table-wrap{width:100%;overflow-x:auto;background:var(--pink);padding:10px;border:1px solid var(--line);border-radius:14px;margin:12px 0 25px;-webkit-overflow-scrolling:touch}
table{width:100%;min-width:900px;border-collapse:separate;border-spacing:0;background:var(--pink-soft);border-radius:9px;overflow:hidden}
th,td{border-bottom:1px solid #ead7df;border-left:1px solid #ead7df;padding:10px 9px;text-align:center;vertical-align:middle;white-space:normal}
th{background:#e9bcd0;color:#56394a}tr:last-child td{border-bottom:0}tbody tr:nth-child(even){background:#fffafd}
img{max-width:64px;height:auto;border-radius:7px}.actions{display:flex;flex-direction:column;gap:6px;align-items:center}.actions a.button,.actions button.button{min-width:72px;padding:6px 10px;font-size:12px;border:0;cursor:pointer;font-family:inherit}
.modal{display:none;position:fixed;z-index:999;inset:0;width:100%;height:100%;overflow:auto;background:rgba(20,35,50,.72)}
.modal-content{background:var(--pink-soft);margin:7vh auto;padding:20px;border:1px solid var(--line);border-radius:14px;width:min(86%,650px);max-height:85vh;overflow:auto}
.close{color:#98788a;float:left;font-size:28px;font-weight:bold;cursor:pointer}.modal img{width:100%;max-width:100%;margin-bottom:10px}
@media(max-width:700px){.top-buttons{margin:12px 8px;padding:12px;gap:7px}.top-buttons a.button{flex:1 1 145px;white-space:normal;text-align:center;font-size:12px;padding:8px}.section-title{font-size:18px}.stats-grid{grid-template-columns:repeat(2,minmax(0,1fr));gap:8px}.stat-card{padding:12px 7px}.stat-value{font-size:18px}.table-wrap{padding:6px}table{min-width:850px}th,td{font-size:12px;padding:7px 6px}img{max-width:42px}.actions{flex-direction:row;flex-wrap:wrap;justify-content:center}}
</style>
</head>
<body>
<div class="header">داشبورد مدیریت آذر خمینه</div>
<nav class="top-buttons">
<a class="button store-button" href="index.php">🛍️ رفتن به فروشگاه</a>
<a class="button" href="admin_image_audit.php">🖼️ ممیزی حجم تصاویر</a>
<a class="button" href="add_product.php">➕ افزودن محصول قابل سفارش</a>
<a class="button" href="add_ready_product.php">🟢 افزودن محصول آماده ارسال</a>
<a class="button" href="admin_categories.php">مدیریت دسته‌ها</a>
<a class="button" href="admin_orders.php">📦 مدیریت سفارش‌ها</a>
<a class="button" href="admin_report.php">📊 گزارش‌های تفصیلی</a>
<a class="button" href="admin_inventory.php">📦 گردش موجودی کالا</a>
<a class="button" href="admin_customers.php">👥 مدیریت مشتریان</a>
<a class="button" href="admin_registered_users.php">👤 فهرست کاربران ثبت‌نام‌شده</a>
<a class="button" href="admin_exchange_rate.php">💱 مدیریت نرخ ارز و قیمت‌ها</a>
<a class="button" href="admin_discounts.php">🏷️ مدیریت تخفیف‌ها</a>
<a class="button" href="admin_custom_orders.php">🪑 درخواست‌های ساخت اختصاصی</a>
<a class="button" href="admin_contracts.php">📄 مدیریت قراردادها</a>
<a class="button" href="project_manager.php">مدیریت پروژه‌ها</a>
<a class="button" href="workshop_manager.php">🪚 مدیریت امور کارگاه</a>
<a class="button" href="workshop_photos_manager.php">📷 مدیریت، ویرایش و حذف عکس‌های کارگاه</a>
<a class="button" href="admin_customer_checks.php">🧾 چک‌های دریافت‌شده از مشتریان</a>
<a class="button" href="admin_contacts.php">پیام‌های تماس</a>
<a class="button" href="logout.php">خروج</a>
</nav>
<main>
<?php if (!empty($_SESSION['product_delete_flash'])): ?><div class="section-title" role="status"><?= htmlspecialchars((string)$_SESSION['product_delete_flash'], ENT_QUOTES, 'UTF-8') ?></div><?php unset($_SESSION['product_delete_flash']); endif; ?>
<button type="button" class="section-toggle" id="stats-toggle" aria-expanded="false" aria-controls="stats-panel">📊 آمار و گزارش‌ها <span class="toggle-icon" aria-hidden="true">⌄</span></button>
<div class="stats-panel" id="stats-panel" hidden>
<div class="stats-grid">
<div class="stat-card"><div class="stat-label">محصولات آماده ارسال</div><div class="stat-value"><?= number_format((int)$total_ready) ?></div></div>
<div class="stat-card"><div class="stat-label">محصولات قابل سفارش</div><div class="stat-value"><?= number_format((int)$total_custom) ?></div></div>
<div class="stat-card"><div class="stat-label">کل سفارش‌ها</div><div class="stat-value"><?= number_format((int)$total_orders) ?></div></div>
<div class="stat-card"><div class="stat-label">کل کاربران</div><div class="stat-value"><?= number_format((int)$total_users) ?></div></div>
<div class="stat-card"><div class="stat-label">مجموع فروش تکمیل‌شده</div><div class="stat-value"><?= number_format((float)$total_sales,2) ?> ریال</div></div>
<div class="stat-card"><div class="stat-label">پرداخت‌های تأییدشده</div><div class="stat-value"><?= number_format((int)($paid_order_stats['cnt'] ?? 0)) ?> سفارش</div><div class="stat-label"><?= number_format((float)($paid_order_stats['total'] ?? 0)) ?> ریال</div></div>
<div class="stat-card"><div class="stat-label">سفارش‌های در انتظار پرداخت</div><div class="stat-value"><?= number_format((int)($pending_order_stats['cnt'] ?? 0)) ?> سفارش</div><div class="stat-label"><?= number_format((float)($pending_order_stats['total'] ?? 0)) ?> ریال</div></div>
<div class="stat-card"><div class="stat-label">مشتریان دارای خرید پرداخت‌شده</div><div class="stat-value"><?= number_format((int)($unique_paid_customers['cnt'] ?? 0)) ?></div></div>
<div class="stat-card"><div class="stat-label">مشتریان با خرید تکراری</div><div class="stat-value"><?= number_format((int)($customer_repeat_stats['cnt'] ?? 0)) ?></div></div>
<a class="stat-card" href="admin_contacts.php"><div class="stat-label">پیام‌های تماس جدید</div><div class="stat-value"><?= number_format((int)($new_contact_messages['cnt'] ?? 0)) ?></div><div class="stat-label">مشاهده و رسیدگی</div></a>
<a class="stat-card" href="admin_custom_orders.php"><div class="stat-label">درخواست‌های ساخت در انتظار بررسی</div><div class="stat-value"><?= number_format((int)($submitted_custom_requests['cnt'] ?? 0)) ?></div><div class="stat-label">مشاهده درخواست‌ها</div></a>
<a class="stat-card" href="admin_custom_orders.php"><div class="stat-label">پیش‌فاکتورهای پذیرفته‌شده و تبدیل‌نشده</div><div class="stat-value"><?= number_format((int)($accepted_custom_requests['cnt'] ?? 0)) ?></div><div class="stat-label">آماده تبدیل به سفارش</div></a>
</div>
</div>

<button type="button" class="section-toggle" id="ready-toggle" aria-expanded="false" aria-controls="ready-panel">🟢 محصولات آماده ارسال <span class="toggle-icon" aria-hidden="true">⌄</span></button>
<div class="stats-panel" id="ready-panel" hidden>
<div class="filter-bar" data-filter-target="ready-products"><input type="search" placeholder="جست‌وجوی نام یا کد محصول..." aria-label="جست‌وجوی محصولات آماده ارسال"><select aria-label="فیلتر دسته‌بندی"><option value="">همه دسته‌بندی‌ها</option></select><select aria-label="فیلتر موجودی"><option value="">همه وضعیت‌های موجودی</option><option value="available">دارای موجودی</option><option value="empty">اتمام موجودی</option></select><span class="filter-count" aria-live="polite"></span></div>
<div class="table-wrap"><table id="ready-products">
<tr><th>ID</th><th>کد محصول (SKU)</th><th>نام</th><th>دسته‌بندی</th><th>ابعاد</th><th>جنس کف</th><th>طرح کف</th><th>وزن</th><th>جنس</th><th>قیمت (ریال)</th><th>موجودی</th><th>رنگ‌بندی</th><th>تصویر اصلی</th><th>تصاویر اسلاید</th><th>عملیات</th></tr>
<?php while($r = $ready_products->fetch_assoc()): ?>
<tr data-category="<?= htmlspecialchars($r['category_name']??'بدون دسته‌بندی',ENT_QUOTES,'UTF-8') ?>" data-stock="<?= (int)($r['stock']??0) ?>">
<td><?= (int)$r['id'] ?></td><td><?= htmlspecialchars($r['sku']??'—') ?></td><td><?= htmlspecialchars($r['name']) ?></td><td><?= htmlspecialchars($r['category_name']??'بدون دسته‌بندی') ?></td>
<td><?= ($r['width']??'—') ?>×<?= ($r['depth']??'—') ?>×<?= ($r['height']??'—') ?> cm</td>
<td><?= htmlspecialchars($r['floor_material']??'—') ?></td><td><?= htmlspecialchars($r['floor_pattern']??'—') ?></td><td><?= htmlspecialchars($r['weight']??'—') ?></td><td><?= htmlspecialchars($r['material']??'—') ?></td>
<td><?= number_format($r['price']??0) ?></td><td><?= $r['stock']??0 ?></td><td><?= htmlspecialchars($r['colors']??'—') ?></td>
<td><?php if (!empty($r['image']) && file_exists("uploads/".$r['image'])): ?><img src="uploads/<?= htmlspecialchars($r['image']) ?>" alt=""><?php else: ?>بدون تصویر<?php endif; ?></td>
<td><?php $images=getProductImages($conn,$r['id']); if($images && $images->num_rows>0): ?>
<a href="#" onclick="openModal(<?= (int)$r['id'] ?>);return false;">مشاهده تصاویر</a>
<div id="modal-<?= (int)$r['id'] ?>" class="modal"><div class="modal-content"><span class="close" onclick="closeModal(<?= (int)$r['id'] ?>)">&times;</span>
<?php while($img=$images->fetch_assoc()): if(file_exists("uploads/".$img['image'])): ?><img src="uploads/<?= htmlspecialchars($img['image']) ?>" alt=""><?php endif; endwhile; ?>
</div></div><?php else: ?>ندارد<?php endif; ?></td>
<td><div class="actions"><a class="button" href="edit_ready_product.php?id=<?= (int)$r['id'] ?>">ویرایش</a><form method="post" action="delete_product.php" onsubmit="return confirm('حذف این محصول انجام شود؟ اگر محصول در سفارش یا سوابق موجودی استفاده شده باشد، حذف نخواهد شد.')" style="display:inline"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['product_delete_csrf'], ENT_QUOTES, 'UTF-8') ?>"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><button class="button" type="submit">حذف</button></form></div></td>
</tr>
<?php endwhile; ?>
</table></div>

</div>
<button type="button" class="section-toggle" id="custom-toggle" aria-expanded="false" aria-controls="custom-panel">🟡 محصولات قابل سفارش <span class="toggle-icon" aria-hidden="true">⌄</span></button>
<div class="stats-panel" id="custom-panel" hidden>
<div class="filter-bar" data-filter-target="custom-products"><input type="search" placeholder="جست‌وجوی نام یا کد محصول..." aria-label="جست‌وجوی محصولات قابل سفارش"><select aria-label="فیلتر دسته‌بندی"><option value="">همه دسته‌بندی‌ها</option></select><span class="filter-count" aria-live="polite"></span></div>
<div class="table-wrap"><table id="custom-products">
<tr><th>ID</th><th>SKU</th><th>نام</th><th>دسته</th><th>ابعاد</th><th>جنس کف</th><th>طرح کف</th><th>وزن</th><th>جنس</th><th>قیمت (ریال)</th><th>موجودی</th><th>رنگ‌بندی</th><th>تصویر اصلی</th><th>تصاویر اسلاید</th><th>عملیات</th></tr>
<?php while($p = $custom_products->fetch_assoc()): ?>
<tr data-category="<?= htmlspecialchars($p['category_name']??'بدون دسته‌بندی',ENT_QUOTES,'UTF-8') ?>">
<td><?= (int)$p['id'] ?></td><td><?= htmlspecialchars($p['sku']??'—') ?></td><td><?= htmlspecialchars($p['name']) ?></td><td><?= htmlspecialchars($p['category_name']??'بدون دسته‌بندی') ?></td>
<td><?= ($p['width']??'—') ?>×<?= ($p['depth']??'—') ?>×<?= ($p['height']??'—') ?> cm</td>
<td><?= htmlspecialchars($p['floor_material']??'—') ?></td><td><?= htmlspecialchars($p['floor_pattern']??'—') ?></td><td><?= htmlspecialchars($p['weight']??'—') ?></td><td><?= htmlspecialchars($p['material']??'—') ?></td>
<td><?= number_format($p['price']??0) ?></td><td><?= $p['stock']??0 ?></td><td><?= htmlspecialchars($p['colors']??'—') ?></td>
<td><?php if (!empty($p['image']) && file_exists("uploads/".$p['image'])): ?><img src="uploads/<?= htmlspecialchars($p['image']) ?>" alt=""><?php else: ?>بدون تصویر<?php endif; ?></td>
<td><?php $images=getProductImages($conn,$p['id']); if($images && $images->num_rows>0): ?>
<a href="#" onclick="openModal(<?= (int)$p['id'] ?>);return false;">مشاهده تصاویر</a>
<div id="modal-<?= (int)$p['id'] ?>" class="modal"><div class="modal-content"><span class="close" onclick="closeModal(<?= (int)$p['id'] ?>)">&times;</span>
<?php while($img=$images->fetch_assoc()): if(file_exists("uploads/".$img['image'])): ?><img src="uploads/<?= htmlspecialchars($img['image']) ?>" alt=""><?php endif; endwhile; ?>
</div></div><?php else: ?>ندارد<?php endif; ?></td>
<td><div class="actions"><a class="button" href="edit_product.php?id=<?= (int)$p['id'] ?>">ویرایش</a><form method="post" action="delete_product.php" onsubmit="return confirm('حذف این محصول انجام شود؟ اگر محصول در سفارش یا سوابق موجودی استفاده شده باشد، حذف نخواهد شد.')" style="display:inline"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['product_delete_csrf'], ENT_QUOTES, 'UTF-8') ?>"><input type="hidden" name="id" value="<?= (int)$p['id'] ?>"><button class="button" type="submit">حذف</button></form></div></td>
</tr>
<?php endwhile; ?>
</table></div>

</div>
<button type="button" class="section-toggle" id="projects-toggle" aria-expanded="false" aria-controls="projects-panel">📁 پروژه‌ها <span class="toggle-icon" aria-hidden="true">⌄</span></button>
<div class="stats-panel" id="projects-panel" hidden>
<div class="table-wrap"><table>
<tr><th>شناسه</th><th>عنوان</th><th>توضیحات</th><th>تصویر</th><th>عملیات</th></tr>
<?php while($proj = $projects->fetch_assoc()): ?>
<tr><td><?= (int)$proj['id'] ?></td><td><?= htmlspecialchars($proj['title']) ?></td><td><?= nl2br(htmlspecialchars($proj['description'])) ?></td>
<td><?php if (!empty($proj['image']) && file_exists("uploads/".$proj['image'])): ?><img src="uploads/<?= htmlspecialchars($proj['image']) ?>" alt=""><?php else: ?>بدون تصویر<?php endif; ?></td>
<td><div class="actions"><a class="button" href="project_manager.php?edit=<?= (int)$proj['id'] ?>">مدیریت پروژه</a></div></td></tr>
<?php endwhile; ?>
</table></div>
</div>
</main>
<script>
['stats','ready','custom','projects'].forEach(function(key){
 const toggle=document.getElementById(key+'-toggle'),panel=document.getElementById(key+'-panel');
 if(toggle&&panel){toggle.addEventListener('click',function(){const expanded=toggle.getAttribute('aria-expanded')==='true';toggle.setAttribute('aria-expanded',String(!expanded));panel.hidden=expanded;});}
});
const usersSearch=document.getElementById('registered-users-search'),usersTable=document.getElementById('registered-users'),usersCount=document.getElementById('registered-users-count');
if(usersSearch&&usersTable&&usersCount){const userRows=Array.from(usersTable.querySelectorAll('tr[data-user-row]'));function filterRegisteredUsers(){const q=usersSearch.value.trim().toLocaleLowerCase();let visible=0;userRows.forEach(function(row){const show=!q||row.textContent.toLocaleLowerCase().includes(q);row.hidden=!show;if(show)visible++;});usersCount.textContent=visible+' مورد از '+userRows.length+' کاربر این صفحه';}usersSearch.addEventListener('input',filterRegisteredUsers);filterRegisteredUsers();}
document.querySelectorAll('.filter-bar').forEach(function(bar){
 const table=document.getElementById(bar.dataset.filterTarget);if(!table)return;
 const search=bar.querySelector('input[type="search"]'),selects=bar.querySelectorAll('select'),category=selects[0],stock=selects[1],count=bar.querySelector('.filter-count');
 const rows=Array.from(table.querySelectorAll('tr[data-category]'));
 Array.from(new Set(rows.map(r=>r.dataset.category||'بدون دسته‌بندی'))).sort().forEach(function(name){const o=document.createElement('option');o.value=name;o.textContent=name;category.appendChild(o)});
 function apply(){const q=search.value.trim().toLocaleLowerCase();let visible=0;rows.forEach(function(row){const text=row.textContent.toLocaleLowerCase(),cat=row.dataset.category||'بدون دسته‌بندی',qty=Number(row.dataset.stock||0);const okText=!q||text.includes(q),okCat=!category.value||cat===category.value,okStock=!stock||!stock.value||(stock.value==='available'?qty>0:qty<=0);const show=okText&&okCat&&okStock;row.hidden=!show;if(show)visible++});count.textContent=visible+' مورد از '+rows.length+' مورد';}
 search.addEventListener('input',apply);category.addEventListener('change',apply);if(stock)stock.addEventListener('change',apply);apply();
});
function openModal(id){const el=document.getElementById('modal-'+id);if(el)el.style.display='block'}
function closeModal(id){const el=document.getElementById('modal-'+id);if(el)el.style.display='none'}
window.addEventListener('click',function(event){document.querySelectorAll('.modal').forEach(function(m){if(event.target===m)m.style.display='none'})});
</script>
<script src="assets/js/site-locale.js?v=1"></script>

<!-- Safe deployment trigger: standalone registered-users page -->
</body>
</html>