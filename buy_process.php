<?php
session_start();
require_once __DIR__ . '/db.php';
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { header('Location: index.php'); exit; }
if (empty($_SESSION['buy_csrf']) || !hash_equals($_SESSION['buy_csrf'], (string)($_POST['csrf_token'] ?? ''))) {
    http_response_code(403); exit('درخواست نامعتبر است؛ صفحه را تازه‌سازی کنید.');
}
$productId = filter_input(INPUT_POST, 'product_id', FILTER_VALIDATE_INT) ?: 0;
$quantity = filter_input(INPUT_POST, 'quantity', FILTER_VALIDATE_INT) ?: 0;
if ($productId < 1 || $quantity < 1 || $quantity > 999) {
    http_response_code(400); exit('محصول یا تعداد سفارش معتبر نیست.');
}
$customerName = trim((string)($_POST['customer_name'] ?? ''));
$customerPhone = trim((string)($_POST['phone'] ?? ''));
$customerAddress = trim((string)($_POST['address'] ?? ''));
$customerNotes = trim((string)($_POST['notes'] ?? ''));
if ($customerName === '' || strlen($customerName) > 255 ||
    !preg_match('/^[0-9+() -]{7,30}$/', $customerPhone) ||
    $customerAddress === '' || strlen($customerAddress) > 5000 ||
    strlen($customerNotes) > 2000) {
    http_response_code(400);
    exit('نام، شماره تماس و نشانی معتبر را وارد کنید؛ توضیحات نیز نباید بیش از حد طولانی باشد.');
}
$stmt = $conn->prepare('SELECT id FROM products WHERE id=? LIMIT 1');
$stmt->bind_param('i', $productId);
$stmt->execute();
if (!$stmt->get_result()->fetch_assoc()) { http_response_code(404); exit('محصول مورد نظر پیدا نشد.'); }
if (!isset($_SESSION['cart']) || !is_array($_SESSION['cart'])) $_SESSION['cart'] = [];
$current = (int)($_SESSION['cart'][$productId] ?? 0);
$_SESSION['cart'][$productId] = min(999, $current + $quantity);
$_SESSION['checkout_customer'] = [
    'customer_name' => $customerName,
    'phone' => $customerPhone,
    'address' => $customerAddress,
    'notes' => $customerNotes
];
// ثبت سفارش مهمان مجاز است؛ اطلاعات تماس در نشست تا مرحله نهایی نگهداری می‌شود.
header('Location: checkout.php');
exit;
