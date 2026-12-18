<?php
require_once __DIR__.'/shipment.php';
$shipment = shipment_carriers()[$order['carrier'] ?? ''] ?? null;
?>
<section class="border rounded p-3 mb-4" aria-label="Theo dõi vận chuyển">
    <h2 class="h6 fw-bold">Theo dõi vận chuyển</h2>
    <?php if ($order['status'] === 'cancelled'): ?>
        <p class="mb-0">Đơn hàng đã hủy.</p>
    <?php elseif (($order['shipping_method']??'delivery')==='pickup'): ?>
        <p class="mb-0">Nhận trực tiếp theo lịch hẹn. Shop sẽ liên hệ để xác nhận điểm nhận hàng; không phát sinh phí vận chuyển.</p>
    <?php elseif ($shipment && $order['tracking_number']): ?>
        <p class="mb-1"><?= sanitize($shipment[0]) ?> · Mã vận đơn <strong><?= sanitize($order['tracking_number']) ?></strong></p>
        <a href="<?= $shipment[1] ?>" target="_blank" rel="noopener noreferrer">Mở trang tra cứu của hãng</a>
        <small class="d-block text-muted">Nhập mã vận đơn trên trang của hãng để xem hành trình mới nhất.</small>
    <?php else: ?>
        <p class="mb-0 text-muted">Shop chưa cập nhật mã vận đơn.</p>
    <?php endif; ?>
</section>
