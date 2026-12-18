<?php
require_once __DIR__.'/voucher_service.php';
function checkout_items(PDO $pdo, array $cart, bool $lock = false, ?int $buyer = null): array {
    if (!$cart || count($cart) > 100) { throw new RuntimeException('Giỏ hàng trống hoặc vượt quá số sản phẩm cho phép.'); }
    // Keep concurrent checkouts consistent when they contain the same goods in a different order.
    if($lock)uasort($cart,static fn($a,$b)=>[(int)($a['product_id']??0),(int)($a['variant_id']??0)]<=>[(int)($b['product_id']??0),(int)($b['variant_id']??0)]);
    $items = [];$productQuantities=[];$variantQuantities=[];
    foreach ($cart as $key => $item) {
        $pid = filter_var($item['product_id'] ?? null, FILTER_VALIDATE_INT);
        $qty = filter_var($item['qty'] ?? null, FILTER_VALIDATE_INT);
        $vid = filter_var($item['variant_id'] ?? 0,FILTER_VALIDATE_INT);
        if (!$pid || $pid<1 || !$qty || $qty < 1 || $qty > 999 || $vid===false || $vid < 0) { throw new RuntimeException('Số lượng sản phẩm không hợp lệ.'); }
        $productQuantities[$pid]=($productQuantities[$pid]??0)+$qty;
        $stmt = $pdo->prepare('SELECT * FROM products WHERE id=?' . ($lock ? ' FOR UPDATE' : ''));
        $stmt->execute([$pid]);
        $p = $stmt->fetch();
        if (!$p || $p['stock'] < $productQuantities[$pid]) { throw new RuntimeException('Sản phẩm không tồn tại hoặc không đủ tồn kho.'); }
        $listingQuery=$pdo->prepare('SELECT * FROM resale_listings WHERE product_id=?');
        $listingQuery->execute([$pid]);$listing=$listingQuery->fetch();
        if($listing && ($listing['state']!=='approved' || $vid!==0)) throw new RuntimeException('Món đồ chợ đã ngừng bán hoặc phân loại không hợp lệ.');
        if($listing && (int)$listing['seller_id']===($buyer??(int)($_SESSION['user_id']??0))) throw new RuntimeException('Bạn không thể đặt mua món đồ do chính mình đăng bán.');
        $v = null;
        if ($vid) {
            $stmt = $pdo->prepare('SELECT * FROM product_variants WHERE id=? AND product_id=?' . ($lock ? ' FOR UPDATE' : ''));
            $stmt->execute([$vid, $pid]);
            $v = $stmt->fetch();
            $variantQuantities[$vid]=($variantQuantities[$vid]??0)+$qty;
            if (!$v || $v['stock'] < $variantQuantities[$vid]) { throw new RuntimeException('Phân loại sản phẩm đã hết hàng hoặc không hợp lệ.'); }
        } elseif (!$listing) {
            $stmt=$pdo->prepare('SELECT id FROM product_variants WHERE product_id=? LIMIT 1');$stmt->execute([$pid]);
            if($stmt->fetchColumn()){throw new RuntimeException('Vui lòng chọn phân loại sản phẩm.');}
        }
        $items[$key] = ['product_id' => $pid, 'variant_id' => $vid ?: null, 'qty' => $qty, 'is_resale'=>(bool)$listing,
            'name' => $p['name'], 'variant_name' => $v ? trim($v['color'] . ' ' . $v['capacity']) : '',
            'image' => !empty($v['image']) ? $v['image'] : $p['image'],
            'price' => $listing ? (int)($listing['price']??$p['price']) : (int)round($p['price'] * (100 - $p['discount']) / 100 + ($v['price_add'] ?? 0))];
    }
    return $items;
}
function checkout_subtotal(array $items): int {
    return (int)array_sum(array_map(fn($i) => $i['qty'] * $i['price'], $items));
}
function checkout_voucher_base(array $items,array $voucher=[]): int {
    $scope=$voucher['applies_to']??'shop';
    if(!in_array($scope,['shop','market','all'],true))throw new RuntimeException('Phạm vi voucher không hợp lệ.');
    return checkout_subtotal(array_filter($items,static fn($item)=>$scope==='all'||($scope==='market'?!empty($item['is_resale']):empty($item['is_resale']))));
}
function checkout_discount(array $voucher, int $subtotal): int {
    if($subtotal<=0)throw new RuntimeException('Giỏ hàng chưa có sản phẩm thuộc phạm vi áp dụng của voucher này.');
    if ($subtotal < $voucher['min_order']) { throw new RuntimeException('Đơn hàng chưa đạt giá trị tối thiểu để dùng mã giảm giá.'); }
    return min($subtotal, max(0, (int)round($voucher['discount_type'] === 'percent' ? $subtotal * $voucher['discount_value'] / 100 : $voucher['discount_value'])));
}
