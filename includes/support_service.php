<?php
require_once __DIR__.'/account_service.php';
require_once __DIR__.'/chat_service.php';

function support_submit(PDO $pdo, ?int $uid, string $token, array $input): int {
    $name = account_text($input['name'] ?? '', 100);
    $phone = account_text($input['phone'] ?? '', 10);
    $email = account_text($input['email'] ?? '', 100);
    $message = account_text($input['message'] ?? '', 3000);
    if (mb_strlen($name) < 2 || !preg_match('/^0[0-9]{9}$/D', $phone)
        || ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) || mb_strlen($message) < 10) {
        throw new RuntimeException('Kiểm tra họ tên, số điện thoại, email và nội dung từ 10 ký tự.');
    }
    $orderId = null;
    $code = account_text($input['order_code'] ?? '', 50);
    if ($code !== '') {
        $q = $pdo->prepare('SELECT id FROM orders WHERE order_code=? AND user_id=?');
        $q->execute([$code, $uid]);
        $orderId = $q->fetchColumn();
        if (!$orderId) {
            throw new RuntimeException('Mã đơn hàng phải thuộc tài khoản đang đăng nhập.');
        }
    }
    $q = $pdo->prepare('INSERT INTO support_requests(user_id,order_id,request_token,name,phone,email,message)
        VALUES (?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE id=LAST_INSERT_ID(id)');
    $q->execute([$uid, $orderId, $token, $name, $phone, $email ?: null, $message]);
    $id=(int)$pdo->lastInsertId();
    support_import_ticket($pdo,$id,$_SESSION['chat_guest_key'] ??= bin2hex(random_bytes(32)));
    return $id;
}

function support_import_ticket(PDO $pdo, int $id, ?string $guestKey=null): void {
    $pdo->beginTransaction();
    try {
        $query=$pdo->prepare('SELECT * FROM support_requests WHERE id=? FOR UPDATE');
        $query->execute([$id]);
        $ticket=$query->fetch();
        if (!$ticket || $ticket['chat_conversation_id']) { $pdo->commit(); return; }
        $uid=$ticket['user_id']?(int)$ticket['user_id']:null;
        $key=$guestKey??hash('sha256','legacy-support-'.$ticket['request_token']);
        $column=$uid?'user_id':'guest_key';
        $pdo->prepare("INSERT INTO chat_conversations ($column) VALUES (?) ON DUPLICATE KEY UPDATE id=id")->execute([$uid??$key]);
        $thread=chat_find($pdo,$column,$uid??$key,true);
        $threadId=(int)$thread['id'];
        if (!$uid) $pdo->prepare('UPDATE chat_conversations SET guest_name=?,guest_phone=?,guest_email=? WHERE id=?')->execute([$ticket['name'],$ticket['phone'],$ticket['email'],$threadId]);
        $body='Yêu cầu hỗ trợ #'.$id."\n".$ticket['message'];
        if ($ticket['order_id']) {
            $order=$pdo->prepare('SELECT order_code FROM orders WHERE id=?');$order->execute([$ticket['order_id']]);
            $body.="\nĐơn hàng ".$order->fetchColumn();
        }
        $messageId=chat_append($pdo,$threadId,'customer',$body,[],false,md5('support-request-'.$id));
        $pdo->prepare('UPDATE chat_messages SET created_at=? WHERE id=?')->execute([$ticket['created_at'],$messageId]);
        if ($ticket['reply']) {
            $replyId=chat_append($pdo,$threadId,'staff',$ticket['reply'],[],false,md5('support-reply-'.$id));
            $pdo->prepare('UPDATE chat_messages SET created_at=? WHERE id=?')->execute([$ticket['answered_at']??$ticket['created_at'],$replyId]);
        } else {
            chat_set_state($pdo,$threadId,'waiting');
        }
        $pdo->prepare('UPDATE chat_conversations SET timeline_version=timeline_version+1 WHERE id=?')->execute([$threadId]);
        $pdo->prepare('UPDATE support_requests SET chat_conversation_id=? WHERE id=?')->execute([$threadId,$id]);
        $pdo->commit();
    } catch(Throwable $error) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $error;
    }
}

function support_import_legacy(PDO $pdo): void {
    $ids=$pdo->query('SELECT id FROM support_requests WHERE chat_conversation_id IS NULL ORDER BY id')->fetchAll(PDO::FETCH_COLUMN);
    foreach ($ids as $id) support_import_ticket($pdo,(int)$id);
}
