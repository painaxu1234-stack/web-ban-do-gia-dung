<?php
function shipment_carriers(): array {
    return [
        'ghn' => ['Giao Hàng Nhanh (GHN)', 'https://ghn.vn/blogs/trang-thai-don-hang'],
        'ghtk' => ['Giao Hàng Tiết Kiệm (GHTK)', 'https://ghtk.vn/'],
    ];
}

function shipment_save(PDO $pdo, int $orderId, string $carrier, string $code): void {
    $code = trim($code);
    if (($carrier !== '' || $code !== '') && (!isset(shipment_carriers()[$carrier]) || !preg_match('/^[A-Za-z0-9][A-Za-z0-9.-]{1,59}$/D', $code))) {
        throw new RuntimeException('Chọn đơn vị giao hàng và nhập mã vận đơn hợp lệ.');
    }
    $q = $pdo->prepare("UPDATE orders SET carrier=?, tracking_number=? WHERE id=? AND status<>'cancelled'");
    $q->execute([$carrier ?: null, $code ?: null, $orderId]);
    if (!$q->rowCount()) {
        $q = $pdo->prepare("SELECT 1 FROM orders WHERE id=? AND status<>'cancelled'");
        $q->execute([$orderId]);
        if (!$q->fetchColumn()) {
            throw new RuntimeException('Đơn không tồn tại hoặc đã hủy.');
        }
    }
}
