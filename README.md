# Gia Dụng Shop

Website bán đồ gia dụng bằng PHP 8.2 và MySQL/MariaDB, chạy trên XAMPP. Có quản trị, tài khoản, danh mục, biến thể sản phẩm, giỏ hàng, voucher, chatbot, Google/Facebook OAuth và VNPAY sandbox.

## Chạy trên XAMPP

1. Bật Apache và MySQL trên XAMPP có PHP 8.2 trở lên.
2. Đặt mã nguồn trong `XAMPP/htdocs/web-ban-do-gia-dung`.
3. Từ thư mục dự án, chạy `php scripts/setup.php` bằng PHP của XAMPP. Script nhập dữ liệu mẫu khi cơ sở dữ liệu trống và áp dụng các migration.
4. Mở <http://localhost/web-ban-do-gia-dung/>.

Tài khoản mẫu chỉ phục vụ phát triển trên localhost. Không công khai thông tin đăng nhập quản trị trên giao diện hoặc tài liệu web.

## Cấu hình dịch vụ

Dùng `config/local.example.php` làm mẫu cho `config/local.php`. Google OAuth dùng callback localhost. Facebook OAuth và VNPAY IPN cần callback HTTPS. Lưu khóa dịch vụ và bản sao lưu cơ sở dữ liệu bên ngoài Git.

## Hỗ trợ, bán hàng và báo cáo

Sau khi cập nhật mã nguồn, chạy lại `php scripts/setup.php` với cấu hình cơ sở dữ liệu của website. Các chức năng mới dùng migration `database.sql/20261119_shop_operations.sql`. Xuất tệp Excel cần các extension PHP `zip` và `xmlwriter`.

- **Hỗ trợ khách hàng** nhận yêu cầu trong trang quản trị. Biểu mẫu hỗ trợ và chat dùng chung một hội thoại; khách xem phản hồi trong khung chat. Tên tài khoản và liên hệ khách để lại hiển thị cho admin.
- **Doanh thu** lọc theo ngày, tháng hoặc năm và tải XLSX. Đơn đã giao và thu tiền mới được ghi nhận. Đơn có trước bản cập nhật dùng ngày đặt nếu chưa có thời điểm ghi nhận. Khách tải lịch sử và chi tiết đơn của mình tại **Đơn hàng**.
- **Voucher** tạo chiến dịch sự kiện có thời gian bắt đầu và kết thúc. Mã sinh nhật dùng một lần mỗi năm trong tháng sinh. Khách lưu ngày sinh ở hồ sơ. Admin đính chính ngày sinh tại chi tiết người dùng sau khi xác minh. Tổng lượt toàn shop tính xuyên suốt chiến dịch.
- **Vận chuyển** cho phép admin nhập mã GHN hoặc GHTK trong chi tiết đơn. Khách dùng mã đó trên trang chính thức của hãng để xem hành trình mới nhất.
- **Đồ cũ ký gửi** dùng tài khoản hiện tại. Admin duyệt tin và chốt hoa hồng trong giới hạn người bán đã đồng ý. Người mua thanh toán qua giỏ hàng hiện có. Shop phối hợp giao hàng, chuyển tiền cho người bán bên ngoài website rồi lưu chứng từ đối soát trong **Chợ công cộng → Tiền & đối soát**.
- **Tìm bằng giọng nói** dùng nhận dạng giọng nói tiếng Việt của trình duyệt. Mở qua HTTPS hoặc localhost bằng trình duyệt hỗ trợ và cấp quyền micrô.

Chạy `php scripts/verify_shop_rules.php` để kiểm tra quy tắc voucher, hoa hồng, báo cáo và cấu trúc XLSX. Kiểm thử dùng SQLite trong bộ nhớ và cần extension `pdo_sqlite`.

## Bản cập nhật chợ, voucher và hóa đơn 20/11/2026

Sau khi cập nhật mã, chạy `cap-nhat-website.cmd` (bật MySQL trước) hoặc dùng PHP XAMPP chạy `scripts/setup.php`. Migration `database.sql/20261120_marketplace.sql` bổ sung dữ liệu kiện hàng, cách nhận hàng và tên sản phẩm tại lúc đặt đơn; chạy lại không xóa dữ liệu cũ.

