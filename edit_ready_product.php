<?php
session_start();
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/inventory_movements.php';
require_once __DIR__ . '/image_processing.php';

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header('Location: login.php');
    exit;
}

function e($value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

$product_id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$product_id || $product_id < 1) {
    http_response_code(400);
    exit('شناسه محصول معتبر نیست.');
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$rateResult=$conn->query('SELECT rate_irr_per_usd FROM exchange_rate_settings WHERE id=1');
if(!$rateResult||!$rateResult->num_rows){http_response_code(503);exit('ابتدا مهاجرت نرخ ارز را اجرا کنید.');}
$exchangeRate=(int)$rateResult->fetch_assoc()['rate_irr_per_usd'];

$stmt = $conn->prepare('SELECT * FROM products WHERE id = ? LIMIT 1');
if (!$stmt) {
    error_log('edit_ready_product select prepare failed: ' . $conn->error);
    http_response_code(500);
    exit('خطا در دریافت اطلاعات محصول.');
}
$stmt->bind_param('i', $product_id);
$stmt->execute();
$product = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$product) {
    http_response_code(404);
    exit('محصول موردنظر پیدا نشد.');
}

$success = '';
$error = '';
$categories = $conn->query('SELECT id, name FROM categories ORDER BY name ASC');
if (!$categories) { http_response_code(500); exit('دریافت دسته‌بندی‌ها با خطا روبه‌رو شد.'); }
$uploadDir = __DIR__ . '/uploads/';
$allowedMimes = ['image/jpeg'=>'jpg', 'image/png'=>'png', 'image/webp'=>'webp', 'image/gif'=>'gif'];

