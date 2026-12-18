<?php
function order_status_label(?string $status): string {
    return ['pending'=>'Chờ xử lý','processing'=>'Đang xử lý','shipping'=>'Đang giao','delivered'=>'Đã giao',
        'completed'=>'Hoàn thành','cancelled'=>'Đã hủy'][$status] ?? 'Đang cập nhật';
}

function order_payment_label(?string $status): string {
    return ['pending'=>'Chờ thanh toán','paid'=>'Đã thanh toán','failed'=>'Chưa hoàn tất',
        'refunded'=>'Đã hoàn tiền'][$status] ?? 'Đang cập nhật';
}
function order_shipping_label(array $order): string {
    if(($order['shipping_method']??'')==='mixed')return 'Giao tận nơi và nhận trực tiếp theo từng món · Phí '.number_format($order['shipping_fee']??0,0,',','.').' đ';
    if(($order['shipping_method']??'')==='pickup')return 'Nhận trực tiếp theo địa điểm đã thống nhất';
    $fee=(float)($order['shipping_fee']??0);
    return $fee>0?'Phí vận chuyển: '.number_format($fee,0,',','.').' đ':'Miễn phí vận chuyển';
}
function order_item_delivery_label(array $item): string {
    if(($item['fulfillment_method']??'')==='pickup')return 'Hẹn nhận trực tiếp'.(!empty($item['fulfillment_area'])?' · '.$item['fulfillment_area']:'');
    return ($item['fulfillment_method']??'')==='delivery'?'Giao đến địa chỉ nhận':'';
}

function order_next_states(string $current): array {
    return ['pending'=>['processing','cancelled'],'processing'=>['shipping','cancelled'],'shipping'=>['delivered'],
        'delivered'=>['completed'],'completed'=>[],'cancelled'=>[]][$current]??[];
}
function order_change_status(PDO $pdo,int $id,string $next,?int $owner=null,string $reason='',bool $confirmCod=false,bool $confirmTransfer=false): void {
    $pdo->beginTransaction();
    try{
        $q=$pdo->prepare('SELECT * FROM orders WHERE id=? FOR UPDATE');$q->execute([$id]);$order=$q->fetch();
        if(!$order||($owner!==null&&(int)$order['user_id']!==$owner)){throw new RuntimeException('Đơn hàng không tồn tại hoặc không thuộc tài khoản này.');}
        $current=$order['status'];
        $wasRecognized=$order['payment_status']==='paid'&&in_array($current,['delivered','completed'],true);
        if($owner!==null&&($next!=='cancelled'||$current!=='pending')){throw new RuntimeException('Chỉ có thể hủy đơn đang chờ xử lý.');}
        if($next!==$current&&!in_array($next,order_next_states($current),true)){throw new RuntimeException('Không thể chuyển đơn sang trạng thái này.');}
        if(in_array($order['payment_method'],['vnpay','bank_transfer','transfer'],true)&&$order['payment_status']!=='paid'&&!$confirmTransfer&&in_array($next,['processing','shipping','delivered','completed'],true)){throw new RuntimeException('Cần xác nhận đã nhận tiền thanh toán trực tuyến hoặc chuyển khoản trước khi xử lý giao hàng.');}
        if($confirmCod){
            if($owner!==null||$order['payment_method']!=='cod'||$order['payment_status']==='refunded'||!in_array($next,['delivered','completed'],true)){throw new RuntimeException('Chỉ xác nhận thu COD cho đơn đã giao, chưa hoàn tiền.');}
            $pdo->prepare("UPDATE orders SET payment_status='paid' WHERE id=?")->execute([$id]);$order['payment_status']='paid';
        }
        if ($confirmTransfer) {
            if ($owner!==null || !in_array($order['payment_method'],['bank_transfer','transfer'],true)
                || $next==='cancelled' || $order['payment_status']==='refunded') {
                throw new RuntimeException('Chỉ xác nhận khi đã đối chiếu tiền chuyển khoản của đơn còn hiệu lực.');
            }
            $pdo->prepare("UPDATE orders SET payment_status='paid' WHERE id=?")->execute([$id]);
            $order['payment_status']='paid';
        }
        if($next==='completed'&&$order['payment_status']!=='paid'){throw new RuntimeException('Cần xác nhận đã thu tiền trước khi hoàn tất đơn.');}
        if($next==='cancelled'&&$current!=='cancelled'&&!$order['inventory_restored']){
            $q=$pdo->prepare('SELECT product_id,variant_id,quantity FROM order_items WHERE order_id=? ORDER BY product_id,variant_id');$q->execute([$id]);
            foreach($q->fetchAll() as $item){
                $pdo->prepare('UPDATE products SET stock=stock+? WHERE id=?')->execute([$item['quantity'],$item['product_id']]);
                if($item['variant_id']){$pdo->prepare('UPDATE product_variants SET stock=stock+? WHERE id=? AND product_id=?')->execute([$item['quantity'],$item['variant_id'],$item['product_id']]);}
            }
            $pdo->prepare('UPDATE orders SET inventory_restored=1,cancel_reason=? WHERE id=?')->execute([$reason,$id]);
        }
        if (!$wasRecognized && $order['payment_status']==='paid' && in_array($next,['delivered','completed'],true)) {
            $pdo->prepare('UPDATE orders SET status=?,revenue_at=COALESCE(revenue_at,NOW()) WHERE id=?')->execute([$next,$id]);
        } else {
            $pdo->prepare('UPDATE orders SET status=? WHERE id=?')->execute([$next,$id]);
        }
        $pdo->commit();
    }catch(Throwable $e){if($pdo->inTransaction()){$pdo->rollBack();}throw $e;}
}
