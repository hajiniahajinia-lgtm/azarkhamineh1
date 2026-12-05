<?php
session_start();
require_once __DIR__ . '/db.php';
if (empty($_SESSION['user_id'])) { header('Location: login.php?next=favorites.php'); exit; }
$userId = (int)$_SESSION['user_id'];
if (empty($_SESSION['favorite_csrf'])) $_SESSION['favorite_csrf'] = bin2hex(random_bytes(32));
$csrf = $_SESSION['favorite_csrf'];
$stmt = $conn->prepare("SELECT p.id, p.name, p.sku, p.price, p.image, p.stock, p.type, c.name AS category_name
 FROM user_favorites f INNER JOIN products p ON p.id=f.product_id
 LEFT JOIN categories c ON c.id=p.category_id WHERE f.user_id=? ORDER BY f.created_at DESC");
if (!$stmt) { error_log('Favorites lookup prepare failed: ' . $conn->error); http_response_code(500); exit('دریافت فهرست علاقه‌مندی‌ها ممکن نیست.'); }
$stmt->bind_param('i', $userId); $stmt->execute(); $items = $stmt->get_result();
function favorite_e($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
?>
<!doctype html><html lang="fa" dir="rtl"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="theme-color" content="#dceeff">
<title>علاقه‌مندی‌های من | آذر خمینه</title>
<style>
*{box-sizing:border-box}body{margin:0;padding:14px;background:#dceeff;color:#263746;font:15px/1.8 Tahoma,Arial,sans-serif}.page{width:min(1050px,100%);margin:15px auto}.top{display:flex;justify-content:space-between;gap:10px;flex-wrap:wrap;align-items:center;margin-bottom:16px}.top a,.action{display:inline-block;padding:8px 12px;border-radius:9px;text-decoration:none;background:#245f88;color:#fff;border:0;font:inherit;cursor:pointer}.heading{background:#ffe6f0;color:#713d55;padding:14px 17px;border-radius:12px}.grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(210px,1fr));gap:14px}.item{background:#fff;border:1px solid #d9e2eb;border-radius:14px;padding:12px;min-width:0}.image{height:190px;background:#f7fafd;border-radius:10px;display:flex;align-items:center;justify-content:center}.image img{max-width:100%;max-height:100%;object-fit:contain}.item h2{font-size:16px;color:#24577d}.muted{color:#647586;font-size:13px}.price{font-weight:bold;color:#24577d}.actions{display:flex;gap:7px;flex-wrap:wrap}.actions a,.actions button{flex:1;text-align:center;padding:8px 6px;border:0;border-radius:8px;text-decoration:none;font:inherit;font-size:13px;cursor:pointer}.view{background:#eaf3fb;color:#24577d}.remove{background:#ffe6f0;color:#713d55}.empty{background:#fff;border:1px dashed #b6c9d9;border-radius:14px;padding:28px;text-align:center;color:#647586}@media(max-width:480px){body{padding:9px}.grid{grid-template-columns:repeat(2,minmax(0,1fr));gap:8px}.item{padding:8px}.image{height:140px}.item h2{font-size:14px}.actions{flex-direction:column}}
</style></head><body><main class="page">
<header class="top"><strong>آذر خمینه | علاقه‌مندی‌های من</strong><nav><a href="profile.php">پروفایل</a> <a href="index.php">فروشگاه</a></nav></header>
<h1 class="heading">محصولات ذخیره‌شده</h1>
<?php if (isset($_GET['updated'])): ?><p role="status">فهرست علاقه‌مندی‌ها به‌روزرسانی شد.</p><?php endif; ?>
<section class="grid">
<?php if ($items->num_rows > 0): while ($item=$items->fetch_assoc()): ?>
<article class="item"><div class="image"><?php if (!empty($item['image'])): ?><img src="uploads/<?=rawurlencode(basename((string)$item['image']))?>" alt="<?=favorite_e($item['name'])?>" loading="lazy"><?php else: ?>بدون تصویر<?php endif; ?></div>
<h2><?=favorite_e($item['name'])?></h2><?php if (!empty($item['category_name'])): ?><p class="muted"><?=favorite_e($item['category_name'])?></p><?php endif; ?>
<p class="price"><?=number_format((float)$item['price'])?> تومان</p>
<div class="actions"><a class="view" href="product_detail.php?id=<?=(int)$item['id']?>">مشاهده محصول</a>
<form method="post" action="favorite_toggle.php"><input type="hidden" name="csrf_token" value="<?=favorite_e($csrf)?>"><input type="hidden" name="product_id" value="<?=(int)$item['id']?>"><input type="hidden" name="action" value="remove"><input type="hidden" name="return_to" value="favorites.php"><button class="remove" type="submit">حذف از علاقه‌مندی</button></form></div></article>
<?php endwhile; else: ?><div class="empty">هنوز محصولی به علاقه‌مندی‌ها اضافه نکرده‌اید.<br><a href="index.php">مشاهده محصولات فروشگاه</a></div><?php endif; ?>
</section></main><script src="assets/js/site-locale.js?v=1"></script>
</body></html><?php $stmt->close(); ?>
