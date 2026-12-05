<?php
if (session_status() !== PHP_SESSION_ACTIVE) { session_start(); }
require_once __DIR__ . "/db.php";
require_once __DIR__ . "/image_processing.php";
if (empty($_SESSION['cart_csrf'])) $_SESSION['cart_csrf'] = bin2hex(random_bytes(32));
$cartCsrf = $_SESSION['cart_csrf'];
$cat_id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$cat_id || $cat_id < 1) { http_response_code(400); exit("دسته‌بندی معتبر نیست."); }
$stmt = $conn->prepare("SELECT id, name FROM categories WHERE id = ? LIMIT 1");
$stmt->bind_param("i", $cat_id); $stmt->execute();
$category = $stmt->get_result()->fetch_assoc();
if (!$category) { http_response_code(404); exit("دسته‌بندی پیدا نشد."); }
$stmt = $conn->prepare("SELECT id, name, sku, price, image, stock, type FROM products WHERE category_id = ? ORDER BY id DESC");
$stmt->bind_param("i", $cat_id); $stmt->execute();
$products = $stmt->get_result();
function category_e($value) { return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8"); }
?>
<!doctype html>
<html lang="fa" dir="rtl">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="theme-color" content="#dceeff">
<meta name="description" content="مشاهده محصولات دسته <?=category_e($category['name'])?> در فروشگاه آذر خمینه؛ بررسی تصاویر، مشخصات، قیمت و وضعیت موجودی محصولات چوبی.">
<meta name="robots" content="noindex,follow">
<link rel="canonical" href="https://azarkhamineh.kesug.com/categories.php?id=<?=(int)$category['id']?>">
<meta property="og:type" content="website">
<meta property="og:locale" content="fa_IR">
<meta property="og:site_name" content="آذر خمینه">
<meta property="og:title" content="<?=category_e($category['name'])?> | آذر خمینه">
<meta property="og:description" content="محصولات دسته <?=category_e($category['name'])?> در فروشگاه آذر خمینه.">
<meta property="og:url" content="https://azarkhamineh.kesug.com/categories.php?id=<?=(int)$category['id']?>">
<title><?=category_e($category['name'])?> | آذر خمینه</title>
<?php
$categoryBreadcrumb = [
    ['@type' => 'ListItem', 'position' => 1, 'name' => 'صفحه اصلی', 'item' => 'https://azarkhamineh.kesug.com/'],
    ['@type' => 'ListItem', 'position' => 2, 'name' => (string)$category['name'], 'item' => 'https://azarkhamineh.kesug.com/categories.php?id=' . (int)$category['id']]
];
$categoryStructuredData = [
    '@context' => 'https://schema.org',
    '@type' => 'BreadcrumbList',
    'itemListElement' => $categoryBreadcrumb
];
?>
<script type="application/ld+json"><?=json_encode($categoryStructuredData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)?></script>
<style>
:root{--blue:#dceeff;--blue-deep:#24577d;--pink:#ffe6f0;--pink-deep:#a64d73;--ink:#263746;--muted:#647586;--line:#d9e2eb;--shadow:0 8px 24px rgba(36,65,90,.10)}
*{box-sizing:border-box}
body{margin:0;font-family:Tahoma,Arial,sans-serif;background:var(--blue);color:var(--ink);direction:rtl;line-height:1.8}
.container{width:min(1150px,calc(100% - 28px));margin:20px auto}
.topbar{display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;margin-bottom:16px}
.brand{font-weight:800;color:var(--blue-deep);text-decoration:none}
.top-links{display:flex;gap:8px;flex-wrap:wrap}
.top-links a{background:#fff;color:var(--blue-deep);border:1px solid var(--line);border-radius:9px;padding:8px 12px;text-decoration:none;font-size:13px}
.heading{background:var(--pink);border:1px solid #f3cadb;border-radius:14px;padding:14px 18px;margin:0 0 18px;color:#713d55;font-size:21px}
.browse-tools{display:grid;grid-template-columns:1fr 180px;gap:8px 12px;align-items:center;background:#fff;border:1px solid var(--line);border-radius:13px;padding:13px;margin-bottom:15px;box-shadow:var(--shadow)}.browse-tools label{font-size:12px;color:var(--muted)}.browse-tools input,.browse-tools select{width:100%;min-width:0;padding:10px;border:1px solid #cbd7e2;border-radius:9px;background:#fff;font:inherit;color:var(--ink)}#result-count{grid-column:1/-1;margin:0;font-size:12px;color:var(--muted)}.products{display:block;column-count:4;column-gap:17px}
.product-card{display:inline-block;vertical-align:top;width:100%;height:auto;min-width:0;margin:0 0 17px;break-inside:avoid;-webkit-column-break-inside:avoid;background:#fff;border:1px solid var(--line);border-radius:15px;padding:10px;box-shadow:var(--shadow);transition:box-shadow .18s;overflow:hidden}.product-card:hover{box-shadow:0 12px 28px #24415a30}
.image-wrap{height:auto;min-height:0;position:relative;background:#f7fafd;border:1px solid #e8eef4;border-radius:11px;display:block;overflow:hidden}.image-wrap a{display:block;width:100%;height:auto}.image-wrap img{display:block;width:100%;height:auto;object-fit:contain;object-position:center;padding:0;transition:transform .2s}.product-card:hover .image-wrap img{transform:scale(1.015)}
@media(max-width:980px){.products{column-count:3;column-gap:12px}.product-card{margin-bottom:12px}}
@media(max-width:700px){.products{column-count:2;column-gap:10px}.product-card{margin-bottom:10px;padding:8px;border-radius:11px}}
@media(max-width:380px){.products{column-count:2}}
.product-type-badge{position:absolute;top:10px;right:10px;z-index:2;display:inline-block;padding:5px 11px;border:1px solid rgba(255,255,255,.28);border-radius:8px;background:rgba(36,87,125,.38);color:rgba(255,255,255,.96);font-size:12px;font-weight:700;line-height:1.6;box-shadow:0 2px 7px rgba(0,0,0,.10);backdrop-filter:blur(2px);-webkit-backdrop-filter:blur(2px);pointer-events:none}.product-type-badge.orderable{background:rgba(166,77,115,.38)}
.product-card h2{font-size:16px;line-height:1.7;margin:11px 0 5px;color:var(--blue-deep)}
.meta{font-size:13px;color:var(--muted);margin:2px 0}
.price{font-weight:800;color:#24577d;margin:7px 0 6px;font-size:15px}.stock-state{font-size:12px;color:var(--muted);margin:0 0 9px}.stock-state.out{color:#a13c5e;font-weight:bold}.product-card h2{overflow-wrap:anywhere}
.actions{margin-top:auto;display:grid;gap:8px}
.actions a,.actions button{display:block;width:100%;padding:9px 11px;border:0;border-radius:9px;text-align:center;text-decoration:none;font:inherit;font-size:13px;font-weight:bold;cursor:pointer}
.view-btn{width:max-content!important;justify-self:center;padding:3px 10px!important;border:1px solid rgba(36,87,125,.35)!important;background:rgba(255,255,255,.18);color:#24577d;font-size:11px!important;font-weight:normal!important;line-height:1.6;backdrop-filter:blur(4px);-webkit-backdrop-filter:blur(4px)}
.order-btn{background:var(--pink);color:#713d55}
.cart-form{border-top:1px solid #edf1f5;padding-top:8px}
.cart-form label{font-size:13px}
.quantity{width:75px;padding:7px;border:1px solid #cbd7e2;border-radius:8px;font:inherit;margin-right:5px}
.cart-btn{background:#245f88;color:#fff}.cart-btn:disabled{background:#aab7c2;cursor:not-allowed}
.empty{grid-column:1/-1;background:#fff;border:1px dashed #b6c9d9;border-radius:14px;padding:28px;text-align:center;color:var(--muted)}
@media(max-width:520px){.browse-tools{grid-template-columns:1fr}.container{width:calc(100% - 18px);margin:10px auto}.product-card{padding:8px;border-radius:11px}.product-card h2{font-size:14px}.meta{font-size:11px}.price{font-size:13px}.actions a,.actions button{font-size:11px;padding:8px 5px}.quantity{width:62px}}
.empty{column-span:all}
.skip-link{position:fixed;top:10px;right:10px;z-index:1000;padding:10px 16px;background:#fff;color:#173e5d;border:2px solid #24577d;border-radius:8px;transform:translateY(-160%);text-decoration:none;font-weight:bold}
.skip-link:focus{transform:translateY(0);outline:3px solid #9b3f68;outline-offset:3px}
</style>
</head>
<body>
<a class="skip-link" href="#main-content">رفتن به محتوای اصلی</a>
<main class="container" id="main-content" tabindex="-1">
<header class="topbar">
<a class="brand" href="index.php">آذر خمینه</a>
<nav class="top-links" aria-label="مسیرهای فروشگاه">
<a href="index.php">بازگشت به فروشگاه</a><a href="cart.php">🛒 مشاهده سبد خرید</a>
</nav>
</header>
<h1 class="heading">دسته‌بندی: <?=category_e($category['name'])?></h1>
<section class="browse-tools" aria-label="جست‌وجو و مرتب‌سازی محصولات">
<label for="product-search">جست‌وجو در این دسته</label>
<input id="product-search" type="search" placeholder="نام محصول یا کد محصول..." autocomplete="off">
<label for="product-sort">مرتب‌سازی</label>
<select id="product-sort"><option value="newest">جدیدترین</option><option value="price-low">ارزان‌ترین</option><option value="price-high">گران‌ترین</option><option value="name">نام محصول</option></select>
<p id="result-count" aria-live="polite"></p></section>
<section class="products" id="category-products">
<?php if ($products->num_rows > 0): ?>
<?php while ($p = $products->fetch_assoc()): ?>
<?php $isReady = ($p['type'] ?? '') === 'ready'; $stock = (int)($p['stock'] ?? 0); ?>
<article class="product-card" data-name="<?=category_e(strtolower($p['name']))?>" data-sku="<?=category_e(strtolower($p['sku'] ?? ''))?>" data-price="<?=(float)$p['price']?>" data-id="<?=(int)$p['id']?>">
<div class="image-wrap">
<?php if (!empty($p['image'])): ?>
<a href="product_detail.php?id=<?=(int)$p['id']?>" aria-label="مشاهده <?=category_e($p['name'])?>"><img src="uploads/<?=rawurlencode(preferredProductImage((string)$p['image']))?>" alt="<?=category_e($p['name'])?>" loading="lazy" decoding="async"></a>
<span class="product-type-badge <?=$isReady ? 'ready' : 'orderable'?>"><?=$isReady ? 'آماده ارسال' : 'قابل سفارش'?></span>
<?php else: ?><span>تصویر محصول ثبت نشده است</span><?php endif; ?>
</div>
<div class="actions">
<a class="view-btn" href="product_detail.php?id=<?=(int)$p['id']?>">جزئیات</a>
<form class="cart-form" method="post" action="add_to_cart.php">
<input type="hidden" name="csrf_token" value="<?=category_e($cartCsrf)?>">
<input type="hidden" name="product_id" value="<?=(int)$p['id']?>">
<label for="qty-<?=(int)$p['id']?>">تعداد:</label>
<input class="quantity" id="qty-<?=(int)$p['id']?>" type="number" name="quantity" min="1" max="<?=$isReady ? max(1, $stock) : 999?>" value="1" <?=$isReady && $stock < 1 ? "disabled" : ""?>>
<button class="cart-btn" type="submit" <?=$isReady && $stock < 1 ? "disabled" : ""?>><?=$isReady && $stock < 1 ? "اتمام موجودی" : "افزودن به سبد خرید"?></button>
</form>
<a class="order-btn" href="buy.php?product_id=<?=(int)$p['id']?>">ثبت سفارش مستقیم</a>
</div>
</article>
<?php endwhile; ?>
<?php else: ?><div class="empty">محصولی در این دسته وجود ندارد.</div><?php endif; ?>
</section>
</main>
<script>
(()=>{
 const search=document.getElementById("product-search"),sort=document.getElementById("product-sort"),grid=document.getElementById("category-products"),count=document.getElementById("result-count");
 if(!search||!sort||!grid||!count)return;
 const cards=[...grid.querySelectorAll(".product-card")];
 const normalize=s=>(s||"").toLocaleLowerCase("fa").replace(/[يى]/g,"ی").replace(/ك/g,"ک").trim();
 function update(){
  const q=normalize(search.value);
  const visible=cards.filter(card=>{const match=normalize(card.dataset.name+" "+card.dataset.sku).includes(q);card.hidden=!match;return match;});
  visible.sort((a,b)=>{if(sort.value==="price-low")return Number(a.dataset.price)-Number(b.dataset.price);if(sort.value==="price-high")return Number(b.dataset.price)-Number(a.dataset.price);if(sort.value==="name")return normalize(a.dataset.name).localeCompare(normalize(b.dataset.name),"fa");return Number(b.dataset.id)-Number(a.dataset.id);});
  visible.forEach(card=>grid.appendChild(card));
  count.textContent=visible.length+" محصول از "+cards.length+" محصول";
 }
 search.addEventListener("input",update);sort.addEventListener("change",update);update();
})();
</script>
<script src="assets/js/site-locale.js?v=1"></script>
</body>
</html>
