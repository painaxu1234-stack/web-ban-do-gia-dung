<?php
require_once __DIR__.'/../includes/init.php';
require_once __DIR__.'/../includes/account_service.php';
require_once __DIR__.'/../includes/order_service.php';
if(!isAdmin()){http_response_code(403);exit('Không có quyền truy cập.');}
$q=$pdo->prepare('SELECT id,username,display_name,avatar,email,phone,role,created_at,birth_date FROM users WHERE id=?');$q->execute([(int)($_GET['id']??0)]);$person=$q->fetch();
if(!$person){http_response_code(404);exit('Không tìm thấy tài khoản.');}
$error = '';
$birthUpdated = $_SESSION['birth_date_updated'] ?? null;
unset($_SESSION['birth_date_updated']);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!verifyCsrfToken($_POST['csrf'] ?? null)) {
            http_response_code(403);
            throw new RuntimeException('Phiên đã hết hạn.');
        }
        $birthDate = account_birth_date($_POST['birth_date'] ?? '') ?? throw new RuntimeException('Vui lòng nhập ngày sinh đã xác minh.');
        $pdo->prepare('UPDATE users SET birth_date=? WHERE id=?')->execute([$birthDate,$person['id']]);
        $_SESSION['birth_date_updated'] = (int)$person['id'];
        header('Location: ?id='.(int)$person['id'],true,303);
        exit;
    } catch (RuntimeException $e) {
        $error = $e instanceof PDOException ? 'Chưa thể lưu ngày sinh.' : $e->getMessage();
    }
}
$q=$pdo->prepare('SELECT id,order_code,status,final_amount FROM orders WHERE user_id=? ORDER BY id DESC LIMIT 20');$q->execute([$person['id']]);$orders=$q->fetchAll();
$q=$pdo->prepare("SELECT COUNT(*) AS orders,COALESCE(SUM(CASE WHEN status='completed' AND payment_status='paid' THEN final_amount ELSE 0 END),0) AS spent FROM orders WHERE user_id=?");$q->execute([$person['id']]);$stats=$q->fetch();
$q=$pdo->prepare('SELECT COUNT(*) FROM resale_listings WHERE seller_id=?');$q->execute([$person['id']]);$listingCount=(int)$q->fetchColumn();
$q=$pdo->prepare('SELECT address,is_default FROM user_addresses WHERE user_id=? ORDER BY is_default DESC,id DESC LIMIT 5');$q->execute([$person['id']]);$addresses=$q->fetchAll();
$q=$pdo->prepare('SELECT provider FROM oauth_accounts WHERE user_id=?');$q->execute([$person['id']]);$providers=$q->fetchAll(PDO::FETCH_COLUMN);
$roleLabel=match($person['role']){'admin'=>'Quản trị viên','seller'=>'Người bán',default=>'Người mua'};
$page_title='Thông tin người dùng';require __DIR__.'/includes/admin_header.php';
?>
<link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/customer-detail.css?v=<?= filemtime(__DIR__.'/../assets/css/customer-detail.css') ?>">
<section class="customer-detail">
    <a href="manage_users.php" class="cd-back">← Danh sách người dùng</a>
    <header class="cd-heading"><div><span class="cd-eyebrow">HỒ SƠ TÀI KHOẢN #<?= (int)$person['id'] ?></span><h1>Thông tin người dùng</h1><p>Thông tin liên hệ, giao dịch và hoạt động mua bán.</p></div><a class="btn btn-outline-primary" href="manage_users.php?search=<?= rawurlencode($person['username']) ?>">Quản lý vai trò</a></header>
    <?php if ($birthUpdated === (int)$person['id']): ?><p class="alert alert-success" role="status">Đã đính chính ngày sinh.</p><?php endif; ?>
    <?php if ($error): ?><p class="alert alert-danger" role="alert"><?= sanitize($error) ?></p><?php endif; ?>
    <div class="cd-layout">
        <aside class="cd-identity">
            <img class="cd-avatar" src="<?= sanitize(account_avatar_url($person,true)) ?>" alt="Ảnh đại diện <?= sanitize(account_display_name($person)) ?>">
            <h2><?= sanitize(account_display_name($person)) ?></h2><span class="cd-role"><?= $roleLabel ?></span>
            <p class="cd-account-name"><?= sanitize(account_identity($person)) ?></p>
            <dl class="cd-contact"><div><dt>Email liên hệ</dt><dd><?= sanitize(account_public_email($person))?:'<span>Chưa bổ sung</span>' ?></dd></div><div><dt>Số điện thoại</dt><dd><?= sanitize($person['phone'])?:'<span>Chưa bổ sung</span>' ?></dd></div><div><dt>Ngày tham gia</dt><dd><?= date('d/m/Y',strtotime($person['created_at'])) ?></dd></div><div><dt>Đăng nhập</dt><dd><?= $providers?sanitize(implode(' · ',array_map('ucfirst',$providers))):'Email và mật khẩu' ?></dd></div></dl>
            <p class="cd-note"><?= $person['role']==='seller'?'Được mua hàng, đăng bán và nhận tiền bán hàng.':($person['role']==='admin'?'Quản lý và vận hành cửa hàng.':'Được mua hàng và nhắn tin với người bán.') ?></p>
        </aside>
        <div class="cd-content">
            <div class="cd-metrics"><article><span>Đơn hàng đã đặt</span><strong><?= (int)$stats['orders'] ?></strong></article><article><span>Đã chi cho đơn hoàn tất</span><strong><?= number_format($stats['spent'],0,',','.') ?><small> đ</small></strong></article><article><span>Tin bán đã đăng</span><strong><?= $listingCount ?></strong></article></div>
            <section class="cd-panel"><header><div><h2>Ngày sinh</h2><p>Dùng để áp dụng ưu đãi sinh nhật cho tài khoản.</p></div><?php if($person['birth_date']): ?><span class="cd-date-chip"><?= date('d/m/Y',strtotime($person['birth_date'])) ?></span><?php endif; ?></header>
                <form method="post" class="cd-birthday"><input type="hidden" name="csrf" value="<?= getCsrfToken() ?>"><div><label class="form-label" for="birth_date">Ngày sinh đã xác minh</label><input type="date" class="form-control" id="birth_date" name="birth_date" min="1900-01-01" max="<?= date('Y-m-d') ?>" value="<?= sanitize($person['birth_date']) ?>" required></div><button class="btn btn-primary">Lưu đính chính</button></form>
                <p class="cd-note">Chỉ đính chính sau khi đã xác minh với chủ tài khoản.</p>
            </section>
            <section class="cd-panel"><header><div><h2>Đơn hàng gần đây</h2><p>Tối đa 20 đơn mới nhất của tài khoản.</p></div><span class="cd-count"><?= count($orders) ?> đơn</span></header>
                <?php if($orders): ?><div class="table-responsive"><table class="table cd-orders"><thead><tr><th>Mã đơn hàng</th><th>Trạng thái</th><th class="text-end">Giá trị đơn</th><th></th></tr></thead><tbody><?php foreach($orders as $order): ?><tr><td><a href="order_detail.php?id=<?= (int)$order['id'] ?>"><?= sanitize($order['order_code']?:'#'.$order['id']) ?></a></td><td><span class="cd-order-state" data-state="<?= sanitize($order['status']) ?>"><?= order_status_label($order['status']) ?></span></td><td class="text-end"><?= number_format($order['final_amount'],0,',','.') ?>đ</td><td><a href="order_detail.php?id=<?= (int)$order['id'] ?>" aria-label="Xem đơn <?= sanitize($order['order_code']) ?>">↗</a></td></tr><?php endforeach; ?></tbody></table></div><?php else: ?><div class="cd-empty"><i class="fas fa-bag-shopping" aria-hidden="true"></i><h3>Chưa có đơn hàng</h3><p>Giao dịch của tài khoản sẽ được hiển thị tại đây.</p></div><?php endif; ?>
            </section>
            <section class="cd-panel"><header><div><h2>Địa chỉ đã lưu</h2><p>Thông tin nhận hàng do khách cung cấp.</p></div></header><?php foreach($addresses as $address): ?><div class="cd-address"><i class="fas fa-location-dot" aria-hidden="true"></i><p><?= sanitize($address['address']) ?><?php if($address['is_default']): ?><small>Mặc định</small><?php endif; ?></p></div><?php endforeach; ?><?php if(!$addresses): ?><p class="cd-note">Tài khoản chưa lưu địa chỉ nhận hàng.</p><?php endif; ?></section>
        </div>
    </div>
</section>
<?php require __DIR__.'/includes/admin_footer.php'; ?>