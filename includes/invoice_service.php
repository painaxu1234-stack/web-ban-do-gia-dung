<?php
require_once __DIR__.'/order_service.php';
function invoice_code(array $order): string {
    return trim((string)($order['order_code']??''))?:'GD'.str_pad((string)(int)$order['id'],8,'0',STR_PAD_LEFT);
}
function invoice_payment_method(string $method): string {
    return ['cod'=>'Thanh toán khi nhận hàng','bank_transfer'=>'Chuyển khoản ngân hàng','transfer'=>'Chuyển khoản ngân hàng','vnpay'=>'VNPAY'][$method]??$method;
}
function invoice_load(PDO $pdo,int $id,?int $owner): ?array {
    if($id<1)return null;
    $q=$pdo->prepare('SELECT * FROM orders WHERE id=?'.($owner!==null?' AND user_id=?':''));
    $q->execute($owner!==null?[$id,$owner]:[$id]);$order=$q->fetch();if(!$order)return null;
    $q=$pdo->prepare("SELECT oi.quantity,oi.price,oi.fulfillment_method,oi.fulfillment_area,COALESCE(NULLIF(oi.product_name,''),p.name,'Sản phẩm đã gỡ') AS name,
        COALESCE(oi.variant_name,CONCAT_WS(' ',pv.color,pv.capacity),'') AS variant
        FROM order_items oi LEFT JOIN products p ON p.id=oi.product_id LEFT JOIN product_variants pv ON pv.id=oi.variant_id
        WHERE oi.order_id=? ORDER BY oi.id");$q->execute([$id]);$items=$q->fetchAll();
    $subtotal=(int)round(array_sum(array_map(fn($i)=>(int)$i['quantity']*(float)$i['price'],$items)));
    $discount=(int)round((float)($order['discount_amount']??0));$shipping=(int)round((float)($order['shipping_fee']??0));
    $total=$order['final_amount']!==null && ((float)$order['final_amount']>0 || (float)($order['total']??0)===0.0)
        ? (int)round((float)$order['final_amount']) : (int)round((float)$order['total']);
    return ['order'=>$order,'items'=>$items,'subtotal'=>$subtotal,'discount'=>$discount,'shipping'=>$shipping,'total'=>$total];
}
function invoice_money(int|float $value): string {return number_format($value,0,',','.').' đ';}
function invoice_pdf(array $invoice): string {
    require_once __DIR__.'/invoice_pdf.php';
    $pdf=new ShopInvoicePdf();$pdf->renderInvoice($invoice);
    return $pdf->output();
}
