<link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/message-notifications.css?v=<?= filemtime(__DIR__.'/../assets/css/message-notifications.css') ?>">
<div class="message-notifications" id="messageNotifications" data-user="<?= (int)($_SESSION['user_id']??0) ?>" data-endpoint="<?= BASE_URL ?>/ajax/notifications.php" data-csrf="<?= sanitize($_SESSION['csrf']) ?>">
    <button class="mn-trigger" id="mnTrigger" type="button" aria-label="Thông báo tin nhắn" aria-controls="mnPanel" aria-expanded="false"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M9 21h6"/></svg><span class="mn-badge" id="mnBadge" hidden aria-hidden="true"></span></button>
    <section class="mn-panel" id="mnPanel" role="region" aria-labelledby="mnTitle" hidden>
        <header class="mn-heading"><div><h2 id="mnTitle">Tin nhắn mới</h2><p id="mnSummary">Đang tải thông báo…</p></div><button id="mnRefresh" class="mn-icon" type="button" aria-label="Tải lại thông báo">↻</button><button id="mnClose" class="mn-icon" type="button" aria-label="Đóng thông báo">×</button></header>
        <div id="mnList" class="mn-list"></div>
        <p id="mnStatus" class="mn-status" role="status"></p>
        <footer class="mn-settings"><button id="mnDesktop" type="button">Bật thông báo máy tính</button><p>Nhận thông báo khi bạn đang mở website.</p></footer>
    </section>
</div>
