<?php
require_once __DIR__.'/../includes/init.php';
require_once __DIR__.'/../includes/marketplace_shipping.php';
$policy=marketplace_shipping_policy();$page_title='Phí sàn và giao hàng';
require __DIR__.'/../includes/header.php';
?>
<link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/marketplace.css?v=20261121">
<main class="container market-page market-policy">
<a class="market-back" href="<?= BASE_URL ?>/marketplace/">← Chợ công cộng</a>
<header class="market-page-heading"><h1>Phí sàn và giao hàng</h1><p>Đăng tin miễn phí. Phí bán hàng được chốt trước khi duyệt.</p></header>
<details open><summary>Người bán nhận bao nhiêu?</summary><div>
<p>Tiền người bán = đơn giá × số lượng bán − hoa hồng đã chốt. Hoa hồng không vượt mức người bán đồng ý. Voucher có phạm vi hàng shop, đồ chợ hoặc toàn bộ sản phẩm. Ưu đãi cho đồ chợ do shop tài trợ; người bán vẫn nhận đủ phần đã chốt. Voucher không giảm phí ship.</p>
<div class="policy-example"><p class="mb-2"><strong>Ví dụ: món đồ 500.000 đ, hoa hồng 10%</strong></p><dl>
<div><dt>Phí sàn của shop</dt><dd>50.000 đ</dd></div><div><dt>Người bán nhận</dt><dd>450.000 đ</dd></div><div><dt>Người mua trả</dt><dd>500.000 đ + phí ship</dd></div>
</dl></div>
<p class="mt-3 mb-0">Sau khi đơn hoàn tất và shop xác nhận thu đủ tiền, người bán vào <a href="<?= BASE_URL ?>/user/seller-wallet.php">Tiền bán hàng</a>, lưu tài khoản ngân hàng và gửi yêu cầu thanh toán cho từng món. Shop chuyển khoản theo thông tin đã lưu trong yêu cầu rồi ghi nhận mã giao dịch. Người bán theo dõi trạng thái và chứng từ tại cùng trang này.</p>
<small class="d-block text-muted mt-2">Đơn đã đặt giữ nguyên số tiền đã chốt lúc mua. Đơn hủy không phát sinh hoa hồng hoặc khoản trả người bán.</small>
<p class="mt-3 mb-0">Mỗi tin mặc định có 1 món. Người bán có thể khai báo nhiều món giống nhau, cùng tình trạng và đơn giá; người mua chọn số lượng trong giới hạn tồn kho. Những món có tình trạng khác nhau cần đăng tin riêng.</p>
</div></details>
<details><summary>Phí ship và cách giao hàng</summary><div>
<ul class="ps-3"><li>Người mua trả phí giao hàng. Hàng của shop miễn phí; mỗi món đồ chợ tính một kiện riêng.</li>
<li><?= number_format($policy['base'],0,',','.') ?> đ/kiện đến <?= $policy['included_kg'] ?> kg tính cước. Mỗi kg tiếp theo cộng <?= number_format($policy['extra'],0,',','.') ?> đ, làm tròn lên.</li>
<li>Kg tính cước lấy số lớn hơn giữa cân thực và dài × rộng × cao / 5.000 (cm). Trên <?= $policy['max_kg'] ?> kg tính cước: nhận trực tiếp theo lịch hẹn, phí vận chuyển 0 đ.</li>
<li>Shop xác nhận nơi lấy hàng, đặt vận chuyển và cập nhật mã vận đơn. Giá trên là biểu phí của chợ; website chưa tự tạo vận đơn hoặc lấy giá từ hãng.</li>
<li>Người bán cân, đo và đóng gói đúng. Shop thống nhất với khách trước nếu có thay đổi; không tự tăng tổng tiền đơn đã đặt.</li></ul>
<p class="mb-0">Tin cũ chưa xác nhận thông số đóng gói chỉ nhận trực tiếp. Người bán có thể chỉnh sửa tin, bổ sung số đo và gửi duyệt lại.</p>
</div></details>
<details><summary>Thanh toán và nhận trực tiếp</summary><div>
<p>Người mua nhắn trực tiếp cho người bán bằng nút <strong>Nhắn người bán</strong> trên tin hoặc trong chi tiết đơn. Người bán trả lời tại <strong>Tin nhắn</strong>. Shop hỗ trợ điều phối và khiếu nại trong mục hỗ trợ riêng.</p>
<p>Người mua thanh toán theo thông tin trên đơn. Với COD, shop điều phối tiền thu hộ từ đơn vị giao hàng. Với nhận trực tiếp, shop xác nhận điểm nhận và cách thanh toán trước khi bàn giao.</p>
<p class="mb-0">Không tự chuyển tiền cho người bán ngoài quy trình của shop. Shop chỉ xác nhận thu tiền sau khi đối chiếu thực tế; đơn hoàn tất mới đủ điều kiện trả tiền người bán.</p>
</div></details>
<details><summary>Kiểm tra hàng, hủy và khiếu nại</summary><div>
<p>Người bán đăng ảnh thật và ghi rõ lỗi, tuổi sử dụng, phụ kiện thiếu. Duyệt tin không đồng nghĩa đã kiểm định kỹ thuật hoặc bảo hành như hàng mới. Tối đa 10 tin chờ duyệt mỗi tài khoản.</p>
<p>Khách kiểm tra hàng theo điều kiện của đơn vị giao nhận, lưu ảnh/video mở kiện. Nếu có sai lệch, gửi mã đơn và bằng chứng cho shop để xác minh với hai bên. Phí hoàn trả, nếu có, phải được thống nhất trước.</p>
<p class="mb-0">Đơn đã thanh toán nhưng bị hủy cần shop xử lý hoàn tiền riêng. Website chưa tự hoàn tiền. Không cung cấp OTP hay thanh toán qua đường dẫn lạ.</p>
</div></details>
<a class="btn btn-outline-primary mt-2" href="<?= BASE_URL ?>/pages/support.php#support-request">Hỗ trợ đơn hàng</a>
<p class="small text-muted mt-4">Tham khảo: <a href="https://trogiup.chotot.com/nguoi-mua/hoat-dong/" target="_blank" rel="noopener">Quy chế Chợ Tốt</a> · <a href="https://ghn.vn/pages/bang-gia-moi-sieu-tiet-kiem" target="_blank" rel="noopener">Cách tính khối lượng của GHN</a>. Biểu phí chợ do shop quy định.</p>
</main>
<?php require __DIR__.'/../includes/footer.php'; ?>
