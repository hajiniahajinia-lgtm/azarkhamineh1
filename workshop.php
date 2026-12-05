<?php
function e($value) { return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); }
$gallery = [
 ['src'=>'assets/images/workshop-1.jpg','description'=>'نمایی از کارگاه آذر خمینه؛ فضای کار و محیطی که در آن محصولات چوبی با دقت و مهارت ساخته می‌شوند.'],
 ['src'=>'assets/images/workshop-2.jpg','description'=>'تصویری از کارگاه آذر خمینه و روند آماده‌سازی و ساخت محصولات چوبی.'],
 ['src'=>'assets/images/workshop-3.jpg','description'=>'یکی از تصاویر کارگاه آذر خمینه؛ مراحل کار و جزئیات ساخت.'],
 ['src'=>'assets/images/workshop-4.jpg','description'=>'نمایی دیگر از کارگاه آذر خمینه و فعالیت‌های مربوط به ساخت محصولات چوبی.']
];
try {
 require_once __DIR__.'/db.php';
 $tableCheck=$conn->query("SHOW TABLES LIKE 'workshop_photos'");
 if($tableCheck && $tableCheck->num_rows){
  $uploaded=$conn->query('SELECT filename,description FROM workshop_photos ORDER BY sort_order ASC,id DESC');
  if($uploaded) while($p=$uploaded->fetch_assoc()) $gallery[]=['src'=>'uploads/workshop_gallery/'.rawurlencode(basename($p['filename'])),'description'=>$p['description']];
 }
} catch(Throwable $ignored) {}
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="description" content="تصاویر و معرفی کارگاه آذر خمینه؛ آشنایی با فضای کار و فرایند ساخت محصولات چوبی و خم‌کاری با بخار.">
<link rel="canonical" href="https://azarkhamineh.kesug.com/workshop.php">
<title>کارگاه آذر خمینه</title>
<style>
*{box-sizing:border-box}body{margin:0;font-family:Tahoma,Arial,sans-serif;background:#eadbc8;color:#263746;line-height:1.9}
header{padding:24px 16px;text-align:center;background:#382319;color:#fff;border-bottom:3px solid #b58a5a}
header h1{margin:0;font-size:clamp(23px,4vw,34px)}header p{margin:5px 0 0;color:#f2dfcb}
main{width:min(1100px,calc(100% - 24px));margin:24px auto}
.intro{background:#fff;border-radius:14px;padding:16px 20px;margin-bottom:18px;box-shadow:0 6px 20px #38231918}

/* Production stages and artisan skills */
.production{margin:22px 0;background:#fff;border-radius:14px;padding:20px;box-shadow:0 6px 20px #38231918}
.production h2{margin:0 0 8px;color:#382319;font-size:clamp(22px,3vw,30px)}
.production-lead{margin:0 0 18px;color:#655347}
.production-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:13px}
.production-card{border:1px solid #e8d9c8;border-radius:12px;padding:15px;background:#fffaf5}
.production-card .stage-no{font-size:12px;color:#9a6a3d;font-weight:bold}
.production-card h3{margin:4px 0 7px;font-size:18px;color:#382319}
.production-card p{margin:0;font-size:14px}
.production-card .craft{margin-top:10px;padding:9px 11px;background:#f3e8db;border-right:3px solid #b58a5a;border-radius:7px;font-size:13px}
.production-card .craft strong{color:#7b4c29}
.production-card details{margin-top:9px;font-size:13px}
.production-card summary{cursor:pointer;color:#24577d;font-weight:bold}
.production-card details p{margin-top:7px;color:#655347}
.production-note{margin-top:16px;padding:12px 14px;border:1px dashed #cdb69a;border-radius:9px;color:#655347;font-size:13px}
@media(max-width:850px){.production-grid{grid-template-columns:repeat(2,minmax(0,1fr))}}
@media(max-width:560px){.production-grid{grid-template-columns:1fr}.production{padding:15px}}

.gallery{columns:3 220px;column-gap:14px}.gallery figure{display:inline-block;width:100%;margin:0 0 14px;break-inside:avoid;background:#fff;border-radius:12px;overflow:hidden;box-shadow:0 6px 20px #38231918}.gallery img{display:block;width:100%;height:auto;cursor:zoom-in}.gallery figcaption{padding:0}.photo-description{width:100%;display:block;border:0;background:#fff;color:#263746;text-align:right;padding:9px 12px;font:inherit;font-size:13px;line-height:1.75;cursor:pointer}.photo-description-text{display:-webkit-box;-webkit-line-clamp:1;-webkit-box-orient:vertical;overflow:hidden}.photo-description.is-expanded .photo-description-text{display:block;overflow:visible}.description-action{display:block;margin-top:3px;color:#24577d;font-size:12px;font-weight:bold}.photo-description.no-toggle{cursor:default}.photo-description.no-toggle .description-action{display:none}
.back{display:inline-block;margin-top:18px;padding:9px 16px;background:#24577d;color:#fff;text-decoration:none;border-radius:9px}
@media(max-width:600px){.gallery{columns:2 140px;column-gap:9px}.gallery figure{margin-bottom:9px}}

/* Full-viewport image viewer */
.image-viewer{display:none;position:fixed;inset:0;z-index:9999;background:rgba(0,0,0,.94);align-items:center;justify-content:center;padding:0}
.image-viewer.is-open{display:flex}
.image-viewer img{display:block;max-width:100vw;max-height:100vh;width:auto;height:auto;object-fit:contain;cursor:zoom-out}
.image-viewer-close{position:absolute;top:12px;left:12px;width:44px;height:44px;border:1px solid #ffffff70;border-radius:50%;background:#222;color:#fff;font-size:30px;line-height:1;cursor:pointer;display:flex;align-items:center;justify-content:center}
body.viewer-open{overflow:hidden}
</style></head>
<body>
<header><h1>کارگاه آذر خمینه</h1><p>نگاهی به فضای کار و هنر خم‌کاری چوب</p></header>
<main><section class="intro">در این بخش تصاویری از کارگاه آذر خمینه و مراحل کار را مشاهده می‌کنید.</section>
<div class="intro"><a class="back" href="history-wood-bending.html">مطالعه تاریخچه و تحول خم‌کاری چوب</a></div>
<div class="intro"><a class="back" href="factory-story.php">داستان و تاریخچه کارخانه آذر خمینه</a></div>
<section class="production" aria-labelledby="productionTitle">
<h2 id="productionTitle">از چوب تا صندلی؛ مراحل تولید و مهارت استادکار</h2>
<p class="production-lead">هر صندلی حاصل انتخاب مواد، شکل‌دهی، دقت در اتصال و پرداخت است. در این بخش با مهارت‌هایی آشنا می‌شوید که در ساخت محصولات چوبی اهمیت دارند.</p>
<div class="production-grid">
<article class="production-card"><span class="stage-no">مرحله ۰۱</span><h3>انتخاب و بررسی چوب</h3><p>شناخت رگه‌ها، سلامت قطعه و انتخاب چوب متناسب با کاربرد آن در صندلی.</p><div class="craft"><strong>مهارت استادکار:</strong> تشخیص ویژگی‌های چوب و انتخاب قطعه مناسب.</div><details><summary>جزئیات</summary><p>نمای نزدیک از رگه‌های چوب و قطعات انتخاب‌شده می‌تواند این مرحله را روشن‌تر کند.</p></details></article>
<article class="production-card"><span class="stage-no">مرحله ۰۲</span><h3>آماده‌سازی و شکل‌دهی</h3><p>آماده‌کردن قطعه برای ایجاد فرم موردنیاز، با روش متناسب با مدل و تجهیزات کارگاه.</p><div class="craft"><strong>مهارت استادکار:</strong> کنترل جهت و میزان شکل‌دهی برای جلوگیری از آسیب به چوب.</div><details><summary>جزئیات</summary><p>روش دقیق این مرحله باید با فرآیند واقعی ساخت هر مدل تطبیق داده شود.</p></details></article>
<article class="production-card"><span class="stage-no">مرحله ۰۳</span><h3>خم‌کاری و تثبیت فرم</h3><p>ایجاد انحنای لازم در قطعاتی که در طراحی صندلی به فرم خمیده نیاز دارند.</p><div class="craft"><strong>مهارت استادکار:</strong> حفظ فرم و بررسی قطعه پس از شکل‌دهی.</div><details><summary>جزئیات</summary><p>فیلم کوتاه از خم‌کاری واقعی، قالب و قطعه آماده‌شده برای این بخش مناسب است.</p></details></article>
<article class="production-card"><span class="stage-no">مرحله ۰۴</span><h3>مونتاژ و اتصال</h3><p>قرارگرفتن اجزای صندلی در کنار یکدیگر و بررسی هماهنگی و استحکام اتصال‌ها.</p><div class="craft"><strong>مهارت استادکار:</strong> تنظیم دقیق قطعات و کنترل راستایی مجموعه.</div><details><summary>جزئیات</summary><p>نمای نزدیک از اتصالات پایه‌ها، پشتی و نشیمن، مهارت ساخت را بهتر نشان می‌دهد.</p></details></article>
<article class="production-card"><span class="stage-no">مرحله ۰۵</span><h3>پرداخت و ظریف‌کاری</h3><p>آماده‌سازی سطح چوب و اصلاح ناهمواری‌ها پیش از پوشش یا تکمیل نهایی.</p><div class="craft"><strong>مهارت استادکار:</strong> توجه به لبه‌ها، سطح و جزئیات قابل لمس.</div><details><summary>جزئیات</summary><p>تصویر قبل و بعد پرداخت یا ویدیوی کار دست، برای این مرحله مفید است.</p></details></article>
<article class="production-card"><span class="stage-no">مرحله ۰۶</span><h3>بازبینی نهایی</h3><p>بررسی ظاهر، تعادل، اتصال‌ها و کیفیت پرداخت پیش از عرضه یا تحویل.</p><div class="craft"><strong>مهارت استادکار:</strong> بازبینی محصول و توجه به جزئیات پایانی.</div><details><summary>جزئیات</summary><p>تصویر صندلی کامل در کنار نمای نزدیک از چوب و اتصال‌ها، نتیجه کار را نشان می‌دهد.</p></details></article>
</div>
<div class="production-note">توضیح: ترتیب و روش ساخت ممکن است با توجه به مدل صندلی و فرآیند واقعی کارگاه تفاوت داشته باشد. برای معرفی دقیق‌تر، تصاویر و توضیحات اختصاصی هر مرحله را به‌تدریج اضافه می‌کنیم.</div>
</section>
<div class="gallery">
<?php foreach ($gallery as $i => $photo): ?>
<figure><img src="<?= e($photo['src']) ?>" alt="تصویر شماره <?= $i + 1 ?> از کارگاه آذر خمینه" loading="lazy" decoding="async"><figcaption><button class="photo-description" type="button" aria-expanded="false"><span class="photo-description-text"><?= e($photo['description'] ?? 'توضیحات این تصویر') ?></span><span class="description-action">نمایش توضیحات بیشتر</span></button></figcaption></figure>
<?php endforeach; ?>
</div>
<div class="image-viewer" id="imageViewer" role="dialog" aria-modal="true" aria-label="نمایش تمام‌صفحه تصویر" aria-hidden="true">
  <button class="image-viewer-close" type="button" id="imageViewerClose" aria-label="بستن تصویر">&times;</button>
  <img id="imageViewerImage" src="" alt="">
</div>
<a class="back" href="index.php">بازگشت به صفحه اصلی</a></main>
<script>
(() => {
  const viewer = document.getElementById('imageViewer');
  const viewerImage = document.getElementById('imageViewerImage');
  const closeButton = document.getElementById('imageViewerClose');
  const galleryImages = document.querySelectorAll('.gallery img');
  const descriptionButtons = document.querySelectorAll('.photo-description');

  descriptionButtons.forEach(button => {
    const text = button.querySelector('.photo-description-text');
    const action = button.querySelector('.description-action');
    requestAnimationFrame(() => {
      if (text.scrollHeight <= text.clientHeight + 1) {
        button.classList.add('no-toggle');
        button.setAttribute('aria-expanded', 'true');
      }
    });
    button.addEventListener('click', () => {
      if (button.classList.contains('no-toggle')) return;
      const expanded = button.classList.toggle('is-expanded');
      button.setAttribute('aria-expanded', String(expanded));
      action.textContent = expanded ? 'نمایش کمتر' : 'نمایش توضیحات بیشتر';
    });
  });

  function openViewer(image) {
    viewerImage.src = image.currentSrc || image.src;
    viewerImage.alt = image.alt || 'تصویر کارگاه آذر خمینه';
    viewer.classList.add('is-open');
    viewer.setAttribute('aria-hidden', 'false');
    document.body.classList.add('viewer-open');
    closeButton.focus();
  }

  function closeViewer() {
    viewer.classList.remove('is-open');
    viewer.setAttribute('aria-hidden', 'true');
    document.body.classList.remove('viewer-open');
    viewerImage.src = '';
  }

  galleryImages.forEach(image => image.addEventListener('click', () => openViewer(image)));
  closeButton.addEventListener('click', closeViewer);
  viewer.addEventListener('click', event => {
    if (event.target === viewer || event.target === viewerImage) closeViewer();
  });
  document.addEventListener('keydown', event => {
    if (event.key === 'Escape' && viewer.classList.contains('is-open')) closeViewer();
  });
})();
</script>
</body></html>