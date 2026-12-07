<?php
session_start();
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/image_processing.php';

if (empty($_SESSION['cart_csrf'])) {
    $_SESSION['cart_csrf'] = bin2hex(random_bytes(32));
}
if (empty($_SESSION['contact_csrf'])) {
    $_SESSION['contact_csrf'] = bin2hex(random_bytes(32));
}
$contactNotices = [
    'sent' => 'پیام شما با موفقیت ثبت شد. در اولین فرصت با شما تماس می‌گیریم.',
    'invalid' => 'اطلاعات واردشده معتبر نیست؛ لطفاً فرم را بررسی کنید.',
    'wait' => 'لطفاً پیش از ارسال پیام دیگری کمی صبر کنید.',
    'error' => 'ثبت پیام انجام نشد. لطفاً بعداً دوباره تلاش کنید.'
];
$contactNotice = $contactNotices[(string)($_GET['contact'] ?? '')] ?? '';

$categories = $conn->query("SELECT c.id, c.name, COUNT(p.id) AS total,
    (SELECT p2.image FROM products p2 WHERE p2.category_id=c.id AND p2.image IS NOT NULL AND p2.image<>'' ORDER BY p2.id DESC LIMIT 1) AS sample_image
    FROM categories c LEFT JOIN products p ON p.category_id=c.id
    GROUP BY c.id, c.name ORDER BY c.name ASC");
$categoryRows = $categories ? $categories->fetch_all(MYSQLI_ASSOC) : [];
$slider = $conn->query("SELECT * FROM slider ORDER BY id DESC");
$projects = $conn->query("SELECT * FROM projects ORDER BY id DESC");
$cartCount = is_array($_SESSION['cart'] ?? null) ? array_sum($_SESSION['cart']) : 0;
function e($value) { return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); }
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="theme-color" content="#dceeff">
<meta name="description" content="آذر خمینه؛ ساخت و عرضه صندلی چوبی خم‌کاری‌شده با چوب راش و گردو، محصولات الهام‌گرفته از سبک لهستانی، سفارش ساخت اختصاصی و مشاهده نمونه‌کارها.">
<meta name="robots" content="index,follow">
<link rel="canonical" href="https://azarkhamineh.ir/">
<meta property="og:type" content="website">
<meta property="og:locale" content="fa_IR">
<meta property="og:site_name" content="آذر خمینه">
<meta property="og:title" content="آذر خمینه | ساخت صندلی چوبی خم‌کاری‌شده با بخار">
<meta property="og:description" content="ساخت صندلی چوبی خم‌کاری‌شده با چوب راش و گردو، سفارش اختصاصی و مشاهده نمونه‌کارهای آذر خمینه.">
<meta property="og:url" content="https://azarkhamineh.ir/">
<script type="application/ld+json">
{
  "@context": "https://schema.org",
  "@graph": [
    {
      "@type": "WebSite",
      "@id": "https://azarkhamineh.ir/#website",
      "url": "https://azarkhamineh.ir/",
      "name": "آذر خمینه",
      "inLanguage": "fa-IR"
    },
    {
      "@type": "Organization",
      "@id": "https://azarkhamineh.ir/#organization",
      "name": "آذر خمینه",
      "url": "https://azarkhamineh.ir/",
      "description": "ساخت و عرضه صندلی‌های چوبی خم‌کاری‌شده با چوب راش و گردو و پذیرش سفارش ساخت اختصاصی."
    }
  ]
}
</script>
<title>آذر خمینه | وب‌سایت رسمی تولید صندلی چوبی خم‌کاری‌شده</title>
<style>
:root{--blue:#dceeff;--blue-deep:#24577d;--pink:#ffe6f0;--pink-deep:#a64d73;--ink:#263746;--muted:#647586;--white:#fff;--line:#d9e2eb;--shadow:0 8px 24px rgba(36,65,90,.10)}
*{box-sizing:border-box}
html{scroll-behavior:smooth;scroll-padding-top:90px}
body{width:100%;min-width:0;margin:0;font-family:Tahoma,Arial,sans-serif;background-color:#eadbc8;background-image:radial-gradient(ellipse at 12% 8%,rgba(255,255,255,.58),transparent 38%),radial-gradient(ellipse at 88% 72%,rgba(166,119,76,.12),transparent 44%),repeating-linear-gradient(92deg,rgba(119,78,46,.035) 0,rgba(119,78,46,.035) 1px,transparent 1px,transparent 17px),repeating-linear-gradient(2deg,rgba(255,255,255,.13) 0,rgba(255,255,255,.13) 2px,transparent 2px,transparent 42px),linear-gradient(135deg,#f0e4d4 0%,#e7d5c0 48%,#f2e7d9 100%);background-attachment:fixed;color:var(--ink);line-height:1.8}
a{color:inherit}
.site-header{height:300px!important;min-height:300px!important;display:flex;flex-direction:column;justify-content:center;position:relative;z-index:30;isolation:isolate;background-color:#382319;background-image:linear-gradient(110deg,rgba(20,12,7,.62),rgba(20,12,7,.38)),var(--workshop-slide,linear-gradient(115deg,#503321 0%,#70482e 32%,#3c281d 68%,#65432c 100%));background-size:cover;background-position:center 48%;background-repeat:no-repeat;border-bottom:3px solid #b58a5a;box-shadow:inset 0 1px 0 rgba(255,235,205,.18),0 5px 18px rgba(26,19,14,.18);color:#fff;padding:42px 18px;text-align:center;transition:background-image .5s ease}
.header-menu{position:absolute;top:14px;left:14px;z-index:35}
.menu-toggle{width:42px;height:42px;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:5px;border:1px solid rgba(255,255,255,.5);border-radius:10px;background:rgba(255,255,255,.14);cursor:pointer;padding:8px}
.menu-toggle span{display:block;width:21px;height:2px;border-radius:2px;background:#fff}
.menu-toggle:hover,.menu-toggle:focus-visible{background:rgba(255,255,255,.26);outline:2px solid rgba(255,255,255,.5);outline-offset:2px}
.header-menu-panel{position:absolute;top:50px;left:0;width:210px;max-height:75vh;overflow-y:auto;padding:7px;background:#fff;border:1px solid #d9e2eb;border-radius:12px;box-shadow:0 12px 30px rgba(15,35,52,.22);display:none;text-align:right}
.menu-category-toggle{display:flex;align-items:center;justify-content:space-between;width:100%;padding:9px 12px;border:0;border-radius:8px;background:#fceaf1;color:#713d55;font-family:inherit;font-size:14px;font-weight:bold;text-align:right;cursor:pointer}
.menu-category-toggle:hover,.menu-category-toggle:focus-visible{background:#f7dce7;outline:2px solid #e8b9cc;outline-offset:1px}
.menu-category-arrow{font-size:17px;transition:transform .2s}
.menu-category-toggle[aria-expanded="true"] .menu-category-arrow{transform:rotate(180deg)}
.menu-category-list{display:grid;gap:3px;padding:4px 8px 7px 0;border-right:2px solid #f0c9d8;margin-right:8px}
.menu-category-list[hidden]{display:none!important}
.header-menu.open .header-menu-panel{display:grid;gap:3px}
.header-menu-panel a{display:block;padding:9px 12px;border-radius:8px;color:#24577d;text-decoration:none;font-size:14px}
.header-menu-panel a:hover,.header-menu-panel a:focus{background:#ffe6f0;color:#713d55}
@media(max-width:700px){.site-header{height:250px!important;min-height:250px!important;padding:38px 58px}.header-menu{top:12px;left:10px}.menu-toggle{width:39px;height:39px}.header-menu-panel{width:178px}}
.brand{font-size:clamp(25px,4vw,38px);font-weight:800;margin:0}
.tagline{margin:6px 0 0;color:#eaf5ff;font-size:14px}
.nav-wrap{position:sticky;top:0;z-index:20;background:#173e5d;box-shadow:0 4px 14px #183d5c22}
.top-menu{max-width:1200px;margin:auto;padding:8px 14px;display:flex;align-items:center;justify-content:center;gap:7px;flex-wrap:wrap}
.top-menu a{color:#fff;text-decoration:none;padding:8px 13px;border-radius:9px;font-size:13px;transition:.2s}
.top-menu a:hover,.top-menu a:focus{background:#ffffff25}
.top-menu .cart-link{background:#f6cfe0;color:#63334a;font-weight:bold}
.top-menu .favorite-link{background:#e7f1fb;color:#24577d;font-weight:bold}
.top-menu .orders-link{background:#e8f2e8;color:#315b3b;font-weight:bold}
.top-menu .admin-dashboard-link{background:#f4d35e;color:#493b08;font-weight:bold;border:2px solid #d1a91f;box-shadow:0 3px 0 #b38d12}
.top-menu .admin-dashboard-link:hover{background:#ffe58a;color:#302600}
.category-dropdown{position:relative}
.category-toggle{border:1px solid rgba(255,255,255,.28);background:rgba(255,255,255,.12);color:#fff;padding:8px 13px;border-radius:9px;font:inherit;font-size:13px;cursor:pointer}
.category-toggle:hover,.category-toggle:focus-visible{background:#ffffff25;outline:2px solid rgba(255,255,255,.35);outline-offset:2px}
.category-dropdown-panel{position:absolute;top:calc(100% + 8px);right:0;min-width:220px;max-width:min(290px,calc(100vw - 24px));max-height:65vh;overflow-y:auto;display:none;padding:7px;background:#fff;border:1px solid var(--line);border-radius:12px;box-shadow:0 12px 28px rgba(15,35,52,.2);text-align:right}
.category-dropdown.open .category-dropdown-panel{display:grid;gap:3px}
.category-dropdown-panel a{display:block;padding:8px 11px;border-radius:8px;color:#24577d;text-decoration:none;font-size:13px;white-space:normal}
.category-dropdown-panel a:hover,.category-dropdown-panel a:focus{background:#ffe6f0;color:#713d55}
.category-dropdown-divider{height:1px;background:#e4eaf0;margin:4px 3px}
.container{width:min(1200px,calc(100% - 30px));margin:22px auto}
.category-panel{background:#fff;border:1px solid var(--line);border-radius:16px;padding:14px 18px;box-shadow:var(--shadow)}
.category-heading{font-weight:bold;margin:0 0 8px}
.categories{display:flex;gap:8px;flex-wrap:wrap}
.categories a{display:inline-flex;gap:6px;align-items:center;text-decoration:none;background:var(--pink);color:#66364d;border:1px solid #f3c8d9;padding:6px 12px;border-radius:30px;font-size:13px}
.categories a:hover{background:#f8d4e2}
.slider{margin:20px auto;overflow:hidden;border-radius:18px;box-shadow:var(--shadow);background:#fff}
.slider img{width:100%;max-height:390px;object-fit:cover;display:block}
.hero-note{background:linear-gradient(120deg,#fff,#fff4f8);border:1px solid #f3d5e1;border-radius:16px;padding:22px;text-align:center;margin:20px 0}
.hero-note h2{margin:0 0 5px;font-size:clamp(20px,3vw,28px);color:var(--blue-deep)}
.hero-note p{margin:0;color:var(--muted)}
.section{margin:30px 0}
.section-title{display:flex;align-items:center;gap:10px;margin:0 0 15px;padding:12px 17px;background:var(--pink);border:1px solid #f3cadb;border-radius:13px;color:#67364d;font-size:20px}
.section-title:before{content:"";width:5px;height:25px;border-radius:5px;background:var(--pink-deep)}
/* Pinterest-style masonry: each category image keeps its natural proportions. */
.category-cards{display:block;column-count:4;column-gap:18px}
.category-card{position:relative;display:inline-block;width:100%;height:auto;min-width:0;aspect-ratio:auto;overflow:hidden;break-inside:avoid;-webkit-column-break-inside:avoid;margin:0 0 18px;border-radius:16px;background:#fff;box-shadow:var(--shadow);text-decoration:none;color:#fff;vertical-align:top}
.category-card img{display:block;width:100%;height:auto;object-fit:contain;transition:transform .25s}
.category-card:hover img{transform:scale(1.04)}
.category-card-overlay{position:absolute;inset:auto 0 0;display:flex;flex-direction:column;justify-content:flex-end;gap:2px;padding:15px;background:linear-gradient(transparent,rgba(15,35,52,.82))}
.category-card-overlay strong{font-size:17px}
.category-card-overlay small{font-size:12px;color:#f1f6fb}
@media(max-width:980px){.category-cards{column-count:3;column-gap:12px}.category-card{margin-bottom:12px}}
@media(max-width:700px){.category-cards{column-count:2;column-gap:10px}.category-card{border-radius:12px;margin-bottom:10px}.category-card-overlay{padding:9px}.category-card-overlay strong{font-size:14px}}
@media(max-width:380px){.category-cards{column-count:2}}
.products{display:grid;grid-template-columns:repeat(auto-fill,minmax(225px,1fr));gap:18px}
.product{min-width:0;position:relative;overflow:hidden;aspect-ratio:2/3;border-radius:16px;background:#fff;box-shadow:var(--shadow);transition:transform .2s,box-shadow .2s}
.product:hover{transform:translateY(-3px);box-shadow:0 12px 28px #24415a30}
.product-image-link{position:absolute;inset:0;display:block;color:#fff;text-decoration:none}
.product-image-link img{display:block;width:100%;height:100%;object-fit:cover;object-position:center;background:#fff;padding:0}
.product-image-link:after{content:"";position:absolute;inset:45% 0 0;background:linear-gradient(transparent,rgba(15,35,52,.72))}
.product-image-link span{position:absolute;z-index:1;bottom:12px;right:12px;left:auto;text-align:center;padding:3px 9px;border:1px solid rgba(255,255,255,.55);border-radius:7px;background:rgba(255,255,255,.16);color:#fff;font-weight:normal;font-size:11px;line-height:1.6;box-shadow:none;backdrop-filter:blur(5px);-webkit-backdrop-filter:blur(5px)}
.product-image-link:hover span{background:rgba(255,255,255,.28)}
.empty-state{background:#fff;border:1px dashed #b6c9d9;border-radius:14px;padding:24px;text-align:center;color:var(--muted)}
.projects-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(240px,1fr));gap:18px}
.project-item{background:#fff;border:1px solid var(--line);border-radius:16px;padding:14px;box-shadow:var(--shadow)}
.project-item img{width:100%;height:210px;object-fit:contain;background:#f7f9fb;border-radius:10px}
.project-item h3{margin:8px 0 4px;font-size:16px}
.project-item p{margin:0;color:var(--muted);font-size:14px;white-space:normal}
.info-card{background:#fff;border:1px solid var(--line);border-radius:16px;padding:22px;box-shadow:var(--shadow);margin:16px 0}
.info-card p:first-child{margin-top:0}
.rules-list{padding-right:22px;margin:0}
.rules-list li{margin:7px 0}
.contact-grid{display:grid;grid-template-columns:1fr 1fr;gap:18px}
.contact-card{background:#fff;border:1px solid var(--line);border-radius:16px;padding:20px;box-shadow:var(--shadow)}
.contact-card h3{margin:0 0 10px;color:var(--blue-deep)}
.contact-form label{display:block;margin:10px 0 4px;font-size:14px}
.contact-form input,.contact-form textarea{width:100%;padding:11px;border:1px solid #cbd7e2;border-radius:9px;font:inherit;background:#fff}
.contact-honeypot{position:absolute;left:-10000px;width:1px;height:1px;overflow:hidden}.contact-notice{padding:10px;background:#e9f3fb;border-radius:8px;color:#24577d}.contact-form button{width:100%;border:0;border-radius:9px;padding:11px;margin-top:12px;background:#397da7;color:#fff;font:inherit;cursor:pointer}
.social{display:flex;gap:8px;flex-wrap:wrap;margin-top:14px}
.social a{background:#e9f3fb;color:#24577d;text-decoration:none;padding:7px 12px;border-radius:8px;font-size:13px}
.site-footer{text-align:center;background:#173e5d;color:#eaf5ff;padding:22px 14px;margin-top:40px;font-size:13px}
@media(max-width:700px){.container{width:calc(100% - 20px);margin:14px auto}.top-menu{gap:3px}.top-menu a{padding:7px 9px;font-size:12px}.category-toggle{padding:7px 9px;font-size:12px}.category-dropdown-panel{right:0;left:auto}.slider img{max-height:230px}.products{grid-template-columns:repeat(2,minmax(0,1fr));gap:10px}.product{border-radius:12px}.product-caption{bottom:7px;right:7px;left:7px;padding:8px}.product-caption strong{font-size:12px}.product-caption small{font-size:11px}.product-tools{gap:7px}.product-tools input,.product-tools select{flex-basis:100%}.result-count{width:100%}.section-title{font-size:17px}.contact-grid{grid-template-columns:1fr}}
@media(max-width:380px){.products{grid-template-columns:1fr}.product{aspect-ratio:25/24}}

/* Homepage viewport hardening: prevent narrow RTL layout from shifting off-screen on mobile browsers. */
html,body{max-width:100%;overflow-x:hidden}
@media(max-width:980px){
  .container{width:calc(100% - 20px);max-width:100%;margin:14px auto}
  .products{grid-template-columns:repeat(2,minmax(0,1fr));gap:10px}
  .projects-grid{grid-template-columns:repeat(2,minmax(0,1fr));gap:10px}
}
@media(max-width:380px){
  .products,.projects-grid{grid-template-columns:1fr}
}

/* Responsive width recovery: keep the homepage and its main sections on the viewport. */
html, body {
  width: 100% !important;
  max-width: 100% !important;
  min-width: 0 !important;
  margin-left: 0;
  margin-right: 0;
}
body {
  display: block;
  position: relative;
  inset-inline: auto;
  transform: none;
}
body > header,
body > .nav-wrap,
body > main,
body > footer {
  width: 100%;
  max-width: 100%;
  min-width: 0;
}
main.container {
  display: block;
  width: calc(100% - 24px);
  max-width: 1200px;
  min-width: 0;
  margin-left: auto;
  margin-right: auto;
  padding-left: 0;
  padding-right: 0;
}
img, video, iframe {
  max-width: 100%;
}
@media (max-width: 700px) {
  main.container { width: calc(100% - 20px); }
  .site-header { width: 100%; padding-left: 12px; padding-right: 12px; }
  .nav-wrap, .top-menu { width: 100%; max-width: 100%; }
  .top-menu { justify-content: center; }
}


/* Pinterest-style masonry layout for homepage product images */
.products{
  display:block;
  column-count:4;
  column-gap:18px;
}
.product{
  display:inline-block;
  width:100%;
  height:auto;
  aspect-ratio:auto;
  margin:0 0 18px;
  vertical-align:top;
  break-inside:avoid;
  -webkit-column-break-inside:avoid;
  overflow:hidden;
}
.product-image-link{
  position:relative;
  inset:auto;
  display:block;
  width:100%;
}
.product-image-link img{
  display:block;
  width:100%;
  height:auto;
  object-fit:contain;
  object-position:center;
  padding:0;
}
@media(max-width:980px){
  .products{column-count:3;column-gap:12px}
  .product{margin-bottom:12px}
}
@media(max-width:700px){
  .products{column-count:2;column-gap:10px}
  .product{margin-bottom:10px;border-radius:12px}
}
@media(max-width:380px){
  .products{column-count:2}
}


/* Keyboard accessibility and reduced-motion support */
.skip-link{position:fixed;top:10px;right:10px;z-index:1000;padding:10px 16px;background:#fff;color:#173e5d;border:2px solid #24577d;border-radius:8px;transform:translateY(-160%);text-decoration:none;font-weight:bold}
.skip-link:focus{transform:translateY(0);outline:3px solid #9b3f68;outline-offset:3px}
a:focus-visible,
button:focus-visible,
input:focus-visible,
textarea:focus-visible,
select:focus-visible,
[tabindex]:focus-visible{
  outline:3px solid #9b3f68;
  outline-offset:3px;
  border-radius:5px;
}
@media (prefers-reduced-motion: reduce){
  html{scroll-behavior:auto!important}
  *,*::before,*::after{
    scroll-behavior:auto!important;
    animation-duration:.01ms!important;
    animation-iteration-count:1!important;
    transition-duration:.01ms!important;
  }
}
</style>
</head>
<body>
<a class="skip-link" href="#main-content">رفتن به محتوای اصلی</a>
<header class="site-header">
  <div class="header-menu" id="header-menu">
    <button class="menu-toggle" id="menu-toggle" type="button" aria-label="باز کردن منوی سایت" aria-expanded="false" aria-controls="header-menu-panel">
      <span></span><span></span><span></span>
    </button>
    <nav class="header-menu-panel" id="header-menu-panel" aria-label="منوی سایت">
      <a href="workshop.php">کارگاه</a>
      <a href="history-wood-bending.html">تاریخچه خم‌کاری چوب</a>
      <a href="factory-story.php">داستان و تاریخچه کارخانه</a>
      <a href="material-journey.php">از درخت تا صندلی | مسیر مواد اولیه</a>
      <a href="events.php">رویدادها و نمایشگاه</a>
      <a href="profile.php">پروفایل</a>
      <button class="menu-category-toggle" id="menu-category-toggle" type="button" aria-expanded="false" aria-controls="menu-category-list">دسته‌بندی محصولات <span class="menu-category-arrow" aria-hidden="true">⌄</span></button>
      <div class="menu-category-list" id="menu-category-list" hidden>
        <?php foreach($categoryRows as $c): ?>
          <a href="categories.php?id=<?= (int)$c['id'] ?>"><?= e($c['name']) ?> <span>(<?= (int)$c['total'] ?>)</span></a>
        <?php endforeach; ?>
      </div>
      <a href="#projects">پروژه‌ها</a>
      <a href="rules.php">قوانین و مقررات</a>
      <a href="about.php">درباره ما</a>
      <a href="contact.php">تماس با ما</a>
      <a href="send_message.php">ارسال پیام</a>
    </nav>
  </div>
  <h1 class="brand">آذر خمینه | ساخت صندلی چوبی خم‌کاری‌شده</h1>
  <p class="tagline">ساخت و عرضه محصولات چوبی با هنر خمکاری</p>
</header>
<div class="nav-wrap">
<nav class="top-menu" aria-label="سبد خرید و علاقه‌مندی‌ها">
  <?php if (isset($_SESSION['role']) && $_SESSION['role'] === 'admin'): ?>
    <a class="admin-dashboard-link" href="dashboard.php">⚙️ ورود به داشبورد مدیریت</a>
  <?php endif; ?>
  <a class="cart-link" href="cart.php">🛒 سبد خرید شما (<?= (int)$cartCount ?>)</a>
  <a class="orders-link" href="profile.php">📦 سفارش‌های من</a>
  <a class="favorite-link" href="favorites.php">♥ علاقه‌مندی شما</a>
</nav>
</div>
<main class="container" id="main-content" tabindex="-1">


  <?php if ($slider && $slider->num_rows > 0): ?>
  <section class="slider" aria-label="تصاویر فروشگاه">
    <?php $sliderIndex = 0; while($s=$slider->fetch_assoc()): ?>
      <img src="uploads/<?= e($s['image']) ?>" alt="تصویر محصولات و فعالیت آذر خمینه"
           loading="<?= $sliderIndex === 0 ? 'eager' : 'lazy' ?>"
           <?= $sliderIndex === 0 ? 'fetchpriority="high"' : '' ?> decoding="async">
      <?php $sliderIndex++; endwhile; ?>
  </section>
  <?php endif; ?>

  <section class="hero-note">
    <h2>زیبایی چوب، هنر خم‌کاری واقعی</h2>
    <p>دسته‌بندی محصولات را انتخاب کنید و مدل‌های مختلف هر گروه را ببینید؛ برای ساخت اختصاصی نیز می‌توانید درخواست خود را ثبت کنید.</p>
  </section>

  <section id="categories" class="section">
    <h2 class="section-title">دسته‌بندی محصولات</h2>
    <div class="category-cards">
      <?php if (count($categoryRows) > 0): ?>
        <?php foreach($categoryRows as $c): ?>
          <a class="category-card" href="categories.php?id=<?= (int)$c['id'] ?>" aria-label="مشاهده محصولات دسته <?= e($c['name']) ?>">
            <img src="uploads/<?= e(preferredProductImage((string)($c['sample_image'] ?: 'default.png'))) ?>" alt="<?= e($c['name']) ?>" loading="lazy" decoding="async">
            <span class="category-card-overlay">
              <strong><?= e($c['name']) ?></strong>
              <small><?= (int)$c['total'] ?> محصول</small>
            </span>
          </a>
        <?php endforeach; ?>
      <?php else: ?>
        <div class="empty-state">هنوز دسته‌بندی‌ای برای نمایش ثبت نشده است.</div>
      <?php endif; ?>
    </div>
  </section>

  <section id="projects" class="section">
    <h2 class="section-title">پروژه‌ها و نمونه‌کارها</h2>
    <div class="projects-grid">
    <?php if ($projects && $projects->num_rows > 0): while($proj=$projects->fetch_assoc()): ?>
      <article class="project-item">
        <img src="uploads/<?= e($proj['image'] ?: 'default.png') ?>" alt="<?= e($proj['title']) ?>" loading="lazy" decoding="async">
        <h3><?= e($proj['title']) ?></h3>
        <p><?= nl2br(e($proj['description'])) ?></p>
      </article>
    <?php endwhile; else: ?><div class="empty-state">نمونه‌کاری برای نمایش ثبت نشده است.</div><?php endif; ?>
    </div>
  </section>

  <section id="bentwood-guide" class="section">
    <h2 class="section-title">صندلی خم‌کاری‌شده واقعی چه تفاوتی دارد؟</h2>
    <div class="info-card">
      <p>در روش خم‌کاری با بخار، چوب پس از آماده‌سازی و بخاردهی به‌آرامی در قالب شکل می‌گیرد تا انحنای موردنظر در خود قطعه چوب ایجاد شود. این روش با ساخت ظاهریِ قطعات منحنی از طریق برش و چسباندن چند تکه چوب یکسان نیست.</p>
      <p>هنگام بررسی یک صندلی خمیده، به روش شکل‌دادن چوب، پیوستگی قطعه‌های خم‌شده، کیفیت اتصالات، جنس چوب و پرداخت نهایی توجه کنید. آذر خمینه بر صندلی‌های خم‌کاری‌شده با چوب راش و گردو و مدل‌های الهام‌گرفته از سبک لهستانی تمرکز دارد.</p>
      <p>اگر مدل، ابعاد یا نوع چوب موردنظر شما در محصولات آماده وجود ندارد، می‌توانید از بخش <a href="custom_order_request.php">سفارش ساخت اختصاصی</a> درخواست خود را ثبت کنید.</p>
    </div>
  </section>

  <section id="about-us" class="section">
    <h2 class="section-title">درباره آذر خمینه</h2>
    <div class="info-card">
      <p>آذر خمینه بر ساخت و عرضه محصولات چوبی با تمرکز بر صندلی‌های خم‌کاری‌شده فعالیت می‌کند. در طراحی محصولات، فرم‌های الهام‌گرفته از صندلی لهستانی و زیبایی طبیعی چوب راش و گردو جایگاه ویژه‌ای دارند.</p>
      <p>در این صفحه می‌توانید دسته‌بندی محصولات، نمونه‌کارها و توضیحاتی درباره هنر خم‌کاری چوب را یک‌جا ببینید. برای انتخاب محصول، مشخصات و تصاویر مدل‌ها را بررسی کنید یا اگر طرح و ابعاد ویژه‌ای در نظر دارید، درخواست ساخت اختصاصی خود را ثبت کنید.</p>
      <p>هدف ما ارائه محصولاتی است که در آن‌ها کیفیت چوب، دقت در خم‌کاری، استحکام اتصالات و زیبایی فرم در کنار هم قرار بگیرند. برای آشنایی بیشتر با روند کار، می‌توانید بخش‌های <a href="workshop.php">کارگاه</a>، <a href="factory-story.php">داستان کارخانه</a> و <a href="material-journey.php">مسیر مواد اولیه از درخت تا صندلی</a> را نیز ببینید.</p>
      <p><a href="contact.php">تماس با آذر خمینه</a> | <a href="custom_order_request.php">ثبت درخواست ساخت اختصاصی</a></p>
    </div>
  </section>

</main>
<script>
(() => {
  const menu = document.getElementById('header-menu');
  const toggle = document.getElementById('menu-toggle');
  const categoryToggle = document.getElementById('menu-category-toggle');
  const categoryList = document.getElementById('menu-category-list');
  if (categoryToggle && categoryList) {
    categoryToggle.addEventListener('click', () => {
      const expanded = categoryToggle.getAttribute('aria-expanded') === 'true';
      categoryToggle.setAttribute('aria-expanded', expanded ? 'false' : 'true');
      categoryList.hidden = expanded;
    });
  }
  // Respect reduced-motion preferences while keeping the normal header slideshow.
  const workshopSlides = [
    'assets/images/workshop-1.jpg',
    'assets/images/workshop-2.jpg',
    'assets/images/workshop-3.jpg',
    'assets/images/workshop-4.jpg'
  ];
  const header = document.querySelector('.site-header');
  if (header && workshopSlides.length) {
    let slideIndex = 0;
    const showWorkshopSlide = () => {
      header.style.setProperty('--workshop-slide', 'url("' + workshopSlides[slideIndex] + '")');
      slideIndex = (slideIndex + 1) % workshopSlides.length;
    };
    showWorkshopSlide();
    const reduceMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    if (!reduceMotion) {
      workshopSlides.slice(1).forEach(src => { const img = new Image(); img.src = src; });
      window.setInterval(showWorkshopSlide, 5000);
    }
  }
  if (menu && toggle) {
    const closeMenu = () => {
      menu.classList.remove('open');
      toggle.setAttribute('aria-expanded', 'false');
      toggle.setAttribute('aria-label', 'باز کردن منوی سایت');
    };
    toggle.addEventListener('click', () => {
      const isOpen = menu.classList.toggle('open');
      toggle.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
      toggle.setAttribute('aria-label', isOpen ? 'بستن منوی سایت' : 'باز کردن منوی سایت');
    });
    menu.querySelectorAll('.header-menu-panel a').forEach(link => link.addEventListener('click', closeMenu));
    document.addEventListener('click', event => {
      if (!menu.contains(event.target)) closeMenu();
    });
    document.addEventListener('keydown', event => {
      if (event.key === 'Escape') closeMenu();
    });
  }
})();
</script>
<footer class="site-footer">© آذر خمینه - تمامی حقوق محفوظ است.</footer>
<script src="assets/js/site-locale.js?v=1"></script>
</body>
</html>
