<?php
session_start();
require_once __DIR__ . '/db.php';
if (($_SESSION['role'] ?? '') !== 'admin') { header('Location: login.php'); exit; }
require_once __DIR__ . '/payment_maintenance.php';
require_once __DIR__ . '/inventory_movements.php';
expirePendingPaymentOrders($conn);
if (empty($_SESSION['orders_csrf'])) $_SESSION['orders_csrf'] = bin2hex(random_bytes(32));
$ordersCsrf = $_SESSION['orders_csrf'];
$states = ['در انتظار پرداخت','در حال بررسی','تکمیل شد','لغو شد'];
$msg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_status'])) {
    if (!hash_equals($ordersCsrf, (string)($_POST['csrf_token'] ?? ''))) {
        http_response_code(403); exit('درخواست نامعتبر است؛ صفحه را تازه‌سازی کنید.');
    }
    $id = filter_input(INPUT_POST, 'order_id', FILTER_VALIDATE_INT) ?: 0;
    $newStatus = $_POST['status'] ?? '';
    if ($id > 0 && in_array($newStatus, $states, true)) {
        try {
            $conn->begin_transaction();
            $orderStmt = $conn->prepare('SELECT id,product_id,quantity,status FROM orders WHERE id=? FOR UPDATE');
            $orderStmt->bind_param('i', $id); $orderStmt->execute();
            $order = $orderStmt->get_result()->fetch_assoc();
            if (!$order) throw new RuntimeException('سفارش پیدا نشد.');
            $oldStatus = $order['status'];
            if ($oldStatus !== $newStatus) {
                $linesStmt = $conn->prepare('SELECT product_id,quantity,unit_price FROM order_items WHERE order_id=? FOR UPDATE');
                $linesStmt->bind_param('i', $id); $linesStmt->execute();
                $linesResult = $linesStmt->get_result();
                $lines = [];
                $inventoryWasReserved = true;
                while ($line = $linesResult->fetch_assoc()) {
                    $lines[] = $line;
                    // Legacy rows are distinguished by their NULL unit price when no explicit inventory state exists.
                    if ($line['unit_price'] === null) $inventoryWasReserved = false;
                }
                if (!$lines) $inventoryWasReserved = false;
                $inventoryStateStmt = $conn->prepare('SELECT inventory_status,payment_status FROM orders WHERE id=? FOR UPDATE');
                $inventoryStateStmt->bind_param('i', $id);
                $inventoryStateStmt->execute();
                $inventoryState = $inventoryStateStmt->get_result()->fetch_assoc();
                $explicitInventoryState = $inventoryState['inventory_status'] ?? null;
                if (($inventoryState['payment_status'] ?? '') === 'pending' && $newStatus !== 'لغو شد') {
                    throw new RuntimeException('این سفارش هنوز پرداخت نشده است؛ تا تأیید پرداخت نمی‌توان آن را وارد مرحله بررسی یا تکمیل کرد.');
                }
                if ($explicitInventoryState !== null) {
                    $inventoryWasReserved = ($explicitInventoryState === 'reserved');
                }
                $shouldReReserve = ($explicitInventoryState === 'released') || ($explicitInventoryState === null && $inventoryWasReserved);
                if ($oldStatus === 'لغو شد' && $newStatus !== 'لغو شد' && in_array(($inventoryState['payment_status'] ?? ''), ['cancelled','expired','failed'], true)) {
                    throw new RuntimeException('این سفارش منقضی یا لغو شده است؛ برای ثبت دوباره باید مشتری سفارش جدیدی ایجاد کند.');
                }
                if ($newStatus === 'لغو شد' && $oldStatus !== 'لغو شد' && $inventoryWasReserved) {
                    $restore = $conn->prepare("UPDATE products SET stock=stock+? WHERE id=? AND type='ready'");
                    $stockRead = $conn->prepare("SELECT stock FROM products WHERE id=? AND type='ready' FOR UPDATE");
                    foreach ($lines as $line) {
                        $pid = (int)$line['product_id']; $qty = (int)$line['quantity'];
                        $stockRead->bind_param('i', $pid); $stockRead->execute(); $stockRow = $stockRead->get_result()->fetch_assoc();
                        if ($stockRow) {
                            $before = (int)$stockRow['stock'];
                            $restore->bind_param('ii', $qty, $pid);
                            if (!$restore->execute()) throw new RuntimeException('بازگرداندن موجودی ناموفق بود.');
                            recordInventoryMovement($conn, $pid, 'order_release', $qty, $before, $before + $qty, $id, 'لغو سفارش و آزادسازی موجودی', (int)($_SESSION['user_id'] ?? 0));
                        }
                    }
                    if ($explicitInventoryState !== null) {
                        $released = $conn->prepare("UPDATE orders SET inventory_status='released' WHERE id=? AND inventory_status='reserved'");
                        $released->bind_param('i', $id);
                        if (!$released->execute()) throw new RuntimeException('ثبت آزادسازی موجودی ناموفق بود.');
                    }
                    $redemption = $conn->prepare("UPDATE discount_redemptions SET status='released',updated_at=NOW() WHERE order_id=? AND status='reserved'");
                    if ($redemption) { $redemption->bind_param('i', $id); if (!$redemption->execute()) throw new RuntimeException('آزادسازی کد تخفیف ناموفق بود.'); }
                    $paymentCancel = $conn->prepare("UPDATE payment_transactions SET status='cancelled',updated_at=NOW() WHERE order_id=? AND status IN ('pending','redirected')");
                    if ($paymentCancel) { $paymentCancel->bind_param('i', $id); if (!$paymentCancel->execute()) throw new RuntimeException('ثبت لغو تراکنش پرداخت ناموفق بود.'); }
                } elseif ($oldStatus === 'لغو شد' && $newStatus !== 'لغو شد' && $shouldReReserve) {
                    $reserve = $conn->prepare("UPDATE products SET stock=stock-? WHERE id=? AND type='ready' AND stock>=?");
                    $stockRead = $conn->prepare("SELECT stock FROM products WHERE id=? AND type='ready' FOR UPDATE");
                    foreach ($lines as $line) {
                        $pid = (int)$line['product_id']; $qty = (int)$line['quantity'];
                        $stockRead->bind_param('i', $pid); $stockRead->execute(); $stockRow = $stockRead->get_result()->fetch_assoc();
                        $before = $stockRow ? (int)$stockRow['stock'] : 0;
                        $reserve->bind_param('iii', $qty, $pid, $qty);
                        if (!$reserve->execute()) throw new RuntimeException('کاهش موجودی ناموفق بود.');
                        if ($stockRow && $reserve->affected_rows === 1) recordInventoryMovement($conn, $pid, 'order_rereservation', -$qty, $before, $before - $qty, $id, 'فعال‌سازی دوباره سفارش و رزرو موجودی', (int)($_SESSION['user_id'] ?? 0));
                        $check = $conn->prepare("SELECT type FROM products WHERE id=?");
                        $check->bind_param('i', $pid); $check->execute();
                        $product = $check->get_result()->fetch_assoc();
                        if ($product && $product['type'] === 'ready' && $reserve->affected_rows !== 1) {
                            throw new RuntimeException('موجودی کافی برای فعال‌کردن دوباره سفارش وجود ندارد.');
                        }
                    }
                    if ($explicitInventoryState !== null) {
                        $reserved = $conn->prepare("UPDATE orders SET inventory_status='reserved' WHERE id=? AND inventory_status='released'");
                        $reserved->bind_param('i', $id);
                        if (!$reserved->execute()) throw new RuntimeException('ثبت رزرو دوباره موجودی ناموفق بود.');
                    }
                }
                $update = $conn->prepare("UPDATE orders SET status=?, payment_status=IF(?='لغو شد' AND payment_status='pending','cancelled',payment_status) WHERE id=?");
                $update->bind_param('ssi', $newStatus, $newStatus, $id);
                if (!$update->execute()) throw new RuntimeException('به‌روزرسانی وضعیت ناموفق بود.');
                $history = $conn->prepare("INSERT INTO order_status_history (order_id,event_type,old_value,new_value,note,changed_by) VALUES (?,'status',?,?,?,?)");
                if (!$history) throw new RuntimeException('ثبت تاریخچه وضعیت سفارش ممکن نشد.');
                $actorId = (int)($_SESSION['user_id'] ?? 0);
                $historyNote = 'تغییر وضعیت کلی سفارش توسط مدیر';
                $history->bind_param('isssi', $id, $oldStatus, $newStatus, $historyNote, $actorId);
                if (!$history->execute()) throw new RuntimeException('ثبت تاریخچه وضعیت سفارش ناموفق بود.');
                $history->close();
            }
            $conn->commit();
            $msg = 'وضعیت سفارش به‌روزرسانی شد.';
        } catch (Throwable $e) {
            $conn->rollback();
            $msg = $e instanceof RuntimeException ? $e->getMessage() : 'تغییر وضعیت انجام نشد.';
        }
    }
}
$customOrderColumnCheck = $conn->query("SHOW COLUMNS FROM orders LIKE 'custom_order_request_id'");
$hasCustomOrderColumn = $customOrderColumnCheck && $customOrderColumnCheck->num_rows > 0;
if ($hasCustomOrderColumn) {
    $sql = "SELECT o.*,(SELECT pu.stage FROM custom_order_production_updates pu WHERE pu.order_id=o.id ORDER BY pu.created_at DESC,pu.id DESC LIMIT 1) AS production_stage,u.username,COALESCE((SELECT GROUP_CONCAT(CONCAT(COALESCE(p.name,CONCAT('سفارش اختصاصی ',cr.request_no)),' × ',oi.quantity) ORDER BY oi.id SEPARATOR '، ') FROM order_items oi LEFT JOIN products p ON p.id=oi.product_id LEFT JOIN custom_order_requests cr ON cr.id=o.custom_order_request_id WHERE oi.order_id=o.id),CONCAT(COALESCE(p0.name,CONCAT('سفارش اختصاصی ',COALESCE(cr0.request_no,'')),'محصول'),' × ',o.quantity)) products_summary FROM orders o LEFT JOIN users u ON u.id=o.user_id LEFT JOIN products p0 ON p0.id=o.product_id LEFT JOIN custom_order_requests cr0 ON cr0.id=o.custom_order_request_id ORDER BY o.created_at DESC";
} else {
    $sql = "SELECT o.*,u.username,COALESCE((SELECT GROUP_CONCAT(CONCAT(p.name,' × ',oi.quantity) ORDER BY oi.id SEPARATOR '، ') FROM order_items oi LEFT JOIN products p ON p.id=oi.product_id WHERE oi.order_id=o.id),CONCAT(COALESCE(p0.name,'محصول'),' × ',o.quantity)) products_summary FROM orders o LEFT JOIN users u ON u.id=o.user_id LEFT JOIN products p0 ON p0.id=o.product_id ORDER BY o.created_at DESC";
}
$orders = $conn->query($sql);
$productionLabels = ['design_review'=>'بررسی نهایی طرح و اندازه‌ها','wood_preparation'=>'آماده‌سازی چوب','steam_bending'=>'بخاردهی و خم‌کاری چوب','assembly'=>'مونتاژ قطعات','sanding'=>'سنباده‌کاری و آماده‌سازی سطح','finishing'=>'رنگ و پوشش نهایی','upholstery'=>'آماده‌سازی و نصب نشیمن','quality_check'=>'کنترل کیفیت','ready'=>'آماده تحویل به بخش ارسال'];
function e($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
?><!doctype html>
<html lang="fa" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>مدیریت سفارش‌ها | آذر خمینه</title>
<style>
:root{--blue:#dceeff;--pink:#ffe6f0;--pink-soft:#fff7fa;--ink:#26384a;--navy:#315879;--line:#e7cbd7;--rose:#75445b}
*{box-sizing:border-box}
body{font-family:Tahoma,Arial,sans-serif;direction:rtl;margin:0;background:var(--blue);color:var(--ink);line-height:1.7}
.header{background:var(--navy);color:#fff;padding:20px 15px;text-align:center;font-size:clamp(20px,3vw,27px);font-weight:bold}
.page{width:min(1450px,96%);margin:22px auto 40px}
.toolbar{display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;background:#c8e2f8;border:1px solid #b7d5ef;border-radius:14px;padding:12px 15px;margin-bottom:18px}
.toolbar a,.detail-link{display:inline-flex;align-items:center;justify-content:center;text-decoration:none;background:#527fa4;color:white;padding:9px 14px;border-radius:9px;font-size:13px}
.toolbar a:hover,.detail-link:hover{background:#315879}
h2{font-size:21px;color:var(--rose);background:var(--pink);border:1px solid var(--line);border-radius:12px;padding:12px 16px;margin:0 0 14px}
.filter-bar{display:flex;flex-wrap:wrap;gap:9px;align-items:center;background:var(--pink);border:1px solid var(--line);border-radius:12px;padding:12px;margin:0 0 14px}.filter-bar input,.filter-bar select{flex:1;min-width:170px;max-width:100%;padding:10px;border:1px solid #d8b9c8;border-radius:8px;background:#fff;color:var(--ink);font:inherit}.filter-count{font-size:13px;color:var(--rose);white-space:nowrap}.notice{background:#fff7df;border:1px solid #ead9a8;color:#725b25;padding:11px 14px;border-radius:10px;margin:0 0 15px}
.table-card{background:var(--pink);border:1px solid var(--line);border-radius:14px;padding:10px;overflow:hidden}
.scroll{width:100%;overflow-x:auto;-webkit-overflow-scrolling:touch}
table{width:100%;min-width:920px;border-collapse:separate;border-spacing:0;background:var(--pink-soft);border-radius:10px;overflow:hidden}
th,td{padding:11px 9px;text-align:center;vertical-align:middle;border-left:1px solid #ead7df;border-bottom:1px solid #ead7df;font-size:13px}
th{background:#e9bcd0;color:#56394a;font-weight:bold;white-space:nowrap}
tbody tr:nth-child(even){background:#fffafd}
tbody tr:hover{background:#fceaf1}
tbody tr:last-child td{border-bottom:0}
.customer{min-width:130px}
.product-list{min-width:190px;max-width:320px;white-space:normal;line-height:1.9}
.price{font-weight:bold;white-space:nowrap;color:#684256}
form{display:flex;justify-content:center;align-items:center;gap:6px;min-width:180px}
select,button{font-family:inherit;font-size:12px;border-radius:8px;padding:8px;border:1px solid #d8b9c8}
select{background:white;color:var(--ink);max-width:125px}
button{background:#527fa4;color:white;border:0;cursor:pointer}
button:hover{background:#315879}
.detail-link{padding:7px 12px;white-space:nowrap}
@media(max-width:650px){
 .page{width:calc(100% - 16px);margin:13px auto 25px}
 .toolbar{padding:10px;align-items:stretch}
 .toolbar a{flex:1;text-align:center}
 h2{font-size:18px;padding:10px 12px}
 .table-card{padding:6px}
 th,td{font-size:12px;padding:8px 7px}
 table{min-width:880px}
}
</style>
</head>
<body>
<div class="header">مدیریت سفارش‌های آذر خمینه</div>
<main class="page">
<nav class="toolbar">
<strong>بررسی سفارش‌ها و به‌روزرسانی وضعیت</strong>
<a href="dashboard.php">بازگشت به داشبورد</a>
</nav>
<h2>📦 فهرست سفارش‌ها</h2>
<?php if($msg):?><div class="notice"><?=e($msg)?></div><?php endif;?>
<div class="filter-bar"><input id="orderSearch" type="search" placeholder="جست‌وجوی شماره سفارش، نام مشتری، تلفن یا محصول..." aria-label="جست‌وجوی سفارش‌ها"><select id="orderStatus"><option value="">همه وضعیت‌های سفارش</option><?php foreach($states as $st):?><option value="<?=e($st)?>"><?=e($st)?></option><?php endforeach;?></select><select id="paymentStatus"><option value="">همه وضعیت‌های پرداخت</option><option value="paid">پرداخت‌شده</option><option value="pending">در انتظار پرداخت</option><option value="cancelled">لغوشده</option><option value="expired">منقضی</option><option value="failed">ناموفق</option></select><select id="shippingStatus"><option value="">همه وضعیت‌های ارسال</option><option value="در انتظار آماده‌سازی">در انتظار آماده‌سازی</option><option value="در حال آماده‌سازی">در حال آماده‌سازی</option><option value="آماده ارسال">آماده ارسال</option><option value="تحویل به شرکت حمل">تحویل به شرکت حمل</option><option value="در مسیر">در مسیر</option><option value="تحویل مشتری">تحویل مشتری</option><option value="توقف/مشکل">توقف/مشکل</option></select><select id="productionStage"><option value="">همه مراحل ساخت</option><?php foreach($productionLabels as $stageKey=>$stageLabel):?><option value="<?=e($stageKey)?>"><?=e($stageLabel)?></option><?php endforeach;?></select><span id="orderCount" class="filter-count" aria-live="polite"></span></div>
<div class="table-card"><div class="scroll">
<table>
<thead><tr><th>شماره سفارش</th><th>مشتری و تلفن</th><th>محصولات</th><th>مبلغ کل</th><th>وضعیت سفارش و ثبت</th><th>پرداخت</th><th>وضعیت ارسال</th><th>آخرین مرحله ساخت</th><th>تاریخ ثبت</th><th>جزئیات</th></tr></thead>
<tbody>
<?php while($o=$orders->fetch_assoc()):?>
<tr data-order-status="<?=e($o['status'])?>" data-payment-status="<?=e($o['payment_status']??'')?>" data-shipping-status="<?=e($o['shipping_status']??'در انتظار آماده‌سازی')?>" data-production-stage="<?=e($o['production_stage']??'')?>">

<td>#<?=(int)$o['id']?></td>
<td class="customer"><strong><?=e($o['customer_name']?:$o['username'])?></strong><br><?=e($o['phone'])?></td>
<td class="product-list"><?=e($o['products_summary'])?></td>
<td class="price"><?=number_format((float)$o['total_price'])?> ریال</td>
<td><form method="post">
<input type="hidden" name="csrf_token" value="<?=e($ordersCsrf)?>">
<input type="hidden" name="order_id" value="<?=(int)$o['id']?>">
<select name="status"><?php foreach($states as $st):?><option value="<?=e($st)?>" <?=$o['status']===$st?'selected':''?>><?=e($st)?></option><?php endforeach;?></select>
<button name="update_status" value="1">ثبت تغییر</button>
</form></td>
<td><?=e($o['payment_status'] ?? 'قدیمی/نامشخص')?></td>
<td><?=e($o['shipping_status'] ?? 'در انتظار آماده‌سازی')?></td>
<td><?php if(!empty($o['custom_order_request_id'])):?><?=e($productionLabels[$o['production_stage']]??(!empty($o['production_stage'])?$o['production_stage']:'هنوز ثبت نشده'))?><br><a class="detail-link" href="admin_custom_production.php?id=<?=(int)$o['id']?>">مدیریت مراحل</a><?php else:?>—<?php endif;?></td>
<td><?=e($o['created_at'])?></td>
<td><a class="detail-link" href="order_detail.php?id=<?=(int)$o['id']?>">جزئیات سفارش</a><br><a class="detail-link" href="admin_shipping.php?id=<?=(int)$o['id']?>">مدیریت ارسال</a></td>
</tr>
<?php endwhile;?>
</tbody>
</table>
</div></div>
</main>
<script>
(function(){
 const search=document.getElementById('orderSearch'),status=document.getElementById('orderStatus'),payment=document.getElementById('paymentStatus'),shipping=document.getElementById('shippingStatus'),production=document.getElementById('productionStage'),count=document.getElementById('orderCount');
 const rows=Array.from(document.querySelectorAll('tbody tr[data-order-status]'));
 function apply(){const q=search.value.trim().toLocaleLowerCase();let visible=0;rows.forEach(function(row){const okText=!q||row.textContent.toLocaleLowerCase().includes(q),okStatus=!status.value||row.dataset.orderStatus===status.value,okPayment=!payment.value||row.dataset.paymentStatus===payment.value,okShipping=!shipping.value||row.dataset.shippingStatus===shipping.value,okProduction=!production.value||row.dataset.productionStage===production.value;const show=okText&&okStatus&&okPayment&&okShipping&&okProduction;row.hidden=!show;if(show)visible++;});count.textContent=visible+' سفارش از '+rows.length+' سفارش';}
 [search,status,payment,shipping,production].forEach(function(el){el.addEventListener(el.tagName==='INPUT'?'input':'change',apply);});apply();
})();
</script>
<script src="assets/js/site-locale.js?v=1"></script>
</body>
</html>