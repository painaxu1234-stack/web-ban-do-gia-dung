<?php
$birthday_month=max(1,min(12,(int)($_GET['birthday_month']??date('n'))));
$birthday_view=in_array($_GET['birthday_view']??'', ['today','upcoming','missing'],true)?$_GET['birthday_view']:'month';
$birthday_search=mb_substr(trim($_GET['birthday_search']??''),0,100);
$birthday_page=max(1,min(100000,(int)($_GET['birthday_page']??1)));
$birthday_today=date('Y-m-d');$birthday_year=(int)date('Y');$birthday_until=date('Y-m-d',strtotime('+30 days'));
$birthday_annual=static function(int $birthday_y): string {
    $birthday_feb=checkdate(2,29,$birthday_y)?'02-29':'02-28';
    return "CONCAT('$birthday_y-',CASE WHEN DATE_FORMAT(birth_date,'%m-%d')='02-29' THEN '$birthday_feb' ELSE DATE_FORMAT(birth_date,'%m-%d') END)";
};
$birthday_current=$birthday_annual($birthday_year);$birthday_next=$birthday_annual($birthday_year+1);
$birthday_nextBirthday="CASE WHEN $birthday_current>='$birthday_today' THEN $birthday_current ELSE $birthday_next END";
$birthday_where="role<>'admin'";$birthday_params=[];
if($birthday_view==='missing') $birthday_where.=' AND birth_date IS NULL';
elseif($birthday_view==='today') $birthday_where.=" AND birth_date IS NOT NULL AND $birthday_current=?";
elseif($birthday_view==='upcoming') $birthday_where.=" AND birth_date IS NOT NULL AND ($birthday_nextBirthday) BETWEEN ? AND ?";
else $birthday_where.=' AND birth_date IS NOT NULL AND SUBSTRING(birth_date,6,2)=?';
if($birthday_view==='today') $birthday_params=[$birthday_today];
elseif($birthday_view==='upcoming') $birthday_params=[$birthday_today,$birthday_until];
elseif($birthday_view==='month') $birthday_params=[sprintf('%02d',$birthday_month)];
if($birthday_search!==''){$birthday_where.=' AND (display_name LIKE ? OR username LIKE ? OR email LIKE ?)';array_push($birthday_params,...array_fill(0,3,'%'.$birthday_search.'%'));}
$birthday_q=$pdo->prepare('SELECT COUNT(*) FROM users WHERE '.$birthday_where);$birthday_q->execute($birthday_params);$birthday_total=(int)$birthday_q->fetchColumn();
$birthday_page=min($birthday_page,max(1,(int)ceil($birthday_total/30)));$birthday_offset=($birthday_page-1)*30;
$birthday_q=$pdo->prepare("SELECT id,username,display_name,email,phone,birth_date,($birthday_nextBirthday) AS next_birthday FROM users WHERE $birthday_where ORDER BY ".($birthday_view==='upcoming'?'next_birthday':'SUBSTRING(birth_date,9,2)').",id LIMIT 30 OFFSET $birthday_offset");$birthday_q->execute($birthday_params);$birthday_customers=$birthday_q->fetchAll();
$birthday_stats=$pdo->query("SELECT COUNT(birth_date) AS known,COUNT(*)-COUNT(birth_date) AS missing FROM users WHERE role<>'admin'")->fetch();

