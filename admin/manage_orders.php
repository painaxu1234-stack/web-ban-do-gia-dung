<?php
require_once __DIR__.'/../includes/init.php';
if(!isAdmin()){http_response_code(403);header('Location: ../index.php');exit;}
$page_title = "Quản lý đơn hàng";

require_once __DIR__.'/../includes/order_service.php';
$search=trim(is_string($_GET['s']??null)?$_GET['s']:'');
$status=is_string($_GET['status']??null)?$_GET['status']:'';
$allowed=['pending','processing','shipping','delivered','completed','cancelled'];
if(!in_array($status,$allowed,true))$status='';
$filters=[];$params=[];
if($search!==''){
    $filters[]='(o.order_code LIKE ? OR o.id LIKE ? OR u.username LIKE ? OR u.display_name LIKE ? OR u.email LIKE ? OR o.fullname LIKE ? OR o.phone LIKE ? OR o.shipping_address LIKE ?)';
    $params=array_fill(0,8,'%'.$search.'%');
}
if($status!==''){$filters[]='o.status=?';$params[]=$status;}
$where=$filters?'WHERE '.implode(' AND ',$filters):'';
$q=$pdo->prepare("SELECT COUNT(*) FROM orders o LEFT JOIN users u ON o.user_id=u.id $where");$q->execute($params);$total=(int)$q->fetchColumn();
$pages=max(1,(int)ceil($total/20));$page=min($pages,max(1,(int)($_GET['page']??1)));$offset=($page-1)*20;
$sql = "SELECT o.*, COALESCE(u.display_name,u.username) AS username, u.email,
               (SELECT COALESCE(NULLIF(pv.image,''), p.image, 'no-image.jpg')
                FROM order_items oi2
                LEFT JOIN product_variants pv ON oi2.variant_id = pv.id AND oi2.variant_id > 0
                LEFT JOIN products p ON oi2.product_id = p.id
                WHERE oi2.order_id = o.id
                ORDER BY oi2.id ASC
                LIMIT 1) AS thumbnail
        FROM orders o 
        LEFT JOIN users u ON o.user_id = u.id 
        $where 
        ORDER BY o.created_at DESC,o.id DESC LIMIT 20 OFFSET $offset";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$orders = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>
<?php include 'includes/admin_header.php'; ?>

<div class="top-bar d-flex justify-content-between align-items-center mb-4">
    <h2 class="mb-0">Quản lý Đơn hàng</h2>
    <form class="d-flex gap-2">
        <input type="text" name="s" class="form-control" placeholder="Tìm mã đơn, khách hàng, sđt..." 
               value="<?= htmlspecialchars($search) ?>" aria-label="Tìm đơn hàng">
        <select class="form-select" name="status" aria-label="Trạng thái đơn"><option value="">Tất cả trạng thái</option><?php foreach($allowed as $key): ?><option value="<?= $key ?>" <?= $key===$status?'selected':'' ?>><?= order_status_label($key) ?></option><?php endforeach; ?></select>
        <button class="btn btn-primary">Tìm kiếm</button>
    </form>
</div>

