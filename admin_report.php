<?php
// Safe deployment trigger: verified detailed-report compatibility guards.
session_start();
require_once __DIR__ . '/db.php';

if (($_SESSION['role'] ?? '') !== 'admin') {
    header('Location: login.php');
    exit;
}

function e($value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function reportCount(mysqli $conn, string $sql): int {
    $result = $conn->query($sql);
    if (!$result) return 0;
    $row = $result->fetch_assoc();
    return (int)($row['cnt'] ?? 0);
}

function reportSum(mysqli $conn, string $sql): float {
    $result = $conn->query($sql);
    if (!$result) return 0.0;
    $row = $result->fetch_assoc();
    return (float)($row['total'] ?? 0);
}

/** Check optional columns so the report remains compatible with older host databases. */
function reportHasColumn(mysqli $conn, string $table, string $column): bool {
    static $cache = [];
    $allowed = [
        'orders' => ['subtotal_amount', 'discount_amount', 'shipping_cost', 'shipping_status'],
        'order_items' => ['unit_cost'],
    ];
    if (!isset($allowed[$table]) || !in_array($column, $allowed[$table], true)) {
        return false;
    }
    $key = $table . '.' . $column;
    if (array_key_exists($key, $cache)) return $cache[$key];

    $result = $conn->query("SHOW COLUMNS FROM `" . $table . "`");
    if (!$result) return $cache[$key] = false;
    while ($row = $result->fetch_assoc()) {
        if (($row['Field'] ?? '') === $column) {
            return $cache[$key] = true;
        }
    }
    return $cache[$key] = false;
}

$dateFrom = trim((string)($_GET['from'] ?? ''));
$dateTo = trim((string)($_GET['to'] ?? ''));
$isValidDate = static function(string $value): bool {
    if ($value === '') return true;
    if (!preg_match('/^\\d{4}-\\d{2}-\\d{2}$/', $value)) return false;
    [$year, $month, $day] = array_map('intval', explode('-', $value));
    return checkdate($month, $day, $year);
};
if (!$isValidDate($dateFrom) || !$isValidDate($dateTo) || ($dateFrom !== '' && $dateTo !== '' && $dateFrom > $dateTo)) {
    http_response_code(400);
    exit('بازه زمانی واردشده معتبر نیست.');
}
$dateWhere = '';
$ordersDateWhere = '';
if ($dateFrom !== '') {
    $safeFrom = $conn->real_escape_string($dateFrom);
    $dateWhere .= " AND created_at >= '" . $safeFrom . " 00:00:00'";
    $ordersDateWhere .= " AND o.created_at >= '" . $safeFrom . " 00:00:00'";
}
if ($dateTo !== '') {
    $safeTo = $conn->real_escape_string($dateTo);
    $dateWhere .= " AND created_at < DATE_ADD('" . $safeTo . "', INTERVAL 1 DAY)";
    $ordersDateWhere .= " AND o.created_at < DATE_ADD('" . $safeTo . "', INTERVAL 1 DAY)";
}

$totalReady = reportCount($conn, "SELECT COUNT(*) cnt FROM products WHERE type='ready'");
$totalCustom = reportCount($conn, "SELECT COUNT(*) cnt FROM products WHERE type='order'");
$totalOrders = reportCount($conn, "SELECT COUNT(*) cnt FROM orders WHERE 1=1" . $dateWhere);
$totalUsers = reportCount($conn, 'SELECT COUNT(*) cnt FROM users');
$totalSales = reportSum($conn, "SELECT COALESCE(SUM(total_price),0) total FROM orders WHERE status='تکمیل شد'" . $dateWhere);
$collectedPayments = reportSum($conn, "SELECT COALESCE(SUM(total_price),0) total FROM orders WHERE payment_status='paid'" . $dateWhere);
$pendingPaymentCount = reportCount($conn, "SELECT COUNT(*) cnt FROM orders WHERE payment_status='pending'" . $dateWhere);
$pendingPaymentAmount = reportSum($conn, "SELECT COALESCE(SUM(total_price),0) total FROM orders WHERE payment_status='pending'" . $dateWhere);
$cancelledOrderCount = reportCount($conn, "SELECT COUNT(*) cnt FROM orders WHERE status='لغو شد'" . $dateWhere);
$completedOrderCount = reportCount($conn, "SELECT COUNT(*) cnt FROM orders WHERE status='تکمیل شد'" . $dateWhere);
$paidOrderCount = reportCount($conn, "SELECT COUNT(*) cnt FROM orders WHERE payment_status='paid'" . $dateWhere);
// These fields were added in later database updates. Use safe fallbacks if the
// live hosting database has not received those optional columns yet.
$subtotalExpr = reportHasColumn($conn, 'orders', 'subtotal_amount')
    ? 'COALESCE(subtotal_amount,total_price)' : 'total_price';
$discountExpr = reportHasColumn($conn, 'orders', 'discount_amount')
    ? 'COALESCE(discount_amount,0)' : '0';
$shippingExpr = reportHasColumn($conn, 'orders', 'shipping_cost')
    ? 'COALESCE(shipping_cost,0)' : '0';
$shippingStatusExpr = reportHasColumn($conn, 'orders', 'shipping_status')
    ? "COALESCE(o.shipping_status,'در انتظار آماده‌سازی')" : "'در انتظار آماده‌سازی'";
$paidFinancialsResult = $conn->query("SELECT
    COALESCE(SUM(" . $subtotalExpr . "),0) AS paid_subtotal,
    COALESCE(SUM(" . $discountExpr . "),0) AS paid_discount_total,
    COALESCE(SUM(" . $shippingExpr . "),0) AS paid_shipping_cost_total
    FROM orders WHERE payment_status='paid'" . $dateWhere);
if (!$paidFinancialsResult) {
    http_response_code(500);
    exit('محاسبه جمع‌بندی مالی سفارش‌ها با خطا روبه‌رو شد.');
}
$paidFinancials = $paidFinancialsResult->fetch_assoc() ?: [];
$paidSubtotal = (float)($paidFinancials['paid_subtotal'] ?? 0);
$paidDiscountTotal = (float)($paidFinancials['paid_discount_total'] ?? 0);
$paidShippingCostTotal = (float)($paidFinancials['paid_shipping_cost_total'] ?? 0);
if (reportHasColumn($conn, 'order_items', 'unit_cost')) {
    $costCoverageResult = $conn->query("SELECT
        COALESCE(SUM(CASE WHEN oi.unit_cost IS NOT NULL THEN oi.quantity ELSE 0 END),0) AS known_cost_units,
        COALESCE(SUM(CASE WHEN oi.unit_cost IS NULL THEN oi.quantity ELSE 0 END),0) AS unknown_cost_units,
        COALESCE(SUM(CASE WHEN oi.unit_cost IS NOT NULL THEN oi.quantity * (oi.unit_price - oi.unit_cost) ELSE 0 END),0) AS gross_product_margin
        FROM order_items oi INNER JOIN orders o ON o.id=oi.order_id
        WHERE o.payment_status='paid' AND oi.unit_price IS NOT NULL" . $ordersDateWhere);
} else {
    // Older schemas have no per-item cost; keep the report available and mark
    // all paid item quantities as lacking recorded cost.
    $costCoverageResult = $conn->query("SELECT
        0 AS known_cost_units,
        COALESCE(SUM(oi.quantity),0) AS unknown_cost_units,
        0 AS gross_product_margin
        FROM order_items oi INNER JOIN orders o ON o.id=oi.order_id
        WHERE o.payment_status='paid' AND oi.unit_price IS NOT NULL" . $ordersDateWhere);
}
if (!$costCoverageResult) {
    http_response_code(500);
    exit('محاسبه بهای تمام‌شده اقلام سفارش با خطا روبه‌رو شد.');
}
$costCoverage = $costCoverageResult->fetch_assoc() ?: [];
$knownCostUnits = (int)($costCoverage['known_cost_units'] ?? 0);
$unknownCostUnits = (int)($costCoverage['unknown_cost_units'] ?? 0);
$grossProductMargin = (float)($costCoverage['gross_product_margin'] ?? 0);
$failedPaymentCount = reportCount($conn, "SELECT COUNT(*) cnt FROM orders WHERE payment_status IN ('failed','expired','cancelled')" . $dateWhere);

$stockThreshold = (int)($_GET['low_stock'] ?? 3);
if (!in_array($stockThreshold, [1, 3, 5, 10], true)) $stockThreshold = 3;
$stockFilter = (string)($_GET['stock_filter'] ?? 'all');
if (!in_array($stockFilter, ['all', 'low', 'out'], true)) $stockFilter = 'all';

$readyStockCount = reportCount($conn, "SELECT COUNT(*) cnt FROM products WHERE type='ready'");
$readyOutCount = reportCount($conn, "SELECT COUNT(*) cnt FROM products WHERE type='ready' AND COALESCE(stock,0)<=0");
$readyLowCount = reportCount($conn, "SELECT COUNT(*) cnt FROM products WHERE type='ready' AND COALESCE(stock,0)>0 AND COALESCE(stock,0)<=" . $stockThreshold);
$readyStockTotal = reportSum($conn, "SELECT COALESCE(SUM(stock),0) total FROM products WHERE type='ready'");

$productCondition = '';
if ($stockFilter === 'low') {
    $productCondition = ' AND COALESCE(p.stock,0)>0 AND COALESCE(p.stock,0)<=?';
} elseif ($stockFilter === 'out') {
    $productCondition = ' AND COALESCE(p.stock,0)<=0';
}
$productSql = "SELECT p.id, p.sku, p.name, p.price, COALESCE(p.stock,0) AS stock,
                      COALESCE(c.name,'بدون دسته‌بندی') AS category_name
               FROM products p
               LEFT JOIN categories c ON c.id=p.category_id
               WHERE p.type='ready'" . $productCondition . "
               ORDER BY COALESCE(p.stock,0) ASC, p.name ASC";
$productStmt = $conn->prepare($productSql);
if (!$productStmt) {
    http_response_code(500);
    exit('دریافت گزارش موجودی با خطا روبه‌رو شد.');
}
if ($stockFilter === 'low') $productStmt->bind_param('i', $stockThreshold);
$productStmt->execute();
$productsResult = $productStmt->get_result();

if (($_GET['export'] ?? '') === 'inventory_csv') {
    $safeCsv = static function($value): string {
        $value = (string)$value;
        return preg_match('/^[=+\\-@\\t\\r]/u', $value) ? "'" . $value : $value;
    };
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="azar-khamineh-inventory.csv"');
    header('Cache-Control: no-store, no-cache, must-revalidate');
    echo "\xEF\xBB\xBF";
    $out = fopen('php://output', 'w');
    fputcsv($out, ['شناسه', 'کد محصول', 'نام محصول', 'دسته‌بندی', 'قیمت', 'موجودی', 'وضعیت']);
    while ($product = $productsResult->fetch_assoc()) {
        $stock = (int)$product['stock'];
        $status = $stock <= 0 ? 'ناموجود' : ($stock <= $stockThreshold ? 'کم‌موجودی' : 'موجود');
        fputcsv($out, [
            (int)$product['id'],
            $safeCsv($product['sku'] ?? ''),
            $safeCsv($product['name'] ?? ''),
            $safeCsv($product['category_name'] ?? ''),
            (float)$product['price'],
            $stock,
            $status
        ]);
    }
    fclose($out);
    exit;
}

// گزارش فروش محصولات فقط بر پایه سفارش‌های دارای پرداخت تأییدشده است.
// اقلام قدیمی با unit_price خالی و سفارش‌های اختصاصی بدون product_id در این جدول قابل انتساب به محصول کاتالوگی نیستند.
$salesBaseWhere = " WHERE o.payment_status='paid' AND oi.product_id IS NOT NULL AND oi.unit_price IS NOT NULL" . $ordersDateWhere;
$salesSummarySql = "SELECT COALESCE(SUM(oi.quantity),0) AS units_sold,
                           COALESCE(SUM(oi.quantity * oi.unit_price),0) AS revenue,
                           COUNT(DISTINCT oi.product_id) AS product_count
                    FROM order_items oi
                    INNER JOIN orders o ON o.id=oi.order_id
                    " . $salesBaseWhere;
$salesSummaryResult = $conn->query($salesSummarySql);
if (!$salesSummaryResult) {
    http_response_code(500);
    exit('محاسبه گزارش فروش محصولات با خطا روبه‌رو شد.');
}
$salesSummary = $salesSummaryResult->fetch_assoc() ?: [];
$salesUnits = (int)($salesSummary['units_sold'] ?? 0);
$salesRevenue = (float)($salesSummary['revenue'] ?? 0);
$salesProductCount = (int)($salesSummary['product_count'] ?? 0);
$salesProductsSql = "SELECT oi.product_id,
                            COALESCE(p.name, CONCAT('محصول حذف‌شده #', oi.product_id)) AS product_name,
                            SUM(oi.quantity) AS units_sold,
                            SUM(oi.quantity * oi.unit_price) AS revenue,
                            COUNT(DISTINCT oi.order_id) AS order_count
                     FROM order_items oi
                     INNER JOIN orders o ON o.id=oi.order_id
                     LEFT JOIN products p ON p.id=oi.product_id
                     " . $salesBaseWhere . "
                     GROUP BY oi.product_id, p.name
                     ORDER BY revenue DESC, units_sold DESC
                     LIMIT 20";
$salesProductsResult = $conn->query($salesProductsSql);
if (!$salesProductsResult) {
    http_response_code(500);
    exit('دریافت فهرست فروش محصولات با خطا روبه‌رو شد.');
}


if (($_GET['export'] ?? '') === 'sales_csv') {
    $safeSalesCsv = static function($value): string {
        $value = (string)$value;
        return preg_match('/^[=+\\-@\\t\\r]/u', $value) ? "'" . $value : $value;
    };
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="azar-khamineh-product-sales.csv"');
    header('Cache-Control: no-store, no-cache, must-revalidate');
    echo "\xEF\xBB\xBF";
    $out = fopen('php://output', 'w');
    fputcsv($out, ['رتبه', 'شناسه محصول', 'نام محصول', 'تعداد فروخته‌شده', 'تعداد سفارش', 'درآمد فروش']);
    $rank = 0;
    while ($sale = $salesProductsResult->fetch_assoc()) {
        $rank++;
        fputcsv($out, [
            $rank,
            (int)$sale['product_id'],
            $safeSalesCsv($sale['product_name'] ?? ''),
            (int)$sale['units_sold'],
            (int)$sale['order_count'],
            (float)$sale['revenue']
        ]);
    }
    fclose($out);
    exit;
}

// شاخص مشتریان یکتا و مشتریان تکراری بر اساس سفارش‌های پرداخت‌شده در بازه انتخابی.
$customerKpiSql = "SELECT COUNT(*) AS unique_customers,
                          COALESCE(SUM(CASE WHEN paid_orders > 1 THEN 1 ELSE 0 END),0) AS repeat_customers
                   FROM (
                     SELECT CASE
                              WHEN o.user_id IS NOT NULL AND o.user_id > 0 THEN CONCAT('user:',o.user_id)
                              WHEN COALESCE(o.phone,'') <> '' THEN CONCAT('phone:',o.phone)
                              ELSE CONCAT('order:',o.id)
                            END AS customer_key,
                            COUNT(*) AS paid_orders
                     FROM orders o
                     WHERE o.payment_status='paid'" . $ordersDateWhere . "
                     GROUP BY customer_key
                   ) customer_groups";
$customerKpiResult = $conn->query($customerKpiSql);
if (!$customerKpiResult) {
    http_response_code(500);
    exit('محاسبه شاخص مشتریان با خطا روبه‌رو شد.');
}
$customerKpi = $customerKpiResult->fetch_assoc() ?: [];
$uniquePaidCustomers = (int)($customerKpi['unique_customers'] ?? 0);
$repeatPaidCustomers = (int)($customerKpi['repeat_customers'] ?? 0);

// گزارش مشتریان: حساب‌های ثبت‌شده بر پایه user_id و سفارش‌های مهمان بر پایه شماره تماس گروه‌بندی می‌شوند.
$customerDateSql = '';
$customerDateTypes = '';
$customerDateParams = [];
if ($dateFrom !== '') {
    $customerDateSql .= ' AND o.created_at >= ?';
    $customerDateTypes .= 's';
    $customerDateParams[] = $dateFrom . ' 00:00:00';
}
if ($dateTo !== '') {
    $customerDateSql .= ' AND o.created_at < DATE_ADD(?, INTERVAL 1 DAY)';
    $customerDateTypes .= 's';
    $customerDateParams[] = $dateTo;
}
$customerSearch = trim((string)($_GET['customer_search'] ?? ''));
if (strlen($customerSearch) > 100) $customerSearch = substr($customerSearch, 0, 100);
$customerSearchSql = '';
$customerBindTypes = $customerDateTypes;
$customerBindParams = $customerDateParams;
if ($customerSearch !== '') {
    $customerSearchSql = " WHERE (COALESCE(grouped.customer_name,'') LIKE ?
                           OR COALESCE(grouped.phone,'') LIKE ?
                           OR COALESCE(u.username,'') LIKE ?
                           OR COALESCE(u.email,'') LIKE ?)";
    $customerLike = '%' . $customerSearch . '%';
    for ($i = 0; $i < 4; $i++) {
        $customerBindTypes .= 's';
        $customerBindParams[] = $customerLike;
    }
}
$customersSql = "SELECT grouped.customer_key,
                        MAX(grouped.customer_name) AS customer_name,
                        MAX(grouped.phone) AS phone,
                        u.username,
                        u.email,
                        COUNT(DISTINCT CASE WHEN grouped.payment_status='paid' THEN grouped.id END) AS paid_orders,
                        COALESCE(SUM(CASE WHEN grouped.payment_status='paid' THEN grouped.total_price ELSE 0 END),0) AS paid_total,
                        COUNT(DISTINCT CASE WHEN grouped.payment_status='pending' THEN grouped.id END) AS pending_orders,
                        MAX(CASE WHEN grouped.payment_status='paid' THEN grouped.created_at ELSE NULL END) AS last_paid_at
                 FROM (
                    SELECT o.id, o.user_id, o.customer_name, o.phone, o.total_price,
                           o.payment_status, o.created_at,
                           CASE
                             WHEN o.user_id IS NOT NULL AND o.user_id > 0 THEN CONCAT('user:',o.user_id)
                             WHEN COALESCE(o.phone,'') <> '' THEN CONCAT('phone:',o.phone)
                             ELSE CONCAT('order:',o.id)
                           END AS customer_key
                    FROM orders o
                    WHERE 1=1" . $customerDateSql . "
                 ) grouped
                 LEFT JOIN users u ON u.id=grouped.user_id
                 " . $customerSearchSql . "
                 GROUP BY grouped.customer_key, u.username, u.email
                 ORDER BY paid_total DESC, paid_orders DESC, last_paid_at DESC
                 LIMIT 50";
$customersStmt = $conn->prepare($customersSql);
if (!$customersStmt) {
    http_response_code(500);
    exit('دریافت گزارش مشتریان با خطا روبه‌رو شد.');
}
if ($customerBindTypes !== '') {
    $customerBind = [$customerBindTypes];
    foreach ($customerBindParams as $key => $value) $customerBind[] = &$customerBindParams[$key];
    call_user_func_array([$customersStmt, 'bind_param'], $customerBind);
}
if (!$customersStmt->execute()) {
    http_response_code(500);
    exit('محاسبه گزارش مشتریان با خطا روبه‌رو شد.');
}
$customersResult = $customersStmt->get_result();

$sql = "SELECT o.id, o.customer_name, o.phone, o.address, o.notes,
               o.quantity, o.total_price, o.status, o.payment_status, " . $shippingStatusExpr . " AS shipping_status, o.created_at,
               COALESCE(
                 (SELECT GROUP_CONCAT(CONCAT(COALESCE(p.name,'محصول حذف‌شده'),' × ',oi.quantity)
                         ORDER BY oi.id SEPARATOR '، ')
                  FROM order_items oi
                  LEFT JOIN products p ON p.id=oi.product_id
                  WHERE oi.order_id=o.id),
                 CONCAT(COALESCE(p0.name,'محصول'),' × ',COALESCE(o.quantity,1))
               ) AS products_summary
        FROM orders o
        LEFT JOIN products p0 ON p0.id=o.product_id
        WHERE 1=1" . $ordersDateWhere . "
        ORDER BY o.created_at DESC";
$ordersResult = $conn->query($sql);
if (!$ordersResult) {
    http_response_code(500);
    exit('دریافت گزارش سفارش‌ها با خطا روبه‌رو شد.');
}
?>
<!doctype html>
<html lang="fa" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>آمار و گزارش‌ها - آذر خمینه</title>
<style>
*{box-sizing:border-box}body{font-family:tahoma,sans-serif;background:#dceeff;margin:0;padding:14px;color:#26384a;line-height:1.8}
.header{background:#315879;color:#fff;padding:18px;text-align:center;font-size:21px;border-radius:12px}
a.button{display:inline-block;padding:8px 13px;background:#527fa4;color:#fff;text-decoration:none;border-radius:8px;margin:10px 0}
table{width:100%;border-collapse:collapse;background:#fff7fa;margin:12px 0 24px}
th,td{border:1px solid #ead7df;padding:9px;text-align:center;vertical-align:top}
th{background:#e9bcd0;color:#56394a}.wrap{overflow-x:auto}.stats td:first-child{font-weight:bold}
.stats{border-radius:12px;overflow:hidden}.date-filter{display:flex;flex-wrap:wrap;align-items:end;gap:10px;background:#ffe6f0;border:1px solid #e7cbd7;border-radius:12px;padding:12px;margin:14px 0}.date-filter label{display:flex;flex-direction:column;gap:4px;font-size:13px}.date-filter input{padding:9px;border:1px solid #d8b9c8;border-radius:8px;font:inherit}.date-filter button,.date-filter a{padding:9px 13px;border:0;border-radius:8px;background:#527fa4;color:white;text-decoration:none;font:inherit;cursor:pointer}.range-note{font-size:12px;color:#536779}.summary{display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:10px;margin:14px 0}.metric{background:#ffe6f0;border:1px solid #e7cbd7;border-radius:12px;padding:12px}.metric strong{display:block;color:#75445b;font-size:13px}.metric span{font-size:19px;font-weight:bold;display:block;margin-top:5px}
@media(max-width:700px){body{padding:8px}table:not(.stats){min-width:760px}.stats{min-width:0}th,td{font-size:12px;padding:7px}}
@media(max-width:700px){body{padding:8px}.header{font-size:18px}.summary{grid-template-columns:repeat(2,minmax(0,1fr))}.metric span{font-size:16px}table:not(.stats){min-width:980px}.stats{min-width:0}th,td{font-size:12px;padding:7px}}
</style>
</head>
<body>
<div class="header">آمار و گزارش‌ها - فروشگاه آذر خمینه</div>
<a class="button" href="dashboard.php">بازگشت به داشبورد</a> <a class="button" href="admin_cost_prices.php">ثبت بهای تمام‌شده محصولات</a>
<h3>آمار کلی</h3>
<form class="date-filter" method="get">
<label>از تاریخ <input type="date" name="from" value="<?= e($dateFrom) ?>"></label>
<label>تا تاریخ <input type="date" name="to" value="<?= e($dateTo) ?>"></label>
<button type="submit">اعمال بازه</button>
<a href="admin_report.php">نمایش همه تاریخ‌ها</a>
</form>
<p class="range-note"><?= ($dateFrom || $dateTo) ? 'گزارش سفارش‌ها در بازه انتخاب‌شده؛ محصولات و کاربران، آمار کلی سامانه هستند.' : 'گزارش همه سفارش‌ها؛ محصولات و کاربران، آمار کلی سامانه هستند.' ?></p>
<div class="summary">
<div class="metric"><strong>مبالغ دریافت‌شده</strong><span><?= number_format($collectedPayments) ?> ریال</span></div>
<div class="metric"><strong>در انتظار پرداخت</strong><span><?= number_format($pendingPaymentAmount) ?> ریال</span></div>
<div class="metric"><strong>سفارش‌های تکمیل‌شده</strong><span><?= $completedOrderCount ?></span></div>
<div class="metric"><strong>تخفیف سفارش‌های پرداخت‌شده</strong><span><?= number_format($paidDiscountTotal) ?> ریال</span></div>
<div class="metric"><strong>هزینه ارسال ثبت‌شده سفارش‌های پرداخت‌شده</strong><span><?= number_format($paidShippingCostTotal) ?> ریال</span></div>
<div class="metric"><strong>حاشیه ناخالص کالاهای دارای بهای ثبت‌شده</strong><span><?= number_format($grossProductMargin) ?> ریال</span></div>
<div class="metric"><strong>تعداد اقلام فاقد بهای تمام‌شده</strong><span><?= number_format($unknownCostUnits) ?> عدد</span></div>
<div class="metric"><strong>سفارش‌های لغوشده</strong><span><?= $cancelledOrderCount ?></span></div>
</div>
<table class="stats">
<tr><th>شاخص</th><th>تعداد / مجموع</th></tr>
<tr><td>محصولات آماده ارسال</td><td><?= $totalReady ?></td></tr>
<tr><td>محصولات قابل سفارش</td><td><?= $totalCustom ?></td></tr>
<tr><td>کل سفارش‌ها</td><td><?= $totalOrders ?></td></tr>
<tr><td>کل کاربران</td><td><?= $totalUsers ?></td></tr>
<tr><td>مجموع فروش سفارش‌های تکمیل‌شده</td><td><?= number_format($totalSales) ?> ریال</td></tr>
<tr><td>مجموع مبالغ پرداخت‌شده و تأییدشده</td><td><?= number_format($collectedPayments) ?> ریال (<?= $paidOrderCount ?> سفارش)</td></tr>
<tr><td>مجموع مبلغ قبل از تخفیف در سفارش‌های پرداخت‌شده</td><td><?= number_format($paidSubtotal) ?> ریال</td></tr>
<tr><td>مجموع تخفیف ثبت‌شده در سفارش‌های پرداخت‌شده</td><td><?= number_format($paidDiscountTotal) ?> ریال</td></tr>
<tr><td>مجموع هزینه ارسال ثبت‌شده در سفارش‌های پرداخت‌شده</td><td><?= number_format($paidShippingCostTotal) ?> ریال</td></tr>
<tr><td>حاشیه ناخالص اقلام دارای بهای تمام‌شده ثبت‌شده</td><td><?= number_format($grossProductMargin) ?> ریال</td></tr>
<tr><td>تعداد اقلام دارای بهای تمام‌شده ثبت‌شده</td><td><?= number_format($knownCostUnits) ?> عدد</td></tr>
<tr><td>تعداد اقلام فاقد بهای تمام‌شده ثبت‌شده</td><td><?= number_format($unknownCostUnits) ?> عدد</td></tr>
<tr><td>مجموع سفارش‌های تکمیل‌شده</td><td><?= $completedOrderCount ?></td></tr>
<tr><td>سفارش‌های در انتظار پرداخت</td><td><?= $pendingPaymentCount ?> سفارش — <?= number_format($pendingPaymentAmount) ?> ریال</td></tr>
<tr><td>سفارش‌های لغوشده</td><td><?= $cancelledOrderCount ?></td></tr>
<tr><td>پرداخت‌های ناموفق، منقضی یا لغوشده</td><td><?= $failedPaymentCount ?></td></tr>
</table>
<h3>گزارش محصولات و موجودی انبار</h3>
<div class="summary">
<div class="metric"><strong>تعداد محصولات آماده ارسال</strong><span><?= number_format($readyStockCount) ?></span></div>
<div class="metric"><strong>مجموع موجودی آماده ارسال</strong><span><?= number_format($readyStockTotal) ?> عدد</span></div>
<div class="metric"><strong>محصولات ناموجود</strong><span><?= number_format($readyOutCount) ?></span></div>
<div class="metric"><strong>محصولات کم‌موجودی (۱ تا <?= $stockThreshold ?>)</strong><span><?= number_format($readyLowCount) ?></span></div>
</div>
<form class="date-filter" method="get">
<?php if ($dateFrom !== ''): ?><input type="hidden" name="from" value="<?= e($dateFrom) ?>"><?php endif; ?>
<?php if ($dateTo !== ''): ?><input type="hidden" name="to" value="<?= e($dateTo) ?>"><?php endif; ?>
<label>حد کم‌موجودی
<select name="low_stock">
<?php foreach ([1,3,5,10] as $limit): ?><option value="<?= $limit ?>" <?= $stockThreshold === $limit ? 'selected' : '' ?>><?= $limit ?> عدد</option><?php endforeach; ?>
</select></label>
<label>نمایش محصولات
<select name="stock_filter">
<option value="all" <?= $stockFilter === 'all' ? 'selected' : '' ?>>همه محصولات آماده ارسال</option>
<option value="low" <?= $stockFilter === 'low' ? 'selected' : '' ?>>فقط کم‌موجودی</option>
<option value="out" <?= $stockFilter === 'out' ? 'selected' : '' ?>>فقط ناموجودها</option>
</select></label>
<button type="submit">اعمال فیلتر موجودی</button>
<button type="submit" name="export" value="inventory_csv">دریافت فایل Excel/CSV</button>
</form>
<div class="wrap">
<table>
<tr><th>شناسه</th><th>کد محصول</th><th>نام محصول</th><th>دسته‌بندی</th><th>قیمت</th><th>موجودی</th><th>وضعیت</th><th>ویرایش</th></tr>
<?php while ($product = $productsResult->fetch_assoc()): ?>
<tr>
<td><?= (int)$product['id'] ?></td>
<td><?= e($product['sku'] ?? '—') ?></td>
<td><?= e($product['name']) ?></td>
<td><?= e($product['category_name']) ?></td>
<td><?= number_format((float)$product['price']) ?> ریال</td>
<td><?= number_format((int)$product['stock']) ?></td>
<td><?= (int)$product['stock'] <= 0 ? 'ناموجود' : ((int)$product['stock'] <= $stockThreshold ? 'کم‌موجودی' : 'موجود') ?></td>
<td><a href="edit_ready_product.php?id=<?= (int)$product['id'] ?>">ویرایش محصول</a></td>
</tr>
<?php endwhile; ?>
<?php if ($productsResult->num_rows === 0): ?><tr><td colspan="8">محصولی با این فیلتر پیدا نشد.</td></tr><?php endif; ?>
</table>
</div>

<form class="date-filter" method="get">
<?php if ($dateFrom !== ''): ?><input type="hidden" name="from" value="<?= e($dateFrom) ?>"><?php endif; ?>
<?php if ($dateTo !== ''): ?><input type="hidden" name="to" value="<?= e($dateTo) ?>"><?php endif; ?>
<button type="submit" name="export" value="sales_csv">دریافت گزارش فروش Excel/CSV</button>
</form>
<h3>گزارش عملکرد محصولات و فروش</h3>
<p class="range-note">این گزارش فقط اقلام سفارش‌هایی را محاسبه می‌کند که وضعیت پرداخت آن‌ها «paid» و پرداختشان تأیید شده باشد. هزینه ارسال در محاسبه نیست.</p>
<div class="summary">
<div class="metric"><strong>تعداد کالای فروخته‌شده</strong><span><?= number_format($salesUnits) ?> عدد</span></div>
<div class="metric"><strong>درآمد اقلام فروخته‌شده</strong><span><?= number_format($salesRevenue) ?> ریال</span></div>
<div class="metric"><strong>محصولات دارای فروش</strong><span><?= number_format($salesProductCount) ?></span></div>
</div>
<div class="wrap">
<table>
<tr><th>رتبه</th><th>محصول</th><th>تعداد فروخته‌شده</th><th>تعداد سفارش</th><th>درآمد فروش</th></tr>
<?php $salesRank = 0; while ($sale = $salesProductsResult->fetch_assoc()): $salesRank++; ?>
<tr><td><?= $salesRank ?></td><td><?= e($sale['product_name']) ?></td><td><?= number_format((int)$sale['units_sold']) ?></td><td><?= number_format((int)$sale['order_count']) ?></td><td><?= number_format((float)$sale['revenue']) ?> ریال</td></tr>
<?php endwhile; ?>
<?php if ($salesRank === 0): ?><tr><td colspan="5">در بازه انتخاب‌شده، فروش پرداخت‌شده‌ای برای محصولات قابل انتساب ثبت نشده است.</td></tr><?php endif; ?>
</table>
</div>
<p class="range-note">توجه: سفارش‌های قدیمی که قیمت واحد اقلام آن‌ها ذخیره نشده و سفارش‌های اختصاصی فاقد شناسه محصول کاتالوگی، در گزارش عملکرد محصولی وارد نمی‌شوند. حداکثر ۲۰ محصول برتر نمایش داده می‌شود.</p>
<h3>گزارش مشتریان و خریدها</h3>
<div class="summary">
<div class="metric"><strong>مشتریان دارای خرید پرداخت‌شده</strong><span><?= number_format($uniquePaidCustomers) ?></span></div>
<div class="metric"><strong>مشتریان با خرید تکراری</strong><span><?= number_format($repeatPaidCustomers) ?></span></div>
</div>
<p class="range-note">مجموع خرید فقط سفارش‌های دارای پرداخت تأییدشده را شامل می‌شود. سفارش‌های در انتظار پرداخت جداگانه شمرده می‌شوند. حساب‌ها با شناسه کاربری و سفارش‌های مهمان با شماره تماس گروه‌بندی شده‌اند؛ حداکثر ۵۰ مشتری برتر نمایش داده می‌شود.</p>
<form class="date-filter" method="get">
<?php if ($dateFrom !== ''): ?><input type="hidden" name="from" value="<?= e($dateFrom) ?>"><?php endif; ?>
<?php if ($dateTo !== ''): ?><input type="hidden" name="to" value="<?= e($dateTo) ?>"><?php endif; ?>
<label>جست‌وجوی مشتری
<input type="search" name="customer_search" value="<?= e($customerSearch) ?>" maxlength="100" placeholder="نام، تلفن، نام کاربری یا ایمیل">
</label>
<button type="submit">جست‌وجو</button>
<a href="admin_report.php<?= ($dateFrom !== '' || $dateTo !== '') ? '?' . http_build_query(array_filter(['from'=>$dateFrom,'to'=>$dateTo])) : '' ?>">پاک‌کردن جست‌وجو</a>
</form>
<div class="wrap">
<table>
<tr><th>مشتری</th><th>نام حساب</th><th>ایمیل حساب</th><th>شماره تماس</th><th>تعداد خرید پرداخت‌شده</th><th>مجموع خرید پرداخت‌شده</th><th>سفارش در انتظار پرداخت</th><th>آخرین خرید پرداخت‌شده</th></tr>
<?php $customerRows = 0; while ($customer = $customersResult->fetch_assoc()): $customerRows++; ?>
<tr>
<td><?= e($customer['customer_name'] ?? '—') ?></td>
<td><?= e($customer['username'] ?? 'مهمان') ?></td>
<td><?= e($customer['email'] ?? '—') ?></td>
<td><?= e($customer['phone'] ?? '—') ?></td>
<td><?= number_format((int)$customer['paid_orders']) ?></td>
<td><?= number_format((float)$customer['paid_total']) ?> ریال</td>
<td><?= number_format((int)$customer['pending_orders']) ?></td>
<td><?= e($customer['last_paid_at'] ?? '—') ?></td>
</tr>
<?php endwhile; ?>
<?php if ($customerRows === 0): ?><tr><td colspan="8">در بازه انتخاب‌شده مشتری یا سفارشی ثبت نشده است.</td></tr><?php endif; ?>
</table>
</div>
<h3>فهرست سفارش‌ها</h3>
<div class="wrap">
<table>
<tr><th>شماره</th><th>نام مشتری</th><th>تلفن</th><th>نشانی</th><th>توضیحات</th><th>محصولات سفارش</th><th>جمع کل</th><th>وضعیت سفارش</th><th>وضعیت پرداخت</th><th>وضعیت ارسال</th><th>تاریخ</th><th>جزئیات</th></tr>
<?php while ($order = $ordersResult->fetch_assoc()): ?>
<tr>
<td><?= (int)$order['id'] ?></td>
<td><?= e($order['customer_name'] ?? '—') ?></td>
<td><?= e($order['phone'] ?? '—') ?></td>
<td><?= nl2br(e($order['address'] ?? '—')) ?></td>
<td><?= nl2br(e($order['notes'] ?? '—')) ?></td>
<td><?= e($order['products_summary']) ?></td>
<td><?= number_format((float)$order['total_price']) ?> ریال</td>
<td><?= e($order['status']) ?></td>
<td><?= e($order['payment_status'] ?? 'قدیمی/نامشخص') ?></td>
<td><?= e($order['shipping_status'] ?? 'در انتظار آماده‌سازی') ?></td>
<td><?= e($order['created_at']) ?></td>
<td><a href="order_detail.php?id=<?= (int)$order['id'] ?>">مشاهده جزئیات</a></td>
</tr>
<?php endwhile; ?>
</table>
</div>
<script src="assets/js/site-locale.js?v=1"></script>
</body>
</html>