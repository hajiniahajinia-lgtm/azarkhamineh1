<?php
session_start();
require_once __DIR__ . '/db.php';
if (($_SESSION['role'] ?? '') !== 'admin') { header('Location: login.php'); exit; }
if (empty($_SESSION['customer_checks_csrf'])) $_SESSION['customer_checks_csrf'] = bin2hex(random_bytes(32));
$csrf = $_SESSION['customer_checks_csrf'];
function cc_e($v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
function cc_date_ok($v): bool { return $v === '' || (bool)preg_match('/^\d{4}-\d{2}-\d{2}$/', $v); }
$statuses = ['دریافت‌شده','تحویل به بانک','وصول‌شده','برگشتی','مستردشده'];
$error = ''; $notice = '';
$schema = "CREATE TABLE IF NOT EXISTS customer_checks (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 customer_name VARCHAR(180) NOT NULL,
 customer_phone VARCHAR(30) NOT NULL DEFAULT '',
 order_reference VARCHAR(80) NOT NULL DEFAULT '',
 check_number VARCHAR(100) NOT NULL,
 bank_name VARCHAR(120) NOT NULL DEFAULT '',
 amount DECIMAL(15,2) NOT NULL DEFAULT 0,
 received_date DATE NULL,
 due_date DATE NULL,
 status VARCHAR(40) NOT NULL DEFAULT 'دریافت‌شده',
 notes TEXT NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 KEY idx_customer_checks_due (due_date),
 KEY idx_customer_checks_status (status),
 KEY idx_customer_checks_number (check_number)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
if (!$conn->query($schema)) { http_response_code(500); exit('ساخت جدول ثبت چک‌ها انجام نشد؛ دسترسی دیتابیس را بررسی کنید.'); }
/* Additive, backward-compatible fields for cheque lifecycle details. */
$extraColumns = [
 'account_holder' => "ALTER TABLE customer_checks ADD COLUMN account_holder VARCHAR(180) NOT NULL DEFAULT '' AFTER bank_name",
 'bank_branch' => "ALTER TABLE customer_checks ADD COLUMN bank_branch VARCHAR(120) NOT NULL DEFAULT '' AFTER account_holder",
 'sayad_id' => "ALTER TABLE customer_checks ADD COLUMN sayad_id VARCHAR(32) NOT NULL DEFAULT '' AFTER check_number",
 'purpose' => "ALTER TABLE customer_checks ADD COLUMN purpose VARCHAR(180) NOT NULL DEFAULT '' AFTER order_reference",
 'deposited_date' => "ALTER TABLE customer_checks ADD COLUMN deposited_date DATE NULL AFTER received_date",
 'cleared_date' => "ALTER TABLE customer_checks ADD COLUMN cleared_date DATE NULL AFTER deposited_date",
 'returned_date' => "ALTER TABLE customer_checks ADD COLUMN returned_date DATE NULL AFTER cleared_date",
 'return_reason' => "ALTER TABLE customer_checks ADD COLUMN return_reason VARCHAR(500) NOT NULL DEFAULT '' AFTER status"
];
foreach ($extraColumns as $column => $alterSql) {
 $checkColumn = $conn->query("SHOW COLUMNS FROM customer_checks LIKE '" . $conn->real_escape_string($column) . "'");
 if ($checkColumn && $checkColumn->num_rows === 0 && !$conn->query($alterSql)) {
  http_response_code(500); exit('به‌روزرسانی ساختار دفتر چک‌ها انجام نشد؛ لطفاً دسترسی تغییر جدول را بررسی کنید.');
 }
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
 if (!hash_equals($csrf, (string)($_POST['csrf_token'] ?? ''))) $error = 'درخواست معتبر نیست؛ صفحه را تازه‌سازی کنید.';
 else {
  $action=(string)($_POST['action']??'');
  if ($action==='delete') {
   $id=(int)($_POST['check_id']??0);
   $stmt=$conn->prepare('DELETE FROM customer_checks WHERE id=?');
   if($stmt){$stmt->bind_param('i',$id);if($stmt->execute())$notice='رکورد چک حذف شد.';else$error='حذف رکورد انجام نشد.';$stmt->close();}else$error='آماده‌سازی حذف انجام نشد.';
  } elseif ($action==='save') {
   $id=(int)($_POST['check_id']??0);
   $customer=trim((string)($_POST['customer_name']??''));
   $phone=trim((string)($_POST['customer_phone']??''));
   $order=trim((string)($_POST['order_reference']??''));
   $purpose=trim((string)($_POST['purpose']??''));
   $number=trim((string)($_POST['check_number']??''));
   $sayad=trim((string)($_POST['sayad_id']??''));
   $bank=trim((string)($_POST['bank_name']??''));
   $holder=trim((string)($_POST['account_holder']??''));
   $branch=trim((string)($_POST['bank_branch']??''));
   $amount=trim((string)($_POST['amount']??''));
   $received=trim((string)($_POST['received_date']??''));
   $deposited=trim((string)($_POST['deposited_date']??''));
   $due=trim((string)($_POST['due_date']??''));
   $cleared=trim((string)($_POST['cleared_date']??''));
   $returned=trim((string)($_POST['returned_date']??''));
   $status=(string)($_POST['status']??'دریافت‌شده');
   $reason=trim((string)($_POST['return_reason']??''));
   $notes=trim((string)($_POST['notes']??''));
   $amountValid=(bool)preg_match('/^\d{1,13}(\.\d{1,2})?$/',$amount) && (float)$amount>0;
   $datesValid=cc_date_ok($received)&&cc_date_ok($deposited)&&cc_date_ok($due)&&cc_date_ok($cleared)&&cc_date_ok($returned);
   if($customer===''||$number===''||!$amountValid||!$datesValid||!in_array($status,$statuses,true)) $error='نام مشتری، شماره چک، مبلغ مثبت و تاریخ‌های معتبر الزامی است.';
   else {
    if($status==='تحویل به بانک' && $deposited==='') $deposited=date('Y-m-d');
    if($status==='وصول‌شده' && $cleared==='') $cleared=date('Y-m-d');
    if($status==='برگشتی' && $returned==='') $returned=date('Y-m-d');
    if($id>0){
     $sql="UPDATE customer_checks SET customer_name=?,customer_phone=?,order_reference=?,purpose=?,check_number=?,sayad_id=?,bank_name=?,account_holder=?,bank_branch=?,amount=?,received_date=NULLIF(?,''),deposited_date=NULLIF(?,''),due_date=NULLIF(?,''),cleared_date=NULLIF(?,''),returned_date=NULLIF(?,''),status=?,return_reason=?,notes=? WHERE id=?";
     $stmt=$conn->prepare($sql);
     if($stmt){$stmt->bind_param('ssssssssssssssssssi', $customer,$phone,$order,$purpose,$number,$sayad,$bank,$holder,$branch,$amount,$received,$deposited,$due,$cleared,$returned,$status,$reason,$notes,$id);if($stmt->execute())$notice='اطلاعات چک به‌روزرسانی شد.';else$error='ذخیره تغییرات انجام نشد.';$stmt->close();}
     else $error='آماده‌سازی ویرایش انجام نشد.';
    } else {
     $sql="INSERT INTO customer_checks (customer_name,customer_phone,order_reference,purpose,check_number,sayad_id,bank_name,account_holder,bank_branch,amount,received_date,deposited_date,due_date,cleared_date,returned_date,status,return_reason,notes) VALUES (?,?,?,?,?,?,?,?,?, ?,NULLIF(?,''),NULLIF(?,''),NULLIF(?,''),NULLIF(?,''),NULLIF(?,''),?,?,?)";
     $stmt=$conn->prepare($sql);
     if($stmt){$stmt->bind_param('ssssssssssssssssss', $customer,$phone,$order,$purpose,$number,$sayad,$bank,$holder,$branch,$amount,$received,$deposited,$due,$cleared,$returned,$status,$reason,$notes);if($stmt->execute())$notice='چک مشتری ثبت شد.';else$error='ثبت چک انجام نشد.';$stmt->close();}
     else $error='آماده‌سازی ثبت چک انجام نشد.';
    }
   }
  }
 }
}
$editing=null;
if(isset($_GET['edit'])){$id=(int)$_GET['edit'];$st=$conn->prepare('SELECT * FROM customer_checks WHERE id=?');if($st){$st->bind_param('i',$id);$st->execute();$editing=$st->get_result()->fetch_assoc();$st->close();}}
$q=trim((string)($_GET['q']??'')); $filterStatus=(string)($_GET['status']??''); $dueFilter=(string)($_GET['due']??'');
$where=[];
if($q!==''){$safe=$conn->real_escape_string($q);$where[]="(customer_name LIKE '%$safe%' OR customer_phone LIKE '%$safe%' OR check_number LIKE '%$safe%' OR sayad_id LIKE '%$safe%' OR order_reference LIKE '%$safe%' OR bank_name LIKE '%$safe%')";}
if(in_array($filterStatus,$statuses,true)){$safeStatus=$conn->real_escape_string($filterStatus);$where[]="status='$safeStatus'";}
if($dueFilter==='overdue')$where[]="due_date<CURDATE() AND due_date IS NOT NULL AND status NOT IN ('وصول‌شده','برگشتی','مستردشده')";
if($dueFilter==='upcoming')$where[]="due_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(),INTERVAL 7 DAY) AND status NOT IN ('وصول‌شده','برگشتی','مستردشده')";
$whereSql=$where?' WHERE '.implode(' AND ',$where):'';
$rows=$conn->query("SELECT * FROM customer_checks$whereSql ORDER BY CASE WHEN due_date IS NULL THEN 1 ELSE 0 END,due_date ASC,id DESC");
$summary=$conn->query("SELECT COUNT(*) total,COALESCE(SUM(CASE WHEN status IN ('دریافت‌شده','تحویل به بانک') THEN amount ELSE 0 END),0) pending,COALESCE(SUM(CASE WHEN status='وصول‌شده' THEN amount ELSE 0 END),0) cleared,COALESCE(SUM(CASE WHEN status='برگشتی' THEN amount ELSE 0 END),0) bounced,SUM(CASE WHEN due_date<CURDATE() AND due_date IS NOT NULL AND status NOT IN ('وصول‌شده','برگشتی','مستردشده') THEN 1 ELSE 0 END) overdue,SUM(CASE WHEN due_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(),INTERVAL 7 DAY) AND status NOT IN ('وصول‌شده','برگشتی','مستردشده') THEN 1 ELSE 0 END) upcoming FROM customer_checks")->fetch_assoc();
$statusTotals=$conn->query("SELECT status,COUNT(*) cnt,COALESCE(SUM(amount),0) total FROM customer_checks GROUP BY status");
$v=function($k,$d='')use($editing){return cc_e($editing[$k]??$d);};
$fmt=function($x){return number_format((float)$x,0);};
?>
<!DOCTYPE html><html lang="fa" dir="rtl"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>دفتر چک‌های دریافتی | آذر خمینه</title>
<style>
*{box-sizing:border-box}body{margin:0;padding:14px;background:#f4eee5;color:#40372e;font:14px/1.9 Tahoma,Arial,sans-serif}.wrap{max-width:1400px;margin:auto}.panel{background:#fffaf3;border:1px solid #dfcfba;border-radius:14px;padding:15px;margin:0 0 14px}.top{display:flex;gap:10px;align-items:center;justify-content:space-between;flex-wrap:wrap}h1{font-size:22px;margin:0}h2{font-size:18px;margin:0 0 12px}.btn{display:inline-block;border:0;border-radius:8px;background:#76563b;color:#fff;padding:9px 13px;text-decoration:none;font:inherit;cursor:pointer}.secondary{background:#7c8790}.danger{background:#a34d45}.hint{color:#71665b;font-size:12px}.notice{background:#e5f2e5;padding:9px;border-radius:8px;margin-top:10px}.error{background:#fae4e1;padding:9px;border-radius:8px;margin-top:10px}.cards{display:grid;grid-template-columns:repeat(auto-fit,minmax(155px,1fr));gap:9px}.card{background:#f2e6d7;border-radius:10px;padding:11px;text-align:center}.num{font-size:19px;font-weight:bold;overflow-wrap:anywhere}.grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:10px}.grid label{display:block;font-weight:bold;margin-bottom:4px}.grid input,.grid select,.grid textarea,.filters input,.filters select{width:100%;min-width:0;padding:9px;border:1px solid #d8c7b2;border-radius:8px;background:white;font:inherit}.wide{grid-column:1/-1}.filters{display:grid;grid-template-columns:2fr 1fr 1fr auto;gap:8px;align-items:center}.tablewrap{overflow-x:auto;-webkit-overflow-scrolling:touch}table{width:100%;min-width:1450px;border-collapse:collapse}th,td{border:1px solid #e5d9ca;padding:8px;text-align:center;vertical-align:middle}th{background:#ead9c5;white-space:nowrap}.actions{display:flex;gap:6px;justify-content:center;align-items:center;flex-wrap:wrap}.actions form{margin:0}.pill{display:inline-block;padding:3px 8px;border-radius:20px;background:#eee4d8;font-size:12px;white-space:nowrap}.pill.overdue{background:#f8d9d5;color:#8d3029}.pill.soon{background:#fff0c9;color:#76520b}.status-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:8px;margin-top:10px}.status-box{border:1px solid #e5d9ca;border-radius:9px;padding:8px;text-align:center}.status-box b{display:block}.toolbar{display:flex;gap:8px;flex-wrap:wrap}@media(max-width:800px){body{padding:8px}.grid{grid-template-columns:repeat(2,minmax(0,1fr))}.filters{grid-template-columns:1fr 1fr}.filters input:first-child{grid-column:1/-1}h1{font-size:18px}}@media(max-width:520px){.grid{grid-template-columns:1fr}.wide{grid-column:auto}.filters{grid-template-columns:1fr}.filters input:first-child{grid-column:auto}.panel{padding:11px}.btn{font-size:12px}}
@media print{body{background:white;padding:0}.no-print,form,.toolbar{display:none!important}.panel{border:0;box-shadow:none}.wrap{max-width:none}table{min-width:0;font-size:10px}th,td{padding:4px}}
</style></head><body><main class="wrap">
<section class="panel"><div class="top"><h1>دفتر چک‌های دریافتی از مشتریان</h1><div class="toolbar no-print"><a class="btn secondary" href="dashboard.php">بازگشت به داشبورد</a><button class="btn" type="button" onclick="window.print()">چاپ فهرست</button></div></div><p class="hint">ثبت و پیگیری چک‌ها مستقل از سفارش‌ها و حسابداری است. تغییر وضعیت این دفتر، پرداخت سفارش یا موجودی حساب را خودکار تغییر نمی‌دهد.</p><?php if($notice!==''):?><div class="notice"><?=cc_e($notice)?></div><?php endif;?><?php if($error!==''):?><div class="error"><?=cc_e($error)?></div><?php endif;?></section>
<section class="panel"><h2>خلاصه وضعیت چک‌ها</h2><div class="cards"><div class="card">تعداد کل چک‌ها<div class="num"><?=number_format((int)$summary['total'])?></div></div><div class="card">مبلغ در جریان<div class="num"><?=$fmt($summary['pending'])?> ریال</div></div><div class="card">مبلغ وصول‌شده<div class="num"><?=$fmt($summary['cleared'])?> ریال</div></div><div class="card">مبلغ چک برگشتی<div class="num"><?=$fmt($summary['bounced'])?> ریال</div></div><div class="card">سررسید گذشته<div class="num"><?=number_format((int)$summary['overdue'])?></div></div><div class="card">سررسید تا ۷ روز آینده<div class="num"><?=number_format((int)$summary['upcoming'])?></div></div></div><div class="status-grid"><?php if($statusTotals):while($stt=$statusTotals->fetch_assoc()):?><div class="status-box"><?=cc_e($stt['status'])?><b><?=number_format((int)$stt['cnt'])?> مورد</b><span class="hint"><?=$fmt($stt['total'])?> ریال</span></div><?php endwhile;endif;?></div></section>
<section class="panel"><h2><?=$editing?'ویرایش اطلاعات چک':'ثبت چک دریافتی جدید'?></h2><form method="post" class="no-print"><input type="hidden" name="csrf_token" value="<?=cc_e($csrf)?>"><input type="hidden" name="action" value="save"><input type="hidden" name="check_id" value="<?=(int)($editing['id']??0)?>"><div class="grid">
<div><label for="customer_name">نام مشتری *</label><input id="customer_name" name="customer_name" required maxlength="180" value="<?=$v('customer_name')?>"></div>
<div><label for="customer_phone">شماره تماس</label><input id="customer_phone" name="customer_phone" maxlength="30" value="<?=$v('customer_phone')?>"></div>
<div><label for="order_reference">شماره سفارش / قرارداد</label><input id="order_reference" name="order_reference" maxlength="80" value="<?=$v('order_reference')?>"></div>
<div><label for="purpose">بابت / موضوع چک</label><input id="purpose" name="purpose" maxlength="180" value="<?=$v('purpose')?>"></div>
<div><label for="check_number">شماره چک *</label><input id="check_number" name="check_number" required maxlength="100" value="<?=$v('check_number')?>"></div>
<div><label for="sayad_id">شناسه صیادی (در صورت وجود)</label><input id="sayad_id" name="sayad_id" maxlength="32" value="<?=$v('sayad_id')?>"></div>
<div><label for="bank_name">نام بانک</label><input id="bank_name" name="bank_name" maxlength="120" value="<?=$v('bank_name')?>"></div>
<div><label for="account_holder">صاحب حساب</label><input id="account_holder" name="account_holder" maxlength="180" value="<?=$v('account_holder')?>"></div>
<div><label for="bank_branch">شعبه بانک</label><input id="bank_branch" name="bank_branch" maxlength="120" value="<?=$v('bank_branch')?>"></div>
<div><label for="amount">مبلغ چک (ریال) *</label><input id="amount" type="number" name="amount" min="1" max="9999999999999.99" step="0.01" required value="<?=$v('amount')?>"></div>
<div><label for="received_date">تاریخ دریافت</label><input id="received_date" type="date" name="received_date" value="<?=$v('received_date')?>"></div>
<div><label for="due_date">تاریخ سررسید</label><input id="due_date" type="date" name="due_date" value="<?=$v('due_date')?>"></div>
<div><label for="deposited_date">تاریخ تحویل به بانک</label><input id="deposited_date" type="date" name="deposited_date" value="<?=$v('deposited_date')?>"></div>
<div><label for="cleared_date">تاریخ وصول</label><input id="cleared_date" type="date" name="cleared_date" value="<?=$v('cleared_date')?>"></div>
<div><label for="returned_date">تاریخ برگشت</label><input id="returned_date" type="date" name="returned_date" value="<?=$v('returned_date')?>"></div>
<div><label for="status">وضعیت چک</label><select id="status" name="status"><?php foreach($statuses as $s):?><option value="<?=cc_e($s)?>" <?=($v('status','دریافت‌شده')===$s?'selected':'')?>><?=cc_e($s)?></option><?php endforeach;?></select></div>
<div class="wide"><label for="return_reason">علت برگشت (در صورت برگشت)</label><input id="return_reason" name="return_reason" maxlength="500" value="<?=$v('return_reason')?>"></div>
<div class="wide"><label for="notes">توضیحات و پیگیری‌ها</label><textarea id="notes" name="notes" rows="3"><?=$v('notes')?></textarea></div>
</div><p><button class="btn" type="submit">ذخیره اطلاعات چک</button> <?php if($editing):?><a class="btn secondary" href="admin_customer_checks.php">لغو ویرایش</a><?php endif;?></p></form></section>
<section class="panel"><div class="top"><h2>فهرست چک‌های مشتریان</h2><span class="hint">چک‌های دارای سررسید نزدیک یا گذشته در ابتدای فهرست نمایش داده می‌شوند.</span></div><form method="get" class="filters no-print"><input name="q" value="<?=cc_e($q)?>" placeholder="جست‌وجوی مشتری، تلفن، شماره چک، صیادی، سفارش یا بانک"><select name="status"><option value="">همه وضعیت‌ها</option><?php foreach($statuses as $s):?><option value="<?=cc_e($s)?>" <?=($filterStatus===$s?'selected':'')?>><?=cc_e($s)?></option><?php endforeach;?></select><select name="due"><option value="">همه سررسیدها</option><option value="overdue" <?=$dueFilter==='overdue'?'selected':''?>>سررسید گذشته</option><option value="upcoming" <?=$dueFilter==='upcoming'?'selected':''?>>۷ روز آینده</option></select><button class="btn" type="submit">اعمال فیلتر</button><a class="btn secondary" href="admin_customer_checks.php">پاک‌کردن فیلتر</a></form><div class="tablewrap"><table><thead><tr><th>مشتری</th><th>شماره چک / صیادی</th><th>بانک و صاحب حساب</th><th>سفارش / بابت</th><th>مبلغ (ریال)</th><th>دریافت</th><th>سررسید</th><th>تحویل بانک</th><th>وصول / برگشت</th><th>وضعیت</th><th>علت برگشت / توضیحات</th><th class="no-print">عملیات</th></tr></thead><tbody><?php if($rows&&$rows->num_rows):while($r=$rows->fetch_assoc()):$isOverdue=!empty($r['due_date'])&&$r['due_date']<date('Y-m-d')&&!in_array($r['status'],['وصول‌شده','برگشتی','مستردشده'],true);$isSoon=!empty($r['due_date'])&&$r['due_date']>=date('Y-m-d')&&$r['due_date']<=date('Y-m-d',strtotime('+7 days'))&&!in_array($r['status'],['وصول‌شده','برگشتی','مستردشده'],true);?><tr><td><?=cc_e($r['customer_name'])?><br><span class="hint"><?=cc_e($r['customer_phone'])?></span></td><td><?=cc_e($r['check_number'])?><br><span class="hint"><?=cc_e($r['sayad_id'])?></span></td><td><?=cc_e($r['bank_name'])?><br><span class="hint"><?=cc_e($r['account_holder'])?> <?=cc_e($r['bank_branch'])?></span></td><td><?=cc_e($r['order_reference'])?><br><span class="hint"><?=cc_e($r['purpose'])?></span></td><td><?=$fmt($r['amount'])?></td><td><?=cc_e($r['received_date']?:'—')?></td><td><?=cc_e($r['due_date']?:'—')?><?php if($isOverdue):?><br><span class="pill overdue">عقب‌افتاده</span><?php elseif($isSoon):?><br><span class="pill soon">نزدیک سررسید</span><?php endif;?></td><td><?=cc_e($r['deposited_date']?:'—')?></td><td><?=cc_e($r['cleared_date']?:$r['returned_date']?:'—')?></td><td><?=cc_e($r['status'])?></td><td><?=cc_e($r['return_reason']?:$r['notes']?:'—')?></td><td class="no-print"><div class="actions"><a class="btn secondary" href="admin_customer_checks.php?edit=<?=(int)$r['id']?>">ویرایش</a><form method="post" onsubmit="return confirm('این رکورد چک حذف شود؟')"><input type="hidden" name="csrf_token" value="<?=cc_e($csrf)?>"><input type="hidden" name="action" value="delete"><input type="hidden" name="check_id" value="<?=(int)$r['id']?>"><button class="btn danger" type="submit">حذف</button></form></div></td></tr><?php endwhile;else:?><tr><td colspan="12">چکی با این مشخصات پیدا نشد.</td></tr><?php endif;?></tbody></table></div></section>
</main></body></html>