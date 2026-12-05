<?php
session_start();
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header('Location: login.php');
    exit;
}

$scanRoots = [
    'uploads' => __DIR__ . '/uploads',
    'assets/images' => __DIR__ . '/assets/images'
];
$gdAvailable = extension_loaded('gd');
$webpAvailable = $gdAvailable && function_exists('imagewebp');
$jpegAvailable = $gdAvailable && function_exists('imagecreatefromjpeg');
$pngAvailable = $gdAvailable && function_exists('imagecreatefrompng');
$gifAvailable = $gdAvailable && function_exists('imagecreatefromgif');
$exifAvailable = function_exists('exif_read_data');

$totalFiles = 0;
$totalBytes = 0;
$largest = [];
$scanErrors = [];

foreach ($scanRoots as $rootLabel => $rootPath) {
    $realRoot = realpath($rootPath);
    if ($realRoot === false || !is_dir($realRoot)) {
        $scanErrors[] = 'پوشه ' . $rootLabel . ' پیدا نشد یا قابل دسترسی نیست.';
        continue;
    }
    if (!is_readable($realRoot)) {
        $scanErrors[] = 'اجازه خواندن پوشه ' . $rootLabel . ' وجود ندارد.';
        continue;
    }

    try {
        $directory = new RecursiveDirectoryIterator($realRoot, FilesystemIterator::SKIP_DOTS);
        $iterator = new RecursiveIteratorIterator($directory, RecursiveIteratorIterator::LEAVES_ONLY);
        foreach ($iterator as $file) {
            if (!$file->isFile() || $file->isLink()) continue;
            if (!preg_match('/\\.(jpe?g|png|webp|gif)$/i', $file->getFilename())) continue;
            $path = $file->getPathname();
            $realPath = realpath($path);
            if ($realPath === false || strpos($realPath, $realRoot . DIRECTORY_SEPARATOR) !== 0) continue;

            $size = $file->getSize();
            $totalFiles++;
            $totalBytes += $size;
            $info = @getimagesize($path);
            $relativePath = ltrim(str_replace(DIRECTORY_SEPARATOR, '/', substr($path, strlen(__DIR__))), '/');
            $largest[] = [
                'name' => $relativePath,
                'bytes' => $size,
                'width' => is_array($info) ? (int)$info[0] : 0,
                'height' => is_array($info) ? (int)$info[1] : 0
            ];
        }
    } catch (Throwable $e) {
        $scanErrors[] = 'خواندن پوشه ' . $rootLabel . ' با خطا روبه‌رو شد.';
        error_log('admin_image_audit (' . $rootLabel . '): ' . $e->getMessage());
    }
}
$scanError = implode(' ', $scanErrors);
usort($largest, static fn($a, $b) => $b['bytes'] <=> $a['bytes']);
$largest = array_slice($largest, 0, 15);

