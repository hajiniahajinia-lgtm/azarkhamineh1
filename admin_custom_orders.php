<?php
session_start();
require_once __DIR__ . '/db.php';
if (($_SESSION['role'] ?? '') !== 'admin') { header('Location: login.php'); exit; }
if (empty($_SESSION['admin_custom_csrf'])) $_SESSION['admin_custom_csrf'] = bin2hex(random_bytes(32));
$csrf = $_SESSION['admin_custom_csrf']; $message = '';
function e($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
function customStatusFa($status) {
    $labels = ['submitted'=>'ثبت‌شده و در انتظار بررسی','quoted'=>'پیش‌فاکتور صادر شده','accepted'=>'پذیرفته‌شده توسط مشتری','rejected'=>'ردشده توسط مشتری','converted'=>'تبدیل‌شده به سفارش'];
    return $labels[$status] ?? 'در حال بررسی';
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['convert_order'])) {
    if (!hash_equals($csrf, (string)($_POST['csrf_token'] ?? ''))) {
        $message = 'درخواست معتبر نیست.';
    } else {
        $id = filter_var($_POST['request_id'] ?? 0, FILTER_VALIDATE_INT);
        if (!$id || $id < 1) {
            $message = 'شناسه درخواست معتبر نیست.';
        } else {
            try {
                $conn->begin_transaction();
                $lock = $conn->prepare('SELECT * FROM custom_order_requests WHERE id=? FOR UPDATE');
                if (!$lock) throw new RuntimeException('خواندن درخواست امکان‌پذیر نیست.');
                $lock->bind_param('i', $id);
                if (!$lock->execute()) throw new RuntimeException('خواندن درخواست ناموفق بود.');
                $request = $lock->get_result()->fetch_assoc();
                $lock->close();
                if (!$request) throw new RuntimeException('درخواست پیدا نشد.');
                if (!empty($request['converted_order_id'])) throw new RuntimeException('این درخواست قبلاً به سفارش تبدیل شده است.');
                if (($request['status'] ?? '') !== 'accepted' || ($request['customer_decision'] ?? '') !== 'accepted') {
                    throw new RuntimeException('فقط پیش‌فاکتور پذیرفته‌شده توسط مشتری قابل تبدیل به سفارش است.');
                }
                $contractCheck = $conn->prepare("SELECT id FROM custom_order_contracts WHERE custom_order_request_id=? AND status='accepted' FOR UPDATE");
                if (!$contractCheck) throw new RuntimeException('بررسی قرارداد تأییدشده ممکن نیست.');
                $contractCheck->bind_param('i', $id);
                if (!$contractCheck->execute() || !$contractCheck->get_result()->fetch_assoc()) throw new RuntimeException('ابتدا باید قرارداد این درخواست صادر و توسط مشتری تأیید شود.');
                $contractCheck->close();
                if ((float)$request['quoted_price'] <= 0 || (int)$request['quantity'] < 1
                    || trim((string)($request['customer_name'] ?? '')) === '' || trim((string)($request['customer_phone'] ?? '')) === ''
                    || trim((string)($request['customer_address'] ?? '')) === '') {
                    throw new RuntimeException('اطلاعات مبلغ یا مشخصات تحویل کامل نیست.');
                }
                $userId = $request['user_id'] === null ? null : (int)$request['user_id'];
                $accessHash = $request['user_id'] === null ? (string)($request['access_token_hash'] ?? '') : null;
                if ($userId === null && !preg_match('/^[a-f0-9]{64}$/', $accessHash)) throw new RuntimeException('لینک دسترسی امن مشتری موجود نیست.');
                $qty = (int)$request['quantity'];
                $total = (float)$request['quoted_price'];
                $unit = $total / $qty;
                $customerName = (string)($request['customer_name'] ?? '');
                $phone = (string)($request['customer_phone'] ?? '');
                $address = (string)($request['customer_address'] ?? '');
                $notes = 'سفارش ساخت اختصاصی ' . $request['request_no'] . "\n"
                    . 'محصول: ' . $request['product_type'] . "\n"
                    . 'ابعاد (سانتی‌متر): ' . ($request['width_cm'] ?? '—') . ' × ' . ($request['height_cm'] ?? '—') . ' × ' . ($request['depth_cm'] ?? '—') . "\n"
                    . 'چوب: ' . ($request['wood_type'] ?? '—') . ' | رنگ: ' . ($request['finish_color'] ?? '—') . ' | نشیمن: ' . ($request['upholstery'] ?? '—') . "\n"
                    . 'توضیحات: ' . ($request['customer_notes'] ?? '') . "\n"
                    . 'شرایط پیش‌فاکتور: ' . ($request['quote_terms'] ?? '');
                $order = $conn->prepare("INSERT INTO orders
                    (user_id,access_token_hash,product_id,quantity,total_price,customer_name,phone,address,notes,subtotal_amount,discount_amount,discount_code,payment_status,inventory_status,payment_expires_at,status,custom_order_request_id,created_at)
                    VALUES (?,?,NULL,?,?,?,?,?,?,?,0,NULL,'pending','not_required',NULL,'در حال بررسی',?,NOW())");
                if (!$order) throw new RuntimeException('ساخت سفارش ممکن نیست؛ مهاجرت تکمیلی را اجرا کنید.');
                $order->bind_param('isidssssdi', $userId, $accessHash, $qty, $total, $customerName, $phone, $address, $notes, $total, $id);
                if (!$order->execute()) throw new RuntimeException('ثبت سفارش ناموفق بود: ' . $order->error);
                $orderId = (int)$order->insert_id;
                $order->close();
                $line = $conn->prepare('INSERT INTO order_items (order_id,product_id,quantity,unit_price) VALUES (?,NULL,?,?)');
                if (!$line) throw new RuntimeException('ثبت ردیف سفارش ممکن نیست.');
                $line->bind_param('iid', $orderId, $qty, $unit);
                if (!$line->execute()) throw new RuntimeException('ثبت ردیف سفارش ناموفق بود.');
                $line->close();
                $key = hash('sha256', 'custom-order:' . $id . ':' . $orderId);
                $payment = $conn->prepare("INSERT INTO payment_transactions (order_id,idempotency_key,amount_toman,status) VALUES (?,?,?,'pending')");
                if (!$payment) throw new RuntimeException('ثبت سابقه پرداخت ممکن نیست.');
                $payment->bind_param('isd', $orderId, $key, $total);
                if (!$payment->execute()) throw new RuntimeException('ثبت سابقه پرداخت ناموفق بود.');
                $payment->close();
                $update = $conn->prepare("UPDATE custom_order_requests SET status='converted',converted_order_id=? WHERE id=? AND status='accepted' AND converted_order_id IS NULL");
                $update->bind_param('ii', $orderId, $id);
                if (!$update->execute() || $update->affected_rows !== 1) throw new RuntimeException('ثبت ارتباط سفارش با درخواست ناموفق بود.');
                $update->close();
                $contractLink = $conn->prepare("UPDATE custom_order_contracts SET order_id=? WHERE custom_order_request_id=? AND status='accepted'");
                if (!$contractLink) throw new RuntimeException('اتصال قرارداد به سفارش ممکن نشد.');
                $contractLink->bind_param('ii', $orderId, $id);
                if (!$contractLink->execute() || $contractLink->affected_rows < 1) throw new RuntimeException('ثبت ارتباط قرارداد با سفارش ناموفق بود.');
                $contractLink->close();
                $history = $conn->prepare("INSERT INTO order_status_history (order_id,event_type,old_value,new_value,note,changed_by) VALUES (?,'status',NULL,'در حال بررسی','ایجاد سفارش از پیش‌فاکتور ساخت اختصاصی',?)");
                if ($history) {
                    $actor = (int)($_SESSION['user_id'] ?? 0);
                    $history->bind_param('ii', $orderId, $actor);
                    if (!$history->execute()) throw new RuntimeException('ثبت تاریخچه سفارش ناموفق بود.');
                    $history->close();
                }
                $conn->commit();
                $message = 'پیش‌فاکتور به سفارش شماره #' . $orderId . ' تبدیل شد. سفارش در انتظار پرداخت است.';
            } catch (Throwable $e) {
                $conn->rollback();
                $message = $e instanceof RuntimeException ? $e->getMessage() : 'تبدیل پیش‌فاکتور انجام نشد.';
            }
        }
    }
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_quote'])) {
    if (!hash_equals($csrf, (string)($_POST['csrf_token'] ?? ''))) $message = 'درخواست معتبر نیست.';
    else {
        $id = filter_var($_POST['request_id'] ?? 0, FILTER_VALIDATE_INT);
        $priceRaw = trim((string)($_POST['quoted_price'] ?? ''));
        $daysRaw = trim((string)($_POST['estimated_days'] ?? ''));
        $terms = trim((string)($_POST['quote_terms'] ?? ''));
        $expires = trim((string)($_POST['quote_expires_at'] ?? ''));
        if (!$id || !is_numeric($priceRaw) || (float)$priceRaw <= 0 || (float)$priceRaw > 9999999999.99
            || ($daysRaw !== '' && (!ctype_digit($daysRaw) || (int)$daysRaw > 3650))
            || mb_strlen($terms) > 10000
            || ($expires !== '' && (function($value) { $dt = DateTime::createFromFormat('!Y-m-d\TH:i', $value); $errors = DateTime::getLastErrors(); return !$dt || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0)) || $dt->format('Y-m-d\TH:i') !== $value; })($expires))) {
            $message = 'اطلاعات پیش‌فاکتور معتبر نیست.';
        } else {
            $price = (float)$priceRaw; $days = $daysRaw === '' ? null : (int)$daysRaw;
            $expiry = $expires === '' ? null : str_replace('T',' ',$expires) . ':00';
            $stmt = $conn->prepare("UPDATE custom_order_requests SET quoted_price=?,estimated_days=?,quote_terms=?,quote_expires_at=?,status='quoted' WHERE id=? AND status IN ('submitted','quoted')");
            if ($stmt) {
                $stmt->bind_param('dissi', $price, $days, $terms, $expiry, $id);
                $ok = $stmt->execute();
                $message = $ok ? 'پیش‌فاکتور ذخیره شد.' : 'ذخیره پیش‌فاکتور انجام نشد.';
                $stmt->close();
            } else $message = 'جدول درخواست‌ها در پایگاه داده موجود نیست؛ ابتدا مهاجرت مرحله سوم را اجرا کنید.';
        }
    }
}
$rows = $conn->query("SELECT r.*,u.username,u.email FROM custom_order_requests r LEFT JOIN users u ON u.id=r.user_id ORDER BY r.id DESC");
?>
<!doctype html><html lang="fa" dir="rtl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>درخواست‌های ساخت اختصاصی | مدیریت</title>
<style>
*{box-sizing:border-box}body{margin:0;padding:14px;background:#dceeff;color:#263746;font:14px Tahoma;line-height:1.8}.wrap{max-width:1100px;margin:18px auto}.card{background:#ffe6f0;border:1px solid #efcada;border-radius:14px;padding:15px;margin-bottom:14px}h1{color:#75445b}.request-filter{display:flex;gap:10px;flex-wrap:wrap;background:#c8e2f8;border:1px solid #b7d5ef;border-radius:12px;padding:12px;margin:14px 0}.request-filter input,.request-filter select{flex:1;min-width:180px;padding:10px;border:1px solid #c8b3bf;border-radius:8px;font:inherit}.request-count{align-self:center;font-size:13px;color:#315879}.request[hidden]{display:none}
.request{background:#fff;border-radius:10px;padding:14px;margin:12px 0}.grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px}label{display:block;margin:5px 0}input,textarea{width:100%;padding:9px;border:1px solid #cbd7e2;border-radius:8px;font:inherit}textarea{min-height:75px}button,a{display:inline-block;padding:9px 14px;border:0;border-radius:8px;background:#315879;color:#fff;text-decoration:none;font:inherit;cursor:pointer;margin-top:8px}.muted{color:#647586;font-size:12px}@media(max-width:600px){.grid{grid-template-columns:1fr}}
</style></head><body><main class="wrap"><section class="card"><h1>درخواست‌های ساخت اختصاصی</h1><?php if($message!==''): ?><p><?=e($message)?></p><?php endif; ?><a href="dashboard.php">بازگشت به داشبورد</a></section>
<div class="request-filter"><input id="requestSearch" type="search" placeholder="جست‌وجوی شماره درخواست، مشتری، تلفن یا نوع محصول..." aria-label="جست‌وجوی درخواست‌ها"><select id="requestStatus"><option value="">همه وضعیت‌ها</option><option value="submitted">در انتظار بررسی</option><option value="quoted">پیش‌فاکتور صادرشده</option><option value="accepted">پذیرفته‌شده توسط مشتری</option><option value="rejected">ردشده توسط مشتری</option><option value="converted">تبدیل‌شده به سفارش</option></select><span id="requestCount" class="request-count" aria-live="polite"></span></div>
<?php if($rows): while($r=$rows->fetch_assoc()): ?><article class="request" data-request-status="<?=e($r['status'])?>"><h3><?=e($r['request_no'])?> — <?=e($r['product_type'])?></h3><p class="muted">حساب مشتری: <?=e($r['username'] ?? '')?> (<?=e($r['email'] ?? '')?>) | وضعیت: <?=e(customStatusFa($r['status']))?> | <?=e($r['created_at'])?></p>
<p>نام تحویل‌گیرنده: <?=e($r['customer_name'] ?? '—')?> | تماس: <?=e($r['customer_phone'] ?? '—')?></p><p>نشانی تحویل: <?=nl2br(e($r['customer_address'] ?? '—'))?></p>
<p>تعداد: <?= (int)$r['quantity'] ?> | ابعاد: <?=e($r['width_cm'] ?? '—')?> × <?=e($r['height_cm'] ?? '—')?> × <?=e($r['depth_cm'] ?? '—')?> سانتی‌متر</p>
<p>چوب: <?=e($r['wood_type'] ?? '—')?> | رنگ: <?=e($r['finish_color'] ?? '—')?> | نشیمن: <?=e($r['upholstery'] ?? '—')?></p><p><?=nl2br(e($r['customer_notes'] ?? ''))?></p>
<?php $fileList = $conn->prepare('SELECT id,original_name,file_size FROM custom_order_request_files WHERE request_id=? ORDER BY id'); if($fileList): $rid=(int)$r['id']; $fileList->bind_param('i',$rid); $fileList->execute(); $attached=$fileList->get_result(); if($attached->num_rows): ?><p><strong>فایل‌های طرح مشتری:</strong></p><ul><?php while($af=$attached->fetch_assoc()): ?><li><a href="custom_order_file.php?id=<?=(int)$af['id']?>"><?=e($af['original_name'])?></a> (<?=number_format(((int)$af['file_size'])/1024,1)?> KB)</li><?php endwhile; ?></ul><?php endif; $fileList->close(); endif; ?>
<?php if($r['status']==='accepted' && empty($r['converted_order_id'])): ?>
<p><a href="admin_contracts.php">صدور و مدیریت قرارداد</a></p>
<form method="post"><input type="hidden" name="csrf_token" value="<?=e($csrf)?>"><input type="hidden" name="request_id" value="<?=(int)$r['id']?>"><button type="submit" name="convert_order" value="1">تبدیل پیش‌فاکتور پذیرفته‌شده به سفارش</button></form>
<?php elseif(!empty($r['converted_order_id'])): ?><p><strong>سفارش نهایی: #<?=(int)$r['converted_order_id']?></strong> — <a href="order_detail.php?id=<?=(int)$r['converted_order_id']?>">مشاهده جزئیات سفارش</a> — <a href="admin_custom_production.php?id=<?=(int)$r['converted_order_id']?>">مدیریت مراحل ساخت</a></p>
<?php endif; ?>
<?php if(in_array($r['status'], ['submitted','quoted'], true)): ?><form method="post"><input type="hidden" name="csrf_token" value="<?=e($csrf)?>"><input type="hidden" name="request_id" value="<?=(int)$r['id']?>">
<div class="grid"><div><label>قیمت پیشنهادی (ریال)</label><input type="number" name="quoted_price" min="1" step="1" value="<?=e($r['quoted_price'] ?? '')?>" required></div>
<div><label>زمان تقریبی ساخت (روز)</label><input type="number" name="estimated_days" min="1" max="3650" value="<?=e($r['estimated_days'] ?? '')?>"></div>
<div><label>اعتبار پیش‌فاکتور تا</label><input type="datetime-local" name="quote_expires_at" value="<?= $r['quote_expires_at'] ? e(date('Y-m-d\TH:i',strtotime($r['quote_expires_at']))) : '' ?>"></div>
<div><label>شرایط و توضیحات</label><textarea name="quote_terms"><?=e($r['quote_terms'] ?? '')?></textarea></div></div>
<button type="submit" name="save_quote" value="1">ذخیره و ارسال پیش‌فاکتور به مشتری</button></form><?php else: ?><p class="muted">این درخواست توسط مشتری تعیین‌تکلیف شده و امکان تغییر پیش‌فاکتور بسته است.</p><?php endif; ?></article><?php endwhile; else: ?><section class="card">هنوز درخواستی ثبت نشده است.<?php if(!$rows): ?> ابتدا مهاجرت پایگاه داده را اجرا کنید.<?php endif; ?></section><?php endif; ?>
</main><script>
(function(){
 const search=document.getElementById('requestSearch');
 const status=document.getElementById('requestStatus');
 const count=document.getElementById('requestCount');
 const cards=Array.from(document.querySelectorAll('.request[data-request-status]'));
 function apply(){
  const q=search.value.trim().toLocaleLowerCase();
  let visible=0;
  cards.forEach(function(card){
   const textMatch=!q||card.textContent.toLocaleLowerCase().includes(q);
   const statusMatch=!status.value||card.dataset.requestStatus===status.value;
   const show=textMatch&&statusMatch;
   card.hidden=!show;
   if(show) visible++;
  });
  count.textContent=visible+' درخواست از '+cards.length+' درخواست';
 }
 search.addEventListener('input',apply);
 status.addEventListener('change',apply);
 apply();
})();
</script><script src="assets/js/site-locale.js?v=1"></script>
</body></html>
