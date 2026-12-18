<?php
if(!isset($pdo) || !defined('BASE_URL') || !array_key_exists('invoiceOwner',get_defined_vars())){http_response_code(404);exit;}
require_once __DIR__.'/invoice_service.php';
header('Cache-Control: no-store, private');header('X-Content-Type-Options: nosniff');header('X-Robots-Tag: noindex, nofollow');
$id=filter_var($_GET['id']??0,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
$invoice=$id!==false?invoice_load($pdo,$id,$invoiceOwner):null;
if(!$invoice){http_response_code(404);exit('Hóa đơn không tồn tại hoặc không thuộc tài khoản này.');}
$o=$invoice['order'];$code=invoice_code($o);$pdfError='';
if(($_GET['format']??'')==='pdf') {
    try {
        $pdf=invoice_pdf($invoice);
        header('Content-Type: application/pdf');header('Content-Disposition: attachment; filename="hoa-don-'.(int)$o['id'].'.pdf"');header('Content-Length: '.strlen($pdf));echo $pdf;exit;
    } catch(RuntimeException $e){http_response_code(503);$pdfError=$e->getMessage();}
}
$paymentClass=in_array($o['payment_status'],['paid','pending','failed','refunded'],true)?$o['payment_status']:'pending';
$itemCount=array_sum(array_column($invoice['items'],'quantity'));
$invoiceIcon=static function(string $type): string {
    $paths=['back'=>'<path d="m12 5-7 7 7 7M5 12h14"/>','download'=>'<path d="M12 3v12m-4-4 4 4 4-4M5 16v4h14v-4"/>',
        'print'=>'<path d="M7 8V3h10v5M7 17H4V9h16v8h-3M7 14h10v7H7zM17 11h.01"/>',
        'home'=>'<path d="m3 10 9-7 9 7M5 9v11h14V9M9 20v-7h6v7"/>'];
    return '<svg class="invoice-icon" viewBox="0 0 24 24" aria-hidden="true">'.$paths[$type].'</svg>';
};
?>
<!doctype html>
<html lang="vi">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Hóa đơn <?= sanitize($code) ?> · Gia Dụng Shop</title>
    <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/invoice.css?v=<?= filemtime(__DIR__.'/../assets/css/invoice.css') ?>">
</head>
<body>
<nav class="invoice-toolbar" aria-label="Tùy chọn hóa đơn">
    <a class="invoice-back" href="<?= BASE_URL.($invoiceOwner===null?'/admin/order_detail.php?id=':'/user/orders.php?id=').(int)$o['id'] ?>"><?= $invoiceIcon('back') ?> Chi tiết đơn hàng</a>
    <div class="invoice-actions">
        <button class="invoice-button" id="printInvoice" type="button"><?= $invoiceIcon('print') ?> In hóa đơn</button>
        <a class="invoice-button primary" href="?id=<?= (int)$o['id'] ?>&amp;format=pdf"><?= $invoiceIcon('download') ?> Tải hóa đơn PDF</a>
    </div>
</nav>
<?php if($pdfError): ?><p class="invoice-error" role="alert"><?= sanitize($pdfError) ?> Bạn vẫn có thể bấm In hóa đơn và lưu PDF.</p><?php endif; ?>
<main class="invoice-paper">
    <div class="invoice-brand-row">
        <div class="invoice-brand"><span class="invoice-brand-mark"><?= $invoiceIcon('home') ?></span><div><strong>Gia Dụng Shop</strong><small>Gia dụng cho mọi tổ ấm</small></div></div>
        <div class="invoice-contact">Hỗ trợ đơn hàng<strong>036.553.9435</strong></div>
    </div>
    <header class="invoice-heading">
        <div><p class="invoice-eyebrow">CHỨNG TỪ ĐƠN HÀNG</p><h1>Hóa đơn bán hàng</h1><span class="invoice-status <?= $paymentClass ?>"><?= order_payment_label($o['payment_status']) ?></span></div>
        <dl class="invoice-reference"><dt>Mã đơn hàng</dt><dd class="invoice-number"><?= sanitize($code) ?></dd><dt>Ngày đặt hàng</dt><dd><?= date('d/m/Y · H:i',strtotime($o['created_at'])) ?></dd></dl>
    </header>
    <div class="invoice-parties">
        <section aria-labelledby="invoiceCustomer"><h2 class="invoice-section-label" id="invoiceCustomer">THÔNG TIN KHÁCH HÀNG</h2><p class="invoice-customer-name"><?= sanitize($o['fullname']) ?></p><p class="invoice-detail"><?= sanitize($o['phone']) ?><?php if($o['email']): ?><br><?= sanitize($o['email']) ?><?php endif; ?></p></section>
        <section aria-labelledby="invoiceDelivery"><h2 class="invoice-section-label" id="invoiceDelivery"><?= $o['shipping_method']==='pickup'?'THÔNG TIN NHẬN HÀNG':'ĐỊA CHỈ NHẬN HÀNG' ?></h2><p class="invoice-detail invoice-address"><?= nl2br(sanitize($o['shipping_address'])) ?></p><p class="invoice-fulfillment"><?= sanitize(order_shipping_label($o)) ?></p></section>
    </div>
    <dl class="invoice-payment-strip"><div><dt>Phương thức thanh toán</dt><dd><?= sanitize(invoice_payment_method($o['payment_method'])) ?></dd></div><div><dt>Trạng thái đơn hàng</dt><dd><?= order_status_label($o['status']) ?></dd></div></dl>
    <section aria-labelledby="invoiceItems">
        <div class="invoice-items-heading"><h2 id="invoiceItems">Chi tiết sản phẩm</h2><span><?= count($invoice['items']) ?> mặt hàng · <?= (int)$itemCount ?> sản phẩm</span></div>
        <table class="invoice-table">
            <caption class="invoice-sr-only">Danh sách sản phẩm và số tiền trong đơn <?= sanitize($code) ?></caption>
            <colgroup><col><col><col><col></colgroup>
            <thead><tr><th scope="col">Sản phẩm</th><th scope="col">SL</th><th scope="col">Đơn giá</th><th scope="col">Thành tiền</th></tr></thead>
            <tbody><?php foreach($invoice['items'] as $item): ?>
                <tr><td><span class="invoice-item-name"><?= sanitize($item['name']) ?></span><?php if($item['variant']!==''): ?><span class="invoice-item-variant"><?= sanitize($item['variant']) ?></span><?php endif; ?><?php if($delivery=order_item_delivery_label($item)): ?><span class="invoice-item-fulfillment"><?= sanitize($delivery) ?></span><?php endif; ?></td><td data-label="Số lượng"><?= (int)$item['quantity'] ?></td><td data-label="Đơn giá"><span class="invoice-money"><?= invoice_money((float)$item['price']) ?></span></td><td data-label="Thành tiền"><span class="invoice-money"><?= invoice_money((int)$item['quantity']*(float)$item['price']) ?></span></td></tr>
            <?php endforeach; ?></tbody>
        </table>
    </section>
    <div class="invoice-bottom">
        <section class="invoice-thanks"><h2>Cảm ơn bạn đã tin chọn Gia Dụng Shop.</h2><p>Vui lòng giữ hóa đơn và mã đơn hàng để thuận tiện khi cần hỗ trợ hoặc bảo hành.</p></section>
        <section class="invoice-totals" aria-label="Tổng giá trị đơn hàng">
            <div class="invoice-totals-row"><span class="invoice-totals-label">Tạm tính</span><span class="invoice-money"><?= invoice_money($invoice['subtotal']) ?></span></div>
            <div class="invoice-totals-row"><span class="invoice-totals-label">Giảm giá<?php if($o['voucher_code']): ?><small class="invoice-voucher">Mã <?= sanitize($o['voucher_code']) ?></small><?php endif; ?></span><span class="invoice-money"><?= $invoice['discount']>0?'−':'' ?><?= invoice_money($invoice['discount']) ?></span></div>
            <div class="invoice-totals-row"><span class="invoice-totals-label">Vận chuyển</span><span class="invoice-money"><?= invoice_money($invoice['shipping']) ?></span></div>
            <div class="invoice-total"><span>Tổng cộng</span><strong class="invoice-money"><?= invoice_money($invoice['total']) ?></strong></div>
        </section>
    </div>
    <footer class="invoice-note"><p>Chứng từ được xuất từ đơn hàng đã lưu. Trạng thái thanh toán được ghi ở đầu hóa đơn.<br>Không thay thế hóa đơn điện tử có mã của cơ quan thuế.</p><span>GIA DỤNG SHOP</span></footer>
</main>
<script>document.getElementById('printInvoice').addEventListener('click',()=>window.print());</script>
</body>
</html>