- Chợ công cộng ở `/marketplace/`, tách khỏi danh sách hàng mới. Người bán cập nhật số điện thoại, tình trạng, khu vực lấy hàng và cân/kích thước đóng gói nếu hỗ trợ giao tận nơi. Tin phải được admin duyệt trước khi bán. Mặc định 1 món, có thể đăng nhiều món giống nhau và cùng tình trạng; mua bằng variant_id=0, không yêu cầu phân loại giả.
- Phí đăng tin 0đ. Hoa hồng do admin chốt trong giới hạn người bán chấp nhận. Mức mặc định người bán nhập là 10%. Voucher có phạm vi hàng shop, đồ chợ hoặc tất cả sản phẩm; các mã cũ giữ phạm vi hàng shop. Ưu đãi đồ chợ do shop tài trợ. Tiền người bán bằng đơn giá × số lượng trừ hoa hồng đã chốt; phí vận chuyển được tách riêng. Chỉ đối soát khi đơn hoàn tất, shop đã nhận tiền và đã chuyển đủ cho người bán. Đơn đã đặt giữ nguyên số tiền đã lưu.
- Biểu phí riêng của chợ: 30.000đ/kiện đến 2 kg tính cước, thêm 5.000đ mỗi kg tiếp theo; cân tính cước lấy số lớn hơn cân thực và thể tích cm³/5.000. Cấu hình `RESALE_SHIPPING_BASE` và `RESALE_SHIPPING_EXTRA_KG` để đổi. Không tích hợp tạo vận đơn/báo giá hãng tự động. Nhận trực tiếp 0đ; trên 30 kg tính cước chỉ nhận trực tiếp.
- Admin → Voucher có lịch 87 dịp/năm, gồm ngày âm lịch đổi theo múi giờ Việt Nam, ngày kỷ niệm và ngày mua sắm. Chọn năm và sự kiện để điền nhanh khoảng áp dụng; ngày hết hạn là mốc loại trừ. Không tự phát hành/giảm giá khi chưa lưu chiến dịch.
- Admin → Voucher → Voucher sinh nhật lọc theo tháng, sinh nhật hôm nay, 30 ngày tới, khách chưa có ngày sinh và tìm tên/email. Khách có ngày sinh và còn lượt sẽ thấy voucher trong tháng sinh; một lượt/năm/tài khoản. Khách có thể đề nghị admin xác minh và đính chính ngày sinh.
- Từ chi tiết đơn, khách xem, in và tải hóa đơn PDF. Admin có cùng chứng từ trong chi tiết đơn. Chỉ tài khoản sở hữu xem được hóa đơn khách; admin dùng endpoint riêng. PDF dùng phông TrueType tiếng Việt có sẵn trên hệ điều hành; có thể chỉ định `INVOICE_FONT_PATH`. Đây là chứng từ bán hàng, chưa phải tích hợp hóa đơn điện tử thuế.
- Facebook hỗ trợ callback HTTPS cố định qua `FB_REDIRECT_URI` hoặc APP_URL/OAUTH_LOCAL_URL HTTPS. Localhost HTTP tiếp tục dùng chuyển tiếp HTTPS hiện có. URI được giữ nhất quán suốt lượt đăng nhập. Meta vẫn cần đúng Valid OAuth Redirect URIs và vai trò thử nghiệm/Live phù hợp; kiểm tra URL callback trong cấu hình riêng. Không tự thay đổi thiết lập Meta.
- Màn hình đăng nhập để trống, không hiển thị tài khoản admin; ngăn điền sẵn thông thường và phục hồi giá trị qua bộ nhớ trang. Một số trình quản lý mật khẩu của người dùng có thể tự đề xuất thông tin đã lưu.
- Hỗ trợ dùng giao diện hội thoại cho yêu cầu/đáp án admin. Widget trợ lý có gợi ý, trạng thái gửi, thử lại, thao tác bàn phím và lối gửi yêu cầu riêng. Chat tự động không giả trạng thái nhân viên trực tuyến.

