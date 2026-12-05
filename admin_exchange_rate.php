<?php
session_start();
require_once __DIR__ . '/db.php';
if (($_SESSION['role'] ?? '') !== 'admin') { header('Location: login.php'); exit; }
if (empty($_SESSION['exchange_rate_csrf'])) $_SESSION['exchange_rate_csrf'] = bin2hex(random_bytes(32));
$csrf = $_SESSION['exchange_rate_csrf'];
function e($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
function irr($v) { return number_format((float)$v, 0, '.', ',') . ' ریال'; }

$settings = $conn->query('SELECT rate_irr_per_usd, updated_at FROM exchange_rate_settings WHERE id=1');
if (!$settings || !$settings->num_rows) {
    http_response_code(503);
    exit('تنظیمات نرخ ارز پیدا نشد. ابتدا فایل مهاجرت نرخ ارز را در phpMyAdmin اجرا کنید.');
}
$current = $settings->fetch_assoc();
$currentRate = (int)$current['rate_irr_per_usd'];
$message = ''; $error = ''; $previewRate = $currentRate;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($csrf, (string)($_POST['csrf_token'] ?? ''))) {
        $error = 'درخواست معتبر نیست؛ صفحه را تازه‌سازی کنید.';
    } else {
        $raw = trim((string)($_POST['new_rate'] ?? ''));
        if (!preg_match('/^[0-9]{1,13}$/', $raw) || (int)$raw < 1) {
            $error = 'نرخ دلار باید عدد صحیح و بزرگ‌تر از صفر، بر حسب ریال باشد.';
        } else {
            $previewRate = (int)$raw;
            if (($_POST['action'] ?? '') === 'apply') {
                try {
                    $conn->begin_transaction();
                    $lock = $conn->query('SELECT rate_irr_per_usd FROM exchange_rate_settings WHERE id=1 FOR UPDATE');
                    if (!$lock || !$lock->num_rows) throw new RuntimeException('تنظیم نرخ ارز در دسترس نیست.');
                    $oldRate = (int)$lock->fetch_assoc()['rate_irr_per_usd'];
                    $newRate = $previewRate;
                    $actor = (int)($_SESSION['user_id'] ?? 0);
                    $save = $conn->prepare('UPDATE exchange_rate_settings SET rate_irr_per_usd=?, updated_by=? WHERE id=1');
                    $save->bind_param('ii', $newRate, $actor);
                    if (!$save->execute()) throw new RuntimeException('ذخیره نرخ جدید انجام نشد.');
                    $history = $conn->prepare('INSERT INTO exchange_rate_history (old_rate_irr_per_usd,new_rate_irr_per_usd,changed_by) VALUES (?,?,?)');
                    $history->bind_param('iii', $oldRate, $newRate, $actor);
                    if (!$history->execute()) throw new RuntimeException('ثبت تاریخچه نرخ ارز انجام نشد.');
                    $update = $conn->prepare('UPDATE products SET price=((base_price_irr * ?) / NULLIF(base_price_rate_irr_per_usd,0)) WHERE base_price_irr IS NOT NULL AND base_price_rate_irr_per_usd IS NOT NULL');
                    $update->bind_param('i', $newRate);
                    if (!$update->execute()) throw new RuntimeException('به‌روزرسانی قیمت محصولات انجام نشد.');
                    $changed = $update->affected_rows;
                    $conn->commit();
                    $currentRate = $newRate;
                    $previewRate = $newRate;
                    $message = 'نرخ جدید ثبت شد و قیمت ' . number_format($changed) . ' محصول دارای قیمت پایه ریالی به‌روزرسانی شد. سفارش‌ها و قراردادهای قبلی تغییر نکردند.';
                } catch (Throwable $ex) {
                    $conn->rollback();
                    $error = $ex instanceof RuntimeException ? $ex->getMessage() : 'ثبت نرخ جدید ناموفق بود.';
                    error_log('exchange rate update: ' . $ex->getMessage());
                }
            }
        }
    }
}
$products = $conn->query('SELECT id,sku,name,base_price_irr,base_price_rate_irr_per_usd,price FROM products ORDER BY name ASC');
$totalProducts = 0; $linkedProducts = 0; $productRows = [];
if ($products) while ($p = $products->fetch_assoc()) {
    $totalProducts++;
    if ($p['base_price_irr'] !== null && $p['base_price_rate_irr_per_usd'] !== null) $linkedProducts++;
    $productRows[] = $p;
}
$history = $conn->query('SELECT old_rate_irr_per_usd,new_rate_irr_per_usd,created_at FROM exchange_rate_history ORDER BY id DESC LIMIT 8');
?>
<!doctype html>
<html lang="fa" dir="rtl">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="theme-color" content="#dceeff"><title>مدیریت نرخ ارز و قیمت‌ها | آذر خمینه</title>
<style>
*{box-sizing:border-box}body{margin:0;padding:14px;background:#dceeff;color:#263746;font-family:Tahoma,Arial,sans-serif;line-height:1.9}
.wrap{max-width:950px;margin:18px auto}.card{background:#fff;border:1px solid #d9e2eb;border-radius:16px;padding:20px;margin:14px 0;box-shadow:0 8px 24px rgba(36,65,90,.08)}
h1,h2{color:#24577d;margin-top:0}.rate{font-size:27px;font-weight:bold;color:#24577d}.muted{color:#647586;font-size:13px}
label{display:block;margin:12px 0 5px}input{width:100%;padding:12px;border:1px solid #cbd7e2;border-radius:9px;font:inherit}
button,.btn{display:inline-block;border:0;border-radius:9px;padding:11px 16px;background:#245f88;color:#fff;text-decoration:none;font:inherit;cursor:pointer;margin-top:12px}
.secondary{background:#6b8295}.success,.error,.notice{padding:12px;border-radius:9px;margin:12px 0}.success{background:#e8f7ed;color:#17633a}.error{background:#fff0f2;color:#a13c5e}.notice{background:#fff7df;color:#705b26}
.table-wrap{overflow-x:auto}table{width:100%;border-collapse:collapse;min-width:560px}th,td{padding:10px;border-bottom:1px solid #e8edf2;text-align:right}th{background:#ffe6f0;color:#713d55}
.preview{font-weight:bold;color:#17633a}.top{display:flex;justify-content:space-between;gap:10px;flex-wrap:wrap;align-items:center}
@media(max-width:560px){.card{padding:14px}.rate{font-size:22px}}
</style></head>
<body><main class="wrap">
<div class="top"><h1>مدیریت نرخ ارز و قیمت‌ها</h1><a class="btn secondary" href="dashboard.php">بازگشت به داشبورد</a></div>
<?php if($message!==''):?><div class="success"><?=e($message)?></div><?php endif;?>
<?php if($error!==''):?><div class="error"><?=e($error)?></div><?php endif;?>
<section class="card">
<h2>نرخ فعلی دلار</h2><div class="rate"><?=irr($currentRate)?></div>
<p class="muted">آخرین به‌روزرسانی: <?=e($current['updated_at'] ?? '—')?> | واحد نرخ ورودی و قیمت فروش: ریال</p>
<form method="post"><input type="hidden" name="csrf_token" value="<?=e($csrf)?>">
<label for="new_rate">نرخ جدید هر دلار (ریال)</label>
<input id="new_rate" name="new_rate" type="number" min="1" max="9999999999999" step="1" required value="<?=e($previewRate)?>">
<p class="muted">قیمت محاسباتی بدون گرد کردن ذخیره می‌شود؛ فقط مبلغ نمایشی در صفحه مشتری به نزدیک‌ترین یک میلیون ریال گرد خواهد شد.</p>
<button type="submit" name="action" value="preview" class="secondary">پیش‌نمایش قیمت‌ها</button>
<button type="submit" name="action" value="apply" onclick="return confirm('نرخ جدید ثبت و قیمت تمام محصولات دارای قیمت پایه ریالی به‌روزرسانی شود؟ سفارش‌ها و قراردادهای قبلی ثابت می‌مانند.')">تأیید و اعمال نرخ جدید</button>
</form></section>
<section class="card"><h2>وضعیت محصولات</h2>
<p>محصولات ثبت‌شده: <strong><?=number_format($totalProducts)?></strong> | دارای قیمت پایه ریالی: <strong><?=number_format($linkedProducts)?></strong></p>
<?php if($linkedProducts<$totalProducts):?><div class="notice"><?=number_format($totalProducts-$linkedProducts)?> محصول هنوز قیمت پایه ریالی ندارد و با تغییر نرخ ارز، قیمت آن تغییر نخواهد کرد. برای فعال شدن تغییر متناسب با نرخ دلار، قیمت ریالی محصول را در فرم افزودن/ویرایش ذخیره کنید.</div><?php endif;?>
<div class="table-wrap"><table><thead><tr><th>محصول</th><th>SKU</th><th>قیمت پایه ریال</th><th>قیمت فعلی ریال</th><th>قیمت با نرخ انتخابی</th></tr></thead><tbody>
<?php foreach($productRows as $p):?><tr><td><?=e($p['name'])?></td><td><?=e($p['sku']??'—')?></td><td><?= $p['base_price_irr']===null?'ثبت نشده':irr($p['base_price_irr']) ?></td><td><?=irr($p['price'])?></td><td class="preview"><?= $p['base_price_irr']===null||empty($p['base_price_rate_irr_per_usd'])?'—':irr(((float)$p['base_price_irr']*$previewRate)/(float)$p['base_price_rate_irr_per_usd']) ?></td></tr><?php endforeach;?>
<?php if(!$productRows):?><tr><td colspan="5">هنوز محصولی ثبت نشده است.</td></tr><?php endif;?>
</tbody></table></div></section>
<section class="card"><h2>تاریخچه تغییر نرخ</h2><div class="table-wrap"><table><thead><tr><th>نرخ قبلی</th><th>نرخ جدید</th><th>تاریخ</th></tr></thead><tbody>
<?php if($history):while($h=$history->fetch_assoc()):?><tr><td><?=irr($h['old_rate_irr_per_usd'])?></td><td><?=irr($h['new_rate_irr_per_usd'])?></td><td><?=e($h['created_at'])?></td></tr><?php endwhile;else:?><tr><td colspan="3">هنوز تغییری ثبت نشده است.</td></tr><?php endif;?>
</tbody></table></div></section>
</main><script src="assets/js/site-locale.js?v=1"></script>
</body></html>