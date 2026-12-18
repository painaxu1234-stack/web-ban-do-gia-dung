<?php
require_once __DIR__.'/../includes/init.php';
require_once __DIR__.'/../includes/seller_wallet.php';
requireLogin();
if (!account_can_sell()) { http_response_code(403); exit('Tiền bán hàng chỉ dành cho tài khoản người bán.'); }
$uid=(int)$_SESSION['user_id'];
$error='';$success=$_SESSION['wallet_success']??'';unset($_SESSION['wallet_success']);
if ($_SERVER['REQUEST_METHOD']==='POST') {
    try {
        if (!verifyCsrfToken($_POST['csrf']??null)) { http_response_code(403); throw new RuntimeException('Phiên đã hết hạn.'); }
        if (($_POST['action']??'')==='bank') {
            seller_save_bank($pdo,$uid,$_POST);
            $_SESSION['wallet_success']='Đã lưu tài khoản nhận tiền. Yêu cầu đã gửi giữ thông tin ngân hàng tại lúc gửi.';
        } elseif (($_POST['action']??'')==='request') {
            seller_request_payout($pdo,$uid,(int)($_POST['sale_id']??0));
            $_SESSION['wallet_success']='Đã gửi yêu cầu thanh toán cho shop.';
        } else throw new RuntimeException('Thao tác không hợp lệ.');
        header('Location: '.BASE_URL.'/user/seller-wallet.php',true,303);exit;
    } catch(RuntimeException $exception) {
        if(http_response_code()!==403)http_response_code(422);
        $error=$exception instanceof PDOException?'Chưa lưu được thông tin. Vui lòng thử lại.':$exception->getMessage();
    }
}
$query=$pdo->prepare('SELECT * FROM seller_bank_accounts WHERE user_id=?');$query->execute([$uid]);$bank=$query->fetch()?:[];
$query=$pdo->prepare('SELECT s.*,l.title,o.order_code,o.status,o.payment_status,r.requested_at,r.bank_name,r.account_number,r.account_holder
    FROM resale_sales s JOIN resale_listings l ON l.id=s.listing_id JOIN orders o ON o.id=s.order_id
    LEFT JOIN seller_payout_requests r ON r.sale_id=s.id WHERE l.seller_id=? ORDER BY s.id DESC');
$query->execute([$uid]);$sales=$query->fetchAll();
$page_title='Tiền bán hàng';require __DIR__.'/../includes/header.php';
?>
<main class="container py-4">
    <div class="page-heading"><h1>Tiền bán hàng</h1><p>Shop thu tiền đơn hàng và chuyển khoản phần của bạn sau khi đơn hoàn tất.</p></div>
    <?php if($error): ?><p class="alert alert-danger" role="alert"><?= sanitize($error) ?></p><?php endif; ?>
    <?php if($success): ?><p class="alert alert-success" role="status"><?= sanitize($success) ?></p><?php endif; ?>
    <div class="row g-4">
        <section class="col-lg-4"><div class="shop-panel">
            <h2 class="h5">Tài khoản nhận tiền</h2>
            <form method="post"><input type="hidden" name="csrf" value="<?= getCsrfToken() ?>"><input type="hidden" name="action" value="bank">
                <label for="payoutBank" class="form-label">Ngân hàng</label><input id="payoutBank" name="bank_name" class="form-control mb-3" maxlength="100" value="<?= sanitize($bank['bank_name']??'') ?>" required>
                <label for="payoutNumber" class="form-label">Số tài khoản</label><input id="payoutNumber" name="account_number" class="form-control mb-3" inputmode="numeric" pattern="[0-9]{6,34}" value="<?= sanitize($bank['account_number']??'') ?>" required>
                <label for="payoutHolder" class="form-label">Tên chủ tài khoản</label><input id="payoutHolder" name="account_holder" class="form-control mb-3" maxlength="100" value="<?= sanitize($bank['account_holder']??'') ?>" required>
                <button class="btn btn-primary" type="submit">Lưu tài khoản nhận tiền</button>
            </form>
            <p class="small mt-3 mb-0">Shop dùng thông tin này để chuyển khoản thủ công. Chứng từ được hiển thị theo từng món. Chỉ bạn và quản trị viên xem được thông tin nhận tiền.</p>
        </div></section>
        <section class="col-lg-8"><h2 class="h5">Các khoản bán hàng</h2>
        <?php if(!$sales): ?><p>Bạn chưa có giao dịch bán hàng.</p><?php endif; ?>
        <?php foreach($sales as $sale): $ready=$sale['status']==='completed'&&$sale['payment_status']==='paid'; ?>
            <article class="shop-panel mb-3">
                <h3 class="h6"><?= sanitize($sale['title']) ?></h3><p class="small">Đơn <?= sanitize($sale['order_code']) ?></p>
                <p>Giá món đồ <?= number_format($sale['net_amount'],0,',','.') ?>đ · Hoa hồng <?= number_format($sale['commission_amount'],0,',','.') ?>đ</p>
                <p><strong>Bạn nhận <?= number_format($sale['seller_amount'],0,',','.') ?>đ</strong></p>
                <?php if($sale['paid_out_at']): ?>
                    <p class="text-success">Đã chuyển tiền <?= date('d/m/Y H:i',strtotime($sale['paid_out_at'])) ?></p><p>Chứng từ <?= sanitize($sale['payout_reference']) ?></p>
                <?php elseif($sale['status']==='cancelled'): ?><p>Đơn đã hủy, khoản này không phát sinh thanh toán.</p>
                <?php elseif($sale['requested_at']): ?>
                    <p>Đã yêu cầu thanh toán <?= date('d/m/Y H:i',strtotime($sale['requested_at'])) ?> · Chờ shop chuyển khoản.</p>
                <?php elseif($ready): ?>
                    <form method="post"><input type="hidden" name="csrf" value="<?= getCsrfToken() ?>"><input type="hidden" name="action" value="request"><input type="hidden" name="sale_id" value="<?= (int)$sale['id'] ?>"><button class="btn btn-primary" <?= !$bank?'disabled':'' ?>>Yêu cầu thanh toán</button></form>
                    <?php if(!$bank): ?><p class="small mt-2">Bổ sung tài khoản nhận tiền để gửi yêu cầu.</p><?php endif; ?>
                <?php else: ?><p>Chờ đơn hoàn tất và shop xác nhận thu đủ tiền.</p><?php endif; ?>
                <?php if($sale['requested_at']): ?><p class="small mb-0">Nhận tại <?= sanitize($sale['bank_name']) ?> · <?= sanitize($sale['account_number']) ?> · <?= sanitize($sale['account_holder']) ?></p><?php endif; ?>
            </article>
        <?php endforeach; ?>
        </section>
    </div>
</main>
<?php require __DIR__.'/../includes/footer.php'; ?>
