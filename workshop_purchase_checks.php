<?php
session_start();
require_once __DIR__ . '/db.php';
if (($_SESSION['role'] ?? '') !== 'admin') { header('Location: login.php'); exit; }
if (empty($_SESSION['workshop_checks_csrf'])) $_SESSION['workshop_checks_csrf']=bin2hex(random_bytes(32));
$csrf=$_SESSION['workshop_checks_csrf'];
function wc_e($v): string { return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8'); }
$statuses=['صادرشده','تحویل‌شده به فروشنده','وصول‌شده','برگشتی','باطل‌شده'];
$types=['چوب و مواد اولیه','ابزار','دستگاه و ماشین‌آلات','یراق‌آلات','سایر'];
$schema="CREATE TABLE IF NOT EXISTS workshop_purchase_checks (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 payee_name VARCHAR(180) NOT NULL,
 payee_phone VARCHAR(40) NOT NULL DEFAULT '',
 item_type VARCHAR(80) NOT NULL DEFAULT 'چوب و مواد اولیه',
 purchase_description VARCHAR(255) NOT NULL,
 check_number VARCHAR(100) NOT NULL,
 sayad_id VARCHAR(32) NOT NULL DEFAULT '',
 bank_name VARCHAR(120) NOT NULL DEFAULT '',
 amount DECIMAL(15,2) NOT NULL DEFAULT 0,
 issue_date DATE NULL,
 due_date DATE NULL,
 delivered_date DATE NULL,
 cleared_date DATE NULL,
 status VARCHAR(50) NOT NULL DEFAULT 'صادرشده',
 notes TEXT NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 KEY idx_workshop_check_due (due_date), KEY idx_workshop_check_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
if(!$conn->query($schema)){http_response_code(500);exit('ایجاد دفتر چک‌های خرید کارگاه انجام نشد.');}
$error='';$notice='';
if($_SERVER['REQUEST_METHOD']==='POST'){
 if(!hash_equals($csrf,(string)($_POST['csrf_token']??'')))$error='درخواست معتبر نیست؛ صفحه را تازه‌سازی کنید.';
 else try{
  $action=(string)($_POST['action']??'');
  if($action==='save'){
   $id=(int)($_POST['check_id']??0);
   $payee=trim((string)($_POST['payee_name']??''));
   $phone=trim((string)($_POST['payee_phone']??''));
   $type=(string)($_POST['item_type']??'');
   $desc=trim((string)($_POST['purchase_description']??''));
   $number=trim((string)($_POST['check_number']??''));
   $sayad=trim((string)($_POST['sayad_id']??''));
   $bank=trim((string)($_POST['bank_name']??''));
   $amount=(float)($_POST['amount']??0);
   $issue=trim((string)($_POST['issue_date']??''));
   $due=trim((string)($_POST['due_date']??''));
   $delivered=trim((string)($_POST['delivered_date']??''));
   $cleared=trim((string)($_POST['cleared_date']??''));
   $status=(string)($_POST['status']??'');
   $notes=trim((string)($_POST['notes']??''));
   if($payee===''||$desc===''||$number===''||$amount<=0)throw new RuntimeException('نام دریافت‌کننده، شرح خرید، شماره چک و مبلغ الزامی است.');
   if(!in_array($type,$types,true)||!in_array($status,$statuses,true))throw new RuntimeException('گروه خرید یا وضعیت چک معتبر نیست.');
   foreach([$issue,$due,$delivered,$cleared] as $d)if($d!==''&&!preg_match('/^\\d{4}-\\d{2}-\\d{2}$/',$d))throw new RuntimeException('تاریخ واردشده معتبر نیست.');
   if($id>0){
    $stmt=$conn->prepare("UPDATE workshop_purchase_checks SET payee_name=?,payee_phone=?,item_type=?,purchase_description=?,check_number=?,sayad_id=?,bank_name=?,amount=?,issue_date=NULLIF(? ,''),due_date=NULLIF(? ,''),delivered_date=NULLIF(? ,''),cleared_date=NULLIF(? ,''),status=?,notes=? WHERE id=?");
    if(!$stmt)throw new RuntimeException('آماده‌سازی ویرایش چک انجام نشد.');
    $stmt->bind_param('sssssssdssssssi',$payee,$phone,$type,$desc,$number,$sayad,$bank,$amount,$issue,$due,$delivered,$cleared,$status,$notes,$id);
   }else{
    $stmt=$conn->prepare("INSERT INTO workshop_purchase_checks (payee_name,payee_phone,item_type,purchase_description,check_number,sayad_id,bank_name,amount,issue_date,due_date,delivered_date,cleared_date,status,notes) VALUES (?,?,?,?,?,?,?, ?,NULLIF(? ,''),NULLIF(? ,''),NULLIF(? ,''),NULLIF(? ,''),?,?)");
    if(!$stmt)throw new RuntimeException('آماده‌سازی ثبت چک انجام نشد.');
    $stmt->bind_param('sssssssdssssss',$payee,$phone,$type,$desc,$number,$sayad,$bank,$amount,$issue,$due,$delivered,$cleared,$status,$notes);
   }
   if(!$stmt->execute())throw new RuntimeException('ذخیره چک انجام نشد.');
   $stmt->close();$notice=$id>0?'اطلاعات چک ویرایش شد.':'چک پرداخت خرید ثبت شد.';
  }elseif($action==='delete'){
   $id=(int)($_POST['check_id']??0);if($id<1)throw new RuntimeException('شناسه چک معتبر نیست.');
   $stmt=$conn->prepare('DELETE FROM workshop_purchase_checks WHERE id=?');if(!$stmt)throw new RuntimeException('آماده‌سازی حذف انجام نشد.');
   $stmt->bind_param('i',$id);if(!$stmt->execute()||$stmt->affected_rows!==1)throw new RuntimeException('چک پیدا نشد.');$stmt->close();$notice='رکورد چک حذف شد.';
  }else throw new RuntimeException('عملیات معتبر نیست.');
  $_SESSION['workshop_checks_csrf']=bin2hex(random_bytes(32));$csrf=$_SESSION['workshop_checks_csrf'];
 }catch(Throwable $e){$error=$e instanceof RuntimeException?$e->getMessage():'ذخیره اطلاعات با خطا روبه‌رو شد.';error_log('workshop_purchase_checks: '.$e->getMessage());}
}
$editing=null;$editId=(int)($_GET['edit']??0);if($editId>0){$stmt=$conn->prepare('SELECT * FROM workshop_purchase_checks WHERE id=?');$stmt->bind_param('i',$editId);$stmt->execute();$editing=$stmt->get_result()->fetch_assoc();$stmt->close();}
$summary=$conn->query("SELECT COUNT(*) total,COALESCE(SUM(CASE WHEN status IN ('صادرشده','تحویل‌شده به فروشنده') THEN amount ELSE 0 END),0) pending,COALESCE(SUM(CASE WHEN status='وصول‌شده' THEN amount ELSE 0 END),0) cleared,COALESCE(SUM(CASE WHEN status='برگشتی' THEN amount ELSE 0 END),0) bounced,COALESCE(SUM(CASE WHEN due_date<CURDATE() AND status IN ('صادرشده','تحویل‌شده به فروشنده') THEN 1 ELSE 0 END),0) overdue FROM workshop_purchase_checks")->fetch_assoc();
$rows=$conn->query("SELECT * FROM workshop_purchase_checks ORDER BY CASE WHEN due_date IS NULL THEN 1 ELSE 0 END,due_date ASC,id DESC LIMIT 500");
$v=function($key,$default='')use($editing){return wc_e($editing[$key]??$default);};
$fmt=function($n){return number_format((float)$n,0);};
?>
<!doctype html><html lang="fa" dir="rtl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>چک‌های پرداخت خرید کارگاه | آذر خمینه</title>
<style>
*{box-sizing:border-box}body{margin:0;padding:12px;background:#e8dfd2;color:#332b25;font:14px Tahoma,Arial;line-height:1.9}.wrap{max-width:1250px;margin:14px auto}.panel{background:#fffaf3;border:1px solid #d8c5ad;border-radius:14px;padding:16px;margin-bottom:14px;box-shadow:0 3px 12px #46351d0b}.top,.actions{display:flex;gap:8px;flex-wrap:wrap;align-items:center}h1,h2{color:#704b2e;margin:0 0 12px}h1{font-size:21px}.btn{display:inline-block;padding:8px 13px;border:0;border-radius:8px;background:#795638;color:white;text-decoration:none;font:inherit;cursor:pointer}.secondary{background:#58758a}.danger{background:#a0443d}.hint,.notice,.error{padding:10px;border-radius:8px;background:#f1eadf;margin:10px 0;font-size:12px}.error{background:#fff0ed;color:#9c2e27}.cards,.grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:10px}.card{background:#f3e9dc;border:1px solid #dfcbb4;border-radius:10px;text-align:center;padding:12px}.num{font-size:22px;font-weight:bold;color:#704b2e}.grid{grid-template-columns:repeat(2,minmax(0,1fr))}label{display:block;font-weight:bold;margin:4px 0}input,select,textarea{width:100%;padding:10px;border:1px solid #cdbba7;border-radius:8px;background:white;font:inherit;color:#332b25}textarea{min-height:75px}.wide{grid-column:1/-1}.tablewrap{overflow-x:auto}table{width:100%;min-width:1150px;border-collapse:collapse;background:white}th,td{padding:8px;border:1px solid #e5d9ca;text-align:center}th{background:#e9d8c3}.pill{display:inline-block;padding:3px 8px;border-radius:18px;background:#eee2d1;font-size:12px}@media(max-width:650px){body{padding:7px}.panel{padding:11px}.cards,.grid{grid-template-columns:1fr}.wide{grid-column:auto}h1{font-size:18px}}
@media print{.no-print,form{display:none!important}body{background:white}.panel{box-shadow:none}}
</style></head><body><main class="wrap">
<section class="panel"><div class="top"><h1 style="flex:1">دفتر چک‌های پرداخت‌شده بابت خرید کارگاه</h1><a class="btn secondary" href="workshop_manager.php">بازگشت به مدیریت امور کارگاه</a><button class="btn no-print" type="button" onclick="window.print()">چاپ فهرست</button></div><p class="hint">این دفتر مخصوص چک‌هایی است که برای خرید چوب و مواد اولیه، ابزار، دستگاه و تجهیزات کارگاه صادر یا پرداخت می‌کنید. این اطلاعات از چک‌های دریافتی مشتریان جداست و وضعیت سفارش‌ها یا حسابداری را خودکار تغییر نمی‌دهد.</p><?php if($notice):?><div class="notice"><?=wc_e($notice)?></div><?php endif;?><?php if($error):?><div class="error"><?=wc_e($error)?></div><?php endif;?></section>
<section class="panel"><div class="cards"><div class="card">تعداد چک‌ها<div class="num"><?=number_format((int)$summary['total'])?></div></div><div class="card">مبلغ در جریان پرداخت<div class="num"><?=$fmt($summary['pending'])?> ریال</div></div><div class="card">مبلغ وصول‌شده<div class="num"><?=$fmt($summary['cleared'])?> ریال</div></div><div class="card">مبلغ برگشتی<div class="num"><?=$fmt($summary['bounced'])?> ریال</div></div><div class="card">سررسید گذشته<div class="num"><?=number_format((int)$summary['overdue'])?></div></div></div></section>
<section class="panel"><h2><?=$editing?'ویرایش چک خرید':'ثبت چک جدید برای خرید'?></h2><form method="post"><input type="hidden" name="csrf_token" value="<?=wc_e($csrf)?>"><input type="hidden" name="action" value="save"><input type="hidden" name="check_id" value="<?=(int)($editing['id']??0)?>"><div class="grid">
<div><label>نام فروشنده / دریافت‌کننده چک *</label><input name="payee_name" maxlength="180" required value="<?=$v('payee_name')?>"></div><div><label>شماره تماس فروشنده</label><input name="payee_phone" maxlength="40" value="<?=$v('payee_phone')?>"></div>
<div><label>گروه خرید</label><select name="item_type"><?php foreach($types as $x):?><option value="<?=wc_e($x)?>" <?=$v('item_type',$types[0])===$x?'selected':''?>><?=wc_e($x)?></option><?php endforeach;?></select></div><div><label>شرح جنس، ابزار یا دستگاه *</label><input name="purchase_description" maxlength="255" required value="<?=$v('purchase_description')?>"></div>
<div><label>شماره چک *</label><input name="check_number" maxlength="100" required value="<?=$v('check_number')?>"></div><div><label>شناسه صیادی</label><input name="sayad_id" maxlength="32" value="<?=$v('sayad_id')?>"></div>
<div><label>بانک</label><input name="bank_name" maxlength="120" value="<?=$v('bank_name')?>"></div><div><label>مبلغ چک (ریال) *</label><input type="number" name="amount" min="1" step="0.01" required value="<?=$v('amount')?>"></div>
<div><label>تاریخ صدور</label><input type="date" name="issue_date" value="<?=$v('issue_date')?>"></div><div><label>تاریخ سررسید</label><input type="date" name="due_date" value="<?=$v('due_date')?>"></div>
<div><label>تاریخ تحویل به فروشنده</label><input type="date" name="delivered_date" value="<?=$v('delivered_date')?>"></div><div><label>تاریخ وصول چک</label><input type="date" name="cleared_date" value="<?=$v('cleared_date')?>"></div>
<div><label>وضعیت چک</label><select name="status"><?php foreach($statuses as $x):?><option value="<?=wc_e($x)?>" <?=$v('status',$statuses[0])===$x?'selected':''?>><?=wc_e($x)?></option><?php endforeach;?></select></div><div class="wide"><label>یادداشت و توضیحات</label><textarea name="notes" maxlength="5000"><?=$v('notes')?></textarea></div></div><p><button class="btn" type="submit">ذخیره چک</button> <?php if($editing):?><a class="btn secondary" href="workshop_purchase_checks.php">لغو ویرایش</a><?php endif;?></p></form></section>
<section class="panel"><h2>فهرست چک‌های خرید کارگاه</h2><div class="tablewrap"><table><thead><tr><th>فروشنده</th><th>گروه خرید</th><th>شرح خرید</th><th>شماره چک / صیادی</th><th>بانک</th><th>مبلغ (ریال)</th><th>صدور</th><th>سررسید</th><th>تحویل</th><th>وصول</th><th>وضعیت</th><th class="no-print">عملیات</th></tr></thead><tbody><?php if($rows&&$rows->num_rows):while($r=$rows->fetch_assoc()):?><tr><td><?=wc_e($r['payee_name'])?><br><?=wc_e($r['payee_phone'])?></td><td><?=wc_e($r['item_type'])?></td><td><?=wc_e($r['purchase_description'])?></td><td><?=wc_e($r['check_number'])?><br><?=wc_e($r['sayad_id'])?></td><td><?=wc_e($r['bank_name'])?></td><td><?=$fmt($r['amount'])?></td><td><?=wc_e($r['issue_date']?:'—')?></td><td><?=wc_e($r['due_date']?:'—')?></td><td><?=wc_e($r['delivered_date']?:'—')?></td><td><?=wc_e($r['cleared_date']?:'—')?></td><td><span class="pill"><?=wc_e($r['status'])?></span></td><td class="no-print"><div class="actions"><a class="btn secondary" href="workshop_purchase_checks.php?edit=<?=(int)$r['id']?>">ویرایش</a><form method="post" onsubmit="return confirm('این چک حذف شود؟')"><input type="hidden" name="csrf_token" value="<?=wc_e($csrf)?>"><input type="hidden" name="action" value="delete"><input type="hidden" name="check_id" value="<?=(int)$r['id']?>"><button class="btn danger" type="submit">حذف</button></form></div></td></tr><?php endwhile;else:?><tr><td colspan="12">هنوز چکی برای خرید کارگاه ثبت نشده است.</td></tr><?php endif;?></tbody></table></div></section>
</main></body></html>