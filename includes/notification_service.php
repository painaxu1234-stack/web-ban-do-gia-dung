<?php
require_once __DIR__.'/market_messages.php';

function notification_reader(int $uid, string $guestKey): string {
    return $uid>0?'u:'.$uid:'g:'.$guestKey;
}

function notification_support_scope(int $uid, string $guestKey, bool $staff): array {
    $reader=notification_reader($uid,$guestKey);
    if ($staff) {
        return ["c.deleted_at IS NULL AND c.state IN ('waiting','staff') AND m.sender='customer'
            AND NOT EXISTS (SELECT 1 FROM chat_message_reads r WHERE r.message_id=m.id AND r.reader_key=?)",[$reader]];
    }
    $owner=$uid>0?'c.user_id=?':'c.user_id IS NULL AND c.guest_key=?';
    return ["($owner) AND m.sender='staff'
        AND NOT EXISTS (SELECT 1 FROM chat_message_reads r WHERE r.message_id=m.id AND r.reader_key=?)",[$uid>0?$uid:$guestKey,$reader]];
}

function notification_snapshot(PDO $pdo, int $uid, string $guestKey, bool $admin): array {
    $items=[];$total=0;
    if ($uid>0) {
        $base="FROM marketplace_messages m JOIN marketplace_threads t ON t.id=m.thread_id
            WHERE m.sender_id<>? AND ((t.buyer_id=? AND t.buyer_hidden=0 AND m.id>t.buyer_read_id)
            OR (t.seller_id=? AND t.seller_hidden=0 AND m.id>t.seller_read_id))";
        $parameters=[$uid,$uid,$uid];
        $query=$pdo->prepare('SELECT COUNT(*) '.$base);$query->execute($parameters);$total+=(int)$query->fetchColumn();
        $query=$pdo->prepare("SELECT x.*,m.body,m.created_at,u.id AS user_id,u.username,u.display_name,u.avatar,l.title
            FROM (SELECT m.thread_id,MAX(m.id) AS message_id,COUNT(*) AS unread $base GROUP BY m.thread_id) x
            JOIN marketplace_messages m ON m.id=x.message_id JOIN users u ON u.id=m.sender_id
            JOIN marketplace_threads t ON t.id=x.thread_id JOIN resale_listings l ON l.id=t.listing_id
            ORDER BY x.message_id DESC LIMIT 8");
        $query->execute($parameters);
        foreach ($query->fetchAll() as $row) {
            $items[]=['kind'=>'market','thread_id'=>(int)$row['thread_id'],'message_id'=>(int)$row['message_id'],
                'count'=>(int)$row['unread'],'name'=>account_identity($row),'avatar'=>account_avatar_url($row),'context'=>$row['title'],
                'preview'=>mb_substr($row['body'],0,160),'at'=>strtotime($row['created_at'].' +0700')*1000,
                'url'=>BASE_URL.'/user/messages.php?thread='.(int)$row['thread_id']];
        }
    }
    foreach ($admin?['support','staff']:['support'] as $kind) {
        if (!$uid && !preg_match('/^[a-f0-9]{64}$/D',$guestKey)) continue;
        [$where,$parameters]=notification_support_scope($uid,$guestKey,$kind==='staff');
        $base="FROM chat_messages m JOIN chat_conversations c ON c.id=m.conversation_id WHERE $where";
        $query=$pdo->prepare('SELECT COUNT(*) '.$base);$query->execute($parameters);$total+=(int)$query->fetchColumn();
        $query=$pdo->prepare("SELECT x.*,m.body,m.created_at,c.user_id,c.guest_name,u.username,u.display_name,u.avatar
            FROM (SELECT m.conversation_id AS thread_id,MAX(m.id) AS message_id,COUNT(*) AS unread $base GROUP BY m.conversation_id) x
            JOIN chat_messages m ON m.id=x.message_id JOIN chat_conversations c ON c.id=x.thread_id
            LEFT JOIN users u ON u.id=c.user_id ORDER BY x.message_id DESC LIMIT 8");
        $query->execute($parameters);
        foreach ($query->fetchAll() as $row) {
            $name=$kind==='staff'?($row['user_id']?account_identity($row):(trim($row['guest_name']??'')?:'Khách chưa đăng nhập')):'Gia Dụng Shop';
            $items[]=['kind'=>$kind,'thread_id'=>(int)$row['thread_id'],'message_id'=>(int)$row['message_id'],
                'count'=>(int)$row['unread'],'name'=>$name,'avatar'=>$kind==='staff'&&$row['user_id']?account_avatar_url($row):null,'context'=>$kind==='staff'?'Khách hàng cần hỗ trợ':'Phản hồi từ nhân viên',
                'preview'=>mb_substr($row['body'],0,160),'at'=>strtotime($row['created_at'].' +0700')*1000,
                'url'=>$kind==='staff'?BASE_URL.'/admin/chat.php?thread='.(int)$row['thread_id']:BASE_URL.'/pages/support.php?chat=1'];
        }
    }
    usort($items,static fn($a,$b)=>[$b['at'],$b['message_id']]<=>[$a['at'],$a['message_id']]);
    return ['total'=>$total,'items'=>array_slice($items,0,12)];
}

function notification_mark_read(PDO $pdo, string $kind, int $threadId, int $upto, int $uid, string $guestKey, bool $admin): void {
    if ($threadId<1 || $upto<1 || !in_array($kind,['market','support','staff'],true)) throw new RuntimeException('Mốc tin nhắn không hợp lệ.');
    if ($kind==='market') {
        if (!$uid) throw new DomainException('Vui lòng đăng nhập.');
        $pdo->beginTransaction();
        try {
            $thread=market_thread($pdo,$threadId,$uid,true);
            $field=(int)$thread['buyer_id']===$uid?'buyer_read_id':'seller_read_id';
            $query=$pdo->prepare('SELECT COALESCE(MAX(id),0) FROM marketplace_messages WHERE thread_id=? AND id<=?');
            $query->execute([$threadId,$upto]);$cursor=(int)$query->fetchColumn();
            $pdo->prepare("UPDATE marketplace_threads SET $field=GREATEST($field,?) WHERE id=?")->execute([$cursor,$threadId]);
            $pdo->commit();
        } catch(Throwable $error) { if($pdo->inTransaction())$pdo->rollBack();throw $error; }
        return;
    }
    if ($kind==='staff' && !$admin) throw new DomainException('Bạn không có quyền quản trị.');
    if (!$uid && !preg_match('/^[a-f0-9]{64}$/D',$guestKey)) throw new DomainException('Không tìm thấy cuộc trò chuyện.');
    $pdo->beginTransaction();
    try {
        $owner=$kind==='staff'?'1=1':($uid?'user_id=?':'user_id IS NULL AND guest_key=?');
        $parameters=[$threadId];if($kind!=='staff')$parameters[]=$uid?:$guestKey;
        $query=$pdo->prepare("SELECT id FROM chat_conversations WHERE id=? AND $owner FOR UPDATE");$query->execute($parameters);
        if (!$query->fetchColumn()) throw new DomainException('Không tìm thấy cuộc trò chuyện của bạn.');
        $sender=$kind==='staff'?'customer':'staff';
        $pdo->prepare('INSERT IGNORE INTO chat_message_reads(message_id,reader_key) SELECT id,? FROM chat_messages WHERE conversation_id=? AND id<=? AND sender=?')
            ->execute([notification_reader($uid,$guestKey),$threadId,$upto,$sender]);
        $pdo->commit();
    } catch(Throwable $error) { if($pdo->inTransaction())$pdo->rollBack();throw $error; }
}
