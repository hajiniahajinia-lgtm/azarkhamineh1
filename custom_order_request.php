<?php
session_start();
header('Referrer-Policy: no-referrer');
header('Cache-Control: no-store, private');
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/customer_access.php';
$userId = !empty($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null;
$accessToken = guestAccessTokenFromRequest();
$accessHash = $accessToken !== '' ? guestAccessTokenHash($accessToken) : '';
$useGuestToken = $accessHash !== '';
if (empty($_SESSION['custom_request_csrf'])) $_SESSION['custom_request_csrf'] = bin2hex(random_bytes(32));
$csrf = $_SESSION['custom_request_csrf'];
$message = '';
function e($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
function customTextLength($value): int {
    $value = (string)$value;
    if (function_exists('mb_strlen')) return mb_strlen($value, 'UTF-8');
    $count = preg_match_all('/./us', $value);
    return $count === false ? strlen($value) : $count;
}
function customTextSlice($value, int $start, int $length): string {
    $value = (string)$value;
    if (function_exists('mb_substr')) return mb_substr($value, $start, $length, 'UTF-8');
    $chars = preg_split('//u', $value, -1, PREG_SPLIT_NO_EMPTY);
    if ($chars === false) return substr($value, $start, $length);
    return implode('', array_slice($chars, $start, $length));
}
function customStatusFa($status) {
    $labels = ['submitted'=>'ثبت‌شده و در انتظار بررسی','quoted'=>'پیش‌فاکتور صادر شده','accepted'=>'پیش‌فاکتور پذیرفته شده','rejected'=>'پیش‌فاکتور رد شده','converted'=>'به سفارش قطعی تبدیل شده'];
    return $labels[$status] ?? 'در حال بررسی';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_request'])) {
    if (!hash_equals($csrf, (string)($_POST['csrf_token'] ?? ''))) {
        $message = 'درخواست معتبر نیست؛ صفحه را تازه‌سازی کنید.';
    } else {
        $type = trim((string)($_POST['product_type'] ?? ''));
        $width = trim((string)($_POST['width_cm'] ?? ''));
        $height = trim((string)($_POST['height_cm'] ?? ''));
        $depth = trim((string)($_POST['depth_cm'] ?? ''));
        $wood = trim((string)($_POST['wood_type'] ?? ''));
        $finish = trim((string)($_POST['finish_color'] ?? ''));
        $upholstery = trim((string)($_POST['upholstery'] ?? ''));
        $quantity = filter_var($_POST['quantity'] ?? 1, FILTER_VALIDATE_INT);
        $notes = trim((string)($_POST['customer_notes'] ?? ''));
        $customerName = trim((string)($_POST['customer_name'] ?? ''));
        $customerPhone = trim((string)($_POST['customer_phone'] ?? ''));
        $customerAddress = trim((string)($_POST['customer_address'] ?? ''));
        $validDim = static function($v) { return $v === '' || (is_numeric($v) && (float)$v > 0 && (float)$v <= 10000); };
        $uploadCandidates = [];
        $uploadError = '';
        if (isset($_FILES['design_files']) && is_array($_FILES['design_files']['name'] ?? null)) {
            $fileCount = count($_FILES['design_files']['name']);
            if ($fileCount > 4) $uploadError = 'حداکثر ۴ فایل می‌توانید بارگذاری کنید.';
            $finfo = function_exists('finfo_open') ? finfo_open(FILEINFO_MIME_TYPE) : false;
            if (!$finfo && $fileCount > 0) $uploadError = 'بررسی امن نوع فایل در این سرور در دسترس نیست.';
            for ($i = 0; $i < min($fileCount, 4) && $uploadError === ''; $i++) {
                $err = (int)($_FILES['design_files']['error'][$i] ?? UPLOAD_ERR_NO_FILE);
                if ($err === UPLOAD_ERR_NO_FILE) continue;
                if ($err !== UPLOAD_ERR_OK) { $uploadError = 'بارگذاری یکی از فایل‌ها ناموفق بود.'; break; }
                $tmp = (string)($_FILES['design_files']['tmp_name'][$i] ?? '');
                $size = (int)($_FILES['design_files']['size'][$i] ?? 0);
                if ($size < 1 || $size > 5 * 1024 * 1024 || !is_uploaded_file($tmp)) { $uploadError = 'هر فایل باید حداکثر ۵ مگابایت باشد.'; break; }
                $mime = finfo_file($finfo, $tmp);
                $allowed = ['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp','application/pdf'=>'pdf'];
                if (!isset($allowed[$mime])) { $uploadError = 'فقط تصویر JPG، PNG، WebP یا فایل PDF مجاز است.'; break; }
                $original = basename((string)$_FILES['design_files']['name'][$i]);
                $uploadCandidates[] = ['tmp'=>$tmp,'size'=>$size,'mime'=>$mime,'ext'=>$allowed[$mime],'original'=>$original];
            }
            if ($finfo) finfo_close($finfo);
        }
        if ($type === '' || customTextLength($type) > 120 || !$quantity || $quantity < 1 || $quantity > 10000
            || !$validDim($width) || !$validDim($height) || !$validDim($depth)
            || customTextLength($notes) > 10000 || $customerName === '' || customTextLength($customerName) > 255
            || !preg_match('/^[0-9+() -]{7,30}$/', $customerPhone) || customTextLength($customerAddress) < 5 || customTextLength($customerAddress) > 3000
            || $uploadError !== '') {
            $message = $uploadError !== '' ? $uploadError : 'لطفاً نوع محصول، تعداد و ابعاد را به‌درستی وارد کنید.';
        } else {
            $requestNo = 'AK-' . date('ymd') . '-' . strtoupper(bin2hex(random_bytes(4)));
            $newGuestToken = $userId === null ? guestAccessCreateToken() : '';
            $newGuestHash = $newGuestToken !== '' ? guestAccessTokenHash($newGuestToken) : null;
            $stmt = $conn->prepare("INSERT INTO custom_order_requests (request_no,user_id,access_token_hash,product_type,width_cm,height_cm,depth_cm,wood_type,finish_color,upholstery,quantity,customer_notes,customer_name,customer_phone,customer_address,status) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,'submitted')");
            if (!$stmt) {
                $message = 'زیرساخت درخواست هنوز آماده نیست یا پایگاه داده در دسترس نیست.';
            } else {
                $w = $width === '' ? null : (float)$width;
                $h = $height === '' ? null : (float)$height;
                $d = $depth === '' ? null : (float)$depth;
                $stmt->bind_param('sissdddsssissss', $requestNo, $userId, $newGuestHash, $type, $w, $h, $d, $wood, $finish, $upholstery, $quantity, $notes, $customerName, $customerPhone, $customerAddress);
                $movedFiles = [];
                if ($stmt->execute()) {
                    $requestId = (int)$stmt->insert_id;
                    $storageDir = __DIR__ . '/private_custom_order_files';
                    $ok = true;
                    if ($uploadCandidates && !is_dir($storageDir) && !mkdir($storageDir, 0750, true)) $ok = false;
                    $fileStmt = $conn->prepare('INSERT INTO custom_order_request_files (request_id,stored_name,original_name,mime_type,file_size) VALUES (?,?,?,?,?)');
                    if ($uploadCandidates && !$fileStmt) $ok = false;
                    foreach ($uploadCandidates as $candidate) {
                        if (!$ok) break;
                        $stored = bin2hex(random_bytes(24)) . '.' . $candidate['ext'];
                        $destination = $storageDir . '/' . $stored;
                        if (!move_uploaded_file($candidate['tmp'], $destination)) { $ok = false; break; }
                        $movedFiles[] = $destination;
                        $original = customTextSlice($candidate['original'], 0, 190);
                        $mime = $candidate['mime']; $size = $candidate['size'];
                        $fileStmt->bind_param('isssi', $requestId, $stored, $original, $mime, $size);
                        if (!$fileStmt->execute()) { $ok = false; break; }
                    }
                    if (isset($fileStmt) && $fileStmt) $fileStmt->close();
                    if ($ok) {
                        if ($newGuestToken !== '') {
                            $accessToken = $newGuestToken;
                            $accessHash = $newGuestHash;
                            $guestRequestLink = guestAccessLink('custom_order_request.php', $requestId, $newGuestToken);
                            $message = 'درخواست شما با شماره ' . $requestNo . ' ثبت شد. لینک اختصاصی پیگیری و مشاهده پیش‌فاکتور را نگه دارید.';
                        } else $message = 'درخواست شما با شماره ' . $requestNo . ' ثبت شد. پس از بررسی، پیش‌فاکتور در همین بخش نمایش داده می‌شود.';
                    }
                    else {
                        foreach ($movedFiles as $path) if (is_file($path)) @unlink($path);
                        $conn->query('DELETE FROM custom_order_requests WHERE id=' . $requestId);
                        $message = 'ثبت درخواست یا فایل‌های پیوست انجام نشد؛ لطفاً دوباره تلاش کنید.';
                    }
                } else $message = 'ثبت درخواست انجام نشد. لطفاً دوباره تلاش کنید.';
                $stmt->close();
            }
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['quote_decision'])) {
    if (!hash_equals($csrf, (string)($_POST['csrf_token'] ?? ''))) {
        $message = 'درخواست معتبر نیست؛ صفحه را تازه‌سازی کنید.';
    } else {
        $requestId = filter_var($_POST['request_id'] ?? 0, FILTER_VALIDATE_INT);
        $decision = (string)($_POST['quote_decision'] ?? '');
        if (!$requestId || !in_array($decision, ['accepted', 'rejected'], true)) {
            $message = 'اطلاعات تصمیم‌گیری معتبر نیست.';
        } else {
            $newStatus = $decision === 'accepted' ? 'accepted' : 'rejected';
            if ($userId !== null && !$useGuestToken) {
                $stmt = $conn->prepare("UPDATE custom_order_requests SET customer_decision=?,customer_decision_at=NOW(),status=? WHERE id=? AND user_id=? AND status='quoted' AND (quote_expires_at IS NULL OR quote_expires_at>NOW())");
            } else {
                $stmt = $conn->prepare("UPDATE custom_order_requests SET customer_decision=?,customer_decision_at=NOW(),status=? WHERE id=? AND user_id IS NULL AND access_token_hash=? AND status='quoted' AND (quote_expires_at IS NULL OR quote_expires_at>NOW())");
            }
            if (!$stmt) {
                $message = 'ثبت تصمیم در حال حاضر امکان‌پذیر نیست.';
            } else {
                if ($userId !== null && !$useGuestToken) $stmt->bind_param('ssii', $decision, $newStatus, $requestId, $userId);
                else $stmt->bind_param('ssis', $decision, $newStatus, $requestId, $accessHash);
                if ($stmt->execute() && $stmt->affected_rows === 1) {
                    $message = $decision === 'accepted'
                        ? 'پیش‌فاکتور را پذیرفتید. برای نهایی‌سازی سفارش، جزئیات اجرایی در مرحله بعد بررسی می‌شود.'
                        : 'پیش‌فاکتور رد شد.';
                } else {
                    $message = 'این پیش‌فاکتور منقضی شده، قبلاً تعیین‌تکلیف شده یا متعلق به حساب شما نیست.';
                }
                $stmt->close();
            }
        }
    }
}

if ($userId !== null && !$useGuestToken) $list = $conn->prepare('SELECT * FROM custom_order_requests WHERE user_id=? ORDER BY id DESC');
elseif ($accessHash !== '') $list = $conn->prepare('SELECT * FROM custom_order_requests WHERE user_id IS NULL AND access_token_hash=? ORDER BY id DESC');
else $list = false;
$requests = false;
if ($list) { if ($userId !== null && !$useGuestToken) $list->bind_param('i', $userId); else $list->bind_param('s', $accessHash); if ($list->execute()) $requests = $list->get_result(); }
?>
<!doctype html><html lang="fa" dir="rtl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>درخواست ساخت اختصاصی | آذر خمینه</title>
<style>
*{box-sizing:border-box}body{margin:0;padding:16px;background:#dceeff;color:#263746;font:15px Tahoma,Arial;line-height:1.9}.wrap{max-width:850px;margin:18px auto}.card{background:#ffe6f0;border:1px solid #efcada;border-radius:15px;padding:18px;margin-bottom:16px}h1,h2{color:#75445b;margin-top:0}.grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px}label{display:block;font-size:13px;margin-bottom:4px}input,textarea{width:100%;padding:11px;border:1px solid #c8d5df;border-radius:8px;font:inherit;background:white}textarea{min-height:100px}button,a.btn{display:inline-block;background:#315879;color:white;border:0;border-radius:8px;padding:10px 16px;text-decoration:none;font:inherit;cursor:pointer;margin-top:12px}.notice{background:#fff;padding:10px;border-radius:8px;margin-bottom:12px}.request{background:#fff;border-radius:10px;padding:12px;margin:10px 0}.muted{color:#647586;font-size:13px}@media(max-width:600px){.grid{grid-template-columns:1fr}body{padding:9px}.card{padding:13px}}
</style></head><body><main class="wrap">
<section class="card"><h1>درخواست ساخت اختصاصی</h1><p>مشخصات دلخواه محصول را ثبت کنید. پس از بررسی، قیمت و زمان تقریبی ساخت به‌صورت پیش‌فاکتور اعلام می‌شود. ثبت درخواست به‌معنای سفارش قطعی یا پرداخت نیست.</p>
<?php if($message!==''): ?><div class="notice"><?=e($message)?><?php if(!empty($guestRequestLink)): ?><p><a href="<?=e($guestRequestLink)?>">باز کردن صفحه اختصاصی درخواست</a></p><?php endif; ?></div><?php endif; ?>
<form method="post" enctype="multipart/form-data">
<input type="hidden" name="csrf_token" value="<?=e($csrf)?>">
<div class="grid">
<div><label>نام و نام خانوادگی *</label><input name="customer_name" maxlength="255" required></div>
<div><label>شماره تماس *</label><input name="customer_phone" type="tel" maxlength="30" required></div>
<div style="grid-column:1/-1"><label>نشانی تحویل *</label><textarea name="customer_address" maxlength="3000" required></textarea></div>
<div><label>نوع محصول *</label><input name="product_type" maxlength="120" required placeholder="مثلاً صندلی خمکاری گردو"></div>
<div><label>تعداد *</label><input type="number" name="quantity" min="1" max="10000" value="1" required></div>
<div><label>عرض (سانتی‌متر)</label><input type="number" step="0.01" min="0.01" name="width_cm"></div>
<div><label>ارتفاع (سانتی‌متر)</label><input type="number" step="0.01" min="0.01" name="height_cm"></div>
<div><label>عمق (سانتی‌متر)</label><input type="number" step="0.01" min="0.01" name="depth_cm"></div>
<div><label>نوع چوب</label><input name="wood_type" maxlength="120" placeholder="راش، گردو و ..."></div>
<div><label>رنگ یا پوشش نهایی</label><input name="finish_color" maxlength="120"></div>
<div><label>پارچه یا نوع نشیمن</label><input name="upholstery" maxlength="160"></div>
</div>
<p><label>تصویر یا فایل طرح (حداکثر ۴ فایل، هرکدام ۵ مگابایت؛ JPG، PNG، WebP یا PDF)</label><input type="file" name="design_files[]" accept=".jpg,.jpeg,.png,.webp,.pdf,image/jpeg,image/png,image/webp,application/pdf" multiple></p>
<p><label>توضیحات و جزئیات بیشتر</label><textarea name="customer_notes" maxlength="10000" placeholder="طرح، کاربرد، ویژگی‌ها و خواسته‌های خاص..."></textarea></p>
<button type="submit" name="submit_request" value="1">ثبت درخواست برای بررسی</button>
</form></section>
<section class="card"><h2>درخواست‌های قبلی و پیش‌فاکتورها</h2>
<?php if($requests && $requests->num_rows): while($r=$requests->fetch_assoc()): ?>
<div class="request"><strong><?=e($r['request_no'])?> — <?=e($r['product_type'])?></strong><p class="muted">تعداد: <?= (int)$r['quantity'] ?> | وضعیت: <?=e(customStatusFa($r['status']))?> | ثبت: <?=e($r['created_at'])?></p>
<?php $contractLookup=$conn->prepare('SELECT id,contract_no,status FROM custom_order_contracts WHERE custom_order_request_id=? ORDER BY id DESC LIMIT 1'); if($contractLookup): $contractRequestId=(int)$r['id']; $contractLookup->bind_param('i',$contractRequestId); $contractLookup->execute(); $customerContract=$contractLookup->get_result()->fetch_assoc(); $contractLookup->close(); if($customerContract): ?><p><strong>قرارداد <?=e($customerContract['contract_no'])?>:</strong> <a href="contract.php?id=<?=(int)$customerContract['id']?><?= $accessToken!=='' ? '&amp;access='.e($accessToken) : '' ?>">مشاهده و تصمیم‌گیری درباره قرارداد</a></p><?php endif; endif; ?>
<?php $fileList = $conn->prepare('SELECT id,original_name,file_size FROM custom_order_request_files WHERE request_id=? ORDER BY id'); if($fileList): $rid=(int)$r['id']; $fileList->bind_param('i',$rid); $fileList->execute(); $attached=$fileList->get_result(); if($attached->num_rows): ?><p><strong>فایل‌های پیوست:</strong></p><ul><?php while($af=$attached->fetch_assoc()): ?><li><a href="custom_order_file.php?id=<?=(int)$af['id']?><?= $accessToken!=='' ? '&amp;access='.e($accessToken) : '' ?>"><?=e($af['original_name'])?></a> (<?=number_format(((int)$af['file_size'])/1024,1)?> KB)</li><?php endwhile; ?></ul><?php endif; $fileList->close(); endif; ?><?php if(!empty($r['converted_order_id'])): ?><p><strong>شماره سفارش قطعی: #<?=(int)$r['converted_order_id']?></strong> — <a href="order_tracking.php?id=<?=(int)$r['converted_order_id']?><?= $accessToken!=='' ? '&amp;access='.e($accessToken) : '' ?>">پیگیری سفارش</a></p><?php endif; ?>
<?php if($r['quoted_price']!==null): ?><p><strong>مبلغ پیش‌فاکتور: <?=number_format((float)$r['quoted_price'])?> ریال</strong></p><p>زمان تقریبی ساخت: <?= $r['estimated_days']!==null ? (int)$r['estimated_days'].' روز' : 'اعلام نشده' ?></p><p><?=nl2br(e($r['quote_terms'] ?? ''))?></p><?php if($r['quote_expires_at']): ?><p class="muted">اعتبار تا: <?=e($r['quote_expires_at'])?></p><?php endif; ?>
<?php if($r['status']==='quoted' && (!$r['quote_expires_at'] || strtotime($r['quote_expires_at']) > time())): ?>
<form method="post" style="display:flex;gap:8px;flex-wrap:wrap"><input type="hidden" name="csrf_token" value="<?=e($csrf)?>"><input type="hidden" name="request_id" value="<?=(int)$r['id']?>"><input type="hidden" name="access" value="<?=e($accessToken)?>"><button type="submit" name="quote_decision" value="accepted">پذیرش پیش‌فاکتور</button><button type="submit" name="quote_decision" value="rejected" style="background:#8a4055">رد پیش‌فاکتور</button></form>
<?php elseif($r['status']==='quoted' && $r['quote_expires_at'] && strtotime($r['quote_expires_at']) <= time()): ?><p class="muted">مهلت این پیش‌فاکتور به پایان رسیده است.</p><?php endif; ?><?php endif; ?>
</div><?php endwhile; else: ?><p>هنوز درخواستی ثبت نکرده‌اید.</p><?php endif; ?>
</section><p><?php if($userId!==null): ?><a class="btn" href="profile.php">بازگشت به پروفایل</a><?php else: ?><a class="btn" href="index.php">بازگشت به فروشگاه</a><?php endif; ?> <a class="btn" href="index.php">فروشگاه</a></p></main><script src="assets/js/site-locale.js?v=1"></script>
</body></html>
