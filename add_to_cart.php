<?php
session_start();
require_once __DIR__ . '/db.php';
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { header('Location: index.php'); exit; }
if (empty($_SESSION['cart_csrf']) || !hash_equals($_SESSION['cart_csrf'], (string)($_POST['csrf_token'] ?? ''))) {
    http_response_code(403); exit('درخواست نامعتبر است؛ صفحه را تازه‌سازی کنید.');
}
$productId = filter_input(INPUT_POST, 'product_id', FILTER_VALIDATE_INT) ?: 0;
$quantity = filter_input(INPUT_POST, 'quantity', FILTER_VALIDATE_INT) ?: 1;
if ($productId < 1 || $quantity < 1 || $quantity > 999) { http_response_code(400); exit('اطلاعات محصول نامعتبر است.'); }
$stmt = $conn->prepare('SELECT id, stock, type FROM products WHERE id = ? LIMIT 1');
$stmt->bind_param('i', $productId); $stmt->execute();
$product = $stmt->get_result()->fetch_assoc();
if (!$product) { http_response_code(404); exit('محصول پیدا نشد.'); }
$current = (int)($_SESSION['cart'][$productId] ?? 0);
$newQuantity = $current + $quantity;
if (($product['type'] ?? '') === 'ready' && $newQuantity > (int)$product['stock']) {
    http_response_code(409); exit('تعداد درخواستی بیشتر از موجودی محصول است.');
}
if ($newQuantity > 999) { http_response_code(400); exit('حداکثر تعداد قابل افزودن ۹۹۹ عدد است.'); }
if (!isset($_SESSION['cart']) || !is_array($_SESSION['cart'])) { $_SESSION['cart'] = []; }
$_SESSION['cart'][$productId] = $newQuantity;
header('Location: cart.php?added=1'); exit;
