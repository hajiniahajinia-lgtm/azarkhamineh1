<?php
session_start();
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/inventory_movements.php';
require_once __DIR__ . '/image_processing.php';

if (($_SESSION['role'] ?? '') !== 'admin') {
    header('Location: login.php');
    exit;
}

function e($value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function productTextLength(string $value): int {
    if (function_exists('mb_strlen')) return mb_strlen($value, 'UTF-8');
    $length = preg_match_all('/./us', $value);
    return $length === false ? strlen($value) : $length;
}

if (empty($_SESSION['add_product_csrf'])) {
    $_SESSION['add_product_csrf'] = bin2hex(random_bytes(32));
}
$csrf = $_SESSION['add_product_csrf'];
$rateResult = $conn->query('SELECT rate_irr_per_usd FROM exchange_rate_settings WHERE id=1');
if (!$rateResult || !$rateResult->num_rows) { http_response_code(503); exit('ابتدا مهاجرت نرخ ارز را اجرا کنید.'); }
$exchangeRate = (int)$rateResult->fetch_assoc()['rate_irr_per_usd'];

$type = (string)($_GET['type'] ?? $_POST['type'] ?? 'order');
if (!in_array($type, ['ready', 'order'], true)) {
    $type = 'order';
}

$categories = $conn->query('SELECT id, name FROM categories ORDER BY name ASC');
if (!$categories) {
    error_log('add_product categories query failed: ' . $conn->error);
    http_response_code(500);
    exit('دریافت دسته‌بندی‌ها با خطا روبه‌رو شد.');
}

$error = '';
$uploadDir = __DIR__ . '/uploads/';
$allowedMimes = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'];

function saveProductImage(array $file, string $uploadDir, array $allowedMimes): string {
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'] ?? '')) {
        throw new RuntimeException('بارگذاری یکی از تصاویر با خطا روبه‌رو شد.');
    }
    if (($file['size'] ?? 0) < 1 || $file['size'] > 5 * 1024 * 1024) {
        throw new RuntimeException('حجم هر تصویر باید حداکثر ۵ مگابایت باشد.');
    }
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($file['tmp_name']);
    if (!isset($allowedMimes[$mime]) || @getimagesize($file['tmp_name']) === false) {
        throw new RuntimeException('فقط فایل تصویری معتبر JPG، PNG، WEBP یا GIF پذیرفته می‌شود.');
    }
    if (!is_dir($uploadDir) && !mkdir($uploadDir, 0755, true)) {
        throw new RuntimeException('پوشه ذخیره تصاویر در دسترس نیست.');
    }
    if (!is_writable($uploadDir)) {
        throw new RuntimeException('پوشه ذخیره تصاویر اجازه نوشتن ندارد.');
    }
    $filename = bin2hex(random_bytes(16)) . '.' . $allowedMimes[$mime];
    if (!move_uploaded_file($file['tmp_name'], $uploadDir . $filename)) {
        throw new RuntimeException('ذخیره تصویر روی هاست انجام نشد.');
    }
    createProductWebpVariant($uploadDir . $filename, $mime);
    return $filename;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($csrf, (string)($_POST['csrf_token'] ?? ''))) {
        $error = 'درخواست معتبر نیست؛ صفحه را تازه‌سازی کنید.';
    } else {
        $sku = trim((string)($_POST['sku'] ?? ''));
        $name = trim((string)($_POST['name'] ?? ''));
        $categoryId = filter_var($_POST['category_id'] ?? null, FILTER_VALIDATE_INT);
        $description = trim((string)($_POST['description'] ?? ''));
        $basePriceIrrRaw = trim((string)($_POST['base_price_irr'] ?? ''));
        $stockRaw = trim((string)($_POST['stock'] ?? '0'));
        $widthRaw = trim((string)($_POST['width'] ?? ''));
        $heightRaw = trim((string)($_POST['height'] ?? ''));
        $depthRaw = trim((string)($_POST['depth'] ?? ''));
        $colors = trim((string)($_POST['colors'] ?? ''));
        $floorMaterial = trim((string)($_POST['floor_material'] ?? ''));
        $floorPattern = trim((string)($_POST['floor_pattern'] ?? ''));
        $floorSize = trim((string)($_POST['floor_size'] ?? ''));
        $floorHeight = trim((string)($_POST['floor_height'] ?? ''));
        $weight = trim((string)($_POST['weight'] ?? ''));
        $material = trim((string)($_POST['material'] ?? ''));
        $sellerPhone = trim((string)($_POST['seller_phone'] ?? ''));
        $sellerPhone = preg_replace('/[\\s\\-()]/u', '', $sellerPhone);
        if ($sellerPhone !== '' && !preg_match('/^\\+?[0-9]{7,15}$/', $sellerPhone)) $error = 'شماره موبایل فروشنده معتبر نیست.';

        $numericOptional = [$widthRaw, $heightRaw, $depthRaw];
        $validOptional = true;
        foreach ($numericOptional as $value) {
            if ($value !== '' && (!is_numeric($value) || !is_finite((float)$value) || (float)$value < 0)) $validOptional = false;
        }

        if ($error !== '') { /* خطای اعتبارسنجی شماره فروشنده */ }
        elseif ($sku === '' || productTextLength($sku) > 50 || $name === '' || productTextLength($name) > 100) {
            $error = 'کد محصول و نام محصول را درست وارد کنید.';
        } elseif (!$categoryId || $categoryId < 1) {
            $error = 'لطفاً یک دسته‌بندی انتخاب کنید.';
        } elseif ($basePriceIrrRaw === '' || !is_numeric($basePriceIrrRaw) || !is_finite((float)$basePriceIrrRaw) || (float)$basePriceIrrRaw < 0 || (float)$basePriceIrrRaw > 999999999.9999) {
            $error = 'قیمت پایه باید به ریال و به‌صورت عدد معتبر و غیرمنفی وارد شود.';
        } elseif ($stockRaw === '' || filter_var($stockRaw, FILTER_VALIDATE_INT) === false || (int)$stockRaw < 0) {
            $error = 'موجودی باید عدد صحیح و صفر یا بیشتر باشد.';
        } elseif (!$validOptional) {
            $error = 'ابعاد باید عددی و صفر یا بیشتر باشند.';
        } elseif (empty($_FILES['main_image']) || ($_FILES['main_image']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            $error = 'انتخاب عکس اصلی محصول الزامی است.';
        } else {
            $categoryCheck = $conn->prepare('SELECT id FROM categories WHERE id=? LIMIT 1');
            $categoryCheck->bind_param('i', $categoryId);
            $categoryCheck->execute();
            $categoryExists = (bool)$categoryCheck->get_result()->fetch_assoc();
            $categoryCheck->close();

            if (!$categoryExists) {
                $error = 'دسته‌بندی انتخاب‌شده وجود ندارد.';
            } else {
                $savedFiles = [];
                try {
                    $mainImage = saveProductImage($_FILES['main_image'], $uploadDir, $allowedMimes);
                    $savedFiles[] = $mainImage;

                    $extraImages = [];
                    if (isset($_FILES['extra_images']) && is_array($_FILES['extra_images']['name'] ?? null)) {
                        $count = count($_FILES['extra_images']['name']);
                        if ($count > 10) throw new RuntimeException('حداکثر ۱۰ تصویر اضافی می‌توانید انتخاب کنید.');
                        for ($i = 0; $i < $count; $i++) {
                            if ($_FILES['extra_images']['error'][$i] === UPLOAD_ERR_NO_FILE) continue;
                            $file = [
                                'name' => $_FILES['extra_images']['name'][$i],
                                'type' => $_FILES['extra_images']['type'][$i],
                                'tmp_name' => $_FILES['extra_images']['tmp_name'][$i],
                                'error' => $_FILES['extra_images']['error'][$i],
                                'size' => $_FILES['extra_images']['size'][$i]
                            ];
                            $filename = saveProductImage($file, $uploadDir, $allowedMimes);
                            $savedFiles[] = $filename;
                            $extraImages[] = $filename;
                        }
                    }

                    $basePriceIrr = (float)$basePriceIrrRaw;
                    $price = $basePriceIrr;
                    $stock = (int)$stockRaw;
                    $width = $widthRaw === '' ? 0.0 : (float)$widthRaw;
                    $height = $heightRaw === '' ? 0.0 : (float)$heightRaw;
                    $depth = $depthRaw === '' ? 0.0 : (float)$depthRaw;

                    $conn->begin_transaction();
                    $stmt = $conn->prepare('INSERT INTO products
                        (sku,name,category_id,description,price,base_price_irr,base_price_rate_irr_per_usd,stock,width,height,depth,colors,floor_material,floor_pattern,floor_size,floor_height,weight,material,image,type,seller_phone)
                        VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
                    if (!$stmt) throw new RuntimeException('آماده‌سازی ثبت محصول انجام نشد.');
                    $stmt->bind_param(
                        'ssisddiidddssssssssss',
                        $sku, $name, $categoryId, $description, $price, $basePriceIrr, $exchangeRate, $stock,
                        $width, $height, $depth, $colors, $floorMaterial, $floorPattern,
                        $floorSize, $floorHeight, $weight, $material, $mainImage, $type, $sellerPhone
                    );
                    if (!$stmt->execute()) throw new RuntimeException('ثبت محصول انجام نشد. ممکن است کد محصول تکراری باشد.');
                    $productId = (int)$stmt->insert_id;
                    $stmt->close();
                    if ($type === 'ready' && $stock > 0) recordInventoryMovement($conn, $productId, 'initial_stock', $stock, 0, $stock, null, 'موجودی اولیه هنگام ثبت محصول', (int)($_SESSION['user_id'] ?? 0));

                    if ($extraImages) {
                        $imageStmt = $conn->prepare('INSERT INTO product_images (product_id,image) VALUES (?,?)');
                        if (!$imageStmt) throw new RuntimeException('آماده‌سازی ثبت تصاویر اضافی انجام نشد.');
                        foreach ($extraImages as $imageName) {
                            $imageStmt->bind_param('is', $productId, $imageName);
                            if (!$imageStmt->execute()) throw new RuntimeException('ثبت یکی از تصاویر اضافی انجام نشد.');
                        }
                        $imageStmt->close();
                    }
                    $conn->commit();
                    header('Location: dashboard.php?type=' . rawurlencode($type) . '&product_added=1');
                    exit;
                } catch (Throwable $ex) {
                    $conn->rollback();
                    foreach ($savedFiles as $filename) {
                        if (is_file($uploadDir . $filename)) @unlink($uploadDir . $filename);
                    }
                    $error = $ex instanceof RuntimeException ? $ex->getMessage() : 'خطای غیرمنتظره هنگام ثبت محصول رخ داد.';
                    error_log('add_product failed: ' . $ex->getMessage());
                }
            }
        }
    }
}
?>
<!doctype html>
<html lang="fa" dir="rtl">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>افزودن محصول <?= $type === 'ready' ? 'آماده ارسال' : 'قابل سفارش' ?> - آذر خمینه</title>
<style>
*{box-sizing:border-box}body{font-family:Tahoma,sans-serif;direction:rtl;background:#dceeff;margin:0;padding:14px;color:#222}.container{width:100%;max-width:820px;background:#ffe6f0;margin:18px auto;padding:20px;border-radius:10px;box-shadow:0 2px 12px rgba(0,0,0,.07)}label{display:block;margin:12px 0 5px}input,textarea,select{width:100%;padding:10px;margin:0 0 10px;border:1px solid #e8b9cc;background:#fff5f9;border-radius:6px;font:inherit}button,.back{display:inline-block;padding:11px 20px;background:#087f75;color:#fff;border:0;border-radius:6px;text-decoration:none;font:inherit;cursor:pointer}.error{background:#ffe5e5;color:#8a1717;padding:11px;border-radius:6px;margin:12px 0}.grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px}@media(max-width:560px){.container{padding:14px;margin:5px auto}.grid{grid-template-columns:1fr}h2{font-size:19px}}
</style>
</head>
<body>
<main class="container">
<a class="back" href="dashboard.php">بازگشت به داشبورد</a>
<h2>افزودن محصول <?= $type === 'ready' ? 'آماده ارسال' : 'قابل سفارش' ?></h2>
<?php if ($error !== ''): ?><div class="error"><?= e($error) ?></div><?php endif; ?>
<form method="post" enctype="multipart/form-data">
<input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
<input type="hidden" name="type" value="<?= e($type) ?>">
<div class="grid">
<div><label for="sku">کد محصول (SKU)</label><input id="sku" name="sku" maxlength="50" required value="<?= e($_POST['sku'] ?? '') ?>"></div>
<div><label for="name">نام محصول</label><input id="name" name="name" maxlength="100" required value="<?= e($_POST['name'] ?? '') ?>"></div>
</div>
<label for="category_id">دسته‌بندی</label>
<select id="category_id" name="category_id" required>
<option value="">انتخاب دسته</option>
<?php while ($category = $categories->fetch_assoc()): ?>
<option value="<?= (int)$category['id'] ?>" <?= (string)($_POST['category_id'] ?? '') === (string)$category['id'] ? 'selected' : '' ?>><?= e($category['name']) ?></option>
<?php endwhile; ?>
</select>
<label for="description">توضیحات</label><textarea id="description" name="description" rows="4"><?= e($_POST['description'] ?? '') ?></textarea>
<div class="grid">
<div><label for="base_price_irr">قیمت محصول (ریال)</label><input id="base_price_irr" type="number" name="base_price_irr" min="0" step="1" required value="<?= e($_POST['base_price_irr'] ?? '') ?>"><small>مبلغ دقیق ذخیره می‌شود و فقط با تغییر نرخ دلار متناسب تغییر می‌کند.</small></div>
<div><label for="stock">موجودی</label><input id="stock" type="number" name="stock" min="0" step="1" value="<?= e($_POST['stock'] ?? '0') ?>"></div>
</div>
<div class="grid">
<div><label for="width">عرض (cm)</label><input id="width" type="number" name="width" min="0" step="0.01" value="<?= e($_POST['width'] ?? '') ?>"></div>
<div><label for="height">ارتفاع (cm)</label><input id="height" type="number" name="height" min="0" step="0.01" value="<?= e($_POST['height'] ?? '') ?>"></div>
<div><label for="depth">عمق (cm)</label><input id="depth" type="number" name="depth" min="0" step="0.01" value="<?= e($_POST['depth'] ?? '') ?>"></div>
<div><label for="colors">رنگ‌ها</label><input id="colors" name="colors" value="<?= e($_POST['colors'] ?? '') ?>"></div>
<div><label for="material">جنس کلی</label><input id="material" name="material" value="<?= e($_POST['material'] ?? '') ?>"></div>
<div><label for="seller_phone">شماره موبایل فروشنده این محصول (اختیاری)</label><input id="seller_phone" name="seller_phone" type="tel" inputmode="tel" value="<?= e($_POST['seller_phone'] ?? '') ?>" maxlength="20"><small>اگر خالی باشد، دکمه تماس در صفحه محصول نمایش داده نمی‌شود.</small></div>
<div><label for="weight">وزن</label><input id="weight" name="weight" value="<?= e($_POST['weight'] ?? '') ?>"></div>
<div><label for="floor_material">جنس کف</label><input id="floor_material" name="floor_material" value="<?= e($_POST['floor_material'] ?? '') ?>"></div>
<div><label for="floor_pattern">طرح کف</label><input id="floor_pattern" name="floor_pattern" value="<?= e($_POST['floor_pattern'] ?? '') ?>"></div>
<div><label for="floor_size">ابعاد کف</label><input id="floor_size" name="floor_size" value="<?= e($_POST['floor_size'] ?? '') ?>"></div>
<div><label for="floor_height">ارتفاع کف</label><input id="floor_height" name="floor_height" value="<?= e($_POST['floor_height'] ?? '') ?>"></div>
</div>
<label for="main_image">عکس اصلی (JPG، PNG، WEBP یا GIF؛ حداکثر ۵ مگابایت)</label>
<input id="main_image" type="file" name="main_image" accept="image/jpeg,image/png,image/webp,image/gif" required>
<label for="extra_images">تصاویر اضافی (حداکثر ۱۰ تصویر، هرکدام ۵ مگابایت)</label>
<input id="extra_images" type="file" name="extra_images[]" accept="image/jpeg,image/png,image/webp,image/gif" multiple>
<button type="submit">ذخیره محصول</button>
</form>
</main>
<script src="assets/js/site-locale.js?v=1"></script>
</body>
</html>
