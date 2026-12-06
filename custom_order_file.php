<?php
session_start();
header('Referrer-Policy: no-referrer');
header('Cache-Control: no-store, private');
require_once __DIR__ . '/db.php';

require_once __DIR__ . '/customer_access.php';
$userId = (int)($_SESSION['user_id'] ?? 0);
$isAdmin = (($_SESSION['role'] ?? '') === 'admin');
$accessToken = guestAccessTokenFromRequest();

$fileId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$fileId || $fileId < 1) { http_response_code(400); exit('شناسه فایل نامعتبر است.'); }

$sql = 'SELECT f.stored_name,f.original_name,f.mime_type,f.file_size,r.user_id,r.access_token_hash
        FROM custom_order_request_files f
        INNER JOIN custom_order_requests r ON r.id=f.request_id
        WHERE f.id=? LIMIT 1';
$stmt = $conn->prepare($sql);
if (!$stmt) { http_response_code(500); exit('دریافت فایل امکان‌پذیر نیست.'); }
$stmt->bind_param('i', $fileId);
$stmt->execute();
$file = $stmt->get_result()->fetch_assoc();
$stmt->close();
$authorized = $file && ($isAdmin
    || ($userId > 0 && (int)$file['user_id'] === $userId)
    || ($userId < 1 && $file['user_id'] === null && guestAccessMatches($file['access_token_hash'] ?? '', $accessToken)));
if (!$authorized) {
    http_response_code(404);
    exit('فایل پیدا نشد یا لینک دسترسی معتبر نیست.');
}
$stored = (string)$file['stored_name'];
if (!preg_match('/^[a-f0-9]{48}\.(jpg|png|webp|pdf)$/', $stored)) {
    http_response_code(404);
    exit('فایل معتبر نیست.');
}
$base = realpath(__DIR__ . '/private_custom_order_files');
$path = $base ? realpath($base . DIRECTORY_SEPARATOR . $stored) : false;
if (!$base || !$path || strpos($path, $base . DIRECTORY_SEPARATOR) !== 0 || !is_file($path)) {
    http_response_code(404);
    exit('فایل پیدا نشد.');
}
$mime = (string)$file['mime_type'];
$allowed = ['image/jpeg','image/png','image/webp','application/pdf'];
if (!in_array($mime, $allowed, true)) { http_response_code(415); exit('نوع فایل پشتیبانی نمی‌شود.'); }
$name = str_replace(["\r","\n",'"'], '', basename((string)$file['original_name']));
$disposition = strpos($mime, 'image/') === 0 ? 'inline' : 'attachment';
header('X-Content-Type-Options: nosniff');
header('Content-Type: ' . $mime);
header('Content-Length: ' . filesize($path));
header("Content-Disposition: " . $disposition . "; filename*=UTF-8''" . rawurlencode($name));
readfile($path);
exit;
