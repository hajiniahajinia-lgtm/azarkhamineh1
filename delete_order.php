<?php
session_start();

// حذف فیزیکی سفارش‌ها عمداً غیرفعال است تا سوابق خرید و حسابداری حفظ شود.
if (($_SESSION['role'] ?? '') !== 'admin') {
    header('Location: login.php');
    exit;
}

http_response_code(410);
?><!doctype html>
<html lang="fa" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>حذف سفارش غیرفعال است</title>
<style>
body{font-family:tahoma,sans-serif;background:#f7f7f7;padding:24px;line-height:2}
main{max-width:620px;margin:40px auto;background:#fff;padding:24px;border-radius:10px}
a{color:#087f75}
</style>
</head>
<body><main>
<h2>حذف سفارش غیرفعال است</h2>
<p>برای حفظ سوابق خرید و حسابداری، حذف فیزیکی سفارش‌ها انجام نمی‌شود.</p>
<p>برای تغییر وضعیت سفارش، از صفحه مدیریت سفارش‌ها استفاده کنید.</p>
<a href="admin_orders.php">بازگشت به مدیریت سفارش‌ها</a>
</main></body>
</html>
