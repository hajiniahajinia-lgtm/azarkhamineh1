<?php
session_start();
header('Referrer-Policy: no-referrer');
header('Cache-Control: no-store, private');require_once __DIR__.'/db.php';require_once __DIR__.'/customer_access.php';$id=filter_input(INPUT_GET,'id',FILTER_VALIDATE_INT)?:0;if($id<1)exit('شناسه سفارش نامعتبر است.');
$s=$conn->prepare('SELECT id,user_id,access_token_hash,total_price,status,customer_name,phone,payment_status,discount_code,discount_amount,subtotal_amount,payment_expires_at FROM orders WHERE id=?');$s->bind_param('i',$id);$s->execute();$order=$s->get_result()->fetch_assoc();
$isAdmin=(($_SESSION['role']??'')==='admin');
$isOwner=$order && isset($_SESSION['user_id']) && (int)$order['user_id']===(int)$_SESSION['user_id'];
$guestToken=guestAccessTokenFromRequest();
$isGuestOwner=$order && $order['user_id']===null && guestAccessMatches($order['access_token_hash']??'',$guestToken);
if(!$order||(!$isAdmin&&!$isOwner&&!$isGuestOwner)){http_response_code(404);exit('سفارش پیدا نشد.');}
$customOrderColumnCheck=$conn->query("SHOW COLUMNS FROM orders LIKE 'custom_order_request_id'");
$hasCustomOrderColumn=$customOrderColumnCheck && $customOrderColumnCheck->num_rows>0;
if($hasCustomOrderColumn){$p=$conn->prepare("SELECT oi.quantity,oi.unit_price,COALESCE(pr.name,CONCAT('سفارش ساخت اختصاصی - ',cr.request_no)) AS name,pr.sku,pr.price,COALESCE(oi.unit_price,pr.price) AS display_unit_price FROM order_items oi LEFT JOIN products pr ON pr.id=oi.product_id LEFT JOIN orders o2 ON o2.id=oi.order_id LEFT JOIN custom_order_requests cr ON cr.id=o2.custom_order_request_id WHERE oi.order_id=?");}
else{$p=$conn->prepare('SELECT oi.quantity,oi.unit_price,pr.name,pr.sku,pr.price,COALESCE(oi.unit_price,pr.price) AS display_unit_price FROM order_items oi LEFT JOIN products pr ON pr.id=oi.product_id WHERE oi.order_id=?');}$p->bind_param('i',$id);$p->execute();$items=$p->get_result();if($items->num_rows===0){$p=$conn->prepare('SELECT o.quantity,NULL AS unit_price,pr.name,pr.sku,pr.price,pr.price AS display_unit_price FROM orders o LEFT JOIN products pr ON pr.id=o.product_id WHERE o.id=?');$p->bind_param('i',$id);$p->execute();$items=$p->get_result();}function e($v){return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}
?><!doctype html>
<html lang="fa" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="theme-color" content="#dceeff">
<title>سفارش ثبت شد | آذر خمینه</title>
<style>
:root{--blue:#dceeff;--deep:#24577d;--pink:#ffe6f0;--ink:#263746;--muted:#647586;--line:#d9e2eb}
*{box-sizing:border-box}
body{margin:0;padding:14px;font-family:Tahoma,Arial,sans-serif;direction:rtl;background:var(--blue);color:var(--ink);line-height:1.9}
.wrap{width:min(760px,100%);margin:24px auto}
.brand{display:block;margin-bottom:13px;color:var(--deep);font-weight:800;text-decoration:none}
.card{background:#fff;border:1px solid var(--line);border-radius:18px;padding:22px;box-shadow:0 8px 24px rgba(36,65,90,.10)}
.success-head{padding:16px;background:#f0f8f3;border:1px solid #d2e9d8;border-radius:13px;margin-bottom:18px}
.success-head h1{margin:0;color:#24613a;font-size:23px}
.success-head p{margin:5px 0 0;color:#456653}
.order-number{display:inline-block;background:var(--pink);color:#713d55;padding:5px 12px;border-radius:8px;font-weight:bold;margin-top:8px}
.details{display:grid;grid-template-columns:1fr 1fr;gap:10px;margin:15px 0}
.detail{background:#f6f9fc;border:1px solid var(--line);padding:10px 12px;border-radius:10px}
.detail small{display:block;color:var(--muted)}
.table-wrap{overflow-x:auto;border:1px solid var(--line);border-radius:11px}
table{width:100%;min-width:480px;border-collapse:collapse}
th{background:var(--pink);color:#713d55}
td,th{padding:11px 10px;text-align:right;border-bottom:1px solid #e9eef3;font-size:14px}
tr:last-child td{border-bottom:0}
.total{display:flex;justify-content:space-between;gap:10px;align-items:center;background:#f5f9fc;border:1px solid var(--line);border-radius:11px;padding:14px;margin-top:15px}
.total strong{color:var(--deep);font-size:19px}
.pending{background:#fff7df;border:1px solid #f0dfaa;color:#705b26;padding:12px 14px;border-radius:10px;margin:15px 0;font-size:13px}
.actions{display:flex;gap:9px;flex-wrap:wrap;margin-top:18px}
.actions a{display:inline-flex;justify-content:center;align-items:center;padding:10px 16px;border-radius:9px;text-decoration:none;background:#245f88;color:#fff}
.actions a.secondary{background:var(--pink);color:#713d55}
@media(max-width:520px){body{padding:8px}.wrap{margin:8px auto}.card{padding:13px}.success-head h1{font-size:20px}.details{grid-template-columns:1fr}.total{align-items:flex-start;flex-direction:column}.actions a{flex:1}}
</style>
</head>
<body>
<main class="wrap">
<a class="brand" href="index.php">آذر خمینه</a>
<section class="card">
<header class="success-head">
<h1>سفارش شما ثبت شد</h1>
<?php if($isGuestOwner):?><p>سفارش شما ثبت شد. لینک اختصاصی پیگیری را برای مشاهده وضعیت سفارش نگه دارید.</p><?php else:?><p>اطلاعات سفارش در حساب کاربری شما ذخیره شده است.</p><?php endif;?>
<span class="order-number">شماره سفارش: #<?=$id?></span>
</header>
<div class="details">
<div class="detail"><small>نام مشتری</small><?=e($order['customer_name'])?></div>
<div class="detail"><small>وضعیت سفارش</small><?=e($order['status'])?></div>
<div class="detail"><small>وضعیت پرداخت</small><?=e($order['payment_status']??'ثبت‌نشده')?></div>
<div class="detail"><small>مبلغ تخفیف</small><?=number_format((float)$order['discount_amount'])?> ریال</div>
</div>
<h2 style="font-size:17px;margin:18px 0 10px">اقلام سفارش</h2>
<div class="table-wrap">
<table><thead><tr><th>محصول</th><th>کد</th><th>تعداد</th><th>قیمت واحد زمان سفارش</th></tr></thead><tbody>
<?php while($it=$items->fetch_assoc()):?>
<tr><td><?=e($it['name']??'محصول حذف‌شده')?></td><td><?=e($it['sku']??'—')?></td><td><?=(int)$it['quantity']?></td><td><?=number_format((float)$it['display_unit_price'])?> ریال<?php if($it['unit_price']===null):?><small> (قیمت فعلی؛ سفارش قدیمی)</small><?php endif;?></td></tr>
<?php endwhile;?>
</tbody></table>
</div>
<div class="total"><span>جمع کل قابل پرداخت</span><strong><?=number_format((float)$order['total_price'])?> ریال</strong></div>
<?php if((float)$order['discount_amount']>0):?><p>کد تخفیف <?=e($order['discount_code'])?> با مبلغ <?=number_format((float)$order['discount_amount'])?> ریال اعمال شده است.</p><?php endif;?>
<?php if(($order['payment_status']??'')==='pending'):?>
<div class="pending">پرداخت آنلاین هنوز به درگاه ملت متصل نشده است. این سفارش در انتظار پرداخت است و پرداختی انجام نشده است. برای هماهنگی با فروشگاه تماس بگیرید.</div>
<?php endif;?>
<div class="actions">
<a href="order_tracking.php?id=<?=$id?><?= $isGuestOwner ? '&amp;access='.e($guestToken) : '' ?>">پیگیری وضعیت و ارسال سفارش</a>
<?php if($isOwner||$isAdmin): ?><a class="secondary" href="profile.php">مشاهده سفارش‌ها</a><?php endif; ?>
<a class="secondary" href="index.php">بازگشت به فروشگاه</a>
</div>
</section>
</main>
<script src="assets/js/site-locale.js?v=1"></script>
</body>
</html>