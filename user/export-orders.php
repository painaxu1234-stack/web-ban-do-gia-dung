<?php
require_once __DIR__.'/../includes/init.php';
require_once __DIR__.'/../includes/order_service.php';
require_once __DIR__.'/../includes/xlsx.php';
requireLogin();

$uid = (int)$_SESSION['user_id'];
$id = filter_var($_GET['id'] ?? 0, FILTER_VALIDATE_INT, ['options'=>['min_range'=>0]]);
if ($id === false) {
    http_response_code(400);
    exit('Mã đơn không hợp lệ.');
}
if ($id) {
    $q = $pdo->prepare('SELECT id,order_code,created_at,status,payment_status,discount_amount,shipping_fee,
        COALESCE(NULLIF(final_amount,0),total,0) AS amount FROM orders WHERE id=? AND user_id=?');
    $q->execute([$id,$uid]);
    $order = $q->fetch();
    if (!$order) {
        http_response_code(404);
        exit('Đơn hàng không tồn tại.');
    }
    $q = $pdo->prepare("SELECT COALESCE(p.name, 'Sản phẩm đã gỡ') AS product, CONCAT_WS(' ',pv.color,pv.capacity) AS variant,
        oi.quantity,oi.price FROM order_items oi LEFT JOIN products p ON p.id=oi.product_id
        LEFT JOIN product_variants pv ON pv.id=oi.variant_id WHERE oi.order_id=? ORDER BY oi.id");
    $q->execute([$id]);
    $rows = (function () use ($q, $order) {
        foreach ($q as $item) {
            yield [$item['product'], $item['variant'], (int)$item['quantity'], (float)$item['price'], (float)$item['price']*(int)$item['quantity']];
        }
        yield ['Giảm giá', '', '', '', (float)$order['discount_amount']];
        yield ['Phí giao hàng', '', '', '', (float)$order['shipping_fee']];
        yield ['Tổng tiền', '', '', '', (float)$order['amount']];
        yield ['Trạng thái', order_status_label($order['status'])];
        yield ['Thanh toán', order_payment_label($order['payment_status'])];
    })();
    xlsx_download('don-hang-'.$id.'.xlsx', ['Sản phẩm', 'Phân loại', 'Số lượng', 'Đơn giá (đ)', 'Thành tiền (đ)'], $rows);
}
$q = $pdo->prepare('SELECT id,order_code,created_at,status,payment_status,carrier,tracking_number,
    COALESCE(NULLIF(final_amount,0),total,0) AS amount FROM orders WHERE user_id=? ORDER BY id DESC');
$q->execute([$uid]);
$rows = (function () use ($q) {
    foreach ($q as $order) {
        yield [$order['order_code'] ?: 'Đơn #'.$order['id'], $order['created_at'], order_status_label($order['status']),
            order_payment_label($order['payment_status']), strtoupper($order['carrier'] ?? ''), $order['tracking_number'], (float)$order['amount']];
    }
})();
xlsx_download('lich-su-don-hang.xlsx', ['Mã đơn', 'Ngày đặt', 'Trạng thái', 'Thanh toán', 'Đơn vị vận chuyển', 'Mã vận đơn', 'Tổng tiền (đ)'], $rows);
