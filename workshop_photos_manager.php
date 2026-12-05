<?php
session_start();
require_once __DIR__ . '/db.php';
if (($_SESSION['role'] ?? '') !== 'admin') { header('Location: login.php'); exit; }
if (empty($_SESSION['workshop_photos_csrf'])) $_SESSION['workshop_photos_csrf']=bin2hex(random_bytes(32));
$csrf=$_SESSION['workshop_photos_csrf'];
function wp_e($v){return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}
$schema="CREATE TABLE IF NOT EXISTS workshop_photos (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 filename VARCHAR(255) NOT NULL,
 description TEXT NOT NULL,
 sort_order INT NOT NULL DEFAULT 0,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 KEY idx_workshop_photo_order(sort_order,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
if(!$conn->query($schema)){http_response_code(500);exit('ساخت جدول تصاویر کارگاه انجام نشد.');}
$error='';$notice='';
if($_SERVER['REQUEST_METHOD']==='POST'){
 if(!hash_equals($csrf,(string)($_POST['csrf_token']??'')))$error='درخواست معتبر نیست؛ صفحه را تازه‌سازی کنید.';
 else{
  try{
   $action=(string)($_POST['action']??'');
   if($action==='upload'){
    $desc=trim((string)($_POST['description']??''));
    if(mb_strlen($desc,'UTF-8')>5000)throw new RuntimeException('توضیحات حداکثر ۵۰۰۰ نویسه باشد.');
    if(empty($_FILES['photos'])||!is_array($_FILES['photos']['name']))throw new RuntimeException('ابتدا عکس انتخاب کنید.');
    $dir=__DIR__.'/uploads/workshop_gallery';
    if(!is_dir($dir)&&!mkdir($dir,0755,true)&&!is_dir($dir))throw new RuntimeException('ساخت پوشه تصاویر ممکن نشد.');
    if(!file_exists($dir.'/.htaccess'))@file_put_contents($dir.'/.htaccess',"Options -Indexes\n<FilesMatch \\\"\\.(php|phtml|phar|php[0-9])$\\\">\nRequire all denied\n</FilesMatch>\n");
    if(!file_exists($dir.'/index.html'))@file_put_contents($dir.'/index.html','');
    $names=$_FILES['photos']['name'];$tmp=$_FILES['photos']['tmp_name'];$sizes=$_FILES['photos']['size'];$errs=$_FILES['photos']['error'];$added=0;
    for($i=0;$i<count($names);$i++){
     if($errs[$i]===UPLOAD_ERR_NO_FILE)continue;
     if($errs[$i]!==UPLOAD_ERR_OK)throw new RuntimeException('بارگذاری یکی از تصاویر با خطا روبه‌رو شد.');
     if($sizes[$i]>8*1024*1024)throw new RuntimeException('حجم هر عکس حداکثر ۸ مگابایت باشد.');
     $info=@getimagesize($tmp[$i]);if(!$info)throw new RuntimeException('فقط فایل تصویر معتبر پذیرفته می‌شود.');
     $mime=$info['mime']??'';$exts=['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'];
     if(!isset($exts[$mime]))throw new RuntimeException('فرمت مجاز عکس: JPG، PNG یا WEBP.');
     $filename=bin2hex(random_bytes(16)).'.'.$exts[$mime];
     if(!move_uploaded_file($tmp[$i],$dir.'/'.$filename))throw new RuntimeException('ذخیره یکی از تصاویر انجام نشد.');
     $stmt=$conn->prepare('INSERT INTO workshop_photos(filename,description,sort_order) VALUES(?,?,0)');
     if(!$stmt)throw new RuntimeException('ثبت اطلاعات تصویر آماده نشد.');
     $stmt->bind_param('ss',$filename,$desc);
     if(!$stmt->execute()){ $stmt->close(); @unlink($dir.'/'.$filename); throw new RuntimeException('ثبت اطلاعات تصویر انجام نشد.');}
     $stmt->close();$added++;
    }
    if(!$added)throw new RuntimeException('عکسی برای بارگذاری انتخاب نشده است.');
    $notice=number_format($added).' عکس به گالری کارگاه افزوده شد.';
   }elseif($action==='update'){
    $id=(int)($_POST['photo_id']??0);$desc=trim((string)($_POST['description']??''));$order=(int)($_POST['sort_order']??0);
    if($id<1||mb_strlen($desc,'UTF-8')>5000)throw new RuntimeException('اطلاعات تصویر معتبر نیست.');
    $stmt=$conn->prepare('SELECT filename FROM workshop_photos WHERE id=?');$stmt->bind_param('i',$id);$stmt->execute();$current=$stmt->get_result()->fetch_assoc();$stmt->close();
    if(!$current)throw new RuntimeException('تصویر پیدا نشد.');
    $oldFile=basename($current['filename']);$newFile=$oldFile;$newPath='';
    if(isset($_FILES['replacement'])&&$_FILES['replacement']['error']!==UPLOAD_ERR_NO_FILE){
     $up=$_FILES['replacement'];if($up['error']!==UPLOAD_ERR_OK)throw new RuntimeException('بارگذاری عکس جایگزین با خطا روبه‌رو شد.');
     if($up['size']>8*1024*1024)throw new RuntimeException('حجم عکس حداکثر ۸ مگابایت باشد.');
     $info=@getimagesize($up['tmp_name']);if(!$info)throw new RuntimeException('فقط فایل تصویر معتبر پذیرفته می‌شود.');
     $exts=['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'];$mime=$info['mime']??'';
     if(!isset($exts[$mime]))throw new RuntimeException('فرمت مجاز عکس: JPG، PNG یا WEBP.');
     $dir=__DIR__.'/uploads/workshop_gallery';$newFile=bin2hex(random_bytes(16)).'.'.$exts[$mime];$newPath=$dir.'/'.$newFile;
     if(!is_dir($dir)||!move_uploaded_file($up['tmp_name'],$newPath))throw new RuntimeException('ذخیره عکس جایگزین انجام نشد.');
    }
    $stmt=$conn->prepare('UPDATE workshop_photos SET filename=?,description=?,sort_order=? WHERE id=?');$stmt->bind_param('ssii',$newFile,$desc,$order,$id);
    if(!$stmt->execute()){ $stmt->close();if($newPath!=='')@unlink($newPath);throw new RuntimeException('ذخیره تغییرات تصویر انجام نشد.');}$stmt->close();
    if($newPath!==''){ $oldPath=__DIR__.'/uploads/workshop_gallery/'.$oldFile;if(is_file($oldPath))@unlink($oldPath); }
    $notice=$newPath!==''?'عکس و توضیحات با موفقیت ویرایش شد.':'توضیحات تصویر ذخیره شد.';
   }elseif($action==='delete'){
    $id=(int)($_POST['photo_id']??0);$stmt=$conn->prepare('SELECT filename FROM workshop_photos WHERE id=?');$stmt->bind_param('i',$id);$stmt->execute();$row=$stmt->get_result()->fetch_assoc();$stmt->close();
    if(!$row)throw new RuntimeException('تصویر پیدا نشد.');
    $stmt=$conn->prepare('DELETE FROM workshop_photos WHERE id=?');$stmt->bind_param('i',$id);if(!$stmt->execute())throw new RuntimeException('حذف تصویر از گالری انجام نشد.');$stmt->close();
    $file=__DIR__.'/uploads/workshop_gallery/'.basename($row['filename']);if(is_file($file))@unlink($file);$notice='تصویر از گالری حذف شد.';
   }else throw new RuntimeException('عملیات معتبر نیست.');
   $_SESSION['workshop_photos_csrf']=bin2hex(random_bytes(32));$csrf=$_SESSION['workshop_photos_csrf'];
  }catch(Throwable $e){$error=$e instanceof RuntimeException?$e->getMessage():'عملیات با خطا روبه‌رو شد.';error_log('workshop_photos_manager: '.$e->getMessage());}
 }
}
$list=$conn->query('SELECT * FROM workshop_photos ORDER BY sort_order ASC,id DESC');
?>
<!doctype html><html lang="fa" dir="rtl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>مدیریت تصاویر کارگاه | آذر خمینه</title>
<style>*{box-sizing:border-box}body{margin:0;padding:12px;background:#e8dfd2;color:#332b25;font:14px Tahoma,Arial;line-height:1.9}.wrap{max-width:1000px;margin:14px auto}.panel{background:#fffaf3;border:1px solid #d8c5ad;border-radius:14px;padding:16px;margin-bottom:14px}h1,h2{color:#704b2e;margin:0 0 12px}.top{display:flex;gap:8px;flex-wrap:wrap;align-items:center}a.btn,button.btn{display:inline-block;padding:8px 13px;border:0;border-radius:8px;background:#795638;color:white;text-decoration:none;font:inherit;cursor:pointer}.secondary{background:#58758a!important}.danger{background:#a0443d!important}.hint,.notice,.error{padding:10px;border-radius:8px;background:#f1eadf;margin:10px 0}.error{background:#fff0ed;color:#9c2e27}input,textarea{width:100%;padding:10px;border:1px solid #cdbba7;border-radius:8px;background:white;font:inherit}textarea{min-height:90px}.gallery{display:grid;grid-template-columns:repeat(auto-fit,minmax(230px,1fr));gap:12px}.photo{border:1px solid #dfcbb4;border-radius:10px;padding:10px;background:#fff}.photo img{width:100%;height:180px;object-fit:contain;background:#f3e9dc;border-radius:8px}.photo form{margin-top:8px}.photo label{display:block;margin:5px 0;font-weight:bold}@media(max-width:600px){body{padding:7px}.panel{padding:11px}}</style></head><body><main class="wrap">
<section class="panel"><div class="top"><h1 style="flex:1">افزودن و مدیریت عکس‌های کارگاه</h1><a class="btn secondary" href="dashboard.php">بازگشت به داشبورد</a><a class="btn secondary" href="workshop.php" target="_blank" rel="noopener">مشاهده گالری</a></div><p class="hint">می‌توانید چند عکس را هم‌زمان انتخاب کنید. توضیح واردشده برای همه عکس‌های همان بارگذاری ذخیره می‌شود. فرمت JPG، PNG و WEBP، حداکثر ۸ مگابایت برای هر عکس.</p>
<?php if($notice!==''):?><div class="notice"><?=wp_e($notice)?></div><?php endif;?><?php if($error!==''):?><div class="error"><?=wp_e($error)?></div><?php endif;?>
<form method="post" enctype="multipart/form-data"><input type="hidden" name="csrf_token" value="<?=wp_e($csrf)?>"><input type="hidden" name="action" value="upload"><label for="photos">انتخاب عکس‌های کارگاه</label><input id="photos" type="file" name="photos[]" accept="image/jpeg,image/png,image/webp" multiple required><label for="description">توضیحات عکس‌ها</label><textarea id="description" name="description" maxlength="5000" placeholder="شرح تصویر یا مراحل ساخت..."></textarea><div class="top" style="margin-top:12px"><button class="btn" type="submit">بارگذاری عکس‌ها و ذخیره توضیحات</button></div></form></section>
<section class="panel"><h2>عکس‌های افزوده‌شده</h2><div class="gallery"><?php if($list&&$list->num_rows):while($p=$list->fetch_assoc()):$src='uploads/workshop_gallery/'.rawurlencode(basename($p['filename']));?><article class="photo"><img src="<?=wp_e($src)?>" alt="تصویر کارگاه"><form method="post" enctype="multipart/form-data"><input type="hidden" name="csrf_token" value="<?=wp_e($csrf)?>"><input type="hidden" name="action" value="update"><input type="hidden" name="photo_id" value="<?=(int)$p['id']?>"><label>جایگزینی عکس (اختیاری)</label><input type="file" name="replacement" accept="image/jpeg,image/png,image/webp"><label>توضیحات</label><textarea name="description" maxlength="5000"><?=wp_e($p['description'])?></textarea><label>ترتیب نمایش (عدد کمتر، بالاتر)</label><input type="number" name="sort_order" value="<?=(int)$p['sort_order']?>"><div class="top" style="margin-top:8px"><button class="btn" type="submit">ذخیره ویرایش عکس و توضیحات</button></div></form><form method="post" onsubmit="return confirm('این عکس از گالری حذف شود؟')"><input type="hidden" name="csrf_token" value="<?=wp_e($csrf)?>"><input type="hidden" name="action" value="delete"><input type="hidden" name="photo_id" value="<?=(int)$p['id']?>"><button class="btn danger" type="submit">حذف عکس</button></form></article><?php endwhile;else:?><p class="hint">هنوز عکس جدیدی از این بخش اضافه نشده است.</p><?php endif;?></div></section></main><script src="assets/js/site-locale.js?v=1"></script></body></html>