?>
<section id="birthday-vouchers" class="card card-body mb-4"><h2 class="h5">Khách hàng nhận voucher sinh nhật</h2>
<p>Khách có ngày sinh: <strong><?= (int)$birthday_stats['known'] ?></strong> · Chưa cập nhật: <strong><?= (int)$birthday_stats['missing'] ?></strong>. Khách cập nhật ngày sinh trong hồ sơ cá nhân; ngày đã lưu được giữ cố định để tránh đổi tháng nhận ưu đãi.</p>
<a class="btn btn-primary mb-3" href="?tab=birthday&amp;template=birthday#voucher-form">Tạo voucher sinh nhật</a>
<form class="card card-body mb-3" method="get"><input type="hidden" name="tab" value="birthday"><div class="row g-2">
<div class="col-md-3"><label for="birthday_view" class="form-label">Nhóm khách hàng</label><select id="birthday_view" name="birthday_view" class="form-select"><?php foreach(['month'=>'Theo tháng sinh','today'=>'Sinh nhật hôm nay','upcoming'=>'Trong 30 ngày tới','missing'=>'Chưa có ngày sinh'] as $birthday_key=>$birthday_label): ?><option value="<?= $birthday_key ?>" <?= $birthday_view===$birthday_key?'selected':'' ?>><?= $birthday_label ?></option><?php endforeach; ?></select></div>
<div class="col-md-3"><label for="birthday_month" class="form-label">Tháng sinh nhật</label><select id="birthday_month" name="birthday_month" class="form-select"><?php for($birthday_m=1;$birthday_m<=12;$birthday_m++): ?><option value="<?= $birthday_m ?>" <?= $birthday_m===$birthday_month?'selected':'' ?>>Tháng <?= $birthday_m ?></option><?php endfor; ?></select></div>
<div class="col-md-6"><label for="birthday_search" class="form-label">Tên / email</label><input class="form-control" name="birthday_search" id="birthday_search" maxlength="100" value="<?= sanitize($birthday_search) ?>"></div><div class="col-md-3 align-self-end"><button class="btn btn-outline-primary">Lọc khách hàng</button></div>
</div></form>
<p><strong><?= $birthday_total ?></strong> khách trong nhóm đã chọn. Voucher sinh nhật tự xuất hiện cho đúng tài khoản trong tháng sinh, theo ngày bắt đầu/kết thúc và hạn mức chiến dịch; mỗi tài khoản 1 lượt/năm. Ngày 29/2 được nhắc vào 28/2 trong năm không nhuận.</p>
<div class="table-responsive"><table class="table table-striped bg-white"><thead><tr><th>Khách hàng</th><th>Ngày sinh</th><th>Liên hệ</th><th>Ưu đãi</th></tr></thead><tbody>
<?php if(!$birthday_customers): ?><tr><td colspan="4">Chưa có khách phù hợp.</td></tr><?php endif; ?>
<?php foreach($birthday_customers as $birthday_customer): ?><tr>
<td><a href="user_detail.php?id=<?= (int)$birthday_customer['id'] ?>"><?= sanitize(account_display_name($birthday_customer)) ?></a></td>
<td><?php if($birthday_customer['birth_date']): ?><?= date('d/m/Y',strtotime($birthday_customer['birth_date'])) ?><?php if($birthday_customer['next_birthday']===$birthday_today): ?><span class="badge bg-success ms-2">Hôm nay</span><?php elseif($birthday_view==='upcoming'): ?><small class="d-block text-muted">Sắp tới: <?= date('d/m/Y',strtotime($birthday_customer['next_birthday'])) ?></small><?php endif; ?><?php else: ?><span class="text-muted">Chưa cập nhật</span><?php endif; ?></td>
<td><?= sanitize($birthday_customer['phone']??'') ?><br><?= sanitize(account_public_email($birthday_customer)) ?></td>
<td><?= !$birthday_customer['birth_date']?'Cần bổ sung ngày sinh':(substr($birthday_customer['birth_date'],5,2)===date('m')?'Trong tháng nhận ưu đãi':'Đến tháng sinh sẽ đủ điều kiện') ?></td></tr><?php endforeach; ?>
</tbody></table></div>
<?php foreach(['Trước'=>$birthday_page-1,'Sau'=>$birthday_page+1] as $birthday_label=>$birthday_target): if($birthday_target<1 || ($birthday_target>$birthday_page && $birthday_offset+30 >= $birthday_total))continue; ?><a class="btn btn-outline-secondary" href="?<?= sanitize(http_build_query(['tab'=>'birthday','birthday_month'=>$birthday_month,'birthday_view'=>$birthday_view,'birthday_search'=>$birthday_search,'birthday_page'=>$birthday_target])) ?>"><?= $birthday_label ?></a><?php endforeach; ?>
</section>