function saveUploadedImage(array $file, string $uploadDir, array $allowedMimes): ?string {
    if (!isset($file['error']) || $file['error'] === UPLOAD_ERR_NO_FILE) return null;
    if ($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
        throw new RuntimeException('بارگذاری تصویر با خطا روبه‌رو شد.');
    }
    if ($file['size'] < 1 || $file['size'] > 5 * 1024 * 1024) {
        throw new RuntimeException('حجم هر تصویر باید حداکثر ۵ مگابایت باشد.');
    }
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($file['tmp_name']);
    if (!isset($allowedMimes[$mime]) || @getimagesize($file['tmp_name']) === false) {
        throw new RuntimeException('فقط فایل تصویری معتبر JPG، PNG، WEBP یا GIF پذیرفته می‌شود.');
    }
    if (!is_dir($uploadDir) && !mkdir($uploadDir, 0755, true)) {
        throw new RuntimeException('پوشه بارگذاری تصاویر در دسترس نیست.');
    }
    $filename = bin2hex(random_bytes(16)) . '.' . $allowedMimes[$mime];
    if (!move_uploaded_file($file['tmp_name'], $uploadDir . $filename)) {
        throw new RuntimeException('ذخیره تصویر انجام نشد.');
    }
    createProductWebpVariant($uploadDir . $filename, $mime);
    return $filename;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = (string)($_POST['csrf_token'] ?? '');
    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        $error = 'درخواست معتبر نیست. صفحه را تازه‌سازی و دوباره تلاش کنید.';
    } else {
        $action = (string)($_POST['action'] ?? 'save');
        if ($action === 'delete_slide') {
            $slideId = filter_input(INPUT_POST, 'slide_id', FILTER_VALIDATE_INT);
            if (!$slideId || $slideId < 1) {
                $error = 'شناسه تصویر معتبر نیست.';
            } else {
                $del = $conn->prepare('DELETE FROM product_images WHERE id = ? AND product_id = ?');
                if ($del) {
                    $del->bind_param('ii', $slideId, $product_id);
                    if ($del->execute() && $del->affected_rows > 0) $success = 'تصویر از فهرست تصاویر محصول حذف شد.';
                    else $error = 'تصویر پیدا نشد یا حذف آن انجام نشد.';
                    $del->close();
                } else {
                    $error = 'خطا در آماده‌سازی حذف تصویر.';
                    error_log('edit_ready_product delete prepare failed: ' . $conn->error);
                }
            }
        } else {
            $sku = trim((string)($_POST['sku'] ?? ''));
            $name = trim((string)($_POST['name'] ?? ''));
            $categoryId = filter_var($_POST['category_id'] ?? null, FILTER_VALIDATE_INT);
            $description = trim((string)($_POST['description'] ?? ''));
            $basePriceIrrInput = trim((string)($_POST['base_price_irr'] ?? ''));
            $stockInput = trim((string)($_POST['stock'] ?? '0'));
            $widthInput = trim((string)($_POST['width'] ?? '0'));
            $heightInput = trim((string)($_POST['height'] ?? '0'));
            $depthInput = trim((string)($_POST['depth'] ?? '0'));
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
            $validDims = true;
            foreach ([$widthInput, $heightInput, $depthInput] as $v) {
                if ($v !== '' && (!is_numeric($v) || !is_finite((float)$v) || (float)$v < 0)) $validDims = false;
            }

            if ($error !== '') { /* خطای اعتبارسنجی شماره فروشنده */ }
            elseif ($sku === '' || strlen($sku) > 50 || $name === '' || strlen($name) > 100) {
                $error = 'کد محصول و نام محصول را درست وارد کنید.';
            } elseif (!$categoryId || $categoryId < 1) {
                $error = 'لطفاً دسته‌بندی معتبر انتخاب کنید.';
            } elseif ($basePriceIrrInput === '' || !is_numeric($basePriceIrrInput) || !is_finite((float)$basePriceIrrInput) || (float)$basePriceIrrInput < 0 || (float)$basePriceIrrInput > 999999999.9999) {
                $error = 'قیمت محصول باید به ریال و به‌صورت عدد معتبر وارد شود.';
            } elseif (filter_var($stockInput, FILTER_VALIDATE_INT) === false || (int)$stockInput < 0) {
                $error = 'موجودی باید عدد صحیح و غیرمنفی باشد.';
            } elseif (!$validDims) {
                $error = 'ابعاد باید عددی و غیرمنفی باشند.';
            } else {
                $catCheck = $conn->prepare('SELECT id FROM categories WHERE id=? LIMIT 1');
                $catCheck->bind_param('i', $categoryId);
                $catCheck->execute();
                $categoryExists = (bool)$catCheck->get_result()->fetch_assoc();
                $catCheck->close();
                $skuCheck = $conn->prepare('SELECT id FROM products WHERE sku=? AND id<>? LIMIT 1');
                $skuCheck->bind_param('si', $sku, $product_id);
                $skuCheck->execute();
                $skuDuplicate = (bool)$skuCheck->get_result()->fetch_assoc();
                $skuCheck->close();
                if (!$categoryExists) $error = 'دسته‌بندی انتخاب‌شده وجود ندارد.';
                elseif ($skuDuplicate) $error = 'این کد محصول قبلاً ثبت شده است.';
            }
            if ($error === '') {
                $newMainImage = null;
                $newSlides = [];
                try {
                    if (isset($_FILES['main_image']) && $_FILES['main_image']['error'] !== UPLOAD_ERR_NO_FILE) {
                        $newMainImage = saveUploadedImage($_FILES['main_image'], $uploadDir, $allowedMimes);
                    }
                    if (isset($_FILES['slide_images']) && is_array($_FILES['slide_images']['name'])) {
                        $count = count($_FILES['slide_images']['name']);
                        if ($count > 10) throw new RuntimeException('در هر بار حداکثر ۱۰ اسلاید می‌توانید اضافه کنید.');
                        for ($i = 0; $i < $count; $i++) {
                            if ($_FILES['slide_images']['error'][$i] === UPLOAD_ERR_NO_FILE) continue;
                            $file = [
                                'name'=>$_FILES['slide_images']['name'][$i],
                                'type'=>$_FILES['slide_images']['type'][$i],
                                'tmp_name'=>$_FILES['slide_images']['tmp_name'][$i],
                                'error'=>$_FILES['slide_images']['error'][$i],
                                'size'=>$_FILES['slide_images']['size'][$i]
                            ];
                            $saved = saveUploadedImage($file, $uploadDir, $allowedMimes);
                            if ($saved !== null) $newSlides[] = $saved;
                        }
                    }

                    if (!$conn->begin_transaction()) throw new RuntimeException('شروع ذخیره‌سازی انجام نشد.');
                    $stockRead = $conn->prepare('SELECT stock FROM products WHERE id=? AND type=\'ready\' FOR UPDATE');
                    $stockRead->bind_param('i', $product_id); $stockRead->execute(); $stockRow = $stockRead->get_result()->fetch_assoc();
                    if (!$stockRow) throw new RuntimeException('محصول برای ویرایش موجودی پیدا نشد.');
                    $stockBefore = (int)$stockRow['stock'];
                    $basePriceIrr = (float)$basePriceIrrInput;
                    $price = $basePriceIrr;
                    $stock = (int)$stockInput;
                    $width = $widthInput === '' ? 0.0 : (float)$widthInput;
                    $height = $heightInput === '' ? 0.0 : (float)$heightInput;
                    $depth = $depthInput === '' ? 0.0 : (float)$depthInput;
                    if ($newMainImage !== null) {
                        $update = $conn->prepare('UPDATE products SET sku=?, name=?, category_id=?, description=?, price=?, base_price_irr=?, base_price_rate_irr_per_usd=?, stock=?, width=?, height=?, depth=?, colors=?, floor_material=?, floor_pattern=?, floor_size=?, floor_height=?, weight=?, material=?, image=?, seller_phone=? WHERE id=? AND type=\'ready\'');
                        if (!$update) throw new RuntimeException('آماده‌سازی ویرایش محصول انجام نشد.');
                        $update->bind_param('ssisddiidddsssssssssi' , $sku, $name, $categoryId, $description, $price, $basePriceIrr, $exchangeRate, $stock, $width, $height, $depth, $colors, $floorMaterial, $floorPattern, $floorSize, $floorHeight, $weight, $material, $newMainImage, $sellerPhone, $product_id);
                    } else {
                        $update = $conn->prepare('UPDATE products SET sku=?, name=?, category_id=?, description=?, price=?, base_price_irr=?, base_price_rate_irr_per_usd=?, stock=?, width=?, height=?, depth=?, colors=?, floor_material=?, floor_pattern=?, floor_size=?, floor_height=?, weight=?, material=?, seller_phone=? WHERE id=? AND type=\'ready\'');
                        if (!$update) throw new RuntimeException('آماده‌سازی ویرایش محصول انجام نشد.');
                        $update->bind_param('ssisddiidddssssssssi' , $sku, $name, $categoryId, $description, $price, $basePriceIrr, $exchangeRate, $stock, $width, $height, $depth, $colors, $floorMaterial, $floorPattern, $floorSize, $floorHeight, $weight, $material, $sellerPhone, $product_id);
                    }
                    if (!$update->execute()) throw new RuntimeException('ذخیره اطلاعات محصول انجام نشد.');
                    $update->close();
                    if ($stock !== $stockBefore) recordInventoryMovement($conn, $product_id, 'manual_adjustment', $stock - $stockBefore, $stockBefore, $stock, null, 'اصلاح دستی موجودی توسط مدیر', (int)($_SESSION['user_id'] ?? 0));

                    if ($newSlides) {
                        $insert = $conn->prepare('INSERT INTO product_images (product_id, image) VALUES (?, ?)');
                        if (!$insert) throw new RuntimeException('ثبت تصاویر جدید انجام نشد.');
                        foreach ($newSlides as $slideName) {
                            $insert->bind_param('is', $product_id, $slideName);
                            if (!$insert->execute()) throw new RuntimeException('ثبت یکی از تصاویر جدید انجام نشد.');
                        }
                        $insert->close();
                    }
                    $conn->commit();
                    $success = 'تغییرات محصول با موفقیت ذخیره شد.';
                } catch (Throwable $ex) {
                    $conn->rollback();
                    foreach ($newSlides as $filename) if (is_file($uploadDir . $filename)) @unlink($uploadDir . $filename);
                    if ($newMainImage !== null && is_file($uploadDir . $newMainImage)) @unlink($uploadDir . $newMainImage);
                    $error = $ex instanceof RuntimeException ? $ex->getMessage() : 'خطای غیرمنتظره هنگام ذخیره تغییرات رخ داد.';
                    error_log('edit_ready_product save failed: ' . $ex->getMessage());
                }
            }
        }
    }

    $stmt = $conn->prepare('SELECT * FROM products WHERE id = ? LIMIT 1');
    $stmt->bind_param('i', $product_id);
    $stmt->execute();
    $product = $stmt->get_result()->fetch_assoc();
    $stmt->close();
}

