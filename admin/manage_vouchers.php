<?php
require_once __DIR__ . '/../includes/init.php';
require_once __DIR__.'/../includes/voucher_service.php';
if (!isAdmin()) {
    header('Location: ../index.php');
    exit;
}

$page_title = 'Quản lý Voucher';
$voucherTab=in_array($_GET['tab']??'', ['birthday','events'],true)?$_GET['tab']:'all';
$success = $_SESSION['success'] ?? ''; unset($_SESSION['success']); $error = '';

// Validate every POST; an expired session must not silently discard the form.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!verifyCsrfToken($_POST['csrf'] ?? null)) {
            http_response_code(403);
            throw new RuntimeException('Phiên làm việc đã hết hạn. Thông tin đã nhập được giữ lại; bấm lưu để thử lại.');
        }
        if (isset($_POST['delete'])) {
            $id=(int)$_POST['delete'];$q=$pdo->prepare('SELECT id FROM vouchers WHERE id=?');$q->execute([$id]);
            if(!$q->fetchColumn())throw new RuntimeException('Voucher không tồn tại. Vui lòng tải lại danh sách.');
            $pdo->prepare('UPDATE vouchers SET is_active=0 WHERE id=?')->execute([$id]);
            $_SESSION['success']='Đã ngừng mã và giữ lịch sử sử dụng.';
        } else {
            voucher_admin_save($pdo,$_POST,max(0,(int)($_POST['edit_id'] ?? 0)));
            $_SESSION['success']='Đã lưu voucher thành công.';
        }
        $returnTab=$_POST['return_tab']??$voucherTab;
        if(!isset($_POST['delete'])) $returnTab=['birthday'=>'birthday','event'=>'events'][$_POST['campaign_type']??'']??'all';
        $target=in_array($returnTab,['birthday','events'],true)?'?tab='.$returnTab:'';
        header('Location: manage_vouchers.php'.$target,true,303); exit;
    } catch (RuntimeException $e) {
        if(http_response_code()!==403)http_response_code(422);
        $error=$e instanceof PDOException ? 'Chưa thể lưu thay đổi. Kiểm tra cấu trúc dữ liệu voucher.' : $e->getMessage();
    } catch (Throwable $e) {
        error_log('Voucher admin: '.get_class($e));
        http_response_code(500);
        $error='Chưa lưu được voucher. Thông tin nhập được giữ lại để bạn thử lại.';
    }
}

// Lấy danh sách voucher
try {
    $vouchers = $pdo->query("SELECT * FROM vouchers ORDER BY created_at DESC,id DESC")->fetchAll();
} catch (PDOException $e) {
    $vouchers = [];
    if (empty($error)) {
        $error = 'Dữ liệu voucher chưa sẵn sàng. Cần chạy php scripts/setup.php để cập nhật.';
    }
}

// Keep submitted values after errors, including unchecked boxes.
$edit_voucher=null;
if ($_SERVER['REQUEST_METHOD']==='POST' && !isset($_POST['delete'])) {
    $edit_voucher=$_POST;
    $edit_voucher['id']=(int)($_POST['edit_id']??0);
    $edit_voucher['is_active']=isset($_POST['is_active'])?1:0;
    $edit_voucher['new_customer_only']=isset($_POST['new_customer_only'])?1:0;
} elseif (isset($_GET['edit'])) {
    $stmt=$pdo->prepare('SELECT * FROM vouchers WHERE id=?');$stmt->execute([(int)$_GET['edit']]);$edit_voucher=$stmt->fetch()?:null;
}
require_once __DIR__.'/../includes/event_calendar.php';
$eventYear=max(1900,min(2100,(int)($_GET['year']??date('Y'))));
$eventCalendar=shop_event_calendar($eventYear);
if(!$edit_voucher && ($voucherTab==='birthday' || ($_GET['template']??'')==='birthday')) {
    $edit_voucher=['campaign_type'=>'birthday','campaign_name'=>'Mừng sinh nhật','per_user_limit'=>1,'is_active'=>1];
}

if($voucherTab!=='all') $vouchers=array_values(array_filter($vouchers,static fn($v)=>$v['campaign_type']===($voucherTab==='birthday'?'birthday':'event')));
include 'includes/admin_header.php';
?>