Kiểm tra offline, không sửa dữ liệu shop:

```text
php scripts/verify_shop_rules.php
php scripts/verify_marketplace.php
php scripts/verify_requested_features.php
php scripts/verify_marketplace_workflow.php
node scripts/verify_chat_widget.cjs
php scripts/verify_oauth_config.php
node scripts/verify_inline_js.cjs
python scripts/verify_migrations_offline.py
```

Các kiểm tra offline không thay thế thử đăng nhập Facebook thật hoặc kiểm thử trực tiếp trên trình duyệt với MySQL đang chạy.

## Chat với AI và nhân viên

Chạy `php scripts/setup.php` sau khi cập nhật để tạo bảng hội thoại. Khách chọn **Gặp nhân viên** ngay trong khung chat. Nhân viên vào **Quản trị → Hỗ trợ khách hàng** để xem lịch sử và trả lời. AI tiếp tục hỗ trợ sau khi nhân viên kết thúc phiên.

Chạy `node scripts/verify_chat_widget.cjs` để kiểm tra khung chat với phản hồi mô phỏng. Bộ kiểm tra `scripts/verify_chat_handoff.py` dùng cơ sở dữ liệu thử với dữ liệu mẫu và máy chủ PHP trên `127.0.0.1:18942`.

### Điều chỉnh cách sử dụng

- Sinh nhật khách hàng nằm trong tab **Voucher sinh nhật** của **Voucher**, gồm danh sách khách, lọc ngày/tháng và tạo mã cùng chỗ. Liên kết cũ chuyển về tab này. Menu không có trang riêng về sinh nhật hay kết nối đăng nhập.
- **Chợ công cộng** có đường dẫn từ menu khách; trang quản lý chợ có nút mở chợ và đăng tin. Tin của chính người bán hiện hành động quản lý thay cho đặt mua.
- Người bán được sửa tin chưa có giao dịch; giữ ảnh cũ nếu không tải ảnh mới. Tin sửa được ẩn và gửi duyệt lại, giữ nguyên mã sản phẩm sau khi duyệt. Không được sửa/rút món đã có đơn mua.
- Kiện trên 30 kg tính cước và tin cũ chưa xác nhận đóng gói dùng nhận trực tiếp 0đ; không tạo báo giá giao hàng từ thông số mẫu. Kiện nhỏ đã xác nhận có phí giao hàng trước khi mua. Đây là biểu phí của chợ; chưa kết nối API tạo vận đơn tự động.

### Kiểm tra vận hành và tiền chợ

- `php scripts/verify_operations.php`: tồn kho, phân loại, trạng thái đơn, hủy đơn, quyền quản trị và dashboard.
- `php scripts/verify_marketplace_money.php`: giỏ hỗn hợp, voucher chỉ giảm hàng shop, tiền người bán, phí ship, doanh thu và chống đối soát hai lần.
- `python scripts/verify_routes_offline.py`: sao chép mã PHP vào thư mục thử, dùng SQLite riêng để kiểm tra các route thật, phiên đăng nhập, đặt đơn, hóa đơn, hủy/hoàn tồn, hoàn tất COD, đối soát và HTML. Chạy thêm JavaScript checkout đã được PHP render bằng DOM giả lập. Không truy cập dữ liệu thật, không kiểm tra hình ảnh trên Chrome, khóa đồng thời MySQL hoặc dịch vụ thanh toán/giao hàng bên ngoài.

Báo cáo tách tiền thu thành doanh thu shop, phần người bán và phí vận chuyển. Doanh thu shop gồm hàng của shop và phí sàn, trừ toàn bộ ưu đãi shop tài trợ (kể cả đồ chợ); có thể âm nếu tài trợ vượt doanh thu. Chưa trừ giá vốn hay chi phí vận hành. Tiền chuyển người bán không bị trừ vào doanh thu lần thứ hai. Tiền ship đã thu được hiển thị riêng; chưa phải lợi nhuận vận chuyển vì chưa lưu chi phí hãng thực thu.

## Tài khoản và giao dịch chợ 21/11/2026

