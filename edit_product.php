<?php
session_start();
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/image_processing.php';
if (($_SESSION['role'] ?? '') !== 'admin') { header('Location: login.php'); exit; }
function e($v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
$rateResult=$conn->query('SELECT rate_irr_per_usd FROM exchange_rate_settings WHERE id=1');
if(!$rateResult||!$rateResult->num_rows){http_response_code(503);exit('ابتدا مهاجرت نرخ ارز را اجرا کنید.');}
$exchangeRate=(int)$rateResult->fetch_assoc()['rate_irr_per_usd'];
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$id || $id < 1) { http_response_code(400); exit('شناسه محصول معتبر نیست.'); }
$q=$conn->prepare('SELECT * FROM products WHERE id=? LIMIT 1');
if(!$q){http_response_code(500);exit('خطا در دریافت محصول.');}
$q->bind_param('i',$id);$q->execute();$product=$q->get_result()->fetch_assoc();$q->close();
if(!$product){http_response_code(404);exit('محصول پیدا نشد.');}
if(($product['type']??'')==='ready'){header('Location: edit_ready_product.php?id='.$id);exit;}
if(empty($_SESSION['edit_product_csrf']))$_SESSION['edit_product_csrf']=bin2hex(random_bytes(32));
$csrf=$_SESSION['edit_product_csrf'];$error='';$success='';$categories=$conn->query('SELECT id,name FROM categories ORDER BY name ASC');if(!$categories){http_response_code(500);exit('دریافت دسته‌بندی‌ها با خطا روبه‌رو شد.');}
$uploadDir=__DIR__.'/uploads/';$allowedMimes=['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp','image/gif'=>'gif'];
function saveEditImage(array $file,string $dir,array $allowed):?string{
 $err=$file['error']??UPLOAD_ERR_NO_FILE;if($err===UPLOAD_ERR_NO_FILE)return null;
 if($err!==UPLOAD_ERR_OK||!is_uploaded_file($file['tmp_name']??''))throw new RuntimeException('بارگذاری تصویر با خطا روبه‌رو شد.');
 if(($file['size']??0)<1||$file['size']>5*1024*1024)throw new RuntimeException('حجم هر تصویر حداکثر ۵ مگابایت است.');
 $f=new finfo(FILEINFO_MIME_TYPE);$mime=$f->file($file['tmp_name']);
 if(!isset($allowed[$mime])||@getimagesize($file['tmp_name'])===false)throw new RuntimeException('فقط تصویر معتبر JPG، PNG، WEBP یا GIF پذیرفته می‌شود.');
 if(!is_dir($dir)&&!mkdir($dir,0755,true))throw new RuntimeException('پوشه تصاویر در دسترس نیست.');
 if(!is_writable($dir))throw new RuntimeException('پوشه تصاویر اجازه نوشتن ندارد.');
 $name=bin2hex(random_bytes(16)).'.'.$allowed[$mime];if(!move_uploaded_file($file['tmp_name'],$dir.$name))throw new RuntimeException('ذخیره تصویر انجام نشد.');createProductWebpVariant($dir.$name,$mime);return $name;
}


