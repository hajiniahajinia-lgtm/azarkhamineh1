<?php
session_start();
header('Referrer-Policy: no-referrer');
header('Cache-Control: no-store, private'); require_once __DIR__.'/db.php'; require_once __DIR__.'/customer_access.php';
$isAdmin=(($_SESSION['role']??'')==='admin');
$user=(int)($_SESSION['user_id']??0);
$accessToken=guestAccessTokenFromRequest();
$accessHash=$accessToken!==''?guestAccessTokenHash($accessToken):'';
$useGuestToken=$accessHash!=='';
$id=filter_input(INPUT_GET,'id',FILTER_VALIDATE_INT)?:0;
if(empty($_SESSION['contracts_csrf']))$_SESSION['contracts_csrf']=bin2hex(random_bytes(32));
$csrf=$_SESSION['contracts_csrf'];$message='';
function e($v){return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}
if(!$isAdmin && $_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['decision'])){
 if(!hash_equals($csrf,(string)($_POST['csrf_token']??'')))$message='درخواست معتبر نیست.';
 else{
  $decision=(string)$_POST['decision'];
  if(!in_array($decision,['accepted','rejected'],true))$message='انتخاب معتبر نیست.';
  else{
   $label=$decision==='accepted'?'accepted':'rejected';
   $ip=substr((string)($_SERVER['REMOTE_ADDR']??''),0,45);$ua=substr((string)($_SERVER['HTTP_USER_AGENT']??''),0,255);
   if($user>0 && !$useGuestToken) $stmt=$conn->prepare("UPDATE custom_order_contracts SET status=?,accepted_at=IF(?='accepted',NOW(),accepted_at),rejected_at=IF(?='rejected',NOW(),rejected_at),accepted_ip=?,accepted_user_agent=? WHERE id=? AND user_id=? AND status='sent'");
   else $stmt=$conn->prepare("UPDATE custom_order_contracts SET status=?,accepted_at=IF(?='accepted',NOW(),accepted_at),rejected_at=IF(?='rejected',NOW(),rejected_at),accepted_ip=?,accepted_user_agent=? WHERE id=? AND user_id IS NULL AND access_token_hash=? AND status='sent'");
   if($stmt){if($user>0 && !$useGuestToken)$stmt->bind_param('sssssii',$label,$label,$label,$ip,$ua,$id,$user);else $stmt->bind_param('sssssis',$label,$label,$label,$ip,$ua,$id,$accessHash);if($stmt->execute()&&$stmt->affected_rows===1)$message=$label==='accepted'?'تأیید قرارداد ثبت شد. برای نهایی‌سازی سفارش، مدیریت با شما هماهنگ خواهد کرد.':'رد قرارداد ثبت شد.';else $message='این قرارداد قابل تصمیم‌گیری نیست یا متعلق به حساب شما نیست.';$stmt->close();}
   else $message='ثبت تصمیم در حال حاضر ممکن نیست.';
  }
 }
}
if($isAdmin) $stmt=$conn->prepare('SELECT * FROM custom_order_contracts WHERE id=? LIMIT 1');
elseif($user>0 && !$useGuestToken) $stmt=$conn->prepare('SELECT * FROM custom_order_contracts WHERE id=? AND user_id=? LIMIT 1');
else $stmt=$conn->prepare('SELECT * FROM custom_order_contracts WHERE id=? AND user_id IS NULL AND access_token_hash=? LIMIT 1');
if(!$stmt){http_response_code(500);exit('خطا در دریافت قرارداد.');}
if($isAdmin)$stmt->bind_param('i',$id);elseif($user>0 && !$useGuestToken)$stmt->bind_param('ii',$id,$user);else $stmt->bind_param('is',$id,$accessHash);
$stmt->execute();$contract=$stmt->get_result()->fetch_assoc();$stmt->close();
if(!$contract){http_response_code(404);exit('قرارداد پیدا نشد.');}
?><!doctype html><html lang="fa" dir="rtl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?=e($contract['contract_no'])?> | قرارداد آذر خمینه</title><style>*{box-sizing:border-box}body{margin:0;padding:12px;background:#dceeff;color:#263746;font:14px Tahoma;line-height:2}.wrap{max-width:850px;margin:16px auto}.paper{background:#fff;border:1px solid #d9e2eb;border-radius:14px;padding:20px;box-shadow:0 5px 18px #31587912}.meta{background:#ffe6f0;border-radius:10px;padding:12px;margin:14px 0}.body{white-space:pre-wrap;overflow-wrap:anywhere;padding:12px;border:1px solid #e4eaf0;border-radius:9px}.notice{background:#eaf5ff;padding:10px;border-radius:8px}button,a{display:inline-block;padding:10px 15px;border:0;border-radius:8px;background:#315879;color:white;text-decoration:none;font:inherit;margin:8px 4px;cursor:pointer}.reject{background:#8a4055}@media(max-width:560px){.paper{padding:13px}}</style></head><body><main class="wrap"><article class="paper"><h1>قرارداد <?=e($contract['contract_no'])?></h1><?php if($message!==''):?><p class="notice"><?=e($message)?></p><?php endif;?><section class="meta"><p>عنوان: <?=e($contract['title'])?></p><p>مشتری: <?=e($contract['customer_name'])?></p><p>تلفن: <?=e($contract['customer_phone'])?></p><p>نشانی تحویل: <?=nl2br(e($contract['customer_address']))?></p><p><strong>مبلغ قرارداد: <?=number_format((float)$contract['amount_toman'])?> تومان</strong></p><p>وضعیت: <?=e(['draft'=>'پیش‌نویس','sent'=>'در انتظار تصمیم مشتری','accepted'=>'تأییدشده','rejected'=>'ردشده','void'=>'باطل‌شده'][$contract['status']]??$contract['status'])?></p></section><h2><?=e($contract['title'])?></h2><div class="body"><?=e($contract['contract_body'])?></div><?php if(!$isAdmin && $contract['status']==='sent'):?><form method="post"><input type="hidden" name="csrf_token" value="<?=e($csrf)?>"><input type="hidden" name="access" value="<?=e($accessToken)?>"><button type="submit" name="decision" value="accepted">تأیید قرارداد</button><button class="reject" type="submit" name="decision" value="rejected" onclick="return confirm('آیا از رد این قرارداد مطمئن هستید؟')">رد قرارداد</button></form><?php endif;?><?php if($isAdmin): ?><a href="admin_contracts.php">بازگشت به مدیریت قراردادها</a><?php elseif($user>0 && !$useGuestToken): ?><a href="profile.php">بازگشت به پروفایل</a><?php else: ?><a href="custom_order_request.php?access=<?=e($accessToken)?>">بازگشت به درخواست ساخت</a><?php endif; ?></article></main><script src="assets/js/site-locale.js?v=1"></script>
</body></html>