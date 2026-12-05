<?php
session_start();
require_once __DIR__ . '/db.php';

if (($_SESSION['role'] ?? '') !== 'admin') {
    header('Location: login.php');
    exit;
}

function e($value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

$search = trim((string)($_GET['q'] ?? ''));
if (strlen($search) > 100) $search = substr($search, 0, 100);
$segment = (string)($_GET['segment'] ?? 'all');
if (!in_array($segment, ['all', 'repeat', 'pending'], true)) $segment = 'all';
$exportCsv = (($_GET['export'] ?? '') === 'csv');

$sql = "SELECT grouped.customer_key,
               MAX(grouped.customer_name) AS customer_name,
               MAX(grouped.phone) AS phone,
               u.username, u.email,
               COUNT(DISTINCT grouped.id) AS order_count,
               COUNT(DISTINCT CASE WHEN grouped.payment_status='paid' THEN grouped.id END) AS paid_orders,
               COUNT(DISTINCT CASE WHEN grouped.payment_status='pending' THEN grouped.id END) AS pending_orders,
               COALESCE(SUM(CASE WHEN grouped.payment_status='paid' THEN grouped.total_price ELSE 0 END),0) AS paid_total,
               MAX(grouped.created_at) AS last_order_at
        FROM (
            SELECT o.id, o.user_id, o.customer_name, o.phone, o.total_price,
                   o.payment_status, o.created_at,
                   CASE
                     WHEN o.user_id IS NOT NULL AND o.user_id > 0 THEN CONCAT('user:',o.user_id)
                     WHEN COALESCE(o.phone,'') <> '' THEN CONCAT('phone:',o.phone)
                     ELSE CONCAT('order:',o.id)
                   END AS customer_key
            FROM orders o
        ) grouped
        LEFT JOIN users u ON u.id=grouped.user_id";
$types = '';
$params = [];
if ($search !== '') {
    $sql .= " WHERE (COALESCE(grouped.customer_name,'') LIKE ?
                 OR COALESCE(grouped.phone,'') LIKE ?
                 OR COALESCE(u.username,'') LIKE ?
                 OR COALESCE(u.email,'') LIKE ?)";
    $like = '%' . $search . '%';
    $types = 'ssss';
    $params = [$like, $like, $like, $like];
}
$sql .= " GROUP BY grouped.customer_key, u.username, u.email";
if ($segment === 'repeat') {
    $sql .= " HAVING COUNT(DISTINCT CASE WHEN grouped.payment_status='paid' THEN grouped.id END) > 1";
} elseif ($segment === 'pending') {
    $sql .= " HAVING COUNT(DISTINCT CASE WHEN grouped.payment_status='pending' THEN grouped.id END) > 0";
}
$sql .= " ORDER BY paid_total DESC, order_count DESC, last_order_at DESC LIMIT 100";
$stmt = $conn->prepare($sql);
if (!$stmt) {
    http_response_code(500);
    exit('دریافت فهرست مشتریان با خطا روبه‌رو شد.');
}
if ($types !== '') {
    $bind = [$types];
    foreach ($params as $key => $value) $bind[] = &$params[$key];
    call_user_func_array([$stmt, 'bind_param'], $bind);
}
if (!$stmt->execute()) {
    http_response_code(500);
    exit('دریافت فهرست مشتریان با خطا روبه‌رو شد.');
}
$customers = $stmt->get_result();

if ($exportCsv) {
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="azar-khamineh-customers.csv"');
    echo "\xEF\xBB\xBF";
    $output = fopen('php://output', 'w');
    fputcsv($output, ['مشتری', 'شماره تماس', 'نام کاربری', 'ایمیل', 'کل سفارش‌ها', 'سفارش پرداخت‌شده', 'مجموع خرید پرداخت‌شده', 'در انتظار پرداخت', 'آخرین سفارش']);
    $safeCsv = static function ($value): string {
        $value = (string)$value;
        return preg_match('/^[\s]*[=+@\-]/u', $value) ? "'" . $value : $value;
    };
    while ($row = $customers->fetch_assoc()) {
        fputcsv($output, [
            $safeCsv($row['customer_name'] ?? ''),
            $safeCsv($row['phone'] ?? ''),
            $safeCsv($row['username'] ?? ''),
            $safeCsv($row['email'] ?? ''),
            (int)$row['order_count'],
            (int)$row['paid_orders'],
            (float)$row['paid_total'],
            (int)$row['pending_orders'],
            $safeCsv($row['last_order_at'] ?? '')
        ]);
    }
    fclose($output);
    exit;
}


