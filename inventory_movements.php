<?php
/**
 * ثبت تغییر موجودی در همان تراکنش عملیات اصلی.
 * فراخوانی این تابع باید داخل transaction انجام شود.
 */
function recordInventoryMovement(
    mysqli $conn,
    int $productId,
    string $movementType,
    int $quantityChange,
    int $stockBefore,
    int $stockAfter,
    ?int $orderId,
    string $reason,
    ?int $changedBy
): void {
    if ($quantityChange === 0) return;
    $stmt = $conn->prepare('INSERT INTO inventory_movements
        (product_id,movement_type,quantity_change,stock_before,stock_after,order_id,reason,changed_by)
        VALUES (?,?,?,?,?,?,?,?)');
    if (!$stmt) throw new RuntimeException('آماده‌سازی ثبت گردش موجودی ناموفق بود.');
    $stmt->bind_param('isiiiisi', $productId, $movementType, $quantityChange, $stockBefore, $stockAfter, $orderId, $reason, $changedBy);
    if (!$stmt->execute()) throw new RuntimeException('ثبت گردش موجودی ناموفق بود.');
    $stmt->close();
}
