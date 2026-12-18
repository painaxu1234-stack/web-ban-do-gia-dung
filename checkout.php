<?php
require_once __DIR__.'/includes/init.php';
require_once __DIR__.'/includes/checkout_service.php';
require_once __DIR__.'/includes/vnpay.php';
require_once __DIR__.'/includes/marketplace_shipping.php';
requireLogin();
$error=''; $cart=[];
try {
    if (!empty($_SESSION['direct_buy'])) {
        $i=$_SESSION['direct_buy'];
        $cart=['direct_'.$i['product_id'].'_'.($i['variant_id']??0)=>$i];
        $_SESSION['checkout_mode']='direct'; unset($_SESSION['direct_buy']);
    } elseif (($_SESSION['checkout_mode']??'')==='direct' && !empty($_SESSION['checkout_cart_override']) && !isset($_GET['items'])) {
        $cart=$_SESSION['checkout_cart_override'];
    } else {
        $full=$_SESSION['cart']??[];
        $keys=isset($_GET['items']) ? explode(',',$_GET['items']) : ($_SESSION['selected_cart_items']??array_keys($full));
        $cart=array_intersect_key($full,array_flip($keys)); $_SESSION['checkout_mode']='cart';
    }
    $cart=checkout_items($pdo,$cart);
    $old=$_SESSION['checkout_cart_override']??[];
    if ($old!==$cart || empty($_SESSION['checkout_request_key'])) { $_SESSION['checkout_request_key']=bin2hex(random_bytes(16)); }
    $_SESSION['checkout_cart_override']=$cart;
} catch (RuntimeException $e) {
    $error=$e instanceof PDOException?'Chưa tải được giỏ hàng. Vui lòng thử lại.':$e->getMessage();
    $cart=[];
    unset($_SESSION['checkout_cart_override'],$_SESSION['checkout_request_key']);
}
$user=account_user();
$q=$pdo->prepare('SELECT * FROM user_addresses WHERE user_id=? ORDER BY is_default DESC,id DESC');$q->execute([$_SESSION['user_id']]);$addresses=$q->fetchAll();
$vouchers=voucher_available($pdo,(int)$_SESSION['user_id']);
$subtotal=checkout_subtotal($cart);
$shippingOptions=[];$shippingSelection=[];$shippingFee=0;
try {
    $shippingOptions=marketplace_shipping_options($pdo,$cart);
    foreach($shippingOptions as $pid=>$option)$shippingSelection[$pid]=$option['fee']===null?'pickup':'delivery';
    $shippingQuote=marketplace_shipping_quote($pdo,$cart,'delivery',$shippingSelection);
    $shippingFee=$shippingQuote['fee'];
} catch(RuntimeException $exception) {
    $error=$exception instanceof PDOException?'Chưa tải được thông tin nhận hàng. Vui lòng thử lại.':$exception->getMessage();
}
$hasShopItems=(bool)array_filter($cart,static fn($item)=>empty($item['is_resale']));
$bankReady=app_env('BANK_BIN') && app_env('BANK_ACCOUNT') && app_env('BANK_ACCOUNT_NAME');
$page_title='Thanh toán'; require __DIR__.'/includes/header.php';
?>
<main class="container checkout-page py-5">
<nav class="shop-breadcrumb" aria-label="Điều hướng"><a href="<?= BASE_URL ?>/cart/">Giỏ hàng</a><span>/</span><strong>Thanh toán</strong><span>/</span><span>Hoàn tất</span></nav>
<div class="page-heading"><h1>Thanh toán</h1><p>Kiểm tra đơn hàng và thông tin nhận hàng.</p></div>
<?php if ($error): ?><div class="alert alert-warning"><?= sanitize($error) ?> <a href="<?= BASE_URL ?>/cart/">Quay lại giỏ hàng</a></div>
<?php else: ?>
<form id="checkoutForm"><input type="hidden" name="shipping_method" value="delivery"><input type="hidden" name="shipping_selection" id="shippingSelection" value="<?= sanitize(json_encode((object)$shippingSelection)) ?>"><input type="hidden" name="csrf" value="<?= sanitize($_SESSION['csrf']) ?>"><input type="hidden" name="request_key" value="<?= sanitize($_SESSION['checkout_request_key']) ?>"><input type="hidden" name="quoted_shipping_fee" id="quotedShippingFee" value="<?= $shippingFee ?>">
<div class="row g-4"><div class="col-lg-7">
<section class="shop-panel"><h2 class="h5 mb-4">Thông tin nhận hàng</h2><div class="row g-3">
<div class="col-sm-6"><label for="fullname" class="form-label">Họ và tên</label><input id="fullname" name="fullname" class="form-control" maxlength="100" minlength="2" autocomplete="name" value="<?= sanitize(account_display_name($user)) ?>" required></div>
<div class="col-sm-6"><label for="phone" class="form-label">Số điện thoại</label><input id="phone" name="phone" class="form-control" type="tel" pattern="0[0-9]{9}" maxlength="10" autocomplete="tel" value="<?= sanitize($user['phone']??'') ?>" placeholder="09xxxxxxxx" required></div>
<div class="col-12"><label for="email" class="form-label">Email (không bắt buộc)</label><input id="email" name="email" class="form-control" type="email" maxlength="100" autocomplete="email" value="<?= sanitize(str_ends_with($user['email']??'','@social.invalid')?'':($user['email']??'')) ?>"></div>
<?php if ($addresses): ?><div class="col-12"><label for="savedAddress" class="form-label">Địa chỉ đã lưu</label><select id="savedAddress" class="form-select"><option value="">Nhập địa chỉ mới</option><?php foreach($addresses as $a): ?><option value="<?= sanitize($a['address']) ?>"><?= sanitize($a['address']) ?></option><?php endforeach; ?></select></div><?php endif; ?>
<div class="col-12"><label for="address" class="form-label">Địa chỉ nhận hàng</label><textarea id="address" name="address" class="form-control" minlength="10" maxlength="2000" autocomplete="street-address" rows="2" placeholder="Số nhà, đường, phường/xã, tỉnh/thành phố" required><?= sanitize($addresses[0]['address']??'') ?></textarea></div>
<div class="col-12"><label for="order_note" class="form-label">Ghi chú (không bắt buộc)</label><textarea id="order_note" name="order_note" class="form-control" maxlength="2000" rows="2" placeholder="Lưu ý khi giao hàng..."></textarea></div></div></section>
<section class="shop-panel mt-4"><h2 class="h5">Cách nhận hàng</h2>
<p class="text-muted">Chọn cách nhận cho từng món. Phí giao hàng tính theo số kiện thực tế, mỗi sản phẩm một kiện.</p>
<?php if($hasShopItems): ?><div class="checkout-shop-delivery"><i class="bi bi-shop" aria-hidden="true"></i><span><strong>Hàng của Gia Dụng Shop</strong><small>Giao tận nơi miễn phí đến địa chỉ nhận.</small></span></div><?php endif; ?>
<?php foreach($shippingOptions as $option): $pid=$option['product_id']; ?>
<fieldset class="checkout-shipment"><legend><?= sanitize($option['title']) ?> <small>· <?= (int)$option['qty'] ?> món</small></legend>
<label class="checkout-method <?= $option['fee']===null?'unavailable':'' ?>"><input type="radio" name="delivery_<?= $pid ?>" data-shipping="<?= $pid ?>" data-fee="<?= (int)$option['fee'] ?>" value="delivery" <?= $option['fee']===null?'disabled':'checked' ?>><span><strong>Giao tận nơi</strong><small><?= $option['fee']===null?'Chưa hỗ trợ giao tận nơi':number_format($option['fee'],0,',','.').'đ / '.(int)$option['qty'].' kiện' ?></small></span></label>
<label class="checkout-method"><input type="radio" name="delivery_<?= $pid ?>" data-shipping="<?= $pid ?>" data-fee="0" value="pickup" <?= $option['fee']===null?'checked':'' ?>><span><strong>Hẹn nhận trực tiếp · miễn phí</strong><small>Khu vực: <?= sanitize($option['area']) ?>. Nhắn người bán để thống nhất điểm và giờ nhận.</small></span></label>
<?php if($option['reason']): ?><p class="checkout-delivery-note"><i class="bi bi-info-circle" aria-hidden="true"></i> <?= sanitize($option['reason']) ?></p><?php endif; ?>
<a class="small" href="<?= BASE_URL ?>/user/messages.php?listing=<?= (int)$option['listing_id'] ?>" target="_blank" rel="noopener">Nhắn người bán <i class="bi bi-arrow-up-right" aria-hidden="true"></i></a>
</fieldset><?php endforeach; ?>
<?php if($shippingOptions): ?><a class="small" href="<?= BASE_URL ?>/marketplace/policy.php" target="_blank" rel="noopener">Xem biểu phí và quy trình nhận hàng</a><?php endif; ?>
</section>
<section class="shop-panel mt-4"><h2 class="h5 mb-4">Thanh toán</h2>
<label class="checkout-method"><input type="radio" name="payment_method" value="cod" checked><span><strong>Thanh toán khi nhận hàng</strong><small>Thanh toán khi nhận hàng. Shop đối soát tiền thu hộ; nhận trực tiếp thì thanh toán với shop.</small></span><span class="method-tag">COD</span></label>
<?php if(vnpay_ready()): ?><label class="checkout-method <?= vnpay_ready()?'':'unavailable' ?>"><input type="radio" name="payment_method" value="vnpay" <?= vnpay_ready()?'':'disabled' ?>><span><strong>Thanh toán qua VNPAY</strong><small><?= vnpay_ready()?(str_contains(app_env('VNPAY_URL'),'sandbox.vnpayment.vn')?'Sandbox: giao dịch thử, không dùng để thanh toán thật.':'Chọn ngân hàng, thẻ hoặc quét QR.'):'Chưa kết nối thanh toán trực tuyến.' ?></small></span><span class="method-tag"><?= str_contains(app_env('VNPAY_URL'),'sandbox.vnpayment.vn')?'SANDBOX':'VNPAY' ?></span></label><?php endif; ?>
<?php if ($bankReady): ?><label class="checkout-method"><input type="radio" name="payment_method" value="bank_transfer"><span><strong>Chuyển khoản ngân hàng</strong><small>Thông tin chuyển khoản hiển thị sau khi tạo đơn. Shop xác nhận khi nhận được tiền.</small></span><span class="method-tag">QR</span></label><?php endif; ?>
</section></div><div class="col-lg-5"><section class="shop-panel order-summary"><h2 class="h5 mb-4">Đơn hàng của bạn</h2>
<?php foreach($cart as $i): ?><div class="summary-item"><img src="<?= UPLOAD_PATH ?>/<?= sanitize($i['image']) ?>" alt="<?= sanitize($i['name']) ?>"><div><strong><?= sanitize($i['name']) ?></strong><small><?= sanitize($i['variant_name']) ?> · SL: <?= $i['qty'] ?></small><span><?= number_format($i['price']*$i['qty'],0,',','.') ?>đ</span></div></div><?php endforeach; ?>
<label class="form-label mt-3" for="voucher">Ưu đãi của bạn</label>
<select id="voucher" name="voucher_code" class="form-select" aria-describedby="voucherAvailability">
    <option value="" data-discount="0">Không sử dụng mã</option>
    <?php $eligibleCount=0; foreach($vouchers as $v): $voucherBase=checkout_voucher_base($cart,$v); if($voucherBase<=0||$voucherBase<$v['min_order'])continue; $eligibleCount++; ?>
        <option value="<?= sanitize($v['code']) ?>" data-discount="<?= checkout_discount($v,$voucherBase) ?>"
            data-scope="<?= sanitize(voucher_scope_label($v)) ?>" data-remaining="<?= (int)$v['remaining'] ?>" data-user-remaining="<?= (int)$v['user_remaining'] ?>"
            data-user-limit="<?= (int)$v['per_user_limit'] ?>" data-new-customer="<?= (int)$v['new_customer_only'] ?>"
            data-expiry="<?= $v['expires_at'] ? date('d/m/Y H:i',strtotime($v['expires_at'])) : '' ?>">
            <?= sanitize($v['code']) ?> · <?= sanitize(voucher_scope_label($v)) ?> · <?= sanitize($v['campaign_name'] ?: ($v['campaign_type']==='birthday' ? 'Sinh nhật' : 'Ưu đãi')) ?> · giảm <?= $v['discount_type']==='percent'?(float)$v['discount_value'].'%':number_format($v['discount_value'],0,',','.').'đ' ?>
        </option>
    <?php endforeach; ?>