<div class="top-bar">
    <h2 class="mb-0"><i class="fas fa-ticket-alt me-2 text-primary"></i>Quản lý Voucher</h2>
    <div class="user-info">
        <span class="text-muted"><?= date('d/m/Y H:i') ?></span>
    </div>
</div>

<?php if ($error): ?>
    <div class="alert alert-danger alert-dismissible fade show" role="alert">
        <i class="fas fa-exclamation-circle me-2"></i><?= htmlspecialchars($error) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
<?php endif; ?>
<?php if ($success): ?><div class="alert alert-success" role="status"><?= htmlspecialchars($success) ?></div><?php endif; ?>

<nav class="nav nav-pills gap-2 mb-4" aria-label="Loại voucher">
<?php foreach(['all'=>'Tất cả voucher','birthday'=>'Voucher sinh nhật','events'=>'Lễ & sự kiện'] as $key=>$label): ?><a class="nav-link <?= $voucherTab===$key?'active':'' ?>" href="?tab=<?= $key ?>"><?= $label ?></a><?php endforeach; ?>
</nav>
<?php if($voucherTab==='birthday') require __DIR__.'/includes/voucher_birthdays.php'; ?>
<div class="card card-body mb-4" id="event-calendar" <?= $voucherTab==='events'?'':'hidden' ?>>
<h3 class="h5">Lịch lễ, ngày kỷ niệm và ngày mua sắm</h3>
<form method="get" class="d-flex gap-2 mb-3"><input type="hidden" name="tab" value="events"><label for="event-year">Năm</label><input class="form-control w-auto" type="number" min="1900" max="2100" id="event-year" name="year" value="<?= $eventYear ?>"><button class="btn btn-outline-primary">Xem lịch</button></form>
<label for="event-preset" class="form-label">Chọn sự kiện để điền tên và thời gian cho voucher</label>
<select class="form-select" id="event-preset"><option value="">Chọn một trong <?= count($eventCalendar) ?> sự kiện hoặc tự nhập bên dưới</option>
<?php foreach($eventCalendar as $event): ?><option value="<?= sanitize($event['key']) ?>"><?= date('d/m',strtotime($event['date'])) ?> · <?= sanitize($event['name'].' — '.$event['kind']) ?></option><?php endforeach; ?></select>
<p class="small text-muted mt-2 mb-0">Ngày âm lịch được đổi theo giờ Việt Nam từng năm. Đây là lịch gợi ý chiến dịch, không phải lịch nghỉ bù. Mốc hết hạn không bao gồm thời điểm đó; bạn có thể điều chỉnh trước khi lưu.</p>
<details class="mt-3">
<summary class="fw-semibold">Xem đầy đủ <?= count($eventCalendar) ?> ngày lễ và sự kiện năm <?= $eventYear ?></summary>
<label for="calendar-month" class="form-label mt-3">Lọc tháng</label>
<select id="calendar-month" class="form-select w-auto mb-3"><option value="">Cả năm</option><?php for($m=1;$m<=12;$m++): ?><option value="<?= sprintf('%02d',$m) ?>">Tháng <?= $m ?></option><?php endfor; ?></select>
<div class="table-responsive" style="max-height:420px;overflow:auto"><table class="table table-hover align-middle"><thead class="table-light"><tr><th>Ngày dương lịch</th><th>Sự kiện</th><th>Cách xác định</th><th>Tạo chiến dịch</th></tr></thead><tbody>
<?php foreach($eventCalendar as $event): ?><tr data-event-month="<?= substr($event['date'],5,2) ?>"><td class="text-nowrap"><?= date('d/m/Y',strtotime($event['date'])) ?></td><td><?= sanitize($event['name']) ?></td><td><?= sanitize($event['kind']) ?></td><td><button type="button" class="btn btn-sm btn-outline-primary" data-event-key="<?= sanitize($event['key']) ?>">Dùng ngày này</button></td></tr><?php endforeach; ?>
</tbody></table></div>
</details>
</div>
<div class="row g-4" id="voucher-form">
    <div class="col-lg-4">
        <div class="card card-modern" data-aos="fade-right">
            <div class="card-header bg-primary text-white">
                <h5 class="mb-0"><i class="fas fa-plus-circle me-2"></i><?= !empty($edit_voucher['id']) ? 'Sửa' : 'Thêm' ?> Voucher</h5>
            </div>
            <div class="card-body">
                <form method="POST"><input type="hidden" name="return_tab" value="<?= $voucherTab ?>">
                    <input type="hidden" name="csrf" value="<?= getCsrfToken() ?>">
                    <input type="hidden" name="edit_id" value="<?= $edit_voucher['id'] ?? 0 ?>">
                    
                    <div class="mb-3">
                        <label for="voucher_code" class="form-label fw-bold">Mã voucher <span class="text-danger">*</span></label>
                        <input id="voucher_code" type="text" name="code" class="form-control" value="<?= htmlspecialchars($edit_voucher['code'] ?? '') ?>" maxlength="50" pattern="[A-Za-z0-9_-]{1,50}" required placeholder="VD: SALE50">
                    </div>

                    <div class="mb-3"><label for="applies_to" class="form-label fw-bold">Sản phẩm áp dụng</label><select class="form-select" id="applies_to" name="applies_to"><?php foreach(['shop'=>'Hàng của shop','market'=>'Đồ chợ công cộng','all'=>'Toàn bộ sản phẩm'] as $key=>$label): ?><option value="<?= $key ?>" <?= ($edit_voucher['applies_to']??'shop')===$key?'selected':'' ?>><?= $label ?></option><?php endforeach; ?></select><small class="text-muted">Shop tài trợ toàn bộ ưu đãi. Tiền người bán nhận không bị trừ voucher; không giảm phí giao hàng.</small></div>
                    <div class="mb-3">
                        <label for="discount_type" class="form-label fw-bold">Loại giảm giá</label>
                        <select id="discount_type" name="discount_type" class="form-select">
                            <option value="fixed" <?= ($edit_voucher['discount_type'] ?? 'fixed') == 'fixed' ? 'selected' : '' ?>>Giảm số tiền (VNĐ)</option>
                            <option value="percent" <?= ($edit_voucher['discount_type'] ?? '') == 'percent' ? 'selected' : '' ?>>Giảm phần trăm (%)</option>
                        </select>
                    </div>

                    <div class="mb-3">
                        <label for="discount_value" class="form-label fw-bold">Giá trị giảm <span class="text-danger">*</span></label>
                        <input id="discount_value" type="number" name="discount_value" class="form-control" value="<?= sanitize((string)($edit_voucher['discount_value'] ?? '')) ?>" required min="0" step="0.01">
                        <small class="text-muted">Nhập số tiền (VNĐ) hoặc phần trăm (%)</small>
                    </div>

                    <div class="mb-3">
                        <label for="min_order" class="form-label fw-bold">Đơn hàng tối thiểu</label>
                        <input id="min_order" type="number" name="min_order" class="form-control" value="<?= sanitize((string)($edit_voucher['min_order'] ?? 0)) ?>" min="0" step="0.01">
                        <small class="text-muted">Đơn hàng tối thiểu để áp dụng voucher (VNĐ)</small>
                    </div>

                    <div class="mb-3">
                        <label for="max_usage" class="form-label fw-bold">Tổng lượt phát hành toàn shop</label>
                        <input id="max_usage" type="number" name="max_usage" class="form-control" value="<?= sanitize((string)($edit_voucher['max_usage'] ?? 100)) ?>" min="<?= max(1,(int)($edit_voucher['used_count']??0)) ?>" required>
                        <small class="text-muted">Tổng lượt phát hành, không thấp hơn số lượt đã dùng.</small>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-bold" for="per_user_limit">Lượt dùng mỗi tài khoản</label>
                        <select id="per_user_limit" name="per_user_limit" class="form-select">
                            <option value="1" <?= (int)($edit_voucher['per_user_limit']??1)===1?'selected':'' ?>>1 lần / tài khoản</option>
                            <option value="2" <?= (int)($edit_voucher['per_user_limit']??1)===2?'selected':'' ?>>2 lần / tài khoản</option>
                        </select>
                    </div>
                    <div class="mb-3 form-check">
                        <input type="checkbox" class="form-check-input" name="new_customer_only" id="new_customer_only" <?= !empty($edit_voucher['new_customer_only'])?'checked':'' ?>>
                        <label class="form-check-label" for="new_customer_only">Chỉ dành cho đơn đầu tiên</label>
                        <small class="d-block text-muted">Tài khoản chưa từng đặt đơn. Giới hạn 1 lần; hủy đơn không hoàn lượt mã.</small>
                    </div>

                    <div class="mb-3">
                        <label for="campaign_type" class="form-label fw-bold">Loại voucher</label>
                        <select id="campaign_type" name="campaign_type" class="form-select">
                            <?php foreach (['standard'=>'Thông thường','event'=>'Dịp lễ hoặc sự kiện','birthday'=>'Sinh nhật'] as $key=>$label): ?><option value="<?= $key ?>" <?= ($edit_voucher['campaign_type']??'standard')===$key?'selected':'' ?>><?= $label ?></option><?php endforeach; ?>
                        </select>
                        <small class="text-muted">Sinh nhật áp dụng trong tháng sinh, 1 lượt mỗi tài khoản mỗi năm. Tổng lượt toàn shop tính suốt chiến dịch.</small>
                    </div>
                    <div class="mb-3">
                        <label for="campaign_name" class="form-label fw-bold">Tên chiến dịch</label>
                        <input id="campaign_name" name="campaign_name" maxlength="100" class="form-control" value="<?= sanitize($edit_voucher['campaign_name'] ?? '') ?>" placeholder="Ví dụ Giáng sinh">
                    </div>
                    <div class="mb-3">
                        <label for="starts_at" class="form-label fw-bold">Bắt đầu</label>
                        <input id="starts_at" type="datetime-local" name="starts_at" class="form-control" value="<?= sanitize(!empty($edit_voucher['starts_at']) ? str_replace(' ','T',substr($edit_voucher['starts_at'],0,16)) : '') ?>">
                    </div>
                    <div class="mb-3">
                        <label for="expires_at" class="form-label fw-bold">Hết hạn</label>
                        <input id="expires_at" type="datetime-local" name="expires_at" class="form-control" value="<?= sanitize(!empty($edit_voucher['expires_at']) ? str_replace(' ','T',substr($edit_voucher['expires_at'],0,16)) : '') ?>">
                        <small class="text-muted">Giờ Việt Nam. Mã sự kiện cần đủ ngày bắt đầu và hết hạn.</small>
                    </div>

                    <div class="mb-3 form-check form-switch">
                        <input type="checkbox" name="is_active" class="form-check-input" id="is_active" <?= ($edit_voucher['is_active'] ?? 1) ? 'checked' : '' ?>>
                        <label class="form-check-label" for="is_active">Kích hoạt</label>
                    </div>

                    <button type="submit" class="btn btn-primary w-100">
                        <i class="fas fa-save me-2"></i><?= !empty($edit_voucher['id']) ? 'Cập nhật' : 'Thêm mới' ?>
                    </button>
                    <?php if (!empty($edit_voucher['id'])): ?>
                        <a href="manage_vouchers.php" class="btn btn-secondary w-100 mt-2">Hủy</a>
                    <?php endif; ?>
                </form>
            </div>
        </div>
    </div>

    <div class="col-lg-8">
        <div class="card card-modern" data-aos="fade-left">
            <div class="card-header bg-white">
                <h5 class="mb-0"><i class="fas fa-list me-2"></i>Danh sách Voucher (<?= count($vouchers) ?>)</h5>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Mã</th>
                                <th>Giảm giá</th>
                                <th>Đơn tối thiểu</th>
                                <th>Lượt sử dụng</th>
                                <th>Hết hạn</th>
                                <th>Trạng thái</th>
                                <th>Hành động</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($vouchers)): ?>
                                <tr><td colspan="7" class="text-center py-4 text-muted">Chưa có voucher nào</td></tr>
                            <?php else: ?>
                                <?php foreach ($vouchers as $v): ?>
                                    <tr>
                                        <td><strong class="text-primary"><?= htmlspecialchars($v['code']) ?></strong><small class="d-block text-muted"><?= sanitize($v['campaign_name'] ?: (['event'=>'Sự kiện','birthday'=>'Sinh nhật','standard'=>'Thông thường'][$v['campaign_type']])) ?> · <?= (int)$v['per_user_limit'] ?> lần/tài khoản<?= $v['campaign_type']==='birthday'?'/năm':'' ?><?= $v['new_customer_only']?' · Đơn đầu tiên':'' ?></small></td>
                                        <td>
                                            <?php if ($v['discount_type'] == 'percent'): ?>
                                                <span class="badge bg-success"><?= (float)$v['discount_value'] ?>%</span>
                                            <?php else: ?>
                                                <span class="badge bg-info"><?= number_format($v['discount_value'],0,',','.') ?>đ</span>
                                            <?php endif; ?>
                                        </td>
                                        <td><?= $v['min_order'] > 0 ? number_format($v['min_order'],0,',','.') . 'đ' : '<span class="text-muted">Không</span>' ?></td>
                                        <td><span class="badge bg-warning">Shop còn <?= max(0,(int)$v['max_usage']-(int)$v['used_count']) ?>/<?= (int)$v['max_usage'] ?> lượt</span><small class="d-block text-muted">Đã dùng <?= (int)$v['used_count'] ?> lượt</small></td>
                                        <td><?= $v['expires_at'] ? date('d/m/Y H:i', strtotime($v['expires_at'])) : '<span class="text-muted">Không hạn</span>' ?></td>
                                        <td>
                                            <?php if (!$v['is_active']): ?>
                                                <span class="badge bg-secondary">Tắt</span>
                                            <?php elseif ($v['expires_at'] && $v['expires_at'] <= date('Y-m-d H:i:s')): ?>
                                                <span class="badge bg-secondary">Hết hạn</span>
                                            <?php elseif ($v['starts_at'] && $v['starts_at'] > date('Y-m-d H:i:s')): ?>
                                                <span class="badge bg-info">Chờ bắt đầu</span>
                                            <?php elseif ($v['used_count'] >= $v['max_usage']): ?>
                                                <span class="badge bg-secondary">Hết lượt</span>
                                            <?php else: ?>
                                                <span class="badge bg-success">Hoạt động</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <a href="?tab=<?= $voucherTab ?>&amp;edit=<?= $v['id'] ?>#voucher-form" class="btn btn-sm btn-warning" aria-label="Sửa voucher <?= sanitize($v['code']) ?>"><i class="fas fa-edit" aria-hidden="true"></i></a>
                                            <form method="post" class="d-inline" onsubmit="return confirm('Xác nhận thao tác này?')"><input type="hidden" name="csrf" value="<?= getCsrfToken() ?>"><input type="hidden" name="return_tab" value="<?= $voucherTab ?>"><input type="hidden" name="delete" value="<?= (int)$v['id'] ?>"><button class="btn btn-sm btn-outline-danger">Ngừng mã</button></form>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
(()=>{const events=<?= json_encode($eventCalendar,JSON_UNESCAPED_UNICODE|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT) ?>;
document.getElementById('event-preset').addEventListener('change',function(){const e=events[this.value];if(!e)return;document.getElementById('campaign_type').value='event';document.getElementById('campaign_name').value=e.name;document.getElementById('starts_at').value=e.starts_at;document.getElementById('expires_at').value=e.expires_at;document.getElementById('campaign_name').focus();});
document.querySelectorAll('[data-event-key]').forEach(button=>button.addEventListener('click',()=>{const preset=document.getElementById('event-preset');preset.value=button.dataset.eventKey;preset.dispatchEvent(new Event('change'));}));
document.getElementById('calendar-month').addEventListener('change',function(){document.querySelectorAll('[data-event-month]').forEach(row=>{row.hidden=this.value!==''&&row.dataset.eventMonth!==this.value;});});
document.getElementById('campaign_type').addEventListener('change',function(){if(this.value==='birthday'){document.getElementById('per_user_limit').value='1';document.getElementById('new_customer_only').checked=false;if(!document.getElementById('campaign_name').value)document.getElementById('campaign_name').value='Mừng sinh nhật';}});
})();
</script>
<?php include 'includes/admin_footer.php'; ?>

