<?php
session_start(); require_once __DIR__.'/db.php';
if (($_SESSION['role']??'')!=='admin') { header('Location: login.php'); exit; }
if (empty($_SESSION['contracts_csrf'])) $_SESSION['contracts_csrf']=bin2hex(random_bytes(32));
$csrf=$_SESSION['contracts_csrf']; $message='';
function e($v){return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}
if($_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['create_contract'])){
 if(!hash_equals($csrf,(string)($_POST['csrf_token']??''))) $message='درخواست معتبر نیست.';
 else {
  $rid=filter_var($_POST['request_id']??0,FILTER_VALIDATE_INT);
  $title=trim((string)($_POST['title']??'')); $body=trim((string)($_POST['contract_body']??''));
  $amount=trim((string)($_POST['amount_toman']??''));
  if(!$rid || $title==='' || $body==='' || !is_numeric($amount) || (float)$amount<=0 || (float)$amount>999999999999.99 || strlen($body)>60000) $message='اطلاعات قرارداد کامل یا معتبر نیست.';
  else {
   try{
    $conn->begin_transaction();
    $q=$conn->prepare('SELECT * FROM custom_order_requests WHERE id=? FOR UPDATE');
    if(!$q) throw new RuntimeException('خواندن درخواست ناموفق بود.');
    $q->bind_param('i',$rid); $q->execute(); $r=$q->get_result()->fetch_assoc(); $q->close();
    if(!$r) throw new RuntimeException('درخواست پیدا نشد.');
    if(!empty($r['converted_order_id']) || ($r['status']??'')!=='accepted' || ($r['customer_decision']??'')!=='accepted') throw new RuntimeException('ابتدا مشتری باید پیش‌فاکتور را بپذیرد تا قرارداد صادر شود.');
    $user=$r['user_id']===null?null:(int)$r['user_id'];
    $accessHash=$user===null?(string)($r['access_token_hash']??''):null;
    if($user===null && !preg_match('/^[a-f0-9]{64}$/',$accessHash)) throw new RuntimeException('لینک دسترسی امن این درخواست آماده نیست؛ مشتری باید درخواست را دوباره ثبت کند.');
    $dup=$conn->prepare("SELECT id FROM custom_order_contracts WHERE custom_order_request_id=? AND status IN ('sent','accepted') LIMIT 1 FOR UPDATE");
    if(!$dup) throw new RuntimeException('بررسی قرارداد قبلی ناموفق بود.');
    $dup->bind_param('i',$rid); $dup->execute(); $existing=$dup->get_result()->fetch_assoc(); $dup->close();
    if($existing) throw new RuntimeException('برای این درخواست قبلاً قرارداد فعال صادر شده است.');
    $no='AKC-'.date('ymd').'-'.strtoupper(bin2hex(random_bytes(4)));
    $user=$r['user_id']===null?null:(int)$r['user_id']; $customer=trim((string)($r['customer_name']??'')); $phone=trim((string)($r['customer_phone']??'')); $address=trim((string)($r['customer_address']??''));
    if($customer===''||$phone===''||$address==='') throw new RuntimeException('مشخصات مشتری و نشانی تحویل درخواست کامل نیست.');
    $orderId=null; $reqId=(int)$r['id']; $price=(float)$amount; $actor=(int)($_SESSION['user_id']??0);
    $ins=$conn->prepare("INSERT INTO custom_order_contracts (contract_no,custom_order_request_id,order_id,user_id,access_token_hash,title,contract_body,amount_toman,customer_name,customer_phone,customer_address,status,sent_at,created_by) VALUES (?,?,NULL,?,?,?,?,?,?,?,?,'sent',NOW(),?)");
    if(!$ins) throw new RuntimeException('ساخت قرارداد ممکن نشد.');
    $ins->bind_param('siisssdsssi',$no,$reqId,$user,$accessHash,$title,$body,$price,$customer,$phone,$address,$actor);
    if(!$ins->execute()) throw new RuntimeException('ثبت قرارداد ناموفق بود: '.$ins->error);
    $cid=(int)$ins->insert_id; $ins->close();
    $v=$conn->prepare('INSERT INTO custom_order_contract_versions (contract_id,revision_no,title,contract_body,amount_toman,changed_by) VALUES (?,1,?,?,?,?)');
    if(!$v) throw new RuntimeException('ثبت نسخه قرارداد ممکن نشد.');
    $v->bind_param('issdi',$cid,$title,$body,$price,$actor); if(!$v->execute()) throw new RuntimeException('ثبت نسخه قرارداد ناموفق بود.'); $v->close();
    $conn->commit(); $message='قرارداد '.$no.' برای مشتری ارسال شد.';
   }catch(Throwable $ex){$conn->rollback();$message=$ex instanceof RuntimeException?$ex->getMessage():'ثبت قرارداد انجام نشد.';}
  }
 }
}
$requests=$conn->query("SELECT r.id,r.request_no,r.user_id,r.access_token_hash,r.product_type,r.quantity,r.quoted_price,r.customer_name,r.customer_phone,r.customer_address,r.status,r.customer_decision,r.converted_order_id,u.username AS account_username,u.email AS account_email,(SELECT COUNT(*) FROM custom_order_contracts c WHERE c.custom_order_request_id=r.id AND c.status IN ('sent','accepted')) AS active_contracts FROM custom_order_requests r LEFT JOIN users u ON u.id=r.user_id ORDER BY r.id DESC");
$contracts=$conn->query("SELECT c.*,r.request_no,u.username AS account_username,u.email AS account_email FROM custom_order_contracts c LEFT JOIN custom_order_requests r ON r.id=c.custom_order_request_id LEFT JOIN users u ON u.id=c.user_id ORDER BY c.id DESC LIMIT 200");
?><!doctype html><html lang="fa" dir="rtl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>مدیریت قراردادها | آذر خمینه</title><style>*{box-sizing:border-box}body{margin:0;padding:12px;background:#dceeff;color:#263746;font:14px Tahoma;line-height:1.9}.wrap{max-width:1050px;margin:16px auto}.card{background:#ffe6f0;border:1px solid #efcada;border-radius:14px;padding:16px;margin-bottom:14px}h1,h2{color:#75445b}input,select,textarea{width:100%;padding:10px;border:1px solid #cbd7e2;border-radius:8px;font:inherit;background:#fff}textarea{min-height:220px}label{display:block;margin:9px 0 4px}button,a{display:inline-block;padding:9px 14px;border:0;border-radius:8px;background:#315879;color:#fff;text-decoration:none;font:inherit;margin:6px 3px;cursor:pointer}.notice{background:#fff;padding:10px;border-radius:8px}.item{background:#fff;padding:12px;border-radius:10px;margin:10px 0}.muted{font-size:12px;color:#647586}.grid{display:grid;grid-template-columns:1fr 1fr;gap:10px}@media(max-width:600px){.grid{grid-template-columns:1fr}}</style></head><body><main class="wrap"><section class="card"><h1>مدیریت قراردادها</h1><a href="dashboard.php">داشبورد</a> <a href="admin_custom_orders.php">درخواست‌های ساخت اختصاصی</a><?php if($message!==''):?><p class="notice"><?=e($message)?></p><?php endif;?></section>
<section class="card"><h2>صدور قرارداد جدید</h2><p class="muted">همه درخواست‌های ثبت‌شده در این فهرست نمایش داده می‌شوند. فقط درخواست‌هایی قابل انتخاب‌اند که پیش‌فاکتورشان توسط مشتری پذیرفته شده، هنوز به سفارش تبدیل نشده باشند و مشخصات حساب و تحویل کامل باشد. درخواست‌های دیگر نیز با علت غیرفعال بودن نمایش داده می‌شوند.</p><form method="post"><input type="hidden" name="csrf_token" value="<?=e($csrf)?>"><label>درخواست ساخت (همه درخواست‌ها)</label><select name="request_id" id="requestSelect" required><option value="">انتخاب درخواست</option><?php if($requests):while($r=$requests->fetch_assoc()):$reason='';if(($r['status']??'')!=='accepted'){$reason='وضعیت: '.(['submitted'=>'در انتظار بررسی','quoted'=>'پیش‌فاکتور ارسال شده','rejected'=>'رد شده','converted'=>'تبدیل شده به سفارش'][$r['status']]??$r['status']);}elseif(($r['customer_decision']??'')!=='accepted'){$reason='هنوز پذیرش پیش‌فاکتور توسط مشتری ثبت نشده';}elseif(!empty($r['converted_order_id'])){$reason='قبلاً به سفارش تبدیل شده';}elseif($r['user_id']===null && !preg_match('/^[a-f0-9]{64}$/',(string)($r['access_token_hash']??''))){$reason='لینک دسترسی امن درخواست موجود نیست';}elseif(trim((string)($r['customer_name']??''))===''||trim((string)($r['customer_phone']??''))===''||trim((string)($r['customer_address']??''))===''){$reason='مشخصات مشتری یا نشانی تحویل ناقص است';}elseif((int)$r['active_contracts']>0){$reason='برای این درخواست قرارداد فعال صادر شده';}$disabled=$reason!=='';?><option value="<?=(int)$r['id']?>" data-price="<?=e($r['quoted_price']??'')?>" <?=$disabled?'disabled':''?>><?=e($r['request_no'].' — '.$r['product_type'].' — '.$r['customer_name'].' — حساب: '.($r['account_username']??'بدون حساب').' / '.($r['account_email']??'بدون ایمیل').' — '.($reason!==''?$reason:'آماده صدور قرارداد'))?></option><?php endwhile;endif;?></select><label>عنوان قرارداد</label><input name="title" required maxlength="255" value="قرارداد ساخت اختصاصی محصول"><label>مبلغ کل قرارداد (تومان)</label><input id="amount" type="number" name="amount_toman" min="1" step="1" required><label>متن قرارداد</label><textarea name="contract_body" required maxlength="60000">این قرارداد میان آذر خمینه (طرف اول/مجری) و مشتری درج‌شده در مشخصات قرارداد (طرف دوم/سفارش‌دهنده) منعقد می‌شود.

