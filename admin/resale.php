<?php
require_once __DIR__.'/../includes/init.php';
require_once __DIR__.'/../includes/resale_service.php';
require_once __DIR__.'/../includes/order_service.php';
if (!isAdmin()) {
    http_response_code(403);
    exit('Bạn không có quyền truy cập.');
}
$page_title = 'Chợ công cộng';
$view = ($_GET['view'] ?? '') === 'sales' ? 'sales' : 'listings';
$page = max(1,min(100000,(int)($_GET['page'] ?? 1)));
$offset = ($page-1)*30;
$success = $_SESSION['resale_admin_success'] ?? '';
unset($_SESSION['resale_admin_success']);
$error = '';
$state=$_GET['state']??'';if(!in_array($state,['','pending','approved','rejected','withdrawn'],true))$state='';
$search=account_text($_GET['q']??'',100);
$stats=$pdo->query("SELECT SUM(state='pending') AS pending,SUM(state='approved') AS approved,COUNT(DISTINCT seller_id) AS sellers FROM resale_listings")->fetch();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!verifyCsrfToken($_POST['csrf'] ?? null)) {
            http_response_code(403);
            throw new RuntimeException('Phiên đã hết hạn.');
        }
        $id = (int)($_POST['id'] ?? 0);
        $action = $_POST['action'] ?? '';
        switch ($action) {
            case 'approve':
            case 'reject':
                resale_review($pdo,$id,$action==='approve',trim($_POST['commission'] ?? ''),$_POST['note'] ?? '');
                break;
            case 'withdraw':
                resale_withdraw($pdo,$id,null);
                break;
            case 'payout':
                resale_record_payout($pdo,$id,$_POST['reference'] ?? '',isset($_POST['confirm_payout']));
                break;
            default:
                throw new RuntimeException('Thao tác không hợp lệ.');
        }
        $_SESSION['resale_admin_success'] = 'Đã lưu thay đổi.';
        header('Location: ?view='.$view.'&page='.$page,true,303);
        exit;
    } catch (RuntimeException $e) {
        if (http_response_code() !== 403) http_response_code(422);
        $error = $e instanceof PDOException ? 'Chưa thể lưu thay đổi. Vui lòng thử lại.' : $e->getMessage();
    }
}
if ($view === 'sales') {
    $money=resale_financial_summary($pdo);
    $rows = $pdo->query("SELECT s.*,r.requested_at,r.bank_name,r.account_number,r.account_holder,l.title,l.seller_id,o.order_code,o.status,o.payment_status,u.id AS user_id,u.username,u.display_name,u.avatar,u.phone,u.email
        FROM resale_sales s JOIN resale_listings l ON l.id=s.listing_id JOIN users u ON u.id=l.seller_id JOIN orders o ON o.id=s.order_id LEFT JOIN seller_payout_requests r ON r.sale_id=s.id
        ORDER BY CASE WHEN o.status='completed' AND o.payment_status='paid' AND s.paid_out_at IS NULL THEN 0 ELSE 1 END, s.id DESC LIMIT 31 OFFSET $offset")->fetchAll();
} else {
    $where=[];$params=[];
    if($state!==''){$where[]='l.state=?';$params[]=$state;}
    if($search!==''){$where[]='(l.title LIKE ? OR u.username LIKE ? OR u.display_name LIKE ?)';array_push($params,'%'.$search.'%','%'.$search.'%','%'.$search.'%');}
    $query=$pdo->prepare("SELECT l.*,u.id AS user_id,u.username,u.display_name,u.avatar,u.phone,u.email,p.stock,c.name AS category_name,
        (SELECT o.status FROM resale_sales s JOIN orders o ON o.id=s.order_id
         WHERE s.listing_id=l.id AND o.status<>'cancelled' ORDER BY s.id DESC LIMIT 1) AS order_status
        FROM resale_listings l JOIN users u ON u.id=l.seller_id LEFT JOIN products p ON p.id=l.product_id
        LEFT JOIN categories c ON c.id=l.category_id
        ".($where?'WHERE '.implode(' AND ',$where):'')." ORDER BY l.state<>'pending',l.id DESC LIMIT 31 OFFSET $offset");$query->execute($params);$rows=$query->fetchAll();
}
require __DIR__.'/includes/admin_header.php';
?>
<link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/admin-market.css?v=<?= filemtime(__DIR__.'/../assets/css/admin-market.css') ?>">
<div class="admin-market">
<div class="d-flex justify-content-between align-items-center gap-3 flex-wrap mb-3">
<div><span class="market-eyebrow">KẾT NỐI CỘNG ĐỒNG</span><h1>Quản lý chợ công cộng</h1><p class="text-muted mb-0">Duyệt tin rõ ràng, theo dõi giao dịch và thanh toán cho người bán.</p></div>
<div class="d-flex gap-2"><a class="btn btn-outline-primary" href="<?= BASE_URL ?>/marketplace/">Mở chợ công cộng</a></div>
</div>
<div class="market-overview"><?php foreach(['pending'=>['bi-hourglass-split','Tin đang chờ duyệt'],'approved'=>['bi-bag-check','Tin đã được duyệt'],'sellers'=>['bi-people','Người bán tham gia']] as $key=>[$icon,$label]): ?><div><i class="bi <?= $icon ?>" aria-hidden="true"></i><span><?= $label ?><strong><?= (int)$stats[$key] ?></strong></span></div><?php endforeach; ?></div>
<nav class="nav nav-pills gap-2 mb-3" aria-label="Quản lý ký gửi">
    <a class="nav-link <?= $view==='listings'?'active':'' ?>" href="?view=listings">Tin đăng</a>
    <a class="nav-link <?= $view==='sales'?'active':'' ?>" href="?view=sales">Tiền &amp; đối soát</a>
</nav>
<?php if ($success): ?><p class="alert alert-success" role="status"><?= sanitize($success) ?></p><?php endif; ?>
<?php if ($error): ?><p class="alert alert-danger" role="alert"><?= sanitize($error) ?></p><?php endif; ?>
<?php if ($view==='listings'): ?><form method="get" class="market-filter"><input type="hidden" name="view" value="listings"><label><span>Tìm tin hoặc người bán</span><input class="form-control" name="q" value="<?= sanitize($search) ?>" maxlength="100" placeholder="Tên món đồ, tên tài khoản..."></label><label><span>Trạng thái tin</span><select class="form-select" name="state"><?php foreach([''=>'Tất cả trạng thái','pending'=>'Chờ duyệt','approved'=>'Đã duyệt','rejected'=>'Từ chối','withdrawn'=>'Đã rút'] as $key=>$label): ?><option value="<?= $key ?>" <?= $state===$key?'selected':'' ?>><?= $label ?></option><?php endforeach; ?></select></label><button class="btn btn-primary">Lọc tin</button></form><?php endif; ?>
<?php if (!$rows): ?><div class="market-admin-empty"><i class="bi bi-inbox" aria-hidden="true"></i><h2>Chưa có dữ liệu phù hợp</h2><p>Thử đổi bộ lọc hoặc quay lại khi có tin và giao dịch mới.</p></div><?php endif; ?>
<?php if ($view === 'sales'): ?>
    <div class="market-admin-money mb-4">
    <?php foreach(['earned'=>'Phí sàn đã ghi nhận','payable'=>'Còn phải trả người bán','ready'=>'Đủ điều kiện đối soát','paid_out'=>'Đã trả người bán'] as $key=>$label): ?><div><span><?= $label ?></span><strong><?= number_format($money[$key],0,',','.') ?> đ</strong></div><?php endforeach; ?>
    </div>
    <p class="text-muted small">Chuyển tiền bên ngoài website, rồi lưu chứng từ. Phí ship không nằm trong phần tiền người bán.</p>
    <div class="table-responsive market-settlement"><table class="table align-middle bg-white">
        <thead><tr><th>Đơn / Sản phẩm</th><th>Người bán</th><th>Tiền món đồ</th><th>Hoa hồng</th><th>Phần người bán</th><th>Đối soát</th></tr></thead>
        <tbody>
        <?php foreach(array_slice($rows,0,30) as $sale): ?>
            <tr>
                <td><a href="order_detail.php?id=<?= (int)$sale['order_id'] ?>"><?= sanitize($sale['order_code'] ?: '#'.$sale['order_id']) ?></a><br><?= sanitize($sale['title']) ?><br><small><?= order_status_label($sale['status']) ?> · <?= order_payment_label($sale['payment_status']) ?></small></td>
                <td><div class="market-person"><img src="<?= sanitize(account_avatar_url($sale,true)) ?>" alt=""><span><?= sanitize(account_identity($sale)) ?><small><?= sanitize($sale['phone']) ?><br><?= sanitize(account_public_email($sale)) ?></small></span></div></td>
                <td><?= number_format($sale['net_amount'],0,',','.') ?> đ</td>
                <td><?= number_format($sale['commission_amount'],0,',','.') ?> đ</td>
                <td><?= number_format($sale['seller_amount'],0,',','.') ?> đ</td>
                <td>
                    <?php if ($sale['paid_out_at']): ?>
                        Đã đối soát <?= sanitize($sale['paid_out_at']) ?><br><?= sanitize($sale['payout_reference']) ?>
                    <?php elseif ($sale['status']==='completed' && $sale['payment_status']==='paid' && $sale['requested_at']): ?>
                        <p class="small">Ngân hàng <?= sanitize($sale['bank_name']) ?><br>Tài khoản <?= sanitize($sale['account_number']) ?><br>Chủ tài khoản <?= sanitize($sale['account_holder']) ?><br>Yêu cầu <?= sanitize($sale['requested_at']) ?></p>
                        <form method="post">
                            <input type="hidden" name="csrf" value="<?= getCsrfToken() ?>">
                            <input type="hidden" name="id" value="<?= (int)$sale['id'] ?>">
                            <input class="form-control form-control-sm mb-2" name="reference" maxlength="100" aria-label="Mã chứng từ" placeholder="Mã chứng từ" required>
                            <label class="small d-block mb-2"><input class="form-check-input me-1" type="checkbox" name="confirm_payout" value="1" required> Shop đã nhận tiền và đã chuyển đủ cho người bán</label>
                            <button class="btn btn-sm btn-success" name="action" value="payout">Ghi nhận đối soát</button>
                        </form>
                    <?php else: ?>
                        <?= $sale['status']==='cancelled'?'Đơn đã hủy':($sale['status']==='completed'&&$sale['payment_status']==='paid'?'Chờ người bán gửi yêu cầu thanh toán':'Chờ hoàn thành và thu tiền') ?>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
<?php else: ?>
    <div class="row g-3">
        <?php foreach(array_slice($rows,0,30) as $listing): ?>
            <div class="col-xl-6"><article class="market-review-card">
                <div class="market-review-top">
                    <a class="market-review-photo" href="<?= UPLOAD_PATH.'/'.rawurlencode($listing['image']) ?>" target="_blank" rel="noopener noreferrer"><img src="<?= UPLOAD_PATH.'/'.rawurlencode($listing['image']) ?>" width="112" height="112" alt="Ảnh món đồ"></a>
                    <div>
                        <span class="market-review-state state-<?= sanitize($listing['state']) ?>"><?= resale_listing_state($listing) ?> · #<?= (int)$listing['id'] ?></span><h2><?= sanitize($listing['title']) ?></h2>
                        <p class="small text-muted mb-2"><?= sanitize($listing['category_name'] ?? 'Danh mục đã xóa') ?></p><strong class="market-review-price"><?= number_format($listing['price'],0,',','.') ?>đ <small>/ món</small></strong>
                        <p class="small mb-0 mt-1">Số lượng <?= (int)$listing['quantity_total'] ?><?= $listing['state']==='approved'?' · Còn '.(int)$listing['stock']:'' ?></p>
                    </div>
                </div>
                <a class="market-person market-review-seller" href="user_detail.php?id=<?= (int)$listing['seller_id'] ?>"><img src="<?= sanitize(account_avatar_url($listing,true)) ?>" alt=""><span><strong><?= sanitize(account_identity($listing)) ?></strong><small><?= sanitize($listing['phone'] ?: 'Chưa có điện thoại') ?> · <?= sanitize(account_public_email($listing)) ?></small></span><i class="bi bi-chevron-right ms-auto" aria-hidden="true"></i></a>
                <details class="market-admin-details my-3" <?= $listing['state']==='pending'?'open':'' ?>><summary>Thông tin món đồ</summary>
                <p class="mt-2"><?= nl2br(sanitize($listing['description'])) ?></p>
<div class="small text-muted mb-3"><strong>Tình trạng:</strong> <?= sanitize(($listing['policy_version']??'legacy')==='legacy'?'Chưa xác nhận':(resale_conditions()[$listing['item_condition']]??'Đã sử dụng')) ?><br><strong>Khu vực lấy:</strong> <?= sanitize($listing['pickup_area']) ?><br><strong>Kiện hàng:</strong> <?= number_format($listing['weight_grams'],0,',','.') ?> g · <?= (int)$listing['length_cm'] ?> × <?= (int)$listing['width_cm'] ?> × <?= (int)$listing['height_cm'] ?> cm · <?= marketplace_chargeable_kg($listing) ?> kg tính cước</div></details>
                <?php if ($listing['commission_percent'] !== null): ?><p>Hoa hồng <?= (float)$listing['commission_percent'] ?>%</p><?php endif; ?>
                <?php if ($listing['review_note']): ?><p>Ghi chú duyệt <?= nl2br(sanitize($listing['review_note'])) ?></p><?php endif; ?>
                <?php if ($listing['state']==='pending' || ($listing['state']==='approved' && (int)$listing['stock']===(int)$listing['quantity_total'] && !$listing['order_status'])): ?>
                    <form method="post" class="market-review-decision mt-auto">
                        <input type="hidden" name="csrf" value="<?= getCsrfToken() ?>">
                        <input type="hidden" name="id" value="<?= (int)$listing['id'] ?>">
                        <?php if ($listing['state']==='pending'): ?>
                            <label class="form-label">Hoa hồng (%) · khách đồng ý tối đa <?= (float)$listing['max_commission_percent'] ?>%
                                <input class="form-control" type="number" step="0.01" min="0" max="<?= (float)$listing['max_commission_percent'] ?>" name="commission" value="<?= (float)$listing['max_commission_percent'] ?>">
                            </label>
                            <label class="form-label d-block">Ghi chú gửi người bán (bắt buộc khi từ chối)<textarea class="form-control mb-2" name="note" maxlength="500" rows="2"></textarea></label>
                            <button class="btn btn-sm btn-success" name="action" value="approve">Duyệt và mở bán</button>
                            <button class="btn btn-sm btn-outline-danger" name="action" value="reject">Từ chối</button>
                        <?php else: ?>
                            <button class="btn btn-sm btn-outline-danger" name="action" value="withdraw">Ngừng bán</button>
                        <?php endif; ?>
                    </form>
                <?php endif; ?>
            </article></div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
<?php $pageQuery=['view'=>$view,'state'=>$state,'q'=>$search]; ?>
<?php if ($page>1): ?><a class="btn btn-link" href="?<?= sanitize(http_build_query(array_merge($pageQuery,['page'=>$page-1]))) ?>">Trang trước</a><?php endif; ?>
<?php if (count($rows)>30): ?><a class="btn btn-link" href="?<?= sanitize(http_build_query(array_merge($pageQuery,['page'=>$page+1]))) ?>">Trang sau</a><?php endif; ?>
</div>
<?php require __DIR__.'/includes/admin_footer.php'; ?>