$slidesStmt = $conn->prepare('SELECT id, image FROM product_images WHERE product_id = ? ORDER BY id DESC');
$slidesStmt->bind_param('i', $product_id);
$slidesStmt->execute();
$slides = $slidesStmt->get_result();
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>ویرایش محصول آماده ارسال</title>
<style>
*{box-sizing:border-box}body{font-family:Tahoma,sans-serif;background:#f5f5f5;margin:0;padding:16px;color:#222}.container{width:100%;max-width:760px;background:#fff;margin:20px auto;padding:20px;border-radius:10px;box-shadow:0 2px 12px rgba(0,0,0,.07)}label{display:block;margin:14px 0 6px}input,textarea{width:100%;padding:11px;border:1px solid #ccc;border-radius:6px;font:inherit}textarea{resize:vertical}button{padding:10px 18px;background:#075e8d;color:#fff;border:0;border-radius:6px;cursor:pointer;font:inherit}.alert{padding:11px;border-radius:6px;margin:12px 0}.success{background:#e0f5e5;color:#145c2b}.error{background:#ffe5e5;color:#8a1717}.slides{display:grid;grid-template-columns:repeat(auto-fit,minmax(125px,1fr));gap:12px}.slide-box{border:1px solid #eee;padding:8px;border-radius:8px;text-align:center}.slide-box img{width:100%;height:120px;object-fit:contain}.delete-form{margin-top:8px}.delete-form button{background:#b42318;padding:7px 12px;font-size:13px}@media(max-width:480px){.container{padding:14px;margin:8px auto}h2{font-size:19px}}
</style>
</head>
<body>
<div class="container">
<h2>ویرایش محصول آماده ارسال</h2>
<?php if ($success !== ''): ?><div class="alert success"><?= e($success) ?></div><?php endif; ?>
<?php if ($error !== ''): ?><div class="alert error"><?= e($error) ?></div><?php endif; ?>
<h3>اسلایدهای فعلی</h3>
<div class="slides">
<?php while ($row = $slides->fetch_assoc()): ?>
<div class="slide-box">
<img src="uploads/<?= rawurlencode(basename((string)$row['image'])) ?>" alt="اسلاید محصول">
<form class="delete-form" method="post" onsubmit="return confirm('این تصویر از فهرست تصاویر محصول حذف شود؟');">
<input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
<input type="hidden" name="action" value="delete_slide">
<input type="hidden" name="slide_id" value="<?= (int)$row['id'] ?>">
<button type="submit">حذف تصویر</button>
</form>
</div>
<?php endwhile; ?>
</div>
<hr>
<form method="post" enctype="multipart/form-data">
<input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
<input type="hidden" name="action" value="save">
<label for="sku">کد محصول (SKU)</label><input id="sku" name="sku" maxlength="50" required value="<?= e($product['sku'] ?? '') ?>">
<div class="grid"><div><label for="name">عنوان محصول:</label><input id="name" type="text" name="name" value="<?= e($product['name'] ?? '') ?>" required maxlength="100"></div>
<div><label for="category_id">دسته‌بندی</label><select id="category_id" name="category_id" required><?php while ($category = $categories->fetch_assoc()): ?><option value="<?= (int)$category['id'] ?>" <?= (string)($product['category_id'] ?? '') === (string)$category['id'] ? 'selected' : '' ?>><?= e($category['name']) ?></option><?php endwhile; ?></select></div></div>
<label for="description">توضیحات:</label><textarea id="description" name="description" rows="5"><?= e($product['description'] ?? '') ?></textarea>
<div class="grid">
<div><label for="base_price_irr">قیمت محصول (ریال)</label><input id="base_price_irr" type="number" name="base_price_irr" min="0" step="1" value="<?= e($product['base_price_irr'] ?? $product['price'] ?? '') ?>" required><small>مبلغ دقیق ذخیره می‌شود و با تغییر نرخ دلار متناسب تغییر می‌کند.</small></div>
<div><label for="stock">موجودی</label><input id="stock" type="number" name="stock" min="0" step="1" value="<?= e($product['stock'] ?? 0) ?>" required></div>
<div><label for="width">عرض (cm)</label><input id="width" type="number" name="width" min="0" step="0.01" value="<?= e($product['width'] ?? 0) ?>"></div>
<div><label for="height">ارتفاع (cm)</label><input id="height" type="number" name="height" min="0" step="0.01" value="<?= e($product['height'] ?? 0) ?>"></div>
<div><label for="depth">عمق (cm)</label><input id="depth" type="number" name="depth" min="0" step="0.01" value="<?= e($product['depth'] ?? 0) ?>"></div>
<div><label for="colors">رنگ‌ها</label><input id="colors" name="colors" value="<?= e($product['colors'] ?? '') ?>"></div>
<div><label for="material">جنس کلی</label><input id="material" name="material" value="<?= e($product['material'] ?? '') ?>"></div>
<div><label for="seller_phone">شماره موبایل فروشنده این محصول (اختیاری)</label><input id="seller_phone" name="seller_phone" type="tel" inputmode="tel" value="<?= e($product['seller_phone'] ?? '') ?>" maxlength="20"><small>اگر خالی باشد، دکمه تماس در صفحه محصول نمایش داده نمی‌شود.</small></div>
<div><label for="weight">وزن</label><input id="weight" name="weight" value="<?= e($product['weight'] ?? '') ?>"></div>
<div><label for="floor_material">جنس کف</label><input id="floor_material" name="floor_material" value="<?= e($product['floor_material'] ?? '') ?>"></div>
<div><label for="floor_pattern">طرح کف</label><input id="floor_pattern" name="floor_pattern" value="<?= e($product['floor_pattern'] ?? '') ?>"></div>
<div><label for="floor_size">ابعاد کف</label><input id="floor_size" name="floor_size" value="<?= e($product['floor_size'] ?? '') ?>"></div>
<div><label for="floor_height">ارتفاع کف</label><input id="floor_height" name="floor_height" value="<?= e($product['floor_height'] ?? '') ?>"></div></div>
<label>عکس اصلی فعلی:</label>
<?php if (!empty($product['image'])): ?><img src="uploads/<?= rawurlencode(basename((string)$product['image'])) ?>" alt="تصویر اصلی محصول" style="display:block;max-width:200px;max-height:200px;object-fit:contain;margin:10px 0"><?php else: ?><p>برای این محصول تصویری ثبت نشده است.</p><?php endif; ?>
<label for="main_image">تعویض عکس اصلی (حداکثر ۵ مگابایت):</label>
<input id="main_image" type="file" name="main_image" accept="image/jpeg,image/png,image/webp,image/gif">
<hr>
<label for="slide_images">افزودن اسلاید جدید (حداکثر ۱۰ تصویر، هرکدام ۵ مگابایت):</label>
<input id="slide_images" type="file" name="slide_images[]" accept="image/jpeg,image/png,image/webp,image/gif" multiple>
<p><button type="submit">ذخیره تغییرات</button></p>
</form>
</div>
<script src="assets/js/site-locale.js?v=1"></script>
</body>
</html>
<?php $slidesStmt->close(); ?>
