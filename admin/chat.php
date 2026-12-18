<?php
require_once __DIR__.'/../includes/init.php';
if (!isAdmin()) { http_response_code(403); exit('Bạn không có quyền truy cập.'); }
$page_title='Hỗ trợ khách hàng';
require __DIR__.'/includes/admin_header.php';
?>
<link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/admin-chat.css?v=<?= filemtime(__DIR__.'/../assets/css/admin-chat.css') ?>">
<div class="admin-chat chat-workspace" id="adminChat" data-view="list" data-thread="<?= max(0,(int)($_GET['thread']??0)) ?>" data-endpoint="<?= BASE_URL ?>/ajax/chat.php" data-products="<?= BASE_URL ?>/products/detail.php?id=" data-csrf="<?= sanitize($_SESSION['csrf']) ?>">
    <header class="chat-inbox-heading"><div><h1>Hỗ trợ khách hàng</h1><p>Mọi cuộc trò chuyện với khách hàng, trong một hộp thư.</p></div></header>
    <div class="chat-inbox">
        <aside class="chat-queue" aria-label="Danh sách hội thoại">
            <div class="chat-queue-heading"><h2>Cuộc trò chuyện</h2><span>Hỗ trợ</span></div>
            <div class="chat-filter"><label for="inboxFilter" class="visually-hidden">Hiển thị hội thoại</label><select id="inboxFilter"><option value="active">Tất cả hội thoại</option><option value="deleted">Thùng rác</option></select></div>
            <div id="inboxQueue" class="chat-queue-list"></div>
            <nav class="chat-pages" aria-label="Phân trang hội thoại"><button type="button" id="inboxPrev" disabled>← Trang trước</button><button type="button" id="inboxNext" disabled>Trang sau →</button></nav>
        </aside>
        <section class="chat-inbox-thread" aria-labelledby="inboxTitle">
            <header class="chat-thread-heading">
                <button type="button" class="chat-icon-button chat-mobile-back" id="inboxBack" aria-label="Quay lại hội thoại"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m14 6-6 6 6 6"/></svg></button>
                <span id="inboxAvatar" class="chat-header-avatar" aria-hidden="true"></span>
                <div class="chat-thread-identity"><h2 id="inboxTitle">Những cuộc trò chuyện của shop</h2><p id="inboxState" class="chat-presence"></p></div>
                <details class="chat-actions" id="inboxActions" hidden>
                    <summary class="chat-icon-button" aria-label="Tùy chọn hội thoại"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="5" cy="12" r="1"/><circle cx="12" cy="12" r="1"/><circle cx="19" cy="12" r="1"/></svg></summary>
                    <div class="chat-actions-menu"><button id="inboxResume" type="button" hidden>Kết thúc hỗ trợ</button><button id="inboxDelete" class="chat-delete" type="button" hidden>Xóa cuộc trò chuyện</button><button id="inboxRestore" type="button" hidden>Khôi phục</button></div>
                </details>
            </header>
            <div class="chat-inbox-log" id="inboxMessages" role="log" aria-label="Tin nhắn" tabindex="0"></div>
            <p id="inboxNotice" class="chat-notice" role="status"></p>
            <p id="inboxArchived" class="chat-archive-note" hidden>Hội thoại đang ở thùng rác. Khôi phục để tiếp tục hỗ trợ.</p>
            <form id="inboxReply" class="chat-composer" hidden>
                <label for="inboxInput" class="visually-hidden">Trả lời khách hàng</label>
                <div class="chat-compose-row"><textarea id="inboxInput" rows="1" maxlength="3000" required placeholder="Viết phản hồi cho khách hàng…"></textarea><button type="submit" class="chat-send" id="inboxSend" aria-label="Gửi"><span class="chat-send-label">Gửi</span><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m21 3-6 18-4-8-8-4 18-6ZM11 13 21 3"/></svg></button></div>
                <p class="chat-composer-hint">Enter để gửi · Shift + Enter để xuống dòng</p>
            </form>
        </section>
    </div>
</div>
<script src="<?= BASE_URL ?>/assets/js/chat-ui.js?v=<?= filemtime(__DIR__.'/../assets/js/chat-ui.js') ?>" defer></script>
<script src="<?= BASE_URL ?>/assets/js/admin-chat.js?v=<?= filemtime(__DIR__.'/../assets/js/admin-chat.js') ?>" defer></script>
<?php require __DIR__.'/includes/admin_footer.php'; ?>