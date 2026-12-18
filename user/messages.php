<?php
require_once __DIR__.'/../includes/init.php';
requireLogin();
$page_title='Tin nhắn';
require __DIR__.'/../includes/header.php';
?>
<link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/admin-chat.css?v=<?= filemtime(__DIR__.'/../assets/css/admin-chat.css') ?>">
<main class="container py-4 chat-workspace" id="marketMessages" data-view="list" data-products="<?= BASE_URL ?>/products/detail.php?id=" data-endpoint="<?= BASE_URL ?>/ajax/market_messages.php" data-csrf="<?= sanitize($_SESSION['csrf']) ?>" data-listing="<?= max(0,(int)($_GET['listing']??0)) ?>" data-order="<?= max(0,(int)($_GET['order']??0)) ?>" data-thread="<?= max(0,(int)($_GET['thread']??0)) ?>">
    <header class="chat-inbox-heading">
        <div><h1>Tin nhắn</h1><p>Kết nối với người mua và người bán, ngay tại đây.</p></div>
        <button type="button" class="chat-heading-action" data-chat-open><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 13v-2a8 8 0 0 1 16 0v2M4 12H3v6h4v-6H4Zm16 0h1v6h-4v-6h3Zm0 6c0 3-3 3-7 3"/></svg>Hỗ trợ từ shop</button>
    </header>
    <div class="chat-inbox">
        <aside class="chat-queue" aria-label="Cuộc trò chuyện mua bán">
            <div class="chat-queue-heading"><h2>Hội thoại</h2><span>Mua bán</span></div>
            <div class="chat-filter"><label for="marketMessageFilter" class="visually-hidden">Hội thoại của bạn</label><select id="marketMessageFilter"><option value="active">Tất cả hội thoại</option><option value="deleted">Thùng rác</option></select></div>
            <div id="marketMessageQueue" class="chat-queue-list"></div>
            <nav class="chat-pages" aria-label="Trang tin nhắn"><button id="marketMessagePrev" disabled>← Trang trước</button><button id="marketMessageNext" disabled>Trang sau →</button></nav>
        </aside>
        <section class="chat-inbox-thread" aria-labelledby="marketMessageTitle">
            <header class="chat-thread-heading">
                <button type="button" class="chat-icon-button chat-mobile-back" id="marketMessageBack" aria-label="Quay lại hội thoại"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m14 6-6 6 6 6"/></svg></button>
                <span id="marketMessageAvatar" class="chat-header-avatar" aria-hidden="true"></span>
                <div class="chat-thread-identity"><h2 id="marketMessageTitle">Những cuộc trò chuyện của bạn</h2><p>Trao đổi trực tiếp về món đồ bạn quan tâm</p></div>
                <details class="chat-actions" id="marketMessageActions" hidden>
                    <summary class="chat-icon-button" aria-label="Tùy chọn hội thoại"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="5" cy="12" r="1"/><circle cx="12" cy="12" r="1"/><circle cx="19" cy="12" r="1"/></svg></summary>
                    <div class="chat-actions-menu"><button type="button" data-chat-open>Nhờ shop hỗ trợ</button><button class="chat-delete" id="marketMessageDelete" type="button" hidden>Xóa cuộc trò chuyện</button><button id="marketMessageRestore" type="button" hidden>Khôi phục</button></div>
                </details>
            </header>
            <div id="marketMessageContext" class="chat-context" hidden><span class="chat-context-icon"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m12 3 9 5-9 5-9-5 9-5ZM3 8v9l9 5 9-5V8M12 13v9"/></svg></span><div class="chat-context-copy"><small>Đang trao đổi về</small><strong id="marketMessageProduct"></strong></div><a id="marketMessageProductLink">Xem sản phẩm ↗</a></div>
            <div class="chat-inbox-log" id="marketMessageLog" role="log" aria-label="Tin nhắn mua bán" tabindex="0"></div>
            <p id="marketMessageNotice" role="status" class="chat-notice"></p>
            <p id="marketMessageArchived" class="chat-archive-note" hidden>Hội thoại đang ở thùng rác. Khôi phục để tiếp tục nhắn tin.</p>
            <form id="marketMessageForm" class="chat-composer" hidden>
                <label for="marketMessageInput" class="visually-hidden">Tin nhắn</label>
                <div class="chat-compose-row"><textarea id="marketMessageInput" maxlength="3000" rows="1" placeholder="Viết tin nhắn…" required></textarea><button class="chat-send" id="marketMessageSend" type="submit" aria-label="Gửi tin nhắn"><span class="chat-send-label">Gửi</span><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m21 3-6 18-4-8-8-4 18-6ZM11 13 21 3"/></svg></button></div>
                <p class="chat-composer-hint">Enter để gửi · Shift + Enter để xuống dòng</p>
            </form>
        </section>
    </div>
</main>
<script src="<?= BASE_URL ?>/assets/js/chat-ui.js?v=<?= filemtime(__DIR__.'/../assets/js/chat-ui.js') ?>" defer></script>
<script src="<?= BASE_URL ?>/assets/js/market-messages.js?v=<?= filemtime(__DIR__.'/../assets/js/market-messages.js') ?>" defer></script>
<?php require __DIR__.'/../includes/footer.php'; ?>
