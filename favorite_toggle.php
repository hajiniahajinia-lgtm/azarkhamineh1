<?php
session_start();
require_once __DIR__ . '/db.php';
if (empty($_SESSION['user_id'])) { header('Location: login.php?next=favorites.php'); exit; }
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { header('Location: favorites.php'); exit; }
$token = (string)($_POST['csrf_token'] ?? '');
if (empty($_SESSION['favorite_csrf']) || !hash_equals($_SESSION['favorite_csrf'], $token)) { http_response_code(403); exit('درخواست نامعتبر است؛ صفحه را تازه‌سازی کنید.'); }
$userId = (int)$_SESSION['user_id'];
$productId = filter_var($_POST['product_id'] ?? null, FILTER_VALIDATE_INT);
$action = (string)($_POST['action'] ?? 'add');
$returnTo = (string)($_POST['return_to'] ?? 'favorites.php');
if (!in_array($returnTo, ['favorites.php', 'product_detail.php'], true)) $returnTo = 'favorites.php';
if ($productId === false || $productId < 1) { http_response_code(400); exit('شناسه محصول معتبر نیست.'); }
$check = $conn->prepare('SELECT id FROM products WHERE id = ? LIMIT 1');
$check->bind_param('i', $productId); $check->execute();
$exists = $check->get_result()->fetch_assoc(); $check->close();
if (!$exists) { http_response_code(404); exit('محصول پیدا نشد.'); }
if ($action === 'remove') $stmt = $conn->prepare('DELETE FROM user_favorites WHERE user_id = ? AND product_id = ?');
else $stmt = $conn->prepare('INSERT IGNORE INTO user_favorites (user_id, product_id) VALUES (?, ?)');
if (!$stmt) { error_log('Favorite statement prepare failed: ' . $conn->error); http_response_code(500); exit('ذخیره علاقه‌مندی انجام نشد.'); }
$stmt->bind_param('ii', $userId, $productId);
$ok = $stmt->execute(); $stmt->close();
if (!$ok) { http_response_code(500); exit('ذخیره علاقه‌مندی انجام نشد.'); }
$_SESSION['favorite_csrf'] = bin2hex(random_bytes(32));
if ($returnTo === 'product_detail.php') header('Location: product_detail.php?id=' . $productId . '&favorite=' . ($action === 'remove' ? 'removed' : 'saved'));
else header('Location: favorites.php?updated=1');
exit;
