<?php
require_once __DIR__.'/../includes/init.php';
require_once __DIR__.'/../includes/resale_service.php';
requireLogin();
if (!account_can_sell()) { http_response_code(403); $page_title='Tài khoản người mua'; require __DIR__.'/../includes/header.php'; echo '<main class="container py-5"><h1>Tài khoản người mua</h1><p>Đăng bán dành cho tài khoản người bán. Bạn có thể mua hàng và nhắn tin cho người bán.</p><a href="'.BASE_URL.'/marketplace/">Xem chợ công cộng</a></main>'; require __DIR__.'/../includes/footer.php'; exit; }
$uid = (int)$_SESSION['user_id'];
$page_title = 'Đăng bán tại chợ công cộng';
$success = $_SESSION['resale_success'] ?? '';
unset($_SESSION['resale_success']);
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!verifyCsrfToken($_POST['csrf'] ?? null)) {
            http_response_code(403);
            throw new RuntimeException('Phiên đã hết hạn.');
        }
        if (isset($_POST['withdraw'])) {
            resale_withdraw($pdo,(int)$_POST['withdraw'],$uid);
            $_SESSION['resale_success'] = 'Đã rút tin.';
        } elseif((int)($_POST['edit_id']??0)>0) {
            resale_edit($pdo,$uid,(int)$_POST['edit_id'],$_POST,$_FILES['image']??[]);
            $_SESSION['resale_success']='Đã cập nhật tin và gửi shop duyệt lại. Tin tạm ẩn trong lúc chờ duyệt.';
        } else {
            $id = resale_submit($pdo,$uid,$_POST,$_FILES['image'] ?? []);
            $_SESSION['resale_success'] = 'Đã gửi tin #'.$id.' để shop duyệt.';
        }
        header('Location: '.BASE_URL.'/user/resale.php',true,303);
        exit;
    } catch (RuntimeException $e) {
        if (http_response_code() !== 403) http_response_code(422);
        $error = $e instanceof PDOException ? 'Chưa thể lưu tin ký gửi. Kiểm tra danh mục và thử lại.' : $e->getMessage();
    }
}
$editingId=max(0,(int)($_POST['edit_id']??$_GET['edit']??0));$editing=null;
if($editingId){
    $editQuery=$pdo->prepare('SELECT * FROM resale_listings WHERE id=? AND seller_id=?');$editQuery->execute([$editingId,$uid]);$editing=$editQuery->fetch();
    if(!$editing){http_response_code(404);exit('Tin không tồn tại hoặc không thuộc tài khoản này.');}
}
$formValues=$_SERVER['REQUEST_METHOD']==='POST'&&!isset($_POST['withdraw'])?$_POST:($editing?:[]);
if($_SERVER['REQUEST_METHOD']!=='POST' && $editing && ($editing['policy_version']??'legacy')==='legacy') {
    foreach(['weight_grams','length_cm','width_cm','height_cm','item_condition','pickup_area'] as $field) $formValues[$field]='';
}
$seller=account_user();$phoneReady=preg_match('/^0[0-9]{9}$/D',(string)($seller['phone']??''))===1;
$shippingPolicy=marketplace_shipping_policy();
$categories = $pdo->query('SELECT id,name FROM categories ORDER BY name')->fetchAll();
$q = $pdo->prepare("SELECT l.*,p.stock,o.status AS order_status,s.order_id,s.net_amount,s.commission_amount,s.seller_amount,s.paid_out_at,s.payout_reference
    FROM resale_listings l LEFT JOIN products p ON p.id=l.product_id LEFT JOIN resale_sales s ON s.id=(
        SELECT s1.id FROM resale_sales s1 JOIN orders o1 ON o1.id=s1.order_id
        WHERE s1.listing_id=l.id AND o1.status<>'cancelled' ORDER BY s1.id DESC LIMIT 1
    ) LEFT JOIN orders o ON o.id=s.order_id WHERE l.seller_id=? ORDER BY l.id DESC LIMIT 100");
$q->execute([$uid]);
$listings = $q->fetchAll();
require __DIR__.'/../includes/header.php';
?>
<link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/marketplace.css?v=20261121">
<main class="container market-page market-seller">
    <a class="market-back" href="<?= BASE_URL ?>/marketplace/"><i class="bi bi-arrow-left" aria-hidden="true"></i> Chợ công cộng</a>
    <header class="market-page-heading">
        <h1><?= $editing?'Chỉnh sửa tin bán':'Đăng bán tại chợ công cộng' ?></h1>
        <p>Ảnh thật, mô tả rõ tình trạng. Shop duyệt trước khi đăng.</p>
        <a class="btn btn-outline-primary" href="<?= BASE_URL ?>/user/seller-wallet.php">Tài khoản nhận tiền và các khoản thanh toán</a>
    </header>
    <?php if ($success): ?><p class="alert alert-success" role="status"><?= sanitize($success) ?></p><?php endif; ?>
    <?php if ($error): ?><p class="alert alert-danger" role="alert"><?= sanitize($error) ?></p><?php endif; ?>
    <div class="row g-4">
        <div class="col-lg-6">
            <form method="post" enctype="multipart/form-data" class="market-panel">
                <h2 class="h5"><?= $editing?'Cập nhật món đồ #'.(int)$editing['id']:'Thông tin món đồ' ?></h2>
<?php if(!$phoneReady): ?><div class="alert alert-warning">Cần bổ sung số điện thoại trước khi đăng tin để shop phối hợp nhận hàng. <a href="profile.php">Cập nhật hồ sơ</a>, rồi quay lại trang này.</div><?php endif; ?>
<?php if($editing): ?><p class="alert alert-info">Sửa tin sẽ tạm ẩn món đồ và gửi shop duyệt lại. Tin đã có đơn mua không thể sửa.</p><a href="resale.php" class="btn btn-sm btn-outline-secondary mb-3">Đăng món khác</a><?php endif; ?>
<?php if($editing && ($editing['policy_version']??'legacy')==='legacy'): ?><p class="small text-muted">Tin cũ chưa có thông số đóng gói xác nhận. Hãy nhập cân nặng, kích thước, tình trạng và khu vực lấy hàng thực tế.</p><?php endif; ?>
<input type="hidden" name="edit_id" value="<?= (int)($editing['id']??0) ?>">
<p class="small">Miễn phí đăng tin. Hoa hồng được chốt trước khi duyệt. <a href="<?= BASE_URL ?>/marketplace/policy.php" target="_blank" rel="noopener">Đọc phí sàn và giao hàng</a>.</p>
                <input type="hidden" name="csrf" value="<?= getCsrfToken() ?>">
                <label class="form-label" for="title">Tên món đồ</label>
                <input class="form-control mb-3" id="title" name="title" value="<?= sanitize($formValues['title'] ?? '') ?>" minlength="3" maxlength="180" required>
                <label class="form-label" for="category_id">Danh mục</label>
                <select class="form-select mb-3" id="category_id" name="category_id" required>
                    <option value="">Chọn danh mục</option>
                    <?php foreach($categories as $category): ?><option value="<?= (int)$category['id'] ?>" <?= (int)($formValues['category_id']??0)===(int)$category['id']?'selected':'' ?>><?= sanitize($category['name']) ?></option><?php endforeach; ?>
                </select>
                <label class="form-label" for="description">Tình trạng, thời gian sử dụng và khuyết điểm</label>
                <textarea class="form-control mb-3" id="description" name="description" rows="4" minlength="20" maxlength="4000" required><?= sanitize($formValues['description'] ?? '') ?></textarea>
                <label class="form-label" for="price">Giá bán (đ)</label>
                <input class="form-control mb-3" id="price" name="price" type="number" min="1000" max="999999999" value="<?= sanitize($formValues['price'] ?? '') ?>" required>
                <label class="form-label" for="quantity_total">Số lượng có sẵn</label><input class="form-control mb-2" type="number" id="quantity_total" name="quantity_total" min="1" max="999" value="<?= (int)($formValues['quantity_total']??1) ?>" required><p class="small text-muted">Mặc định 1 món. Chỉ gộp các món giống nhau, cùng giá và tình trạng. Mỗi món được đóng thành một kiện riêng.</p>
                <label class="form-label" for="maxCommission">Hoa hồng tối đa bạn đồng ý (%)</label>
                <input class="form-control mb-3" id="maxCommission" name="max_commission_percent" type="number" min="0" max="100" step="0.01" value="<?= sanitize($formValues['max_commission_percent'] ?? '10') ?>" required>
                <label class="form-label" for="item_condition">Tình trạng</label>
<select class="form-select mb-3" name="item_condition" id="item_condition" required><option value="">Chọn tình trạng thực tế</option><?php foreach(resale_conditions() as $k=>$label): ?><option value="<?= $k ?>" <?= ($formValues['item_condition']??'')===$k?'selected':'' ?>><?= $label ?></option><?php endforeach; ?></select>
<label class="form-label" for="pickup_area">Khu vực lấy hàng (hiển thị công khai)</label><input class="form-control mb-3" name="pickup_area" id="pickup_area" minlength="5" maxlength="150" placeholder="Phường/xã, tỉnh/thành phố" value="<?= sanitize($formValues['pickup_area']??'') ?>" required>
<p class="small text-muted">Chỉ ghi khu vực; shop liên hệ riêng để xác nhận số nhà. Cập nhật số điện thoại ở <a href="profile.php">hồ sơ cá nhân</a>.</p>
<label for="fulfillment_mode" class="form-label">Hình thức nhận hàng</label><select class="form-select mb-3" id="fulfillment_mode" name="fulfillment_mode"><option value="both" <?= ($formValues['fulfillment_mode']??'both')==='both'?'selected':'' ?>>Giao tận nơi hoặc hẹn nhận trực tiếp</option><option value="pickup" <?= ($formValues['fulfillment_mode']??'')==='pickup'?'selected':'' ?>>Chỉ hẹn nhận trực tiếp (đồ lớn, khó vận chuyển)</option></select>
<fieldset class="border rounded p-3 mb-3" id="packageFields"><legend class="float-none w-auto fs-6 px-1">Kiện hàng sau đóng gói — mỗi món</legend>
<label for="weight_grams" class="form-label">Cân nặng (gram)</label><input class="form-control mb-2" name="weight_grams" id="weight_grams" type="number" min="100" max="500000" value="<?= sanitize($formValues['weight_grams']??'') ?>" required>
<div class="row g-2"><?php foreach(['length_cm'=>'Dài','width_cm'=>'Rộng','height_cm'=>'Cao'] as $field=>$label): ?><div class="col-4"><label class="form-label" for="<?= $field ?>"><?= $label ?> (cm)</label><input class="form-control" name="<?= $field ?>" id="<?= $field ?>" type="number" min="1" max="200" value="<?= sanitize($formValues[$field]??'') ?>" required></div><?php endforeach; ?></div>
<p class="small text-muted mt-2 mb-0">Phí được tính theo cân thực hoặc cân quy đổi thể tích, lấy số lớn hơn. Kiện trên 30 kg tính cước chỉ nhận trực tiếp.</p></fieldset>
<label class="form-label" for="image">Ảnh thật của món đồ (tối đa 5 MB)<?= $editing?' — để trống để giữ ảnh cũ':'' ?></label>
                <input class="form-control mb-3" id="image" name="image" type="file" accept="image/jpeg,image/png,image/gif,image/webp" <?= $editing?'':'required' ?>>
                <div class="form-check mb-3"><input class="form-check-input" type="checkbox" name="accept_policy" id="accept_policy" value="1" required><label class="form-check-label" for="accept_policy">Tôi xác nhận ảnh, mô tả và thông số đóng gói đúng thực tế và đồng ý <a href="<?= BASE_URL ?>/marketplace/policy.php" target="_blank" rel="noopener">chính sách phí, giao hàng và đối soát</a>.</label></div>
<p class="small" id="sellerEstimate" aria-live="polite"></p><p class="small" id="shippingEstimate" aria-live="polite"></p><button class="btn btn-primary" <?= $phoneReady?'':'disabled' ?>><?= $editing?'Cập nhật và gửi duyệt lại':'Gửi shop duyệt' ?></button>
            </form>
        </div>
        <div class="col-lg-6">
            <div class="market-section-heading mt-0"><h2>Tin của tôi</h2><p><?= count($listings) ?> tin</p></div>
            <?php if (!$listings): ?><div class="market-empty"><i class="bi bi-box-seam" aria-hidden="true"></i><p>Bạn chưa đăng món đồ nào.</p></div><?php endif; ?>
            <?php foreach ($listings as $listing): ?>
                <article class="market-panel market-seller-card mb-3">
                    <div class="d-flex gap-3">
                        <img src="<?= UPLOAD_PATH.'/'.rawurlencode($listing['image']) ?>" width="78" height="78" class="rounded object-fit-cover" alt="">
                        <div>
                            <h3 class="h6"><?= sanitize($listing['title']) ?></h3>
                            <p class="small text-muted mb-2">Còn <?= $listing['state']==='approved'?(int)$listing['stock']:($listing['state']==='pending'?(int)$listing['quantity_total']:0) ?> / <?= (int)$listing['quantity_total'] ?> món · Giá mỗi món</p>
                            <p class="d-flex gap-2 flex-wrap align-items-center mb-2"><span class="market-condition"><?= sanitize(resale_listing_state($listing)) ?></span><strong><?= number_format($listing['price'],0,',','.') ?>đ</strong></p>
                            <p class="small mb-1"><?= $listing['commission_percent'] !== null ? 'Hoa hồng shop '.(float)$listing['commission_percent'] : 'Hoa hồng tối đa '.(float)$listing['max_commission_percent'] ?>%</p>
                            <?php if ($listing['review_note']): ?><p class="small mb-1"><?= nl2br(sanitize($listing['review_note'])) ?></p><?php endif; ?>
                            <?php if ($listing['seller_amount'] !== null): ?>
                                <a class="btn btn-sm btn-outline-primary mb-2" href="<?= BASE_URL ?>/user/messages.php?listing=<?= (int)$listing['id'] ?>&amp;order=<?= (int)$listing['order_id'] ?>">Nhắn người mua</a>
                                <p class="small mb-1">Phần người bán <?= number_format($listing['seller_amount'],0,',','.') ?> đ · <?= $listing['paid_out_at'] ? 'Đã đối soát '.$listing['paid_out_at'] : ($listing['order_status']==='completed' ? 'Chờ đối soát' : 'Chờ hoàn thành đơn') ?></p>
                                <?php if ($listing['payout_reference']): ?><p class="small mb-1">Chứng từ <?= sanitize($listing['payout_reference']) ?></p><?php endif; ?>
                            <?php endif; ?>
                            <?php if ($listing['state']==='approved' && (int)$listing['stock']>0): ?><a class="btn btn-sm btn-link px-0" href="<?= BASE_URL ?>/products/detail.php?id=<?= (int)$listing['product_id'] ?>">Xem tin bán</a><?php endif; ?>
                            <?php if($listing['order_status']): ?><a class="small d-block" href="seller-wallet.php">Xem tất cả giao dịch và tiền nhận của tin này</a><?php endif; ?>
                        </div>
                    </div>
                    <?php if(in_array($listing['state'],['pending','rejected'],true) || ($listing['state']==='approved' && (int)$listing['stock']===(int)$listing['quantity_total'] && !$listing['order_status'])): ?>
<a class="btn btn-sm btn-outline-primary mt-2" href="?edit=<?= (int)$listing['id'] ?>">Chỉnh sửa</a>
<?php endif; ?>
<?php if ($listing['state']==='pending' || ($listing['state']==='approved' && (int)$listing['stock']===(int)$listing['quantity_total'] && !$listing['order_status'])): ?>
                        <form method="post" class="mt-2">
                            <input type="hidden" name="csrf" value="<?= getCsrfToken() ?>">
                            <button class="btn btn-sm btn-outline-danger" name="withdraw" value="<?= (int)$listing['id'] ?>">Rút tin</button>
                        </form>
                    <?php endif; ?>
                </article>
            <?php endforeach; ?>
        </div>
    </div>
</main>
<script>
(()=>{
const price=document.getElementById('price'),rate=document.getElementById('maxCommission'),out=document.getElementById('sellerEstimate'),shipping=document.getElementById('shippingEstimate');
const policy=<?= json_encode($shippingPolicy) ?>;
const field=id=>Number(document.getElementById(id).value);
const update=()=>{
 const pickup=document.getElementById('fulfillment_mode').value==='pickup',fields=document.getElementById('packageFields');fields.hidden=pickup;fields.querySelectorAll('input').forEach(input=>{input.disabled=pickup;input.required=!pickup;});
 const p=Number(price.value),r=Number(rate.value);
 out.textContent=p>0&&r>=0&&r<=100?'Dự kiến nhận ít nhất '+(p-Math.round(p*r/100)).toLocaleString('vi-VN')+'đ theo mức hoa hồng tối đa.':'';
 if(pickup){shipping.textContent='Người mua hẹn nhận trực tiếp. Website không thu phí vận chuyển cho món này.';return;}
 const grams=field('weight_grams'),l=field('length_cm'),w=field('width_cm'),h=field('height_cm');
 if(!(grams>0&&l>0&&w>0&&h>0)){shipping.textContent='Nhập cân nặng và kích thước để xem cách nhận hàng.';return;}
 const kg=Math.ceil(Math.max(grams/1000,l*w*h/5000));
 shipping.textContent=kg>policy.max_kg?'Kiện '+kg+' kg tính cước: chỉ nhận trực tiếp, phí vận chuyển 0đ.':'Kiện '+kg+' kg tính cước: người mua trả '+(policy.base+Math.max(0,kg-policy.included_kg)*policy.extra).toLocaleString('vi-VN')+'đ nếu giao hàng; nhận trực tiếp 0đ.';
};
['price','maxCommission','weight_grams','length_cm','width_cm','height_cm','fulfillment_mode'].forEach(id=>document.getElementById(id).addEventListener('input',update));update();
})();
</script>
<?php require __DIR__.'/../includes/footer.php'; ?>
