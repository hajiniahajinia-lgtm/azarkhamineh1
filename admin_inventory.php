<?php
session_start();
require_once __DIR__ . '/db.php';
if (($_SESSION['role'] ?? '') !== 'admin') { header('Location: login.php'); exit; }
function e($v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
$summary = $conn->query("SELECT movement_type,COUNT(*) AS total FROM inventory_movements GROUP BY movement_type ORDER BY movement_type");
if (!$summary) { http_response_code(500); exit('دریافت خلاصه گردش موجودی ناموفق بود.'); }
$rows = $conn->query("SELECT m.id,m.product_id,m.movement_type,m.quantity_change,m.stock_before,m.stock_after,m.order_id,m.reason,m.changed_by,m.created_at,p.name,p.sku FROM inventory_movements m LEFT JOIN products p ON p.id=m.product_id ORDER BY m.created_at DESC,m.id DESC LIMIT 300");
if (!$rows) { http_response_code(500); exit('دریافت تاریخچه موجودی ناموفق بود.'); }
$labels = [
 'opening_balance'=>'مانده افتتاحیه',
 'initial_stock'=>'موجودی اولیه محصول',
 'manual_adjustment'=>'اصلاح دستی',
 'order_reservation'=>'رزرو سفارش',
 'order_release'=>'آزادسازی سفارش',
 'order_rereservation'=>'رزرو دوباره سفارش',
 'payment_expiry_release'=>'آزادسازی پس از انقضای پرداخت'
];
?>
<!doctype html>
<html lang="fa" dir="rtl">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>گردش موجودی کالا | آذر خمینه</title>
<style>
*{box-sizing:border-box}body{margin:0;padding:14px;background:#dceeff;color:#25364a;font-family:Tahoma,sans-serif}.wrap{max-width:1400px;margin:15px auto;background:#ffe6f0;border:1px solid #e8c3d2;border-radius:14px;padding:18px;box-shadow:0 3px 12px #36516b12}h2{margin-top:0;color:#75445b}.top{display:flex;gap:10px;flex-wrap:wrap;margin-bottom:16px}a{display:inline-block;padding:10px 14px;border-radius:8px;background:#527fa4;color:white;text-decoration:none}.cards{display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:10px;margin:15px 0}.card{background:#fff5f9;border:1px solid #ead0dc;border-radius:10px;padding:12px;text-align:center}.num{font-size:22px;font-weight:bold;color:#75445b;margin-top:6px}.table-wrap{overflow-x:auto;background:#fff5f9;border-radius:10px;padding:8px}table{width:100%;min-width:1000px;border-collapse:collapse}th,td{padding:10px 8px;border:1px solid #ead7df;text-align:center;font-size:13px}th{background:#e9bcd0;color:#56394a}tr:nth-child(even){background:#fffafd}.positive{color:#167344;font-weight:bold}.negative{color:#b42318;font-weight:bold}.hint{line-height:1.9;color:#65515b;font-size:13px}@media(max-width:600px){.wrap{padding:12px;margin:4px auto}h2{font-size:19px}}
</style>
</head><body><main class="wrap">
<div class="top"><a href="dashboard.php">بازگشت به داشبورد</a><a href="admin_report.php">گزارش‌های مدیریتی</a><a href="admin_stock_adjustment.php">اصلاح موجودی محصولات</a><a href="admin_cost_prices.php">ثبت بهای تمام‌شده محصولات</a></div>
<h2>تاریخچه گردش موجودی کالا</h2>
<p class="hint">این صفحه تغییرات موجودی ثبت‌شده را نمایش می‌دهد. مانده افتتاحیه فقط نقطه شروع تاریخچه است؛ رویدادهای جدید از زمان فعال‌سازی ثبت خودکار می‌شوند. حداکثر ۳۰۰ رویداد اخیر نمایش داده می‌شود.</p>
<section class="cards">
<?php while($s=$summary->fetch_assoc()): ?>
<div class="card"><div><?=e($labels[$s['movement_type']]??$s['movement_type'])?></div><div class="num"><?=number_format((int)$s['total'])?></div></div>
<?php endwhile; ?>
</section>
<div class="table-wrap"><table>
<thead><tr><th>تاریخ</th><th>محصول</th><th>SKU</th><th>نوع تغییر</th><th>میزان تغییر</th><th>قبل</th><th>بعد</th><th>شماره سفارش</th><th>علت</th><th>شناسه مدیر</th></tr></thead>
<tbody>
<?php if($rows->num_rows===0): ?><tr><td colspan="10">هنوز گردش موجودی ثبت نشده است.</td></tr><?php else: while($r=$rows->fetch_assoc()): ?>
<tr>
<td><?=e($r['created_at'])?></td><td><?=e($r['name']??('محصول حذف‌شده #'.$r['product_id']))?></td><td><?=e($r['sku']??'—')?></td>
<td><?=e($labels[$r['movement_type']]??$r['movement_type'])?></td>
<td class="<?=((int)$r['quantity_change']>=0?'positive':'negative')?>"><?=((int)$r['quantity_change']>0?'+':'')?><?=number_format((int)$r['quantity_change'])?></td>
<td><?=number_format((int)$r['stock_before'])?></td><td><?=number_format((int)$r['stock_after'])?></td>
<td><?= $r['order_id']===null?'—':number_format((int)$r['order_id']) ?></td><td><?=e($r['reason'])?></td><td><?= $r['changed_by']===null?'—':number_format((int)$r['changed_by']) ?></td>
</tr>
<?php endwhile; endif; ?>
</tbody></table></div></main><script src="assets/js/site-locale.js?v=1"></script>
</body></html>
