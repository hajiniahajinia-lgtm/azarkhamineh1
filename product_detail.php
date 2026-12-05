<?php
session_start();
if (empty($_SESSION['cart_csrf'])) {
    $_SESSION['cart_csrf'] = bin2hex(random_bytes(32));
}
$cartCsrf = $_SESSION['cart_csrf'];
if (empty($_SESSION['favorite_csrf'])) { $_SESSION['favorite_csrf'] = bin2hex(random_bytes(32)); }
$favoriteCsrf = $_SESSION['favorite_csrf'];
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/image_processing.php';
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT) ?: 0;
if ($id < 1) { http_response_code(404); exit('محصول یافت نشد.'); }
$stmt = $conn->prepare("SELECT p.*, c.name AS category_name, CASE WHEN p.base_price_irr IS NOT NULL AND p.base_price_rate_irr_per_usd IS NOT NULL AND p.base_price_rate_irr_per_usd > 0 AND er.rate_irr_per_usd IS NOT NULL THEN (CAST(p.base_price_irr AS DECIMAL(30,10)) * CAST(er.rate_irr_per_usd AS DECIMAL(30,10))) / CAST(p.base_price_rate_irr_per_usd AS DECIMAL(30,10)) ELSE p.price END AS display_price FROM products p LEFT JOIN categories c ON p.category_id=c.id LEFT JOIN exchange_rate_settings er ON er.id=1 WHERE p.id=? LIMIT 1");
$stmt->bind_param('i', $id); $stmt->execute();
$product = $stmt->get_result()->fetch_assoc();
if (!$product) { http_response_code(404); exit('محصول موجود نیست.'); }
$isFavorite = false;
if (!empty($_SESSION['user_id'])) {
    $favoriteCheck = $conn->prepare('SELECT 1 FROM user_favorites WHERE user_id = ? AND product_id = ? LIMIT 1');
    if ($favoriteCheck) { $favoriteUserId = (int)$_SESSION['user_id']; $favoriteCheck->bind_param('ii', $favoriteUserId, $id); $favoriteCheck->execute(); $isFavorite = (bool)$favoriteCheck->get_result()->fetch_row(); $favoriteCheck->close(); }
}
$galleryStmt = $conn->prepare('SELECT image FROM product_images WHERE product_id=?');
$galleryStmt->bind_param('i', $id); $galleryStmt->execute(); $gallery = $galleryStmt->get_result();
function e($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
function formatTomanAmount($value): string {
    $raw = trim((string)$value);
    if (!preg_match('/^(-?)([0-9]+)(?:\.([0-9]+))?$/D', $raw, $parts)) return $raw;
    $digits = ltrim($parts[2], '0');
    if ($digits === '') $digits = '0';
    // ریال به تومان تبدیل می‌شود؛ سپس چهار رقم پایانی بدون گردکردن صفر می‌شوند.
    $toman = strlen($digits) > 1 ? substr($digits, 0, -1) : '0';
    $toman = strlen($toman) > 4 ? substr($toman, 0, -4) . '0000' : '0';
    $toman = ltrim($toman, '0');
    if ($toman === '') $toman = '0';
    $toman = preg_replace('/\B(?=(\d{3})+(?!\d))/', ',', $toman);
    return ($parts[1] ?? '') . $toman;
}
$imageName = $product['image'] ?: 'default.png';
$canonicalUrl = 'https://azarkhamineh.kesug.com/product_detail.php?id=' . (int)$product['id'];
$seoDescription = trim(preg_replace('/\\s+/u', ' ', strip_tags((string)($product['description'] ?? ''))));
if ($seoDescription === '') { $seoDescription = 'مشاهده مشخصات، تصاویر و جزئیات محصول ' . (string)$product['name'] . ' در فروشگاه آذر خمینه.'; }
$seoDescription = function_exists('mb_substr') ? mb_substr($seoDescription, 0, 300, 'UTF-8') : substr($seoDescription, 0, 300);
$canonicalImageUrl = 'https://azarkhamineh.kesug.com/uploads/' . rawurlencode(basename($imageName));
$structuredImages = [$canonicalImageUrl];
while ($galleryImage = $gallery->fetch_assoc()) {
    $galleryImageName = preferredProductImage((string)($galleryImage['image'] ?? ''));
    if ($galleryImageName === '') { continue; }
    $galleryImageUrl = 'https://azarkhamineh.kesug.com/uploads/' . rawurlencode(basename($galleryImageName));
    if (!in_array($galleryImageUrl, $structuredImages, true)) { $structuredImages[] = $galleryImageUrl; }
}
$gallery->data_seek(0);
$productStructuredData = [
    '@context' => 'https://schema.org', '@type' => 'Product',
    'name' => (string)$product['name'], 'description' => $seoDescription,
    'image' => $structuredImages, 'brand' => ['@type' => 'Brand', 'name' => 'آذر خمینه']
];
if (!empty($product['sku'])) { $productStructuredData['sku'] = (string)$product['sku']; }
if (!empty($product['category_name'])) { $productStructuredData['category'] = (string)$product['category_name']; }
if (!empty($product['material'])) { $productStructuredData['material'] = (string)$product['material']; }
$schemaAvailability = ($product['type'] ?? '') === 'order'
    ? 'https://schema.org/PreOrder'
    : ((int)($product['stock'] ?? 0) > 0 ? 'https://schema.org/InStock' : 'https://schema.org/OutOfStock');
$productStructuredData['offers'] = [
    '@type' => 'Offer',
    'url' => $canonicalUrl,
    'priceCurrency' => 'IRR',
    'price' => (int)$product['display_price'],
    'availability' => $schemaAvailability
];
$breadcrumbItems = [
    ['@type' => 'ListItem', 'position' => 1, 'name' => 'صفحه اصلی', 'item' => 'https://azarkhamineh.kesug.com/']
];
if (!empty($product['category_name'])) {
    $breadcrumbItems[] = ['@type' => 'ListItem', 'position' => 2, 'name' => (string)$product['category_name'], 'item' => 'https://azarkhamineh.kesug.com/categories.php?id=' . (int)$product['category_id']];
}
$breadcrumbItems[] = ['@type' => 'ListItem', 'position' => count($breadcrumbItems) + 1, 'name' => (string)$product['name'], 'item' => $canonicalUrl];
$structuredGraph = [
    '@context' => 'https://schema.org',
    '@graph' => [
        $productStructuredData,
        ['@type' => 'BreadcrumbList', 'itemListElement' => $breadcrumbItems]
    ]
];
$imageName = preferredProductImage($imageName);
$isCustom = ($product['type'] ?? '') === 'order';
$isReady = ($product['type'] ?? '') === 'ready';
$availableStock = (int)($product['stock'] ?? 0);
$sellerPhone = preg_replace('/[^0-9+]/', '', (string)($product['seller_phone'] ?? ''));
$hasSellerPhone = $sellerPhone !== '' && preg_match('/^\\+?[0-9]{7,15}$/', $sellerPhone) === 1;
if (!$hasSellerPhone) {
    $sellerPhone = '09143506470';
    $hasSellerPhone = true;
}
?>
<!doctype html>
<html lang="fa" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="theme-color" content="#dceeff">
<meta name="description" content="<?=e($seoDescription)?>">
<meta name="robots" content="noindex,follow">
<link rel="canonical" href="<?=e($canonicalUrl)?>">
<meta property="og:type" content="product">
<meta property="og:locale" content="fa_IR">
<meta property="og:site_name" content="آذر خمینه">
<meta property="og:title" content="<?=e($product['name'])?> | آذر خمینه">
<meta property="og:description" content="<?=e($seoDescription)?>">
<meta property="og:url" content="<?=e($canonicalUrl)?>">
<meta property="og:image" content="<?=e($canonicalImageUrl)?>">
<script type="application/ld+json"><?=json_encode($structuredGraph, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)?></script>
<title><?=e($product['name'])?> | آذر خمینه</title>
<style>
:root{--blue:#dceeff;--blue-deep:#24577d;--pink:#ffe6f0;--pink-deep:#a64d73;--ink:#263746;--muted:#647586;--line:#d9e2eb;--shadow:0 8px 24px rgba(36,65,90,.10)}
*{box-sizing:border-box}
body{margin:0;padding:18px;font-family:Tahoma,Arial,sans-serif;direction:rtl;background:var(--blue);color:var(--ink);line-height:1.9}
.page{width:min(1050px,100%);margin:18px auto}
.topbar{display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap;margin-bottom:14px}
.brand{font-weight:800;color:var(--blue-deep);text-decoration:none}
.navlinks{display:flex;gap:8px;flex-wrap:wrap}
.navlinks a{background:#fff;color:var(--blue-deep);border:1px solid var(--line);border-radius:9px;padding:7px 12px;text-decoration:none;font-size:13px}
.product-card{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1.05fr);gap:26px;background:#fff;border:1px solid var(--line);border-radius:18px;padding:22px;box-shadow:var(--shadow)}
.gallery-panel{min-width:0}
.main-image-wrap{height:auto;display:block;background:#f7fafd;border:1px solid var(--line);border-radius:14px;overflow:hidden}
.main-image{display:block;width:100%;height:auto;max-width:100%;object-fit:contain;object-position:center;padding:0}
.thumbnails{display:flex;gap:9px;flex-wrap:wrap;margin-top:12px}
.thumbnails button{width:78px;height:78px;border:2px solid var(--line);border-radius:10px;background:#fff;padding:3px;overflow:hidden;cursor:pointer}
.thumbnails button.active{border-color:var(--pink-deep)}
.thumbnails img{width:100%;height:100%;object-fit:contain}\n.seller-call{width:100%;margin-top:12px;background:#e8f2e8;color:#315b3b;border:1px solid #c9dfcb;font-weight:700}
.details{min-width:0}
h1{font-size:clamp(22px,3vw,30px);line-height:1.5;margin:0 0 8px;color:var(--blue-deep)}
.category{display:inline-block;background:var(--pink);color:#713d55;border:1px solid #f3cadb;border-radius:30px;padding:3px 12px;font-size:13px}
.description{margin:16px 0;padding:13px 15px;background:#f8fbfe;border-radius:12px;white-space:normal}
.specs{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:8px;margin:14px 0}
.spec{padding:9px 11px;background:#f5f9fc;border:1px solid #e5edf4;border-radius:9px;min-width:0}
.spec b{display:block;color:var(--muted);font-size:12px;font-weight:500}
.spec span{display:block;overflow-wrap:anywhere;font-size:14px}
.price{font-size:23px;font-weight:800;color:#24577d;margin:18px 0}
.stock{font-size:13px;color:var(--muted)}
.actions{display:flex;gap:10px;align-items:center;flex-wrap:wrap;margin-top:16px}
.quantity{display:flex;align-items:center;gap:8px}
.quantity input{width:78px;padding:10px;border:1px solid #cbd7e2;border-radius:9px;font:inherit}
button,.btn{border:0;border-radius:10px;padding:11px 16px;font:inherit;text-decoration:none;cursor:pointer;display:inline-flex;align-items:center;justify-content:center}
.primary{background:#245f88;color:#fff}.primary:disabled{background:#aab7c2;cursor:not-allowed}
.secondary{background:var(--pink);color:#713d55;border:1px solid #f0c5d7}
.custom-note{padding:12px 14px;background:#fff5f8;border:1px solid #f2d2df;border-radius:11px;margin-top:14px;font-size:14px}
footer{text-align:center;color:var(--muted);font-size:12px;margin:20px}
@media(max-width:760px){body{padding:10px}.page{margin:8px auto}.product-card{grid-template-columns:1fr;padding:14px;gap:16px}.main-image-wrap{height:auto}.main-image{width:100%;height:auto}.specs{grid-template-columns:1fr 1fr}}
@media(max-width:390px){.specs{grid-template-columns:1fr}.actions>*{width:100%}.quantity{justify-content:space-between}}
.skip-link{position:fixed;top:10px;right:10px;z-index:1000;padding:10px 16px;background:#fff;color:#173e5d;border:2px solid #24577d;border-radius:8px;transform:translateY(-160%);text-decoration:none;font-weight:bold}
.skip-link:focus{transform:translateY(0);outline:3px solid #9b3f68;outline-offset:3px}
</style>
</head>
<body>
<a class="skip-link" href="#main-content">رفتن به محتوای اصلی</a>
<main class="page" id="main-content" tabindex="-1">
<header class="topbar">
<a class="brand" href="index.php">آذر خمینه</a>
<nav class="navlinks" aria-label="مسیرهای فروشگاه">
<a href="index.php">بازگشت به فروشگاه</a>
<a href="cart.php">سبد خرید</a>
</nav>
</header>
<article class="product-card">
<section class="gallery-panel" aria-label="تصاویر محصول">
<div class="main-image-wrap">
<img class="main-image" src="uploads/<?=e($imageName)?>" alt="<?=e($product['name'])?>" fetchpriority="high" decoding="async">
</div>
<div class="thumbnails">
<button type="button" class="active" aria-label="تصویر اصلی" data-image="uploads/<?=e($imageName)?>">
<img src="uploads/<?=e($imageName)?>" alt="" loading="lazy" decoding="async">
</button>
<?php if ($gallery->num_rows): while($g=$gallery->fetch_assoc()): ?>
<button type="button" aria-label="نمایش تصویر دیگر" data-image="uploads/<?=e(preferredProductImage((string)$g['image']))?>">
<img src="uploads/<?=e(preferredProductImage((string)$g['image']))?>" alt="" loading="lazy" decoding="async">
</button>
<?php endwhile; endif; ?>
</div>
<?php if (!empty($_SESSION['user_id'])): ?>
<form action="favorite_toggle.php" method="post" class="actions">
<input type="hidden" name="csrf_token" value="<?=e($favoriteCsrf)?>">
<input type="hidden" name="product_id" value="<?=(int)$product['id']?>">
<input type="hidden" name="return_to" value="product_detail.php">
<input type="hidden" name="action" value="<?=$isFavorite ? 'remove' : 'add'?>">
<button class="secondary" type="submit"><?=$isFavorite ? '♥ حذف از علاقه‌مندی‌ها' : '♡ افزودن به علاقه‌مندی‌ها'?></button>
</form>
<?php else: ?><p class="stock"><a href="login.php?next=favorites.php">برای ذخیره محصول وارد حساب کاربری شوید.</a></p><?php endif; ?>
</section>
<section class="details">
<h1><?=e($product['name'])?></h1>
<?php if (!empty($product['category_name'])): ?><span class="category"><?=e($product['category_name'])?></span><?php endif; ?>
<?php if (!empty($product['description'])): ?><div class="description"><?=nl2br(e($product['description']))?></div><?php endif; ?>
<div class="specs">
<div class="spec"><b>کد محصول</b><span><?=e($product['sku'] ?? '—')?></span></div>
<div class="spec"><b>جنس محصول</b><span><?=e($product['material'] ?? '—')?></span></div>
<div class="spec"><b>ابعاد محصول (سانتی‌متر)</b><span>ارتفاع: <?=e($product['height'] ?? '—')?> × عرض: <?=e($product['width'] ?? '—')?> × عمق: <?=e($product['depth'] ?? '—')?></span></div>
<div class="spec"><b>وزن</b><span><?=e($product['weight'] ?? '—')?></span></div>
<div class="spec"><b>جنس کف</b><span><?=e($product['floor_material'] ?? '—')?></span></div>
<div class="spec"><b>ابعاد کف</b><span><?=e($product['floor_size'] ?? '—')?></span></div>
<div class="spec"><b>ارتفاع کف</b><span><?=e($product['floor_height'] ?? '—')?></span></div>
<div class="spec"><b>طرح کف</b><span><?=e($product['floor_pattern'] ?? '—')?></span></div>
<div class="spec"><b>رنگ‌بندی</b><span><?=e($product['colors'] ?? '—')?></span></div>
</div>
<p class="stock"><?= $isCustom ? 'این محصول قابل سفارش و ساخت است.' : ($isReady ? ('موجودی ثبت‌شده: ' . $availableStock . ' عدد') : 'قابل سفارش') ?></p>
<div class="price"><?=e(formatTomanAmount($product['display_price']))?> تومان</div>
<?php if ($hasSellerPhone): ?>
<a class="btn seller-call" href="tel:<?=e($sellerPhone)?>">📞 تماس با فروشنده این محصول</a>
<?php endif; ?>
<?php if ($isCustom): ?>
<p><a class="btn secondary" href="custom_order_request.php">ثبت درخواست ساخت اختصاصی این محصول</a></p>
<?php endif; ?>
<form action="add_to_cart.php" method="post" class="actions">
<input type="hidden" name="product_id" value="<?=(int)$product['id']?>">
<input type="hidden" name="csrf_token" value="<?=e($cartCsrf)?>">
<label class="quantity">تعداد <input type="number" name="quantity" value="1" min="1" max="<?=$isReady ? max(1, $availableStock) : 999?>" required <?=$isReady && $availableStock < 1 ? "disabled" : ""?>></label>
<button class="primary" type="submit" <?=$isReady && $availableStock < 1 ? "disabled" : ""?>><?=$isReady && $availableStock < 1 ? "اتمام موجودی" : "افزودن به سبد خرید 🛒"?></button>
</form>
</section>
</article>
<footer>آذر خمینه | هنر و زیبایی چوب</footer>
</main>
<script>
const mainImage=document.querySelector('.main-image');
document.querySelectorAll('.thumbnails button').forEach(button=>{
  button.addEventListener('click',()=>{
    mainImage.src=button.dataset.image;
    document.querySelectorAll('.thumbnails button').forEach(item=>item.classList.remove('active'));
    button.classList.add('active');
  });
});
</script>
<script src="assets/js/site-locale.js?v=1"></script>
</body>
</html>