موضوع قرارداد: ساخت محصول مطابق مشخصات درخواست ساخت اختصاصی و پیوست‌ها و توافق‌های ثبت‌شده.

مبلغ قرارداد: مطابق مبلغ درج‌شده در مشخصات قرارداد.

مشخصات فنی، نوع چوب، ابعاد، رنگ، نشیمن و تعداد: مطابق درخواست ساخت اختصاصی مرتبط و فایل‌های پیوست مورد تأیید طرفین.

زمان‌بندی ساخت و تحویل: مطابق توافق کتبی طرفین و هماهنگی ثبت‌شده در این قرارداد.

پرداخت: مطابق توافق طرفین و صورتحساب صادرشده؛ ثبت قرارداد به‌تنهایی به‌معنای دریافت وجه نیست.

تغییرات: هرگونه تغییر در مشخصات، مبلغ یا زمان تحویل باید با توافق ثبت‌شده طرفین به قرارداد پیوست شود.

تحویل و بررسی: مشتری هنگام تحویل، محصول را از نظر مشخصات توافق‌شده بررسی می‌کند و موارد احتمالی را از مسیر پشتیبانی اعلام می‌کند.

حل اختلاف: طرفین ابتدا برای حل‌وفصل دوستانه اختلاف تلاش می‌کنند و در صورت عدم توافق، موضوع مطابق قوانین لازم‌الاجرا پیگیری می‌شود.

