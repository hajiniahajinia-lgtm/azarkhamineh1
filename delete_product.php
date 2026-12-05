<?php
session_start();
require_once __DIR__ . '/db.php';

if (($_SESSION['role'] ?? '') !== 'admin') {
    header('Location: login.php');
    exit;
}
function productDeleteRedirect($message) {
    $_SESSION['product_delete_flash'] = $message;
    header('Location: dashboard.php');
    exit;
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit('برای حذف محصول فقط درخواست POST پذیرفته می‌شود.');
}
$token = (string)($_POST['csrf_token'] ?? '');
if (empty($_SESSION['product_delete_csrf']) || !hash_equals($_SESSION['product_delete_csrf'], $token)) {
    http_response_code(403);
    exit('درخواست معتبر نیست. داشبورد را تازه‌سازی کنید.');
}
$id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
if (!$id || $id < 1) {
    productDeleteRedirect('شناسه محصول معتبر نیست.');
}
try {
    if (!$conn->begin_transaction()) {
        throw new RuntimeException('شروع عملیات حذف ممکن نشد.');
    }
    $lock = $conn->prepare('SELECT id FROM products WHERE id=? LIMIT 1 FOR UPDATE');
    if (!$lock) throw new RuntimeException('دریافت محصول برای حذف ممکن نشد.');
    $lock->bind_param('i', $id);
    if (!$lock->execute()) throw new RuntimeException('بررسی محصول انجام نشد.');
    $product = $lock->get_result()->fetch_assoc();
    $lock->close();
    if (!$product) throw new RuntimeException('محصول موردنظر پیدا نشد.');

    $references = [
        ['orders', 'SELECT COUNT(*) AS total FROM orders WHERE product_id=?'],
        ['order_items', 'SELECT COUNT(*) AS total FROM order_items WHERE product_id=?'],
        ['inventory_movements', 'SELECT COUNT(*) AS total FROM inventory_movements WHERE product_id=?']
    ];
    foreach ($references as $reference) {
        $check = $conn->prepare($reference[1]);
        if (!$check) throw new RuntimeException('بررسی سوابق وابسته به محصول ممکن نشد.');
        $check->bind_param('i', $id);
        if (!$check->execute()) throw new RuntimeException('بررسی سوابق وابسته به محصول انجام نشد.');
        $count = (int)$check->get_result()->fetch_assoc()['total'];
        $check->close();
        if ($count > 0) {
            $conn->rollback();
            productDeleteRedirect('این محصول در سفارش‌ها یا سوابق گردش موجودی ثبت شده است؛ برای حفظ تاریخچه فروش و حسابداری حذف نشد.');
        }
    }

    foreach (['product_images', 'product_slides'] as $table) {
        $deleteRelated = $conn->prepare('DELETE FROM ' . $table . ' WHERE product_id=?');
        if (!$deleteRelated) throw new RuntimeException('آماده‌سازی حذف تصاویر محصول انجام نشد.');
        $deleteRelated->bind_param('i', $id);
        if (!$deleteRelated->execute()) throw new RuntimeException('حذف پیوند تصاویر محصول انجام نشد.');
        $deleteRelated->close();
    }
    $deleteProduct = $conn->prepare('DELETE FROM products WHERE id=?');
    if (!$deleteProduct) throw new RuntimeException('آماده‌سازی حذف محصول انجام نشد.');
    $deleteProduct->bind_param('i', $id);
    if (!$deleteProduct->execute() || $deleteProduct->affected_rows !== 1) {
        throw new RuntimeException('حذف محصول انجام نشد.');
    }
    $deleteProduct->close();
    if (!$conn->commit()) throw new RuntimeException('ثبت نهایی حذف محصول انجام نشد.');

    // Uploaded image files are intentionally retained; only database references are removed.
    $_SESSION['product_delete_csrf'] = bin2hex(random_bytes(32));
    productDeleteRedirect('محصول حذف شد. فایل‌های تصویری برای جلوگیری از حذف ناخواسته روی هاست باقی ماندند.');
} catch (Throwable $e) {
    $conn->rollback();
    error_log('delete_product: ' . $e->getMessage());
    productDeleteRedirect($e instanceof RuntimeException ? $e->getMessage() : 'حذف محصول انجام نشد.');
}
