<?php
require_once __DIR__ . '/inventory_movements.php';
/**
 * آزادسازی امن موجودی سفارش‌های جدیدی که مهلت پرداختشان تمام شده است.
 * سفارش‌های قدیمی با inventory_status=NULL هرگز تحت تأثیر قرار نمی‌گیرند.
 * این تابع در ورود به checkout و پنل مدیریت سفارش‌ها اجرا می‌شود.
 */
function expirePendingPaymentOrders(mysqli $conn): void {
    $ids = [];
    $result = $conn->query("SELECT id FROM orders WHERE payment_status='pending' AND inventory_status='reserved' AND payment_expires_at IS NOT NULL AND payment_expires_at<=NOW() ORDER BY id ASC LIMIT 100");
    if (!$result) return;
    while ($row = $result->fetch_assoc()) $ids[] = (int)$row['id'];
    foreach ($ids as $id) {
        try {
            $conn->begin_transaction();
            $lock = $conn->prepare("SELECT status FROM orders WHERE id=? AND payment_status='pending' AND inventory_status='reserved' AND payment_expires_at<=NOW() FOR UPDATE");
            $lock->bind_param('i', $id);
            $lock->execute();
            $order = $lock->get_result()->fetch_assoc();
            if (!$order) { $conn->commit(); continue; }
            $lines = $conn->prepare("SELECT oi.product_id,oi.quantity,p.type FROM order_items oi LEFT JOIN products p ON p.id=oi.product_id WHERE oi.order_id=? FOR UPDATE");
            $lines->bind_param('i', $id);
            $lines->execute();
            $items = $lines->get_result();
            $restore = $conn->prepare("UPDATE products SET stock=stock+? WHERE id=? AND type='ready'");
            $stockRead = $conn->prepare("SELECT stock FROM products WHERE id=? AND type='ready' FOR UPDATE");
            while ($item = $items->fetch_assoc()) {
                if (($item['type'] ?? '') === 'ready') {
                    $qty=(int)$item['quantity']; $pid=(int)$item['product_id'];
                    $stockRead->bind_param('i',$pid); $stockRead->execute(); $stockRow=$stockRead->get_result()->fetch_assoc();
                    if ($stockRow) {
                        $before=(int)$stockRow['stock'];
                        $restore->bind_param('ii',$qty,$pid);
                        if (!$restore->execute()) throw new RuntimeException('stock restore failed');
                        recordInventoryMovement($conn,$pid,'payment_expiry_release',$qty,$before,$before+$qty,$id,'پایان مهلت پرداخت و آزادسازی رزرو',0);
                    }
                }
            }
            $update = $conn->prepare("UPDATE orders SET inventory_status='released',payment_status='expired',status='لغو شد' WHERE id=? AND inventory_status='reserved' AND payment_status='pending'");
            $update->bind_param('i',$id);
            if (!$update->execute()) throw new RuntimeException('order expiry update failed');
            $redemption = $conn->prepare("UPDATE discount_redemptions SET status='released',updated_at=NOW() WHERE order_id=? AND status='reserved'");
            if ($redemption) { $redemption->bind_param('i',$id); if (!$redemption->execute()) throw new RuntimeException('discount release failed'); }
            $paymentCancel = $conn->prepare("UPDATE payment_transactions SET status='cancelled',updated_at=NOW() WHERE order_id=? AND status IN ('pending','redirected')");
            if ($paymentCancel) { $paymentCancel->bind_param('i',$id); if (!$paymentCancel->execute()) throw new RuntimeException('payment transaction expiry update failed'); }
            $history = $conn->prepare("INSERT INTO order_status_history(order_id,event_type,old_value,new_value,note,changed_by) VALUES(?,'status',?,'لغو شد','مهلت پرداخت به پایان رسید و رزرو موجودی آزاد شد',0)");
            if ($history) { $old=(string)$order['status']; $history->bind_param('is',$id,$old); if (!$history->execute()) throw new RuntimeException('history insert failed'); }
            $conn->commit();
        } catch (Throwable $e) {
            $conn->rollback();
            error_log('Pending order expiry failed for order '.$id.': '.$e->getMessage());
        }
    }
}
