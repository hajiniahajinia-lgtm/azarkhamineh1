<?php
session_start();
require_once __DIR__ . '/db.php';
if (($_SESSION['role'] ?? '') !== 'admin') { header('Location: login.php'); exit; }
if (empty($_SESSION['workshop_manager_csrf'])) $_SESSION['workshop_manager_csrf'] = bin2hex(random_bytes(32));
$csrf = $_SESSION['workshop_manager_csrf'];
function wm_e($v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
$stages = ['برنامه‌ریزی','آماده‌سازی چوب','بخاردهی و خم‌کاری','مونتاژ','پرداخت و سنباده‌کاری','رنگ و پوشش','کنترل کیفیت','آماده تحویل'];
$statuses = ['در انتظار شروع','در حال انجام','متوقف‌شده','تکمیل‌شده'];
$error = ''; $notice = '';
$schema = "CREATE TABLE IF NOT EXISTS workshop_jobs (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 title VARCHAR(255) NOT NULL,
 job_type VARCHAR(40) NOT NULL DEFAULT 'تولید برای موجودی',
 quantity INT UNSIGNED NOT NULL DEFAULT 1,
 stage VARCHAR(80) NOT NULL DEFAULT 'برنامه‌ریزی',
 status VARCHAR(40) NOT NULL DEFAULT 'در انتظار شروع',
 responsible VARCHAR(150) NOT NULL DEFAULT '',
 materials TEXT NULL,
 estimated_cost DECIMAL(15,2) NOT NULL DEFAULT 0,
 actual_cost DECIMAL(15,2) NOT NULL DEFAULT 0,
 start_date DATE NULL,
 due_date DATE NULL,
 notes TEXT NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 KEY idx_workshop_status (status),
 KEY idx_workshop_due (due_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
if (!$conn->query($schema)) { http_response_code(500); exit('ایجاد ساختار اولیه مدیریت کارگاه انجام نشد. لطفاً دسترسی ساخت جدول دیتابیس بررسی شود.'); }
$materialsSchema = "CREATE TABLE IF NOT EXISTS workshop_materials (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 name VARCHAR(180) NOT NULL,
 material_type VARCHAR(80) NOT NULL DEFAULT 'چوب',
 unit VARCHAR(30) NOT NULL DEFAULT 'عدد',
 stock_quantity DECIMAL(14,3) NOT NULL DEFAULT 0,
 minimum_quantity DECIMAL(14,3) NOT NULL DEFAULT 0,
 supplier VARCHAR(180) NOT NULL DEFAULT '',
 unit_cost DECIMAL(15,2) NOT NULL DEFAULT 0,
 notes TEXT NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 KEY idx_workshop_material_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
if (!$conn->query($materialsSchema)) { http_response_code(500); exit('ایجاد ساختار انبار مواد اولیه انجام نشد.'); }

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
 if (!hash_equals($csrf, (string)($_POST['csrf_token'] ?? ''))) $error = 'درخواست معتبر نیست؛ صفحه را تازه‌سازی کنید.';
 else {
  try {
   $action = (string)($_POST['action'] ?? '');
   if ($action === 'material_save') {
    $mid=(int)($_POST['material_id']??0);
    $mname=trim((string)($_POST['material_name']??''));
    $mtype=(string)($_POST['material_type']??'چوب');
    $unit=(string)($_POST['material_unit']??'عدد');
    $stock=(float)($_POST['stock_quantity']??0);
    $minimum=(float)($_POST['minimum_quantity']??0);
    $supplier=trim((string)($_POST['supplier']??''));
    $unitCost=(float)($_POST['unit_cost']??0);
    $mnotes=trim((string)($_POST['material_notes']??''));
    $types=['چوب','پارچه و چرم','رنگ و پوشش','یراق‌آلات','چسب و مواد مصرفی','سایر'];
    $units=['عدد','متر','مترمربع','مترمکعب','کیلوگرم','گرم','لیتر','ورق','بسته'];
    if($mname===''||mb_strlen($mname,'UTF-8')>180) throw new RuntimeException('نام جنس خام الزامی است.');
    if(!in_array($mtype,$types,true)||!in_array($unit,$units,true)) throw new RuntimeException('نوع یا واحد جنس معتبر نیست.');
    if(!is_finite($stock)||!is_finite($minimum)||!is_finite($unitCost)||$stock<0||$minimum<0||$unitCost<0) throw new RuntimeException('موجودی، حداقل موجودی و قیمت باید صفر یا بیشتر باشند.');
    if($mid>0){
     $stmt=$conn->prepare('UPDATE workshop_materials SET name=?,material_type=?,unit=?,stock_quantity=?,minimum_quantity=?,supplier=?,unit_cost=?,notes=? WHERE id=?');
     if(!$stmt) throw new RuntimeException('آماده‌سازی ویرایش جنس انجام نشد.');
     $stmt->bind_param('sssddsdsi',$mname,$mtype,$unit,$stock,$minimum,$supplier,$unitCost,$mnotes,$mid);
    }else{
     $stmt=$conn->prepare('INSERT INTO workshop_materials (name,material_type,unit,stock_quantity,minimum_quantity,supplier,unit_cost,notes) VALUES (?,?,?,?,?,?,?,?)');
     if(!$stmt) throw new RuntimeException('آماده‌سازی ثبت جنس انجام نشد.');
     $stmt->bind_param('sssddsds',$mname,$mtype,$unit,$stock,$minimum,$supplier,$unitCost,$mnotes);
    }
    if(!$stmt->execute()) throw new RuntimeException('ذخیره جنس خام انجام نشد.');
    $stmt->close(); $notice=$mid>0?'اطلاعات جنس خام ویرایش شد.':'جنس خام به فهرست موجودی اضافه شد.';
   } elseif ($action === 'material_delete') {
    $mid=(int)($_POST['material_id']??0);
    if($mid<1) throw new RuntimeException('شناسه جنس معتبر نیست.');
    $stmt=$conn->prepare('DELETE FROM workshop_materials WHERE id=?');
    if(!$stmt) throw new RuntimeException('آماده‌سازی حذف جنس انجام نشد.');
    $stmt->bind_param('i',$mid);
    if(!$stmt->execute()||$stmt->affected_rows!==1) throw new RuntimeException('جنس خام پیدا نشد.');
    $stmt->close(); $notice='جنس خام از فهرست حذف شد.';
   } elseif ($action === 'save') {
    $id = (int)($_POST['job_id'] ?? 0);
    $title = trim((string)($_POST['title'] ?? ''));
    $type = (string)($_POST['job_type'] ?? 'تولید برای موجودی');
    $quantity = filter_var($_POST['quantity'] ?? 1, FILTER_VALIDATE_INT);
    $stage = (string)($_POST['stage'] ?? $stages[0]);
    $status = (string)($_POST['status'] ?? $statuses[0]);
    $responsible = trim((string)($_POST['responsible'] ?? ''));
    $materials = trim((string)($_POST['materials'] ?? ''));
    $estimated = (float)($_POST['estimated_cost'] ?? 0);
    $actual = (float)($_POST['actual_cost'] ?? 0);
    $start = trim((string)($_POST['start_date'] ?? ''));
    $due = trim((string)($_POST['due_date'] ?? ''));
    $notes = trim((string)($_POST['notes'] ?? ''));
    if ($title === '' || mb_strlen($title,'UTF-8') > 255) throw new RuntimeException('عنوان کار الزامی است و حداکثر ۲۵۵ نویسه باشد.');
    if (!$quantity || $quantity < 1 || $quantity > 1000000) throw new RuntimeException('تعداد باید حداقل ۱ باشد.');
    if (!in_array($type,['تولید برای موجودی','سفارش مشتری','تعمیر و نگهداری','سایر'],true) || !in_array($stage,$stages,true) || !in_array($status,$statuses,true)) throw new RuntimeException('یکی از گزینه‌های انتخاب‌شده معتبر نیست.');
    foreach ([$start,$due] as $date) if ($date !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/',$date)) throw new RuntimeException('تاریخ باید به قالب میلادی YYYY-MM-DD وارد شود.');
    if ($estimated < 0 || $actual < 0) throw new RuntimeException('هزینه نمی‌تواند منفی باشد.');
    if ($id > 0) {
     $stmt=$conn->prepare('UPDATE workshop_jobs SET title=?,job_type=?,quantity=?,stage=?,status=?,responsible=?,materials=?,estimated_cost=?,actual_cost=?,start_date=NULLIF(?,\'\'),due_date=NULLIF(?,\'\'),notes=? WHERE id=?');
     if (!$stmt) throw new RuntimeException('آماده‌سازی ویرایش انجام نشد.');
     $stmt->bind_param('ssissssddsssi',$title,$type,$quantity,$stage,$status,$responsible,$materials,$estimated,$actual,$start,$due,$notes,$id);
    } else {
     $stmt=$conn->prepare('INSERT INTO workshop_jobs (title,job_type,quantity,stage,status,responsible,materials,estimated_cost,actual_cost,start_date,due_date,notes) VALUES (?,?,?,?,?,?,?,?,?,NULLIF(?,\'\'),NULLIF(?,\'\'),?)');
     if (!$stmt) throw new RuntimeException('آماده‌سازی ثبت انجام نشد.');
     $stmt->bind_param('ssissssddsss',$title,$type,$quantity,$stage,$status,$responsible,$materials,$estimated,$actual,$start,$due,$notes);
    }
    if (!$stmt->execute()) throw new RuntimeException('ذخیره اطلاعات انجام نشد.');
    $stmt->close(); $notice = $id > 0 ? 'تغییرات کار ذخیره شد.' : 'کار جدید به برنامه کارگاه اضافه شد.';
   } elseif ($action === 'delete') {
    $id=(int)($_POST['job_id'] ?? 0);
    if ($id < 1) throw new RuntimeException('شناسه کار معتبر نیست.');
    $stmt=$conn->prepare('DELETE FROM workshop_jobs WHERE id=?');
    if (!$stmt) throw new RuntimeException('آماده‌سازی حذف انجام نشد.');
    $stmt->bind_param('i',$id); if (!$stmt->execute() || $stmt->affected_rows !== 1) throw new RuntimeException('کار پیدا نشد.');
    $stmt->close(); $notice='کار از برنامه کارگاه حذف شد.';
   } else throw new RuntimeException('عملیات معتبر نیست.');
   $_SESSION['workshop_manager_csrf']=bin2hex(random_bytes(32)); $csrf=$_SESSION['workshop_manager_csrf'];
  } catch (Throwable $ex) { $error=$ex instanceof RuntimeException ? $ex->getMessage() : 'ذخیره اطلاعات با خطا روبه‌رو شد.'; error_log('workshop_manager: '.$ex->getMessage()); }
 }
}
$editing=null; $editId=(int)($_GET['edit'] ?? 0);
if ($editId>0) { $stmt=$conn->prepare('SELECT * FROM workshop_jobs WHERE id=?'); $stmt->bind_param('i',$editId); $stmt->execute(); $editing=$stmt->get_result()->fetch_assoc(); $stmt->close(); }
$jobs=$conn->query('SELECT * FROM workshop_jobs ORDER BY CASE status WHEN \'در حال انجام\' THEN 0 WHEN \'در انتظار شروع\' THEN 1 WHEN \'متوقف‌شده\' THEN 2 ELSE 3 END, COALESCE(due_date,\'9999-12-31\'),id DESC LIMIT 300');
$counts=['all'=>0,'active'=>0,'pending'=>0,'done'=>0];
$stats=$conn->query('SELECT COUNT(*) all_count, SUM(status=\'در حال انجام\') active_count, SUM(status=\'در انتظار شروع\') pending_count, SUM(status=\'تکمیل‌شده\') done_count FROM workshop_jobs')->fetch_assoc();
$counts=['all'=>(int)$stats['all_count'],'active'=>(int)$stats['active_count'],'pending'=>(int)$stats['pending_count'],'done'=>(int)$stats['done_count']];
$val=function($key,$default='') use ($editing){return wm_e($editing[$key] ?? $default);};
$materialEditing=null; $materialEditId=(int)($_GET['material_edit']??0);
if($materialEditId>0){$stmt=$conn->prepare('SELECT * FROM workshop_materials WHERE id=?');$stmt->bind_param('i',$materialEditId);$stmt->execute();$materialEditing=$stmt->get_result()->fetch_assoc();$stmt->close();}
$materialsList=$conn->query('SELECT * FROM workshop_materials ORDER BY name ASC');
$materialsCount=(int)$conn->query('SELECT COUNT(*) c FROM workshop_materials')->fetch_assoc()['c'];
$purchaseCount=(int)$conn->query('SELECT COUNT(*) c FROM workshop_materials WHERE stock_quantity<minimum_quantity')->fetch_assoc()['c'];
$mval=function($key,$default='') use ($materialEditing){return wm_e($materialEditing[$key]??$default);};

?>
<!doctype html><html lang="fa" dir="rtl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>مدیریت امور کارگاه | آذر خمینه</title>
<style>
*{box-sizing:border-box}body{margin:0;padding:12px;background:#e8dfd2;color:#332b25;font:14px Tahoma,Arial;line-height:1.9}.wrap{max-width:1250px;margin:14px auto}.panel{background:#fffaf3;border:1px solid #d8c5ad;border-radius:14px;padding:16px;margin-bottom:14px;box-shadow:0 3px 12px #46351d0b}h1,h2{color:#704b2e;margin:0 0 12px}h1{font-size:22px}.top,.actions{display:flex;gap:8px;flex-wrap:wrap;align-items:center}a.btn,button.btn{display:inline-block;padding:8px 13px;border:0;border-radius:8px;background:#795638;color:white;text-decoration:none;font:inherit;cursor:pointer}.btn.secondary{background:#58758a}.btn.danger{background:#a0443d}.notice,.error,.hint{padding:10px;border-radius:8px;background:#f1eadf;margin:10px 0}.error{background:#fff0ed;color:#9c2e27}.hint{font-size:12px;color:#65594d}.cards{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:10px}.card{background:#f3e9dc;border:1px solid #dfcbb4;border-radius:10px;text-align:center;padding:12px}.num{font-size:24px;font-weight:bold;color:#704b2e}.formgrid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px}label{display:block;font-weight:bold;margin:4px 0}input,select,textarea{width:100%;padding:10px;border:1px solid #cdbba7;border-radius:8px;background:white;font:inherit;color:#332b25}textarea{min-height:85px;resize:vertical}.wide{grid-column:1/-1}.tablewrap{overflow-x:auto}table{width:100%;min-width:1050px;border-collapse:collapse;background:#fff}th,td{padding:9px;border:1px solid #e5d9ca;text-align:center;vertical-align:middle}th{background:#e9d8c3;color:#59432f}tr:nth-child(even){background:#fcf8f2}.pill{display:inline-block;padding:3px 8px;border-radius:20px;background:#eee2d1;font-size:12px}.muted{font-size:12px;color:#74685d}@media(max-width:650px){body{padding:7px}.panel{padding:11px}.cards{grid-template-columns:repeat(2,minmax(0,1fr))}.formgrid{grid-template-columns:1fr}h1{font-size:19px}}
</style></head><body><main class="wrap">
<section class="panel"><div class="top"><h1 style="flex:1">مدیریت امور کارگاه</h1><a class="btn secondary" href="dashboard.php">بازگشت به داشبورد</a><a class="btn secondary" href="workshop.php" target="_blank" rel="noopener">صفحه عمومی کارگاه</a><a class="btn" href="workshop_purchase_checks.php">🧾 چک‌های خرید اجناس، ابزار و دستگاه</a></div><p class="hint">این بخش برای برنامه‌ریزی و پیگیری کارهای تولیدی است. ثبت اطلاعات در این صفحه، موجودی انبار یا سفارش‌های مشتریان را خودکار تغییر نمی‌دهد.</p>
<?php if($notice!==''):?><div class="notice"><?=wm_e($notice)?></div><?php endif;?><?php if($error!==''):?><div class="error"><?=wm_e($error)?></div><?php endif;?>
</section>
<section class="panel"><div class="cards"><div class="card">همه کارها<div class="num"><?=number_format($counts['all'])?></div></div><div class="card">در حال انجام<div class="num"><?=number_format($counts['active'])?></div></div><div class="card">در انتظار شروع<div class="num"><?=number_format($counts['pending'])?></div></div><div class="card">تکمیل‌شده<div class="num"><?=number_format($counts['done'])?></div></div></div></section>
<section class="panel"><h2><?=$editing?'ویرایش کار کارگاه':'ثبت کار جدید'?></h2><form method="post"><input type="hidden" name="csrf_token" value="<?=wm_e($csrf)?>"><input type="hidden" name="action" value="save"><input type="hidden" name="job_id" value="<?=(int)($editing['id']??0)?>">
<div class="formgrid"><div><label for="title">عنوان کار / محصول</label><input id="title" name="title" maxlength="255" required value="<?=$val('title')?>"></div>
<div><label for="job_type">نوع کار</label><select id="job_type" name="job_type"><?php foreach(['تولید برای موجودی','سفارش مشتری','تعمیر و نگهداری','سایر'] as $x):?><option value="<?=wm_e($x)?>" <?=($val('job_type','تولید برای موجودی')===$x?'selected':'')?>><?=wm_e($x)?></option><?php endforeach;?></select></div>
<div><label for="quantity">تعداد</label><input id="quantity" type="number" name="quantity" min="1" max="1000000" required value="<?=$val('quantity','1')?>"></div>
<div><label for="responsible">مسئول انجام</label><input id="responsible" name="responsible" maxlength="150" value="<?=$val('responsible')?>"></div>
<div><label for="stage">مرحله ساخت</label><select id="stage" name="stage"><?php foreach($stages as $x):?><option <?=($val('stage',$stages[0])===$x?'selected':'')?>><?=wm_e($x)?></option><?php endforeach;?></select></div>
<div><label for="status">وضعیت کار</label><select id="status" name="status"><?php foreach($statuses as $x):?><option <?=($val('status',$statuses[0])===$x?'selected':'')?>><?=wm_e($x)?></option><?php endforeach;?></select></div>
<div><label for="start_date">تاریخ شروع (میلادی)</label><input id="start_date" type="date" name="start_date" value="<?=$val('start_date')?>"></div>
<div><label for="due_date">تاریخ تحویل (میلادی)</label><input id="due_date" type="date" name="due_date" value="<?=$val('due_date')?>"></div>
<div><label for="estimated_cost">هزینه برآوردی (ریال)</label><input type="number" min="0" step="0.01" name="estimated_cost" value="<?=$val('estimated_cost','0')?>"></div>
<div><label for="actual_cost">هزینه واقعی (ریال)</label><input type="number" min="0" step="0.01" name="actual_cost" value="<?=$val('actual_cost','0')?>"></div>
<div class="wide"><label for="materials">مواد اولیه و میزان مصرف</label><textarea id="materials" name="materials" maxlength="10000" placeholder="مثلاً چوب گردو، مقدار، پارچه، رنگ، یراق‌آلات..."><?=$val('materials')?></textarea></div>
<div class="wide"><label for="notes">توضیحات و یادداشت کارگاه</label><textarea id="notes" name="notes" maxlength="10000"><?=$val('notes')?></textarea></div></div>
<div class="top" style="margin-top:12px"><button class="btn" type="submit">ذخیره کار</button><?php if($editing):?><a class="btn secondary" href="workshop_manager.php">لغو ویرایش</a><?php endif;?></div></form></section>
<section class="panel"><div class="cards"><div class="card">انواع جنس خام ثبت‌شده<div class="num"><?=number_format($materialsCount)?></div></div><div class="card">موارد نیازمند خرید<div class="num"><?=number_format($purchaseCount)?></div></div></div></section>
<section class="panel"><h2><?=$materialEditing?'ویرایش جنس خام':'ثبت جنس خام و موجودی انبار'?></h2>
<p class="hint">حداقل موجودی را برای هر جنس تعیین کنید؛ هرگاه موجودی فعلی از آن کمتر شود، جنس به‌صورت خودکار در فهرست «لازم به خرید» نمایش داده می‌شود. واحدها را یکسان وارد کنید.</p>
<form method="post"><input type="hidden" name="csrf_token" value="<?=wm_e($csrf)?>"><input type="hidden" name="action" value="material_save"><input type="hidden" name="material_id" value="<?=(int)($materialEditing['id']??0)?>">
<div class="formgrid">
<div><label for="material_name">نام جنس خام</label><input id="material_name" name="material_name" maxlength="180" required value="<?=$mval('name')?>"></div>
<div><label for="material_type">گروه جنس</label><select id="material_type" name="material_type"><?php foreach(['چوب','پارچه و چرم','رنگ و پوشش','یراق‌آلات','چسب و مواد مصرفی','سایر'] as $x):?><option value="<?=wm_e($x)?>" <?=$mval('material_type','چوب')===$x?'selected':''?>><?=wm_e($x)?></option><?php endforeach;?></select></div>
<div><label for="material_unit">واحد شمارش</label><select id="material_unit" name="material_unit"><?php foreach(['عدد','متر','مترمربع','مترمکعب','کیلوگرم','گرم','لیتر','ورق','بسته'] as $x):?><option value="<?=wm_e($x)?>" <?=$mval('unit','عدد')===$x?'selected':''?>><?=wm_e($x)?></option><?php endforeach;?></select></div>
<div><label for="stock_quantity">موجودی فعلی</label><input id="stock_quantity" type="number" min="0" step="0.001" name="stock_quantity" required value="<?=$mval('stock_quantity','0')?>"></div>
<div><label for="minimum_quantity">حداقل موجودی (مرز نیاز به خرید)</label><input id="minimum_quantity" type="number" min="0" step="0.001" name="minimum_quantity" required value="<?=$mval('minimum_quantity','0')?>"></div>
<div><label for="supplier">فروشنده / تأمین‌کننده</label><input id="supplier" name="supplier" maxlength="180" value="<?=$mval('supplier')?>"></div>
<div><label for="unit_cost">قیمت تقریبی هر واحد (ریال)</label><input id="unit_cost" type="number" min="0" step="0.01" name="unit_cost" value="<?=$mval('unit_cost','0')?>"></div>
<div class="wide"><label for="material_notes">توضیحات</label><textarea id="material_notes" name="material_notes" maxlength="5000"><?=$mval('notes')?></textarea></div>
</div><div class="top" style="margin-top:12px"><button class="btn" type="submit">ذخیره جنس خام</button><?php if($materialEditing):?><a class="btn secondary" href="workshop_manager.php">لغو ویرایش</a><?php endif;?></div></form></section>
<section class="panel"><h2>جنس‌های خام موجود</h2><div class="tablewrap"><table style="min-width:900px"><thead><tr><th>نام جنس</th><th>گروه</th><th>موجودی فعلی</th><th>حداقل موجودی</th><th>واحد</th><th>تأمین‌کننده</th><th>قیمت واحد (ریال)</th><th>عملیات</th></tr></thead><tbody><?php if($materialsList&&$materialsList->num_rows):while($m=$materialsList->fetch_assoc()):?><tr><td><?=wm_e($m['name'])?></td><td><?=wm_e($m['material_type'])?></td><td><?=number_format((float)$m['stock_quantity'],3)?></td><td><?=number_format((float)$m['minimum_quantity'],3)?></td><td><?=wm_e($m['unit'])?></td><td><?=wm_e($m['supplier']?:'—')?></td><td><?=number_format((float)$m['unit_cost'],0)?></td><td><div class="actions"><a class="btn secondary" href="workshop_manager.php?material_edit=<?=(int)$m['id']?>">ویرایش</a><form method="post" onsubmit="return confirm('این جنس از فهرست حذف شود؟')" style="display:inline"><input type="hidden" name="csrf_token" value="<?=wm_e($csrf)?>"><input type="hidden" name="action" value="material_delete"><input type="hidden" name="material_id" value="<?=(int)$m['id']?>"><button class="btn danger" type="submit">حذف</button></form></div></td></tr><?php endwhile;else:?><tr><td colspan="8">هنوز جنس خامی ثبت نشده است.</td></tr><?php endif;?></tbody></table></div></section>
<section class="panel"><h2>فهرست جنس‌های لازم به خرید</h2><p class="hint">مقدار پیشنهادی خرید برابر کسری موجودی تا رسیدن به حداقل تعیین‌شده است.</p><div class="tablewrap"><table style="min-width:650px"><thead><tr><th>جنس</th><th>موجودی فعلی</th><th>حداقل موجودی</th><th>مقدار لازم به خرید</th><th>واحد</th><th>تأمین‌کننده</th></tr></thead><tbody><?php $purchaseRows=$conn->query('SELECT name,stock_quantity,minimum_quantity,unit,supplier FROM workshop_materials WHERE stock_quantity<minimum_quantity ORDER BY (minimum_quantity-stock_quantity) DESC');if($purchaseRows&&$purchaseRows->num_rows):while($p=$purchaseRows->fetch_assoc()):?><tr><td><?=wm_e($p['name'])?></td><td><?=number_format((float)$p['stock_quantity'],3)?></td><td><?=number_format((float)$p['minimum_quantity'],3)?></td><td><strong><?=number_format((float)$p['minimum_quantity']-(float)$p['stock_quantity'],3)?></strong></td><td><?=wm_e($p['unit'])?></td><td><?=wm_e($p['supplier']?:'—')?></td></tr><?php endwhile;else:?><tr><td colspan="6">در حال حاضر جنس خامی زیر حداقل موجودی نیست.</td></tr><?php endif;?></tbody></table></div></section>
<section class="panel"><h2>برنامه و پیگیری کارهای کارگاه</h2><?php if($jobs && $jobs->num_rows):?><div class="tablewrap"><table><thead><tr><th>عنوان</th><th>نوع</th><th>تعداد</th><th>مرحله</th><th>وضعیت</th><th>مسئول</th><th>تاریخ تحویل</th><th>هزینه واقعی (ریال)</th><th>مواد و توضیحات</th><th>عملیات</th></tr></thead><tbody><?php while($j=$jobs->fetch_assoc()):?><tr><td><strong><?=wm_e($j['title'])?></strong><div class="muted">شناسه <?=number_format((int)$j['id'])?></div></td><td><?=wm_e($j['job_type'])?></td><td><?=number_format((int)$j['quantity'])?></td><td><?=wm_e($j['stage'])?></td><td><span class="pill"><?=wm_e($j['status'])?></span></td><td><?=wm_e($j['responsible']?:'—')?></td><td><?=wm_e($j['due_date']?:'—')?></td><td><?=number_format((float)$j['actual_cost'],0)?></td><td><?=nl2br(wm_e(trim(($j['materials']??'').' '.($j['notes']??''))?:'—'))?></td><td><div class="actions"><a class="btn secondary" href="workshop_manager.php?edit=<?=(int)$j['id']?>">ویرایش</a><form method="post" onsubmit="return confirm('این کار از فهرست مدیریت کارگاه حذف شود؟')" style="display:inline"><input type="hidden" name="csrf_token" value="<?=wm_e($csrf)?>"><input type="hidden" name="action" value="delete"><input type="hidden" name="job_id" value="<?=(int)$j['id']?>"><button class="btn danger" type="submit">حذف</button></form></div></td></tr><?php endwhile;?></tbody></table></div><?php else:?><p class="hint">هنوز کاری ثبت نشده است. می‌توانید اولین برنامه تولید را از فرم بالا اضافه کنید.</p><?php endif;?></section>
</main><script src="assets/js/site-locale.js?v=1"></script></body></html>
