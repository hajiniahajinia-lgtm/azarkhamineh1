<?php
session_start();
require_once __DIR__ . '/db.php';
if (empty($_SESSION['buy_csrf'])) $_SESSION['buy_csrf'] = bin2hex(random_bytes(32));
$buyCsrf = $_SESSION['buy_csrf'];
$productId = filter_input(INPUT_GET, 'product_id', FILTER_VALIDATE_INT) ?: 0;
if ($productId < 1) { http_response_code(400); exit('محصول ارسال نشده یا نامعتبر است.'); }
$stmt = $conn->prepare('SELECT id,name,price,type,stock FROM products WHERE id=? LIMIT 1');
$stmt->bind_param('i', $productId);
$stmt->execute();
$product = $stmt->get_result()->fetch_assoc();
if (!$product) { http_response_code(404); exit('محصول مورد نظر پیدا نشد.'); }
function e($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
?><!doctype html><html lang="fa"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>ثبت سفارش - <?=e($product['name'])?></title><style>
body{font-family:tahoma;direction:rtl;background:#f7f7f7}.container{box-sizing:border-box;width:90%;max-width:500px;margin:40px auto;background:#fff;padding:20px;border-radius:8px;box-shadow:0 0 10px #ccc}input,textarea{box-sizing:border-box;width:100%;padding:10px;margin:8px 0;border:1px solid #ccc;border-radius:5px}button{width:100%;padding:12px;background:#008c7f;color:white;border:0;border-radius:5px;cursor:pointer;font-size:16px}h2{text-align:center}
</style></head><body><main class="container"><h2>ثبت سفارش: <?=e($product['name'])?></h2><p>قیمت واحد: <?=number_format((float)$product['price'])?> ریال</p><?php if(($product['type']??'')==='ready'):?><p>موجودی فعلی: <?=(int)$product['stock']?></p><?php else:?><p>این محصول به‌صورت سفارشی تولید می‌شود.</p><?php endif;?><form action="buy_process.php" method="post"><input type="hidden" name="csrf_token" value="<?=e($buyCsrf)?>"><input type="hidden" name="product_id" value="<?=(int)$product['id']?>"><label>تعداد</label><input type="number" name="quantity" value="1" min="1" max="999" required><label>نام مشتری</label><input type="text" name="customer_name" required><label>تلفن</label><input type="text" name="phone" required><label>آدرس</label><textarea name="address" rows="3" required></textarea><label>توضیحات اضافی</label><textarea name="notes" rows="3"></textarea><button type="submit">ثبت سفارش 🛒</button></form><p><a href="cart.php">مشاهده سبد خرید</a></p></main><script src="assets/js/site-locale.js?v=1"></script>
</body></html>