<p class="text-muted small"><?= number_format($total) ?> đơn hàng · Trang <?= $page ?>/<?= $pages ?></p>
<div class="card shadow-sm">
    <div class="card-body table-responsive">
        <?php if (empty($orders)): ?>
            <div class="text-center py-5 text-muted">
                <p>Chưa có đơn hàng nào</p>
            </div>
        <?php else: ?>
            <table class="table table-hover align-middle mb-0">
                <thead class="table-primary">
                    <tr>
                        <th width="6%" class="text-center">Ảnh</th>
                        <th width="11%">Mã đơn</th>
                        <th width="22%">Khách hàng</th>
                        <th width="12%" class="text-end">Tổng tiền</th>
                        <th width="12%">Thanh toán</th>
                        <th width="11%">Trạng thái</th>
                        <th width="14%">Ngày đặt</th>
                        <th width="10%" class="text-center">Thao tác</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($orders as $o):
                        $status_vietnam = [
                            'pending'     => 'Chờ xác nhận',
                            'processing'  => 'Đang xử lý',
                            'shipping'    => 'Đang giao',
                            'delivered'   => 'Đã giao',
                            'completed'   => 'Hoàn thành',
                            'cancelled'   => 'Đã hủy'
                        ];
                        $current_status = $o['status'] ?? 'pending';
                        $status_text    = $status_vietnam[$current_status] ?? 'Không xác định';
                        $status_badge   = match($current_status) {
                            'pending'     => 'warning',
                            'processing'  => 'info',
                            'shipping'    => 'primary',
                            'delivered'   => 'success',
                            'completed'   => 'success',
                            'cancelled'   => 'danger',
                            default       => 'secondary'
                        };
                        $amount = $o['final_amount'] ?? $o['total'] ?? 0;
                        $thumb  = $o['thumbnail'] ?? 'no-image.jpg';
                    ?>
                    <tr>
                        <td class="text-center">
                            <img src="<?= $base ?>/assets/images/products/<?= htmlspecialchars($thumb) ?>" 
                                 alt="Sản phẩm" 
                                 class="rounded border shadow-sm" 
                                 style="width:56px; height:56px; object-fit:cover;"
                                 onerror="this.src='<?= $base ?>/assets/images/no-image.jpg'">
                        </td>

                        <td>
                            <strong class="text-primary">
                                <?= htmlspecialchars($o['order_code'] ?? 'GD' . str_pad($o['id'], 8, '0', STR_PAD_LEFT)) ?>
                            </strong>
                        </td>
                        <td>
                            <div>
                                <strong><?= htmlspecialchars($o['fullname'] ?: $o['username'] ?: 'Khách lẻ') ?></strong><br>
                                <small class="text-muted">
                                    <?= htmlspecialchars($o['phone'] ?: $o['email'] ?: '') ?>
                                </small>
                                <?php if (!empty($o['voucher_code'])): ?>
                                <br><small class="text-success">
                                    Voucher: <strong><?= htmlspecialchars($o['voucher_code']) ?></strong>
                                    <?= $o['discount_amount'] > 0 ? ' (-' . number_format($o['discount_amount'],0,',','.') . 'đ)' : '' ?>
                                </small>
                                <?php endif; ?>
                            </div>
                        </td>
                        <td class="text-end fw-bold text-danger">
                            <?= number_format($amount,0,',','.') ?>đ
                        </td>
                        <td>
                            <?php
                            $pm = $o['payment_method'] ?? 'cod';
                            $pm_text = [
                                'cod'           => '<span class="text-warning fw-bold">COD</span>',
                                'bank_transfer' => '<span class="text-info fw-bold">Chuyển khoản</span>',
                                'momo'          => '<span class="text-danger fw-bold">MoMo</span>',
                                'zalopay'       => '<span class="text-success fw-bold">ZaloPay</span>',
                                'transfer'      => '<span class="text-info fw-bold">Chuyển khoản</span>',
                                'vnpay'         => '<span class="text-primary fw-bold">VNPAY</span>',
                                  'card'          => '<span class="text-primary fw-bold">Thẻ</span>',
                            ];
                            echo $pm_text[$pm] ?? '<span class="text-muted">COD</span>';
                            echo '<small class="d-block text-muted">'.sanitize(order_payment_label($o['payment_status'])).'</small>';
                            ?>
                        </td>
                        <td>
                            <span class="badge bg-<?= $status_badge ?> fs-6">
                                <?= $status_text ?>
                            </span>
                        </td>
                        <td><?= date('d/m/Y H:i', strtotime($o['created_at'])) ?></td>
                        <td class="text-center">
                            <a href="order_detail.php?id=<?= $o['id'] ?>" 
                               class="btn btn-sm btn-info" title="Xem chi tiết">
                                Xem
                            </a>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
</div>

<?php if($pages>1): ?><nav class="d-flex gap-2 justify-content-end mt-3" aria-label="Trang đơn hàng"><?php for($i=max(1,$page-2);$i<=min($pages,$page+2);$i++): ?><a class="btn <?= $i===$page?'btn-primary':'btn-outline-primary' ?>" href="?<?= sanitize(http_build_query(['s'=>$search,'status'=>$status,'page'=>$i])) ?>" <?= $i===$page?'aria-current="page"':'' ?>><?= $i ?></a><?php endfor; ?></nav><?php endif; ?>
<?php include 'includes/admin_footer.php'; ?>
