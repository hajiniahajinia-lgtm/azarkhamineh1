<?php
session_start();require_once __DIR__.'/db.php';
$id=filter_input(INPUT_GET,'id',FILTER_VALIDATE_INT)?:0;
if($id<1){http_response_code(404);exit('سفارش پیدا نشد.');}
$isAdmin=(($_SESSION['role']??'')==='admin');$userId=(int)($_SESSION['user_id']??0);
$guestPhone=trim((string)($_POST['guest_phone']??''));
if($isAdmin){
 $q=$conn->prepare('SELECT id,user_id,total_price,status,payment_status,created_at,customer_name,phone,custom_order_request_id,shipping_status,shipping_method,shipping_cost,shipping_carrier,tracking_code,shipped_at,delivered_at FROM orders WHERE id=? LIMIT 1');
 $q->bind_param('i',$id);
}elseif($userId>0){
 $q=$conn->prepare('SELECT id,user_id,total_price,status,payment_status,created_at,customer_name,phone,custom_order_request_id,shipping_status,shipping_method,shipping_cost,shipping_carrier,tracking_code,shipped_at,delivered_at FROM orders WHERE id=? AND user_id=? LIMIT 1');
 $q->bind_param('ii',$id,$userId);
}else{
 if($guestPhone===''){
  ?><!doctype html><html lang="fa" dir="rtl"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>پیگیری سفارش مهمان</title><body style="font:15px Tahoma;background:#dceeff;padding:20px"><main style="max-width:440px;margin:30px auto;background:white;padding:22px;border-radius:14px"><h2>پیگیری سفارش مهمان</h2><p>برای مشاهده وضعیت سفارش، شماره تلفنی را که هنگام ثبت سفارش وارد کرده‌اید بنویسید.</p><form method="post"><label>شماره تماس</label><input name="guest_phone" type="tel" required style="display:block;width:100%;padding:12px;box-sizing:border-box;margin:10px 0"><button style="padding:11px 18px">مشاهده سفارش</button></form></main></body></html><?php
  exit;
 }
 $q=$conn->prepare('SELECT id,user_id,total_price,status,payment_status,created_at,customer_name,phone,custom_order_request_id,shipping_status,shipping_method,shipping_cost,shipping_carrier,tracking_code,shipped_at,delivered_at FROM orders WHERE id=? AND user_id IS NULL AND phone=? LIMIT 1');
 $q->bind_param('is',$id,$guestPhone);
}
$q->execute();$order=$q->get_result()->fetch_assoc();$q->close();
if(!$order){http_response_code(404);exit('سفارش پیدا نشد یا شماره تماس با سفارش مطابقت ندارد.');}
$productionUpdates=false;
if(!empty($order['custom_order_request_id'])){
 $pu=$conn->prepare('SELECT stage,note,created_at FROM custom_order_production_updates WHERE order_id=? ORDER BY created_at ASC,id ASC');
 if($pu){$pu->bind_param('i',$id);$pu->execute();$productionUpdates=$pu->get_result();}
}
$productionLabels=['design_review'=>'بررسی نهایی طرح و اندازه‌ها','wood_preparation'=>'آماده‌سازی چوب','steam_bending'=>'بخاردهی و خم‌کاری چوب','assembly'=>'مونتاژ قطعات','sanding'=>'سنباده‌کاری و آماده‌سازی سطح','finishing'=>'رنگ و پوشش نهایی','upholstery'=>'آماده‌سازی و نصب نشیمن','quality_check'=>'کنترل کیفیت','ready'=>'آماده تحویل به بخش ارسال'];
$orderStatusLabels=['در انتظار پرداخت'=>'در انتظار پرداخت','در حال بررسی'=>'در حال بررسی','تکمیل شد'=>'تکمیل شده','لغو شد'=>'لغو شده'];
$paymentStatusLabels=['paid'=>'پرداخت شده','pending'=>'در انتظار پرداخت','cancelled'=>'لغو شده','expired'=>'منقضی شده','failed'=>'ناموفق'];
$shippingStatusLabels=['در انتظار آماده‌سازی'=>'در انتظار آماده‌سازی','در حال آماده‌سازی'=>'در حال آماده‌سازی','آماده ارسال'=>'آماده ارسال','تحویل به شرکت حمل'=>'تحویل به شرکت حمل','در مسیر'=>'در مسیر','تحویل مشتری'=>'تحویل شده به مشتری','توقف/مشکل'=>'دارای مشکل در ارسال'];
$h=$conn->prepare('SELECT event_type,old_value,new_value,note,created_at FROM order_status_history WHERE order_id=? ORDER BY created_at ASC,id ASC');$h->bind_param('i',$id);$h->execute();$history=$h->get_result();
function e($v){return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}
?><!doctype html><html lang="fa" dir="rtl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>پیگیری سفارش #<?= $id ?> | آذر خمینه</title>
<style>*{box-sizing:border-box}body{margin:0;padding:14px;background:#dceeff;color:#263746;font:15px Tahoma,Arial,sans-serif;line-height:1.9}.wrap{width:min(850px,100%);margin:20px auto}.box{background:#fff;border:1px solid #d9e2eb;border-radius:15px;padding:19px;margin-bottom:15px;box-shadow:0 8px 24px rgba(36,65,90,.08)}.box:nth-of-type(2){background:#ffe6f0;border-color:#f3cadb}h2,h3{margin-top:0;color:#24577d}.box:nth-of-type(2) h3{color:#713d55}.status{font-size:18px;font-weight:bold;color:#315879}.meta{display:grid;grid-template-columns:1fr 1fr;gap:9px}.meta div{background:#f5f9fc;border:1px solid #e4edf5;border-radius:9px;padding:10px;overflow-wrap:anywhere}.timeline{border-right:3px solid #a9cbe8;padding-right:15px}.event{position:relative;background:#f8fbfe;border:1px solid #e5edf4;padding:11px;border-radius:9px;margin:0 0 13px;overflow-wrap:anywhere}.event:before{content:'';position:absolute;right:-22px;top:16px;width:11px;height:11px;background:#527fa4;border-radius:50%}.muted{font-size:12px;color:#657789}a{display:inline-block;padding:9px 13px;border-radius:8px;background:#245f88;color:white;text-decoration:none;margin:2px}a:hover{background:#194b6d}@media(max-width:560px){body{padding:8px}.wrap{margin:8px auto}.meta{grid-template-columns:1fr}.box{padding:13px}}</style></head><body><main class="wrap">
<div class="box"><a href="<?= $isAdmin?'admin_orders.php':'profile.php' ?>"><?= $isAdmin?'بازگشت به مدیریت سفارش‌ها':'بازگشت به پروفایل' ?></a><h2>پیگیری سفارش #<?= $id ?></h2><p>نام مشتری: <?=e($order['customer_name'])?></p><p>تاریخ ثبت: <?=e($order['created_at'])?></p><p>مبلغ سفارش: <strong><?=number_format((float)$order['total_price'])?> تومان</strong></p><p>وضعیت سفارش: <strong><?=e($orderStatusLabels[$order['status']]??$order['status'])?></strong></p><p>وضعیت پرداخت: <strong><?=e($paymentStatusLabels[$order['payment_status']??'']??'ثبت نشده/نامشخص')?></strong></p><p class="status">وضعیت ارسال: <?=e($shippingStatusLabels[$order['shipping_status']??'در انتظار آماده‌سازی']??($order['shipping_status']??'در انتظار آماده‌سازی'))?></p></div>
<div class="box"><h3>اطلاعات ارسال</h3><p class="muted">هزینه ارسال جداگانه نمایش داده می‌شود و در مبلغ سفارش محاسبه نشده است.</p><div class="meta"><div>روش ارسال: <?=e($order['shipping_method']?:'هنوز تعیین نشده')?></div><div>شرکت حمل: <?=e($order['shipping_carrier']?:'هنوز تعیین نشده')?></div><div>کد رهگیری: <?=e($order['tracking_code']?:'هنوز ثبت نشده')?></div><div>هزینه ارسال (جدا از مبلغ سفارش): <?=number_format((float)$order['shipping_cost'])?> تومان</div><div>تحویل به شرکت حمل: <?=e($order['shipped_at']?:'ثبت نشده')?></div><div>تحویل به مشتری: <?=e($order['delivered_at']?:'ثبت نشده')?></div></div></div>
<?php if(!empty($order['custom_order_request_id'])): ?><div class="box"><h3>روند ساخت اختصاصی</h3><div class="timeline"><?php if($productionUpdates && $productionUpdates->num_rows):while($step=$productionUpdates->fetch_assoc()):?><div class="event"><strong><?=e($productionLabels[$step['stage']]??$step['stage'])?></strong><div class="muted"><?=e($step['created_at'])?></div><?php if($step['note']!==''):?><p><?=nl2br(e($step['note']))?></p><?php endif;?></div><?php endwhile;else:?><p>هنوز مرحله‌ای از ساخت ثبت نشده است.</p><?php endif;?></div></div><?php endif;?><div class="box"><h3>مراحل و تاریخچه سفارش</h3><div class="timeline"><?php if($history->num_rows):while($ev=$history->fetch_assoc()):?><div class="event"><strong><?= $ev['event_type']==='status'?'وضعیت سفارش':'وضعیت ارسال' ?>: <?=e($ev['new_value'])?></strong><div class="muted"><?=e($ev['created_at'])?></div><?php if($ev['note']):?><p><?=nl2br(e($ev['note']))?></p><?php endif;?></div><?php endwhile;else:?><p>سفارش ثبت شده است؛ هنوز تغییری در وضعیت آن ثبت نشده است.</p><?php endif;?></div></div>
</main><script src="assets/js/site-locale.js?v=1"></script>
</body></html>