Chạy `php scripts/setup.php` để áp dụng migration `20261121_marketplace_accounts.sql`. Tài khoản cũ đã có tin ký gửi được chuyển thành người bán một lần để giữ quyền quản lý tin. Các tài khoản còn lại giữ nguyên quyền.

- Đăng ký chọn **Người mua** (mua và nhắn tin) hoặc **Người bán** (thêm quyền đăng bán và nhận tiền). Máy chủ kiểm tra quyền cả khi mở trang lẫn gửi dữ liệu. Tài khoản xã hội mới nhận loại tài khoản đã chọn khi đăng ký.
- **Hỗ trợ khách hàng** là một hộp thư duy nhất trong quản trị. Yêu cầu biểu mẫu cũ được nhập vào cùng lịch sử chat, giữ nội dung và phản hồi. Hội thoại hiển thị tên tài khoản; khách vãng lai có tên/liên hệ đã cung cấp. Xóa đưa vào thùng rác, có thể khôi phục và vẫn giữ lịch sử phía khách.
- Nút **Nhắn người bán** có trên sản phẩm chợ và chi tiết đơn. Người bán cũng mở lại cuộc trò chuyện với người mua từ tin đã có đơn. Tin nhắn riêng chỉ hai tài khoản tham gia xem được. Xóa chỉ ẩn ở phía mình, có thùng rác/khôi phục; tin nhắn mới mở lại hội thoại.
- Người bán lưu ngân hàng tại **Tiền bán hàng**. Khi đơn hoàn tất và shop đã thu tiền, người bán gửi yêu cầu thanh toán. Yêu cầu lưu riêng đích nhận tiền tại thời điểm gửi. Admin chuyển khoản bên ngoài website rồi ghi nhận mã giao dịch và xác nhận đã chuyển. Người bán xem tiền món đồ, hoa hồng, phần thực nhận và chứng từ. Chưa tích hợp chuyển khoản ngân hàng tự động.
- `python scripts/verify_marketplace_accounts.py` tự tạo và dọn MySQL thử riêng, kiểm tra đăng ký/phân quyền, nhắn tin và bảo mật, hỗ trợ thống nhất, mua hàng với cả hai vai trò, đối soát và tính lặp của migration. Không thao tác dữ liệu thật.


## Hoàn thiện chat và thanh toán chợ 21/11/2026

Chạy `php scripts/setup.php` để cập nhật thông báo và tồn kho. Migration bổ sung cột, giữ nguyên lịch sử đơn và đối soát.

- Chat hỗ trợ và chat mua bán dùng ảnh đại diện thật của tài khoản, có tên đăng nhập và thông báo chưa đọc. Chỉ ghi nhận đã đọc khi cửa sổ chat đang hiển thị và đã xem đến cuối.
- Đăng nhập Google/Facebook lần đầu từ trang đăng nhập phải chọn người mua hoặc người bán. Đăng nhập lại giữ vai trò đã có. Người mua cũ có thể chủ động mở tính năng bán trong hồ sơ.
- Chọn giao tận nơi/nhận trực tiếp riêng từng tin trong đơn. Mỗi đơn vị đồ chợ là một kiện, phí nhân theo số lượng. Tin thiếu thông số, quá cỡ hoặc chỉ nhận trực tiếp hiện rõ lý do và nút nhắn người bán. Địa điểm/hình thức nhận được lưu theo từng dòng đơn.
- `python scripts/start_oauth_gateway.py` khởi động lại gateway HTTPS ngrok đã cấu hình mà không thay đổi execution policy PowerShell. Giữ dịch vụ này chạy khi thử Facebook trên localhost; nếu URL ngrok thay đổi, cấu hình Meta phải chấp nhận đúng callback HTTPS. Không cần đổi callback Google.
- Kiểm thử: `python scripts/verify_oauth.py`, `php scripts/verify_social_signup.php`, `python scripts/verify_notifications_and_sellers.py`, `python scripts/verify_routes_offline.py`, `python scripts/verify_migrations_offline.py`. Các bộ kiểm tra tự tạo dữ liệu riêng; không thực hiện chuyển tiền thật hay giả lập thành công đăng nhập nhà cung cấp thật.