این متن پیش‌نویس قراردادی است و پیش از استفاده تجاری نهایی باید از نظر حقوقی و مقررات امضای الکترونیکی بررسی شود.</textarea><button type="submit" name="create_contract" value="1">ثبت و ارسال قرارداد به مشتری</button></form></section>
<section class="card"><h2>قراردادهای صادرشده</h2><?php if($contracts):while($c=$contracts->fetch_assoc()):?><div class="item"><strong><?=e($c['contract_no'])?> — <?=e($c['title'])?></strong><p>مشتری: <?=e($c['customer_name'])?> | حساب مقصد: <?=e($c['account_username']??'نامشخص')?> (<?=e($c['account_email']??'بدون ایمیل')?>) | مبلغ: <?=number_format((float)$c['amount_toman'])?> تومان | وضعیت: <?=e($c['status'])?></p><p class="muted">درخواست: <?=e($c['request_no']??'—')?> | تاریخ: <?=e($c['created_at'])?></p><a href="contract.php?id=<?=(int)$c['id']?>">مشاهده قرارداد</a></div><?php endwhile;else:?><p>هنوز قراردادی صادر نشده است.</p><?php endif;?></section></main><script>document.getElementById('requestSelect').addEventListener('change',function(){const o=this.options[this.selectedIndex];if(o&&o.dataset.price)document.getElementById('amount').value=o.dataset.price;});</script><script src="assets/js/site-locale.js?v=1"></script>
</body></html>