function h($value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}
function humanBytes(int $bytes): string {
    if ($bytes >= 1048576) return number_format($bytes / 1048576, 2) . ' مگابایت';
    if ($bytes >= 1024) return number_format($bytes / 1024, 1) . ' کیلوبایت';
    return $bytes . ' بایت';
}
?>
<!doctype html>
<html lang="fa" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>ممیزی تصاویر | آذر خمینه</title>
<style>
:root{--blue:#dceeff;--pink:#ffe6f0;--ink:#26384a;--navy:#315879;--line:#e7cbd7}
*{box-sizing:border-box}body{margin:0;padding:16px;background:var(--blue);color:var(--ink);font-family:Tahoma,Arial,sans-serif;line-height:1.8}
main{max-width:1000px;margin:18px auto;background:#fff;padding:20px;border-radius:16px;box-shadow:0 4px 18px #31587918}
h1{font-size:22px;color:var(--navy);margin-top:0}.grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:10px}
.card{background:var(--pink);border:1px solid var(--line);border-radius:12px;padding:13px}.label{font-size:13px;color:#765365}.value{font-size:19px;font-weight:bold;overflow-wrap:anywhere}
.ok{color:#176b3a}.no{color:#a22b36}.note{padding:12px;border-radius:10px;background:#f4f8fc;margin:14px 0}
.table-wrap{overflow-x:auto}table{width:100%;border-collapse:collapse;min-width:540px}th,td{padding:9px;border-bottom:1px solid var(--line);text-align:center}th{background:var(--pink)}
a{color:#315879}.back{display:inline-block;margin-top:16px;padding:8px 14px;background:var(--navy);color:white;text-decoration:none;border-radius:8px}
@media(max-width:520px){body{padding:8px}main{padding:13px;margin:8px auto}h1{font-size:19px}.value{font-size:17px}}
</style>
</head>
<body><main>
<h1>ممیزی حجم تصاویر و امکانات پردازش</h1>
<p>این صفحه فقط اطلاعات را می‌خواند؛ هیچ تصویر یا فایلی را تغییر، فشرده یا حذف نمی‌کند.</p>
<?php if ($scanError !== ''): ?><div class="note no"><?=h($scanError)?></div><?php endif; ?>
<div class="grid">
<div class="card"><div class="label">تعداد تصاویر قابل شناسایی</div><div class="value"><?=number_format($totalFiles)?></div></div>
<div class="card"><div class="label">حجم کل تصاویر</div><div class="value"><?=h(humanBytes($totalBytes))?></div></div>
<div class="card"><div class="label">کتابخانه GD</div><div class="value <?= $gdAvailable ? 'ok' : 'no' ?>"><?= $gdAvailable ? 'فعال' : 'غیرفعال' ?></div></div>
<div class="card"><div class="label">ساخت WebP با GD</div><div class="value <?= $webpAvailable ? 'ok' : 'no' ?>"><?= $webpAvailable ? 'فعال' : 'غیرفعال' ?></div></div>
<div class="card"><div class="label">خواندن JPEG</div><div class="value <?= $jpegAvailable ? 'ok' : 'no' ?>"><?= $jpegAvailable ? 'فعال' : 'غیرفعال' ?></div></div>
<div class="card"><div class="label">خواندن PNG</div><div class="value <?= $pngAvailable ? 'ok' : 'no' ?>"><?= $pngAvailable ? 'فعال' : 'غیرفعال' ?></div></div>
<div class="card"><div class="label">خواندن GIF</div><div class="value <?= $gifAvailable ? 'ok' : 'no' ?>"><?= $gifAvailable ? 'فعال' : 'غیرفعال' ?></div></div>
<div class="card"><div class="label">EXIF برای بررسی جهت JPEG</div><div class="value <?= $exifAvailable ? 'ok' : 'no' ?>"><?= $exifAvailable ? 'فعال' : 'غیرفعال' ?></div></div>
</div>
<div class="note">فایل‌های تصویری با پسوندهای JPG، PNG، WebP و GIF در پوشه uploads و زیرپوشه‌های آن و همچنین assets/images به‌صورت بازگشتی بررسی شده‌اند. پیوندهای نمادین و سایر مسیرها نادیده گرفته می‌شوند. این بررسی فقط خواندنی است و فهرست زیر ۱۵ تصویر حجیم‌تر را نشان می‌دهد.</div>
<h2>تصاویر حجیم‌تر</h2>
<div class="table-wrap"><table><thead><tr><th>نام فایل</th><th>ابعاد</th><th>حجم</th></tr></thead><tbody>
<?php if (!$largest): ?><tr><td colspan="3">تصویری برای نمایش پیدا نشد.</td></tr>
<?php else: foreach ($largest as $item): ?><tr>
<td><?=h($item['name'])?></td><td><?= $item['width'] && $item['height'] ? number_format($item['width']).' × '.number_format($item['height']) : 'نامشخص' ?></td><td><?=h(humanBytes($item['bytes']))?></td>
</tr><?php endforeach; endif; ?>
</tbody></table></div>
<a class="back" href="dashboard.php">بازگشت به داشبورد</a>
</main><script src="assets/js/site-locale.js?v=1"></script>
</body></html>
