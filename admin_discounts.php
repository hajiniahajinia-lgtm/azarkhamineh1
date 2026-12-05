<?php
session_start();
require_once __DIR__ . '/db.php';
if (($_SESSION['role'] ?? '') !== 'admin') { header('Location: login.php'); exit; }
if (empty($_SESSION['discount_csrf'])) $_SESSION['discount_csrf'] = bin2hex(random_bytes(32));
$csrf = $_SESSION['discount_csrf'];
$message = '';
$error = false;
function e($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['create_discount'])) {
    if (!hash_equals($csrf, (string)($_POST['csrf_token'] ?? ''))) {
        $message = 'درخواست نامعتبر است؛ صفحه را تازه‌سازی کنید.'; $error = true;
    } else {
        $code = strtoupper(trim((string)($_POST['code'] ?? '')));
        $type = (string)($_POST['discount_type'] ?? '');
        $valueRaw = trim((string)($_POST['discount_value'] ?? ''));
        $minRaw = trim((string)($_POST['min_subtotal'] ?? '0'));
        $maxRaw = trim((string)($_POST['max_discount'] ?? ''));
        $limitRaw = trim((string)($_POST['usage_limit'] ?? ''));
        $perUserRaw = trim((string)($_POST['per_user_limit'] ?? ''));
        $starts = trim((string)($_POST['starts_at'] ?? ''));
        $expires = trim((string)($_POST['expires_at'] ?? ''));
        $active = isset($_POST['is_active']) ? 1 : 0;
        $numberPattern = '/^\d{1,13}(\.\d{1,2})?$/';
        $validCode = (bool)preg_match('/^[A-Z0-9_-]{3,50}$/', $code);
        $validValue = preg_match($numberPattern, $valueRaw) && (float)$valueRaw > 0;
        $validMin = preg_match($numberPattern, $minRaw);
        $validMax = ($maxRaw === '' || preg_match($numberPattern, $maxRaw));
        $validLimits = ($limitRaw === '' || ctype_digit($limitRaw)) && ($perUserRaw === '' || ctype_digit($perUserRaw));
        $validDates = ($starts === '' || DateTime::createFromFormat('Y-m-d\TH:i', $starts) !== false)
                   && ($expires === '' || DateTime::createFromFormat('Y-m-d\TH:i', $expires) !== false)
                   && ($starts === '' || $expires === '' || strtotime($expires) > strtotime($starts));
        if (!$validCode || !in_array($type, ['percent','fixed'], true) || !$validValue || !$validMin || !$validMax || !$validLimits || !$validDates
            || ($type === 'percent' && (float)$valueRaw > 100)) {
            $message = 'اطلاعات کد تخفیف معتبر نیست. درصد باید حداکثر ۱۰۰ باشد.'; $error = true;
        } else {
            $value = (float)$valueRaw; $minimum = (float)$minRaw;
            $maximum = $maxRaw === '' ? null : (float)$maxRaw;
            $usageLimit = $limitRaw === '' ? null : (int)$limitRaw;
            $perUserLimit = $perUserRaw === '' ? null : (int)$perUserRaw;
            $startsAt = $starts === '' ? null : str_replace('T', ' ', $starts) . ':00';
            $expiresAt = $expires === '' ? null : str_replace('T', ' ', $expires) . ':00';
            $createdBy = (int)($_SESSION['user_id'] ?? 0);
            $stmt = $conn->prepare('INSERT INTO discount_codes (code,discount_type,discount_value,min_subtotal,max_discount,usage_limit,per_user_limit,starts_at,expires_at,is_active,created_by) VALUES (?,?,?,?,?,?,?,?,?,?,?)');
            if (!$stmt) {
                $message = 'جدول تخفیف آماده نیست؛ ابتدا فایل مهاجرت پایگاه داده را اجرا کنید.'; $error = true;
            } else {
                $stmt->bind_param('ssdddiissii', $code, $type, $value, $minimum, $maximum, $usageLimit, $perUserLimit, $startsAt, $expiresAt, $active, $createdBy);
                $ok = $stmt->execute();
                if ($ok) $message = 'کد تخفیف با موفقیت ایجاد شد.';
                else { $message = $stmt->errno === 1062 ? 'این کد تخفیف قبلاً ثبت شده است.' : 'ثبت کد تخفیف انجام نشد.'; $error = true; }
                $stmt->close();
            }
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['toggle_discount'])) {
    if (!hash_equals($csrf, (string)($_POST['csrf_token'] ?? ''))) {
        $message = 'درخواست نامعتبر است.'; $error = true;
    } else {
        $id = filter_var($_POST['discount_id'] ?? null, FILTER_VALIDATE_INT);
        $active = (int)($_POST['active'] ?? -1);
        if ($id && in_array($active, [0,1], true)) {
            $stmt = $conn->prepare('UPDATE discount_codes SET is_active=? WHERE id=?');
            $stmt->bind_param('ii', $active, $id);
            if ($stmt->execute()) $message = 'وضعیت کد تخفیف تغییر کرد.';
            else { $message = 'تغییر وضعیت انجام نشد.'; $error = true; }
            $stmt->close();
        }
    }
}

$list = $conn->query('SELECT d.*, (SELECT COUNT(*) FROM discount_redemptions r WHERE r.discount_code_id=d.id AND r.status IN (\'reserved\',\'consumed\')) AS used_count FROM discount_codes d ORDER BY d.id DESC');
if (!$list) { http_response_code(500); exit('جدول تخفیف آماده نیست؛ ابتدا مهاجرت پایگاه داده را اجرا کنید.'); }
?>
<!doctype html><html lang="fa" dir="rtl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>مدیریت تخفیف‌ها | آذر خمینه</title>
<style>
*{box-sizing:border-box}body{margin:0;padding:14px;background:#dceeff;color:#26384a;font:14px Tahoma;line-height:1.8}.wrap{max-width:1050px;margin:18px auto}.box{background:#ffe6f0;border:1px solid #e7cbd7;border-radius:13px;padding:17px;margin-bottom:15px}h2,h3{color:#75445b;margin-top:0}.grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px}.field label{display:block;font-size:13px}.field input,.field select{width:100%;padding:10px;border:1px solid #d5b8c7;border-radius:8px;background:#fff;font:inherit}.wide{grid-column:1/-1}button,a{display:inline-block;padding:9px 13px;border:0;border-radius:8px;background:#527fa4;color:white;text-decoration:none;font:inherit;cursor:pointer}.notice{padding:10px;border-radius:8px;background:#e5f5e8;color:#205b31}.notice.err{background:#ffe2e2;color:#8b2020}.table-wrap{overflow-x:auto}table{width:100%;min-width:750px;border-collapse:collapse;background:#fff8fb}td,th{padding:9px;border-bottom:1px solid #ead7df;text-align:center}th{background:#e9bcd0;color:#56394a}.inline{display:inline-flex;gap:5px;align-items:center}@media(max-width:600px){.grid{grid-template-columns:1fr}.wide{grid-column:auto}.box{padding:12px}}
</style></head><body><main class="wrap">
<div class="box"><a href="dashboard.php">بازگشت به داشبورد</a><h2>مدیریت کدهای تخفیف</h2><p>مبالغ بر اساس تومان هستند. کدهای فعال در زمان ثبت سفارش، با کنترل اعتبار، حداقل خرید و سقف مصرف بررسی و رزرو می‌شوند؛ مصرف نهایی پس از تأیید پرداخت انجام خواهد شد.</p></div>
<?php if($message!==''):?><div class="box notice <?=$error?'err':''?>"><?=e($message)?></div><?php endif;?>
<div class="box"><h3>ایجاد کد تخفیف</h3><form method="post"><input type="hidden" name="csrf_token" value="<?=e($csrf)?>"><div class="grid">
<div class="field"><label>کد تخفیف (حروف انگلیسی و عدد)</label><input name="code" maxlength="50" pattern="[A-Za-z0-9_-]{3,50}" required></div>
<div class="field"><label>نوع تخفیف</label><select name="discount_type"><option value="percent">درصدی</option><option value="fixed">مبلغ ثابت (تومان)</option></select></div>
<div class="field"><label>مقدار تخفیف</label><input name="discount_value" type="number" min="0.01" step="0.01" required></div>
<div class="field"><label>حداقل مبلغ کالا (تومان)</label><input name="min_subtotal" type="number" min="0" step="0.01" value="0"></div>
<div class="field"><label>سقف تخفیف (اختیاری، تومان)</label><input name="max_discount" type="number" min="0.01" step="0.01"></div>
<div class="field"><label>حداکثر دفعات استفاده (خالی = نامحدود)</label><input name="usage_limit" type="number" min="1"></div>
<div class="field"><label>سقف استفاده برای هر مشتری (خالی = نامحدود)</label><input name="per_user_limit" type="number" min="1"></div>
<div class="field"><label>شروع اعتبار</label><input name="starts_at" type="datetime-local"></div>
<div class="field"><label>پایان اعتبار</label><input name="expires_at" type="datetime-local"></div>
<div class="field"><label><input type="checkbox" name="is_active" checked style="width:auto"> فعال باشد</label></div>
<div class="field wide"><button name="create_discount" value="1">ثبت کد تخفیف</button></div>
</div></form></div>
<div class="box"><h3>کدهای ثبت‌شده</h3><div class="table-wrap"><table><tr><th>کد</th><th>نوع</th><th>مقدار</th><th>حداقل خرید</th><th>مصرف</th><th>وضعیت</th><th>عملیات</th></tr>
<?php while($d=$list->fetch_assoc()):?><tr><td><?=e($d['code'])?></td><td><?=$d['discount_type']==='percent'?'درصدی':'مبلغ ثابت'?></td><td><?=number_format((float)$d['discount_value'])?> <?=$d['discount_type']==='percent'?'٪':'تومان'?></td><td><?=number_format((float)$d['min_subtotal'])?> تومان</td><td><?=(int)$d['used_count']?> / <?=$d['usage_limit']===null?'∞':(int)$d['usage_limit']?></td><td><?=$d['is_active']?'فعال':'غیرفعال'?></td><td><form method="post" class="inline"><input type="hidden" name="csrf_token" value="<?=e($csrf)?>"><input type="hidden" name="discount_id" value="<?=(int)$d['id']?>"><input type="hidden" name="active" value="<?=$d['is_active']?0:1?>"><button name="toggle_discount" value="1"><?=$d['is_active']?'غیرفعال‌کردن':'فعال‌کردن'?></button></form></td></tr><?php endwhile;?></table></div></div>
</main><script src="assets/js/site-locale.js?v=1"></script>
</body></html>
