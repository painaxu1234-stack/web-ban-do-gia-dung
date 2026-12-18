<?php
require_once __DIR__.'/../includes/init.php';
require_once __DIR__.'/../includes/revenue_service.php';
require_once __DIR__.'/../includes/xlsx.php';
if (!isAdmin()) {
    http_response_code(403);
    exit('Bạn không có quyền truy cập.');
}
$page_title = 'Báo cáo doanh thu';
$today = new DateTimeImmutable('today');
$groups = ['day'=>'Theo ngày', 'month'=>'Theo tháng', 'year'=>'Theo năm'];
$group = $_GET['group'] ?? 'day';
$fromValue = $_GET['from'] ?? $today->format('Y-m-01');
$toValue = $_GET['to'] ?? $today->format('Y-m-d');
$from = report_date($fromValue);
$to = report_date($toValue);
$error = '';
$rows = [];
$headings = ['Kỳ', 'Số đơn', 'Tiền thu (đ)', 'Hoa hồng đồ cũ (đ)', 'Phần người bán (đ)', 'Doanh thu shop (đ)', 'Phí vận chuyển đã thu (đ)'];
if (!isset($groups[$group]) || !$from || !$to || $from > $to || $to > $from->modify('+5 years')) {
    http_response_code(422);
    $error = 'Chọn khoảng ngày hợp lệ, tối đa 5 năm, và kỳ báo cáo theo ngày, tháng hoặc năm.';
} else {
    $rows = revenue_report($pdo, $group, $from, $to);
    if (($_GET['export'] ?? '') === 'xlsx') {
        xlsx_download('doanh-thu-'.$group.'-'.$fromValue.'-'.$toValue.'.xlsx', $headings, $rows);
    }
}
$chartRows=array_slice($rows,-40);
$peak = $chartRows ? max(1, ...array_column($chartRows, 5)) : 1;
require __DIR__.'/includes/admin_header.php';
?>
<h1 class="h3">Báo cáo doanh thu</h1>
<p class="text-muted">Đơn đã giao và thu tiền. Doanh thu gồm hàng shop và phí sàn, không gồm tiền trả người bán và tiền ship.</p>
<form class="row g-3 mb-4 align-items-end" method="get">
    <div class="col-auto"><label class="form-label" for="group">Nhóm theo</label><select name="group" id="group" class="form-select"><?php foreach ($groups as $key=>$label): ?><option value="<?= $key ?>" <?= $key===$group?'selected':'' ?>><?= $label ?></option><?php endforeach; ?></select></div>
    <div class="col-auto"><label class="form-label" for="from">Từ ngày</label><input class="form-control" type="date" name="from" id="from" value="<?= sanitize($fromValue) ?>" required></div>
    <div class="col-auto"><label class="form-label" for="to">Đến ngày</label><input class="form-control" type="date" name="to" id="to" value="<?= sanitize($toValue) ?>" required></div>
    <div class="col-auto"><button class="btn btn-primary">Xem báo cáo</button> <button class="btn btn-outline-success" name="export" value="xlsx">Tải Excel</button></div>
</form>
<?php if ($error): ?><p class="alert alert-danger"><?= sanitize($error) ?></p><?php else: ?>
    <div class="market-admin-money mb-4">
    <?php $commission=array_sum(array_column($rows,3));$net=array_sum(array_column($rows,5));foreach([['Doanh thu hàng shop',$net-$commission],['Phí sàn đồ cũ',$commission],['Phần người bán',array_sum(array_column($rows,4))],['Phí vận chuyển đã thu',array_sum(array_column($rows,6))]] as [$label,$value]): ?><div><span><?= $label ?></span><strong><?= number_format($value,0,',','.') ?> đ</strong></div><?php endforeach; ?>
    </div>
    <div class="card card-body mb-3">
        <h2 class="h5">Doanh thu shop · <?= number_format($net,0,',','.') ?> đ</h2>
        <p class="small text-muted">Chưa trừ giá vốn và chi phí vận hành.<?= count($rows)>40?' Biểu đồ hiển thị 40 kỳ gần nhất.':'' ?></p>
        <div class="d-flex gap-2 overflow-auto" aria-hidden="true">
            <?php foreach ($chartRows as [$period,,,,,$net]): ?>
                <div class="text-center flex-fill" style="min-width:78px" title="<?= $period ?> · <?= number_format($net,0,',','.') ?> đ">
                    <div class="d-flex align-items-end justify-content-center" style="height:140px"><div class="bg-primary rounded-top" style="width:66%;height:<?= round(max(0,$net)/$peak*100, 2) ?>%"></div></div>
                    <small><?= $period ?></small>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
    <details class="mt-4"><summary>Xem bảng số liệu (<?= count($rows) ?> kỳ)</summary><div class="table-responsive mt-3"><table class="table table-striped bg-white">
        <caption class="visually-hidden">Số liệu doanh thu theo kỳ</caption>
        <thead><tr><?php foreach ($headings as $label): ?><th scope="col"><?= sanitize($label) ?></th><?php endforeach; ?></tr></thead>
        <tbody><?php foreach ($rows as $row): ?><tr><th scope="row"><?= $row[0] ?></th><?php foreach (array_slice($row,1) as $value): ?><td><?= number_format($value,0,',','.') ?></td><?php endforeach; ?></tr><?php endforeach; ?></tbody>
    </table></div></details>
<?php endif; ?>
<?php require __DIR__.'/includes/admin_footer.php'; ?>