$selectedKey = trim((string)($_GET['customer'] ?? ''));
$orderRows = null;
$selectedLabel = '';
if ($selectedKey !== '') {
    $where = '';
    $detailValue = '';
    if (strpos($selectedKey, 'user:') === 0 && ctype_digit(substr($selectedKey, 5))) {
        $where = 'o.user_id = ?';
        $detailValue = substr($selectedKey, 5);
        $selectedLabel = 'حساب کاربری #' . $detailValue;
    } elseif (strpos($selectedKey, 'phone:') === 0 && substr($selectedKey, 6) !== '') {
        $where = "COALESCE(o.phone,'') = ?";
        $detailValue = substr($selectedKey, 6);
        $selectedLabel = 'شماره تماس ' . $detailValue;
    } elseif (strpos($selectedKey, 'order:') === 0 && ctype_digit(substr($selectedKey, 6))) {
        $where = 'o.id = ?';
        $detailValue = substr($selectedKey, 6);
        $selectedLabel = 'سفارش #' . $detailValue;
    } else {
        http_response_code(400);
        exit('شناسه مشتری معتبر نیست.');
    }

    $detailSql = "SELECT o.id, o.customer_name, o.phone, o.address, o.notes,
                         o.total_price, o.status, o.payment_status, o.shipping_status, o.created_at,
                         COALESCE((SELECT GROUP_CONCAT(CONCAT(COALESCE(p.name,'محصول حذف‌شده'),' × ',oi.quantity)
                                  ORDER BY oi.id SEPARATOR '، ')
                                   FROM order_items oi LEFT JOIN products p ON p.id=oi.product_id
                                   WHERE oi.order_id=o.id),
                                  CONCAT(COALESCE(p0.name,'محصول'),' × ',COALESCE(o.quantity,1))) AS products_summary
                  FROM orders o
                  LEFT JOIN products p0 ON p0.id=o.product_id
                  WHERE " . $where . "
                  ORDER BY o.created_at DESC
                  LIMIT 100";
    $detailStmt = $conn->prepare($detailSql);
    if (!$detailStmt) {
        http_response_code(500);
        exit('دریافت سوابق مشتری با خطا روبه‌رو شد.');
    }
    $detailStmt->bind_param('s', $detailValue);
    $detailStmt->execute();
    $orderRows = $detailStmt->get_result();
}

