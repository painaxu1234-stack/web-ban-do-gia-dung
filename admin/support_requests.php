<?php
require_once __DIR__.'/../includes/init.php';
require_once __DIR__.'/../includes/support_service.php';
if (!isAdmin()) { http_response_code(403); exit('Bạn không có quyền truy cập.'); }
if ($_SERVER['REQUEST_METHOD']==='POST' && !verifyCsrfToken($_POST['csrf']??null)) {
    http_response_code(403);
    exit('Phiên đã hết hạn.');
}
$id=(int)($_POST['id']??$_GET['id']??0);
$threadId=0;
if ($id>0) {
    support_import_ticket($pdo,$id);
    $query=$pdo->prepare('SELECT chat_conversation_id FROM support_requests WHERE id=?');
    $query->execute([$id]);
    $threadId=(int)$query->fetchColumn();
}
if ($_SERVER['REQUEST_METHOD']==='POST') {
    $reply=account_text($_POST['reply']??'',3000);
    if (!$threadId || mb_strlen($reply)<5) { http_response_code(422); exit('Yêu cầu hoặc phản hồi không hợp lệ.'); }
    chat_staff_action($pdo,$threadId,'reply',$reply,md5('legacy-reply-'.$id.$reply));
}
header('Location: '.BASE_URL.'/admin/chat.php'.($threadId?'?thread='.$threadId:''),true,303);
exit;
