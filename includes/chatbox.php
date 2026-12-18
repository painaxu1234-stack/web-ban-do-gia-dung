<link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/chatbox.css?v=<?= filemtime(__DIR__.'/../assets/css/chatbox.css') ?>">
<div class="shop-chat" id="shopChat" data-name="<?= sanitize(account_user()?account_identity(account_user()):'Bạn') ?>" data-endpoint="<?= BASE_URL ?>/ajax/chat.php" data-products="<?= BASE_URL ?>/products/detail.php?id=" data-csrf="<?= sanitize($_SESSION['csrf']) ?>" data-user="<?= (int)($_SESSION['user_id']??0) ?>">
    <button type="button" class="sc-launcher" id="chatOpen" aria-controls="chatPanel" aria-expanded="false">
        <i class="bi bi-chat-dots-fill" aria-hidden="true"></i><span>Chat với shop</span>
    </button>
    <section id="chatPanel" class="sc-panel" role="dialog" aria-modal="false" aria-labelledby="chatTitle" hidden>
        <header class="sc-heading">
            <span class="sc-avatar"><i class="bi bi-headset" aria-hidden="true"></i></span>
            <div class="sc-heading-copy"><h2 id="chatTitle">Gia Dụng Shop</h2><p id="chatStatus" role="status">Trợ lý AI đang hỗ trợ</p></div>
            <button type="button" id="chatClose" aria-label="Thu gọn trò chuyện"><i class="bi bi-x-lg" aria-hidden="true"></i></button>
        </header>
        <div class="sc-messages" id="chatMessages" role="log" aria-live="polite" aria-relevant="additions"></div>
        <div class="sc-compose">
            <div class="sc-notice"><span id="chatNotice" role="status"></span><button id="chatRetry" type="button" hidden>Thử gửi lại</button></div>
            <div class="sc-quick" aria-label="Câu hỏi gợi ý">
                <button type="button" data-question="Tìm tủ lạnh dưới 10 triệu"><i class="bi bi-search" aria-hidden="true"></i> Tìm sản phẩm</button>
                <button type="button" data-question="Theo dõi đơn hàng"><i class="bi bi-truck" aria-hidden="true"></i> Đơn hàng</button>
                <button type="button" data-question="Voucher sinh nhật và ưu đãi của tôi"><i class="bi bi-ticket-perforated" aria-hidden="true"></i> Ưu đãi</button>
            </div>
            <form id="chatForm" class="sc-form">
                <label for="chatInput" class="visually-hidden">Tin nhắn của bạn</label>
                <textarea id="chatInput" rows="1" placeholder="Nhập câu hỏi của bạn…" maxlength="1000" autocomplete="off" required></textarea>
                <button id="chatSend" type="submit" aria-label="Gửi tin nhắn"><i class="bi bi-send-fill" aria-hidden="true"></i></button>
            </form>
        </div>
        <div class="sc-contact">
            <button id="chatHandoff" type="button"><i class="bi bi-person-badge" aria-hidden="true"></i> Gặp nhân viên</button>
            <a href="https://zalo.me/0365539435" target="_blank" rel="noopener noreferrer">Zalo <i class="bi bi-arrow-up-right" aria-hidden="true"></i></a>
        </div>
    </section>
</div>
<script src="<?= BASE_URL ?>/assets/js/chatbox.js?v=<?= filemtime(__DIR__.'/../assets/js/chatbox.js') ?>" defer></script>