function paymentLabel($value): string {
    $labels = ['paid'=>'پرداخت‌شده','pending'=>'در انتظار پرداخت','failed'=>'ناموفق','cancelled'=>'لغوشده','expired'=>'منقضی‌شده','refunded'=>'بازپرداخت‌شده'];
    $key = strtolower(trim((string)$value));
    return $labels[$key] ?? ($key !== '' ? $key : 'نامشخص');
}
?>
<!doctype html>
<html lang="fa" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>مدیریت مشتریان - آذر خمینه</title>
<style>
*{box-sizing:border-box}body{margin:0;padding:14px;background:#dceeff;color:#26384a;font:14px/1.9 Tahoma,Arial,sans-serif}.wrap{max-width:1250px;margin:auto}.head,.panel{background:#ffe6f0;border:1px solid #e7cbd7;border-radius:13px;padding:15px;margin:12px 0}.head{background:#315879;color:#fff;text-align:center;font-size:21px}.actions{display:flex;flex-wrap:wrap;gap:8px;margin:12px 0}a.btn,button{display:inline-block;border:0;border-radius:8px;background:#527fa4;color:#fff;padding:9px 13px;text-decoration:none;font:inherit;cursor:pointer}.search{display:flex;gap:8px;flex-wrap:wrap}.search input{flex:1;min-width:180px;padding:10px;border:1px solid #d8b9c8;border-radius:8px;font:inherit}.table-wrap{overflow-x:auto}table{width:100%;min-width:850px;border-collapse:collapse;background:#fff7fa}th,td{padding:9px;border:1px solid #ead7df;text-align:center;vertical-align:top}th{background:#e9bcd0;color:#56394a}.muted{color:#637487;font-size:12px}.money{font-weight:bold;color:#75445b}@media(max-width:600px){body{padding:8px}.head{font-size:18px}.panel{padding:10px}th,td{font-size:12px;padding:7px}}
</style>
</head>
<body><main class="wrap">
<div class="head">مدیریت مشتریان آذر خمینه</div>
<div class="actions"><a class="btn" href="dashboard.php">بازگشت به داشبورد</a><a class="btn" href="admin_report.php">آمار و گزارش‌ها</a></div>
<section class="panel">
<h3>جست‌وجوی مشتری</h3>
<form class="search" method="get" action="admin_customers.php">
<input type="search" name="q" maxlength="100" value="<?= e($search) ?>" placeholder="نام، شماره تماس، نام کاربری یا ایمیل">
<select name="segment" aria-label="فیلتر مشتریان">
<option value="all" <?= $segment === 'all' ? 'selected' : '' ?>>همه مشتریان</option>
<option value="repeat" <?= $segment === 'repeat' ? 'selected' : '' ?>>خرید تکراری</option>
<option value="pending" <?= $segment === 'pending' ? 'selected' : '' ?>>دارای سفارش در انتظار پرداخت</option>
</select>
<button type="submit">اعمال فیلتر</button>
<a class="btn" href="admin_customers.php">پاک‌کردن</a>
<a class="btn" href="admin_customers.php?<?= e(http_build_query(['q'=>$search,'segment'=>$segment,'export'=>'csv'])) ?>">خروجی CSV</a>
</form>
<p class="muted">مشتریان حساب‌دار بر اساس شناسه حساب و سفارش‌های مهمان بر اساس شماره تماس گروه‌بندی می‌شوند. این صفحه فقط برای مشاهده است و هیچ اطلاعاتی را تغییر نمی‌دهد.</p>
<div class="table-wrap"><table>
<thead><tr><th>مشتری</th><th>شماره تماس</th><th>نام کاربری / ایمیل</th><th>کل سفارش‌ها</th><th>سفارش پرداخت‌شده</th><th>خرید پرداخت‌شده</th><th>در انتظار پرداخت</th><th>آخرین سفارش</th><th>سوابق</th></tr></thead><tbody>
<?php if ($customers->num_rows === 0): ?><tr><td colspan="9">مشتری‌ای یافت نشد.</td></tr><?php endif; ?>
<?php while ($c = $customers->fetch_assoc()): ?>
<tr>
<td><?= e($c['customer_name'] ?: 'بدون نام') ?></td>
<td><?= e($c['phone'] ?: '—') ?></td>
<td><?= e($c['username'] ?: '—') ?><br><span class="muted"><?= e($c['email'] ?: '') ?></span></td>
<td><?= number_format((int)$c['order_count']) ?></td>
<td><?= number_format((int)$c['paid_orders']) ?></td>
<td class="money"><?= number_format((float)$c['paid_total']) ?> ریال</td>
<td><?= number_format((int)$c['pending_orders']) ?></td>
<td><?= e($c['last_order_at'] ?: '—') ?></td>
<td><a class="btn" href="admin_customers.php?customer=<?= rawurlencode($c['customer_key']) ?>&q=<?= rawurlencode($search) ?>">مشاهده</a></td>
</tr>
<?php endwhile; ?>
</tbody></table></div>
</section>
<?php if ($orderRows instanceof mysqli_result): ?>
<section class="panel">
<h3>سوابق سفارش: <?= e($selectedLabel) ?></h3>
<div class="table-wrap"><table>
<thead><tr><th>شماره</th><th>محصولات</th><th>مبلغ</th><th>وضعیت سفارش</th><th>وضعیت پرداخت</th><th>وضعیت ارسال</th><th>تاریخ</th><th>نام و تماس</th><th>نشانی تحویل</th></tr></thead><tbody>
<?php if ($orderRows->num_rows === 0): ?><tr><td colspan="9">سفارشی ثبت نشده است.</td></tr><?php endif; ?>
<?php while ($o = $orderRows->fetch_assoc()): ?>
<tr>
<td><a href="order_detail.php?id=<?= (int)$o['id'] ?>">#<?= (int)$o['id'] ?></a></td>
<td><?= e($o['products_summary'] ?: '—') ?></td>
<td><?= number_format((float)$o['total_price']) ?> ریال</td>
<td><?= e($o['status'] ?: '—') ?></td>
<td><?= e(paymentLabel($o['payment_status'])) ?></td>
<td><?= e($o['shipping_status'] ?: '—') ?></td>
<td><?= e($o['created_at'] ?: '—') ?></td>
<td><?= e($o['customer_name'] ?: '—') ?><br><?= e($o['phone'] ?: '—') ?></td>
<td><?= e($o['address'] ?: '—') ?></td>
</tr>
<?php endwhile; ?>
</tbody></table></div>
</section>
<?php endif; ?>
</main><script src="assets/js/site-locale.js?v=1"></script>
</body></html>