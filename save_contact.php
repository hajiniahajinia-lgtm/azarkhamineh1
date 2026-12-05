<?php
session_start();
require_once __DIR__ . '/db.php';

function contactLength($value) {
    if (function_exists('mb_strlen')) return mb_strlen($value, 'UTF-8');
    if (preg_match_all('/./us', $value, $matches) !== false) return count($matches[0]);
    return strlen($value);
}
function contactRedirect($status) {
    header('Location: send_message.php?status=' . rawurlencode($status) . '#message-form');
    exit;
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: send_message.php#message-form');
    exit;
}
$token = (string)($_POST['csrf_token'] ?? '');
if (empty($_SESSION['contact_csrf']) || !hash_equals($_SESSION['contact_csrf'], $token)) {
    contactRedirect('invalid');
}
if (trim((string)($_POST['website'] ?? '')) !== '') {
    contactRedirect('sent');
}
$now = time();
if (!empty($_SESSION['last_contact_at']) && $now - (int)$_SESSION['last_contact_at'] < 30) {
    contactRedirect('wait');
}
$name = trim((string)($_POST['name'] ?? ''));
$phone = trim((string)($_POST['phone'] ?? ''));
$message = trim((string)($_POST['message'] ?? ''));
$digitMap = ['۰'=>'0','۱'=>'1','۲'=>'2','۳'=>'3','۴'=>'4','۵'=>'5','۶'=>'6','۷'=>'7','۸'=>'8','۹'=>'9','٠'=>'0','١'=>'1','٢'=>'2','٣'=>'3','٤'=>'4','٥'=>'5','٦'=>'6','٧'=>'7','٨'=>'8','٩'=>'9'];
$normalizedPhone = strtr($phone, $digitMap);
$phoneDigits = preg_replace('/[^0-9]/', '', $normalizedPhone);
if ($name === '' || contactLength($name) > 120 || $phoneDigits === null
    || strlen($phoneDigits) < 7 || strlen($phoneDigits) > 20
    || $message === '' || contactLength($message) < 5 || contactLength($message) > 5000) {
    contactRedirect('invalid');
}
$stmt = $conn->prepare('INSERT INTO contact_messages (name, phone, message) VALUES (?, ?, ?)');
if (!$stmt) {
    error_log('Contact message prepare failed: ' . $conn->error);
    contactRedirect('error');
}
$stmt->bind_param('sss', $name, $phone, $message);
$ok = $stmt->execute();
$stmt->close();
if (!$ok) {
    error_log('Contact message insert failed.');
    contactRedirect('error');
}
$_SESSION['last_contact_at'] = $now;
$_SESSION['contact_csrf'] = bin2hex(random_bytes(32));
contactRedirect('sent');