if($_SERVER['REQUEST_METHOD']==='POST'){
 if(!hash_equals($csrf,(string)($_POST['csrf_token']??''))){$error='درخواست معتبر نیست؛ صفحه را تازه‌سازی کنید.';}
 else{
  if(($_POST['action']??'')==='delete_slide'){
   $sid=filter_input(INPUT_POST,'slide_id',FILTER_VALIDATE_INT);
   if(!$sid||$sid<1)$error='شناسه تصویر معتبر نیست.';
   else{$d=$conn->prepare('DELETE FROM product_images WHERE id=? AND product_id=?');if(!$d)$error='آماده‌سازی حذف انجام نشد.';else{$d->bind_param('ii',$sid,$id);if($d->execute()&&$d->affected_rows)$success='تصویر از گالری حذف شد.';else $error='تصویر پیدا نشد.';$d->close();}}
  }else{
   $sku=trim((string)($_POST['sku']??''));$name=trim((string)($_POST['name']??''));$categoryId=filter_var($_POST['category_id']??null,FILTER_VALIDATE_INT);$description=trim((string)($_POST['description']??''));$basePriceIrrRaw=trim((string)($_POST['base_price_irr']??''));$sr=trim((string)($_POST['stock']??'0'));
   $wr=trim((string)($_POST['width']??'0'));$hr=trim((string)($_POST['height']??'0'));$dr=trim((string)($_POST['depth']??'0'));
   $colors=trim((string)($_POST['colors']??''));$material=trim((string)($_POST['material']??''));$sellerPhone=trim((string)($_POST['seller_phone']??''));$sellerPhone=preg_replace('/[\\s\\-()]/u','',$sellerPhone);if($sellerPhone!==''&&!preg_match('/^\\+?[0-9]{7,15}$/',$sellerPhone))$error='شماره موبایل فروشنده معتبر نیست.';$fm=trim((string)($_POST['floor_material']??''));$fp=trim((string)($_POST['floor_pattern']??''));$fs=trim((string)($_POST['floor_size']??''));$fh=trim((string)($_POST['floor_height']??''));$weight=trim((string)($_POST['weight']??''));
   $validDims=true;foreach([$wr,$hr,$dr] as $v){if($v!==''&&(!is_numeric($v)||!is_finite((float)$v)||(float)$v<0))$validDims=false;}
   if($error!==''){}elseif($sku===''||strlen($sku)>50||$name===''||strlen($name)>100)$error='کد محصول و نام محصول را درست وارد کنید.';
   elseif(!$categoryId||$categoryId<1)$error='دسته‌بندی معتبر انتخاب کنید.';
   elseif($basePriceIrrRaw===''||!is_numeric($basePriceIrrRaw)||!is_finite((float)$basePriceIrrRaw)||(float)$basePriceIrrRaw<0||(float)$basePriceIrrRaw>999999999.9999)$error='قیمت محصول باید به ریال و به‌صورت عدد معتبر وارد شود.';
   elseif(filter_var($sr,FILTER_VALIDATE_INT)===false||(int)$sr<0)$error='موجودی باید عدد صحیح و غیرمنفی باشد.';
   elseif(!$validDims)$error='ابعاد باید عددی و غیرمنفی باشند.';
   else{
    $catCheck=$conn->prepare('SELECT id FROM categories WHERE id=? LIMIT 1');$catCheck->bind_param('i',$categoryId);$catCheck->execute();$catExists=(bool)$catCheck->get_result()->fetch_assoc();$catCheck->close();
    $skuCheck=$conn->prepare('SELECT id FROM products WHERE sku=? AND id<>? LIMIT 1');$skuCheck->bind_param('si',$sku,$id);$skuCheck->execute();$skuDuplicate=(bool)$skuCheck->get_result()->fetch_assoc();$skuCheck->close();
    if(!$catExists)$error='دسته‌بندی انتخاب‌شده وجود ندارد.';elseif($skuDuplicate)$error='این کد محصول قبلاً ثبت شده است.';
    if($error===''){
    $files=[];$main=null;$slides=[];
    try{
     if(isset($_FILES['main_image'])){$main=saveEditImage($_FILES['main_image'],$uploadDir,$allowedMimes);if($main)$files[]=$main;}
     if(isset($_FILES['slide_images'])&&is_array($_FILES['slide_images']['name']??null)){
      $n=count($_FILES['slide_images']['name']);if($n>10)throw new RuntimeException('در هر بار حداکثر ۱۰ تصویر اضافه کنید.');
      for($i=0;$i<$n;$i++){if($_FILES['slide_images']['error'][$i]===UPLOAD_ERR_NO_FILE)continue;$file=['name'=>$_FILES['slide_images']['name'][$i],'type'=>$_FILES['slide_images']['type'][$i],'tmp_name'=>$_FILES['slide_images']['tmp_name'][$i],'error'=>$_FILES['slide_images']['error'][$i],'size'=>$_FILES['slide_images']['size'][$i]];$saved=saveEditImage($file,$uploadDir,$allowedMimes);if($saved){$slides[]=$saved;$files[]=$saved;}}
     }
     $basePriceIrr=(float)$basePriceIrrRaw;$price=$basePriceIrr;$stock=(int)$sr;$width=(float)$wr;$height=(float)$hr;$depth=(float)$dr;
     if(!$conn->begin_transaction())throw new RuntimeException('شروع ذخیره‌سازی انجام نشد.');
      $stockRead=$conn->prepare('SELECT stock FROM products WHERE id=? AND type=\'order\' FOR UPDATE');$stockRead->bind_param('i',$id);$stockRead->execute();$stockRow=$stockRead->get_result()->fetch_assoc();if(!$stockRow)throw new RuntimeException('محصول برای ویرایش موجودی پیدا نشد.');$stockBefore=(int)$stockRow['stock'];
     if($main)$u=$conn->prepare("UPDATE products SET sku=?,name=?,category_id=?,description=?,price=?,base_price_irr=?,base_price_rate_irr_per_usd=?,stock=?,width=?,height=?,depth=?,colors=?,material=?,floor_material=?,floor_pattern=?,floor_size=?,floor_height=?,weight=?,image=?,seller_phone=? WHERE id=? AND type='order'");
     else $u=$conn->prepare("UPDATE products SET sku=?,name=?,category_id=?,description=?,price=?,base_price_irr=?,base_price_rate_irr_per_usd=?,stock=?,width=?,height=?,depth=?,colors=?,material=?,floor_material=?,floor_pattern=?,floor_size=?,floor_height=?,weight=?,seller_phone=? WHERE id=? AND type='order'");
     if(!$u)throw new RuntimeException('آماده‌سازی ذخیره مشخصات انجام نشد.');
     if($main)$u->bind_param('ssisddiidddsssssssssi' ,$sku,$name,$categoryId,$description,$price,$basePriceIrr,$exchangeRate,$stock,$width,$height,$depth,$colors,$material,$fm,$fp,$fs,$fh,$weight,$main,$sellerPhone,$id);
     else $u->bind_param('ssisddiidddssssssssi' ,$sku,$name,$categoryId,$description,$price,$basePriceIrr,$exchangeRate,$stock,$width,$height,$depth,$colors,$material,$fm,$fp,$fs,$fh,$weight,$sellerPhone,$id);
     if(!$u->execute())throw new RuntimeException('ذخیره مشخصات محصول انجام نشد.');$u->close();
      if($stock!==$stockBefore)recordInventoryMovement($conn,$id,'manual_adjustment',$stock-$stockBefore,$stockBefore,$stock,null,'اصلاح دستی موجودی توسط مدیر',(int)($_SESSION['user_id']??0));
     if($slides){$ins=$conn->prepare('INSERT INTO product_images(product_id,image) VALUES(?,?)');if(!$ins)throw new RuntimeException('آماده‌سازی ثبت گالری انجام نشد.');foreach($slides as $img){$ins->bind_param('is',$id,$img);if(!$ins->execute())throw new RuntimeException('ثبت یکی از تصاویر انجام نشد.');}$ins->close();}
     $conn->commit();$success='مشخصات و تصاویر انتخاب‌شده ذخیره شدند.';
    }catch(Throwable $ex){$conn->rollback();foreach($files as $file)if(is_file($uploadDir.$file))@unlink($uploadDir.$file);$error=$ex instanceof RuntimeException?$ex->getMessage():'خطای غیرمنتظره هنگام ذخیره رخ داد.';error_log('edit_product save: '.$ex->getMessage());}
   }
    }
   }
  }
 }
 $q=$conn->prepare('SELECT * FROM products WHERE id=? LIMIT 1');$q->bind_param('i',$id);$q->execute();$product=$q->get_result()->fetch_assoc();$q->close();