</select>
<p id="voucherAvailability" class="voucher-availability" aria-live="polite"><?= $eligibleCount?'Chọn mã phù hợp với sản phẩm trong đơn. Ưu đãi đồ chợ do shop tài trợ, người bán vẫn nhận đủ phần đã chốt.':'Hiện chưa có mã đủ điều kiện cho đơn này. Voucher chỉ hiển thị khi đúng phạm vi sản phẩm, giá trị và giới hạn tài khoản.' ?></p>
<dl class="checkout-totals"><div><dt>Tạm tính</dt><dd><?= number_format($subtotal,0,',','.') ?>đ</dd></div><div><dt>Vận chuyển</dt><dd id="shippingDisplay"><?= number_format($shippingFee,0,',','.') ?>đ</dd></div><div><dt>Giảm giá</dt><dd id="discountDisplay">0đ</dd></div><div class="grand-total"><dt>Tổng cộng</dt><dd id="totalDisplay"><?= number_format($subtotal+$shippingFee,0,',','.') ?>đ</dd></div></dl>
<div id="checkoutError" class="alert alert-danger" role="alert" hidden></div><button id="placeOrderBtn" type="submit" class="btn btn-primary w-100 py-3">Đặt hàng <i class="fas fa-arrow-right ms-2" aria-hidden="true"></i></button><p class="text-muted small mt-3 mb-0">Theo dõi đơn hàng trong tài khoản của bạn.</p>
</section></div></div></form>
<script>
(()=>{const form=document.getElementById('checkoutForm'),btn=document.getElementById('placeOrderBtn'),err=document.getElementById('checkoutError'),voucher=document.getElementById('voucher');
const voucherAvailability = document.getElementById('voucherAvailability');
const defaultVoucherText = voucherAvailability.textContent;
const updateTotals = () => {
    const selected = voucher.selectedOptions[0];
    const discount = Number(selected.dataset.discount);
    document.getElementById('discountDisplay').textContent = '−'+discount.toLocaleString('vi-VN')+'đ';
    const choices={};let shipping=0,needsAddress=<?= $hasShopItems?'true':'false' ?>;
    form.querySelectorAll('[data-shipping]:checked').forEach(input=>{choices[input.dataset.shipping]=input.value;shipping+=Number(input.dataset.fee);if(input.value==='delivery')needsAddress=true;});
    document.getElementById('shippingSelection').value=JSON.stringify(choices);
    const address=document.getElementById('address');address.required=needsAddress;address.disabled=!needsAddress;address.closest('.col-12').hidden=!needsAddress;
    const saved=document.getElementById('savedAddress');if(saved)saved.closest('.col-12').hidden=!needsAddress;
    document.getElementById('quotedShippingFee').value=shipping;
    document.getElementById('shippingDisplay').textContent=shipping.toLocaleString('vi-VN')+'đ';
    document.getElementById('totalDisplay').textContent = (<?= $subtotal ?>-discount+shipping).toLocaleString('vi-VN')+'đ';
    const restriction = selected.dataset.newCustomer==='1' ? ' · Chỉ đơn đầu tiên' : '';
    const expiry = selected.dataset.expiry ? ' · Hết hạn '+selected.dataset.expiry : '';
    voucherAvailability.textContent = selected.value
        ? selected.dataset.scope+' · Bạn còn '+selected.dataset.userRemaining+'/'+selected.dataset.userLimit+' lượt'+restriction+expiry+'. Toàn shop còn '+Number(selected.dataset.remaining).toLocaleString('vi-VN')+' lượt.'
        : defaultVoucherText;
};
voucher.addEventListener('change',updateTotals);
form.querySelectorAll('[data-shipping]').forEach(input=>input.addEventListener('change',updateTotals));
updateTotals();
document.getElementById('savedAddress')?.addEventListener('change',e=>{document.getElementById('address').value=e.target.value;});
form.addEventListener('submit',async e=>{e.preventDefault();if(btn.disabled)return;btn.disabled=true;btn.textContent='Đang tạo đơn hàng...';err.hidden=true;
try{const r=await fetch(<?= json_encode(BASE_URL.'/cart/place_order.php') ?>,{method:'POST',body:new FormData(form)});const data=await r.json();if(!data.success)throw Error(data.message||'Không thể tạo đơn hàng.');window.location.assign(data.redirect_url);}
catch(e){err.textContent=e.message||'Kết nối bị gián đoạn. Vui lòng thử lại.';err.hidden=false;btn.disabled=false;btn.textContent='Đặt hàng';}});})();
</script>
<?php endif; ?></main>
<?php require __DIR__.'/includes/footer.php'; ?>
