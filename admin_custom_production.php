<?php
session_start();
require_once __DIR__ . '/db.php';
if (($_SESSION['role'] ?? '') !== 'admin') { header('Location: login.php'); exit; }
if (empty($_SESSION['custom_production_csrf'])) $_SESSION['custom_production_csrf'] = bin2hex(random_bytes(32));
$csrf = $_SESSION['custom_production_csrf'];
$stages = [
 'design_review'=>'بررسی نهایی طرح و اندازه‌ها',
 'wood_preparation'=>'آماده‌سازی چوب',
 'steam_bending'=>'بخاردهی و خم‌کاری چوب',
 'assembly'=>'مونتاژ قطعات',
 'sanding'=>'سنباده‌کاری و آماده‌سازی سطح',
 'finishing'=>'رنگ و پوشش نهایی',
 'upholstery'=>'آماده‌سازی و نصب نشیمن',
 'quality_check'=>'کنترل کیفیت',
 'ready'=>'آماده تحویل به بخش ارسال'
];
function e($v){return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}
$id=filter_input(INPUT_GET,'id',FILTER_VALIDATE_INT)?:0;
if($id<1){http_response_code(400);exit('شناسه سفارش معتبر نیست.');}
$stmt=$conn->prepare("SELECT o.id,o.custom_order_request_id,o.payment_status,o.status,o.customer_name,cr.request_no,cr.product_type FROM orders o LEFT JOIN custom_order_requests cr ON cr.id=o.custom_order_request_id WHERE o.id=? LIMIT 1");
if(!$stmt){http_response_code(500);exit('ساختار پایگاه داده آماده نیست.');}
$stmt->bind_param('i',$id);$stmt->execute();$order=$stmt->get_result()->fetch_assoc();$stmt->close();
if(!$order || empty($order['custom_order_request_id'])){http_response_code(404);exit('این سفارش، سفارش ساخت اختصاصی نیست.');}
$message=isset($_GET['saved'])?'مرحله ساخت با موفقیت ثبت شد.':'';
if($_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['add_update'])){
 if(!hash_equals($csrf,(string)($_POST['csrf_token']??''))){http_response_code(403);exit('درخواست نامعتبر است.');}
 $stage=(string)($_POST['stage']??'');$note=trim((string)($_POST['note']??''));
 if(!isset($stages[$stage]) || strlen($note)>5000){$message='مرحله یا توضیحات معتبر نیست.';}
 else{
  $actor=(int)($_SESSION['user_id']??0);
  $ins=$conn->prepare('INSERT INTO custom_order_production_updates (order_id,stage,note,changed_by) VALUES (?,?,?,?)');
  if($ins){$ins->bind_param('issi',$id,$stage,$note,$actor);if($ins->execute()){$ins->close();header('Location: admin_custom_production.php?id='.$id.'&saved=1');exit;}else{$message='ثبت مرحله انجام نشد.';$ins->close();}}
  else{$message='جدول مراحل ساخت در پایگاه داده موجود نیست؛ ابتدا فایل مهاجرت را اجرا کنید.';}
 }
}
$history=$conn->prepare('SELECT stage,note,created_at FROM custom_order_production_updates WHERE order_id=? ORDER BY created_at DESC,id DESC');
$history->bind_param('i',$id);$history->execute();$updates=$history->get_result();
?><!doctype html><html lang="fa" dir="rtl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>مراحل ساخت سفارش #<?=$id?></title><style>*{box-sizing:border-box}body{margin:0;padding:12px;background:#dceeff;color:#263746;font:14px Tahoma;line-height:1.9}.wrap{max-width:850px;margin:15px auto}.box{background:#ffe6f0;border:1px solid #efcada;border-radius:14px;padding:16px;margin-bottom:14px}.event{background:white;border-radius:10px;padding:12px;margin:10px 0}h2{color:#75445b}label{display:block;margin:8px 0 4px}select,textarea,button{width:100%;padding:10px;border:1px solid #cbd7e2;border-radius:8px;font:inherit}textarea{min-height:90px}button,a{display:inline-block;background:#315879;color:white;text-decoration:none;border:0;border-radius:8px;padding:9px 14px;margin-top:10px;cursor:pointer}.muted{font-size:12px;color:#647586}</style></head><body><main class="wrap"><section class="box"><h2>مراحل ساخت سفارش #<?=$id?></h2><p>درخواست: <?=e($order['request_no'])?> — <?=e($order['product_type'])?></p><p>مشتری: <?=e($order['customer_name'])?></p><p class="muted">ثبت هر مرحله به‌صورت یک رویداد جدید انجام می‌شود؛ سوابق قبلی حذف یا بازنویسی نمی‌شوند.</p><a href="order_detail.php?id=<?=$id?>">بازگشت به جزئیات سفارش</a></section>
<section class="box"><?php if($message!==''):?><p><?=e($message)?></p><?php endif;?><h3>ثبت مرحله جدید</h3><form method="post"><input type="hidden" name="csrf_token" value="<?=e($csrf)?>"><label>مرحله ساخت</label><select name="stage" required><?php foreach($stages as $key=>$label):?><option value="<?=e($key)?>"><?=e($label)?></option><?php endforeach;?></select><label>توضیحات برای مشتری (اختیاری)</label><textarea name="note" maxlength="5000" placeholder="مثلاً خم‌کاری قطعات اصلی انجام شد."></textarea><button type="submit" name="add_update" value="1">ثبت مرحله ساخت</button></form></section>
<section class="box"><h3>تاریخچه مراحل ثبت‌شده</h3><?php if($updates->num_rows):while($u=$updates->fetch_assoc()):?><article class="event"><strong><?=e($stages[$u['stage']]??$u['stage'])?></strong><div class="muted"><?=e($u['created_at'])?></div><?php if($u['note']!==''):?><p><?=nl2br(e($u['note']))?></p><?php endif;?></article><?php endwhile;else:?><p>هنوز مرحله‌ای برای این سفارش ثبت نشده است.</p><?php endif;?></section></main><script src="assets/js/site-locale.js?v=1"></script>
</body></html>