?>
<!doctype html><html lang="fa" dir="rtl"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>ویرایش محصول - آذر خمینه</title>
<style>
*{box-sizing:border-box}body{margin:0;padding:14px;background:#dceeff;color:#222;font-family:Tahoma,sans-serif}.wrap{max-width:820px;margin:18px auto;padding:20px;background:#ffe6f0;border-radius:12px}h2{font-size:21px}.grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px}label{display:block;margin:12px 0 6px}input,textarea{width:100%;padding:11px;border:1px solid #e3b8ca;border-radius:7px;background:white;font:inherit}textarea{min-height:100px}.actions{display:flex;gap:10px;flex-wrap:wrap;margin-top:18px}button,a{border:0;border-radius:7px;padding:11px 17px;background:#087f75;color:white;text-decoration:none;font:inherit;cursor:pointer}.back{background:#315b86}.msg{padding:12px;border-radius:7px;margin:12px 0}.err{background:#ffe2e2;color:#8a1717}.ok{background:#e0f5e5;color:#145c2b}.hint{font-size:13px;line-height:1.8;color:#555}.gallery{display:grid;grid-template-columns:repeat(auto-fit,minmax(125px,1fr));gap:12px;margin:12px 0}.gallery-item{border:1px solid #e3b8ca;border-radius:8px;padding:8px;text-align:center}.gallery-item img{width:100%;height:120px;object-fit:contain}.danger{background:#b42318;padding:8px 10px;font-size:12px}@media(max-width:560px){.wrap{padding:14px;margin:4px auto}.grid{grid-template-columns:1fr}h2{font-size:19px}}
</style></head><body><main class="wrap"><a class="back" href="dashboard.php">بازگشت به داشبورد</a><h2>ویرایش محصول قابل سفارش</h2>
<?php if($error!==''):?><div class="msg err"><?=e($error)?></div><?php endif;?>
<?php if($success!==''):?><div class="msg ok"><?=e($success)?></div><?php endif;?>
<p class="hint">مشخصات و قیمت محصول را تغییر دهید. تصویر اصلی و تصاویر گالری فعلی بدون تغییر باقی می‌مانند.</p>
<h3>تصویر اصلی فعلی</h3>
<?php if(!empty($product['image'])):?><img src="uploads/<?=e(basename((string)$product['image']))?>" alt="تصویر اصلی" style="display:block;max-width:220px;max-height:180px;object-fit:contain"><?php else:?><p>تصویر اصلی ثبت نشده است.</p><?php endif;?>
<h3>گالری تصاویر فعلی</h3><div class="gallery">
<?php $gs=$conn->prepare('SELECT id,image FROM product_images WHERE product_id=? ORDER BY id DESC');$gs->bind_param('i',$id);$gs->execute();$gr=$gs->get_result();while($g=$gr->fetch_assoc()):?>
<div class="gallery-item"><img src="uploads/<?=e(basename((string)$g['image']))?>" alt="تصویر گالری"><form method="post" onsubmit="return confirm('این تصویر از گالری حذف شود؟')"><input type="hidden" name="csrf_token" value="<?=e($csrf)?>"><input type="hidden" name="action" value="delete_slide"><input type="hidden" name="slide_id" value="<?=(int)$g['id']?>"><button class="danger" type="submit">حذف از گالری</button></form></div><?php endwhile;$gs->close();?></div>
<form method="post" enctype="multipart/form-data"><input type="hidden" name="csrf_token" value="<?=e($csrf)?>">
<div class="grid"><div><label for="sku">کد محصول (SKU)</label><input id="sku" name="sku" maxlength="50" required value="<?=e($product['sku']??'')?>"></div><div><label for="name">نام محصول</label><input id="name" name="name" maxlength="100" required value="<?=e($product['name']??'')?>"></div></div>
<label for="category_id">دسته‌بندی</label><select id="category_id" name="category_id" required><?php while($cat=$categories->fetch_assoc()):?><option value="<?=(int)$cat['id']?>" <?=((string)($product['category_id']??'')===(string)$cat['id'])?'selected':''?>><?=e($cat['name'])?></option><?php endwhile;?></select>
<label for="description">توضیحات</label><textarea id="description" name="description"><?=e($product['description']??'')?></textarea>
<div class="grid">
<div><label for="base_price_irr">قیمت محصول (ریال)</label><input id="base_price_irr" type="number" name="base_price_irr" min="0" step="1" required value="<?=e($product['base_price_irr']??$product['price']??'')?>"><small>مبلغ دقیق ذخیره می‌شود و با تغییر نرخ دلار متناسب تغییر می‌کند.</small></div>
<div><label for="stock">موجودی</label><input id="stock" type="number" name="stock" min="0" step="1" required value="<?=e($product['stock']??0)?>"></div>
<div><label for="width">عرض (cm)</label><input id="width" type="number" name="width" min="0" step="0.01" value="<?=e($product['width']??0)?>"></div>
<div><label for="height">ارتفاع (cm)</label><input id="height" type="number" name="height" min="0" step="0.01" value="<?=e($product['height']??0)?>"></div>
<div><label for="depth">عمق (cm)</label><input id="depth" type="number" name="depth" min="0" step="0.01" value="<?=e($product['depth']??0)?>"></div>
<div><label for="colors">رنگ‌ها</label><input id="colors" name="colors" value="<?=e($product['colors']??'')?>"></div>
<div><label for="material">جنس کلی</label><input id="material" name="material" value="<?=e($product['material']??'')?>"></div>
<div><label for="seller_phone">شماره موبایل فروشنده این محصول (اختیاری)</label><input id="seller_phone" name="seller_phone" type="tel" inputmode="tel" value="<?=e($product['seller_phone']??'')?>" maxlength="20"><small>اگر خالی باشد، دکمه تماس در صفحه محصول نمایش داده نمی‌شود.</small></div>
<div><label for="weight">وزن</label><input id="weight" name="weight" value="<?=e($product['weight']??'')?>"></div>
<div><label for="floor_material">جنس کف</label><input id="floor_material" name="floor_material" value="<?=e($product['floor_material']??'')?>"></div>
<div><label for="floor_pattern">طرح کف</label><input id="floor_pattern" name="floor_pattern" value="<?=e($product['floor_pattern']??'')?>"></div>
<div><label for="floor_size">ابعاد کف</label><input id="floor_size" name="floor_size" value="<?=e($product['floor_size']??'')?>"></div>
<div><label for="floor_height">ارتفاع کف</label><input id="floor_height" name="floor_height" value="<?=e($product['floor_height']??'')?>"></div>
</div><label for="main_image">تعویض تصویر اصلی (حداکثر ۵ مگابایت)</label><input id="main_image" type="file" name="main_image" accept="image/jpeg,image/png,image/webp,image/gif"><label for="slide_images">افزودن تصاویر گالری (حداکثر ۱۰ تصویر در هر بار، هرکدام ۵ مگابایت)</label><input id="slide_images" type="file" name="slide_images[]" accept="image/jpeg,image/png,image/webp,image/gif" multiple><div class="actions"><button type="submit">ذخیره تغییرات</button><a class="back" href="dashboard.php">انصراف</a></div></form></main><script src="assets/js/site-locale.js?v=1"></script>
</body></html>