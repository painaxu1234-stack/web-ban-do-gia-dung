<?php
require_once __DIR__.'/account_service.php';

function market_thread(PDO $pdo, int $id, int $uid, bool $lock=false): array {
    $query=$pdo->prepare('SELECT * FROM marketplace_threads WHERE id=? AND (buyer_id=? OR seller_id=?)'.($lock?' FOR UPDATE':''));
    $query->execute([$id,$uid,$uid]);
    $thread=$query->fetch();
    if (!$thread) throw new DomainException('Không tìm thấy cuộc trò chuyện của bạn.');
    return $thread;
}

function market_start_thread(PDO $pdo, int $listingId, int $uid): int {
    $query=$pdo->prepare("SELECT seller_id FROM resale_listings WHERE id=? AND state='approved'");
    $query->execute([$listingId]);
    $seller=$query->fetchColumn();
    if (!$seller || (int)$seller===$uid) throw new DomainException('Không thể liên hệ người bán của tin này.');
    $pdo->prepare('INSERT INTO marketplace_threads(listing_id,buyer_id,seller_id) VALUES (?,?,?) ON DUPLICATE KEY UPDATE id=LAST_INSERT_ID(id),buyer_hidden=0')
        ->execute([$listingId,$uid,$seller]);
    return (int)$pdo->lastInsertId();
}

function market_start_order_thread(PDO $pdo, int $orderId, int $listingId, int $uid): int {
    $query=$pdo->prepare('SELECT o.user_id,l.seller_id FROM resale_sales s JOIN orders o ON o.id=s.order_id JOIN resale_listings l ON l.id=s.listing_id WHERE s.order_id=? AND s.listing_id=?');
    $query->execute([$orderId,$listingId]);$sale=$query->fetch();
    if (!$sale || !in_array($uid,[(int)$sale['user_id'],(int)$sale['seller_id']],true)) throw new DomainException('Bạn không thuộc giao dịch này.');
    $pdo->prepare('INSERT INTO marketplace_threads(listing_id,buyer_id,seller_id) VALUES (?,?,?) ON DUPLICATE KEY UPDATE id=LAST_INSERT_ID(id)')
        ->execute([$listingId,$sale['user_id'],$sale['seller_id']]);
    $id=(int)$pdo->lastInsertId();
    market_hide_thread($pdo,$id,$uid,false);
    return $id;
}

function market_thread_page(PDO $pdo, int $id, int $uid, int $after=0): array {
    $thread=market_thread($pdo,$id,$uid);
    $other=(int)$thread['buyer_id']===$uid?(int)$thread['seller_id']:(int)$thread['buyer_id'];
    $query=$pdo->prepare('SELECT id,username,display_name,avatar FROM users WHERE id=?');
    $query->execute([$other]);
    $person=$query->fetch();$name=account_identity($person);$avatar=account_avatar_url($person);
    $query=$pdo->prepare('SELECT title,product_id,state FROM resale_listings WHERE id=?');
    $query->execute([$thread['listing_id']]);
    $listing=$query->fetch();
    $query=$pdo->prepare('SELECT m.*,u.username,u.display_name,u.avatar FROM marketplace_messages m JOIN users u ON u.id=m.sender_id WHERE m.thread_id=? AND m.id>? ORDER BY m.id LIMIT 81');
    $query->execute([$id,$after]);
    $rows=$query->fetchAll();
    $messages=[];
    foreach (array_slice($rows,0,80) as $row) {
        $row['user_id']=$row['sender_id'];
        $messages[]=['id'=>(int)$row['id'],'mine'=>(int)$row['sender_id']===$uid,
            'name'=>account_identity($row),'avatar'=>account_avatar_url($row),'text'=>$row['body'],'at'=>strtotime($row['created_at'].' +0700')*1000];
    }
    return ['id'=>$id,'name'=>$name,'avatar'=>$avatar,'title'=>$listing['title'],'product_id'=>(int)$listing['product_id'],
        'messages'=>$messages,'more'=>count($rows)>80];
}

function market_send_message(PDO $pdo, int $id, int $uid, string $message, string $key): void {
    if ($message==='' || mb_strlen($message)>3000 || !preg_match('/^[a-f0-9]{32}$/D',$key)) throw new RuntimeException('Tin nhắn không hợp lệ.');
    $pdo->beginTransaction();
    try {
        market_thread($pdo,$id,$uid,true);
        $query=$pdo->prepare('SELECT id,sender_id,body FROM marketplace_messages WHERE thread_id=? AND client_key=?');
        $query->execute([$id,$key]);
        $existing=$query->fetch();
        if ($existing && ((int)$existing['sender_id']!==$uid || $existing['body']!==$message)) throw new RuntimeException('Mã gửi lại không khớp tin nhắn ban đầu.');
        if (!$existing) {
            $pdo->prepare('INSERT INTO marketplace_messages(thread_id,sender_id,body,client_key) VALUES (?,?,?,?)')->execute([$id,$uid,$message,$key]);
            $pdo->prepare('UPDATE marketplace_threads SET buyer_hidden=0,seller_hidden=0,updated_at=NOW() WHERE id=?')->execute([$id]);
        }
        $pdo->commit();
    } catch(Throwable $error) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $error;
    }
}

function market_hide_thread(PDO $pdo, int $id, int $uid, bool $hidden): void {
    $pdo->beginTransaction();
    try {
        $thread=market_thread($pdo,$id,$uid,true);
        $buyer=(int)$thread['buyer_id']===$uid;
        $field=$buyer?'buyer_hidden':'seller_hidden';
        $read=$buyer?'buyer_read_id':'seller_read_id';
        $update=$hidden?",$read=(SELECT COALESCE(MAX(m.id),0) FROM marketplace_messages m WHERE m.thread_id=?)":'';
        $parameters=[(int)$hidden];if($hidden)$parameters[]=$id;$parameters[]=$id;
        $pdo->prepare("UPDATE marketplace_threads SET $field=? $update WHERE id=?")->execute($parameters);
        $pdo->commit();
    } catch(Throwable $error) { if($pdo->inTransaction())$pdo->rollBack();throw $error; }
}

function market_message_queue(PDO $pdo, int $uid, bool $hidden, int $page): array {
    $offset=($page-1)*30;
    $query=$pdo->prepare("SELECT t.id,t.updated_at,l.title,u.id AS user_id,u.username,u.display_name,u.avatar,
        (SELECT COUNT(*) FROM marketplace_messages x WHERE x.thread_id=t.id AND x.sender_id<>? AND x.id>CASE WHEN t.buyer_id=? THEN t.buyer_read_id ELSE t.seller_read_id END) AS unread,
        (SELECT body FROM marketplace_messages WHERE thread_id=t.id ORDER BY id DESC LIMIT 1) AS preview
        FROM marketplace_threads t JOIN resale_listings l ON l.id=t.listing_id
        JOIN users u ON u.id=CASE WHEN t.buyer_id=? THEN t.seller_id ELSE t.buyer_id END
        WHERE (t.buyer_id=? AND t.buyer_hidden=?) OR (t.seller_id=? AND t.seller_hidden=?)
        ORDER BY t.updated_at DESC,t.id DESC LIMIT 31 OFFSET $offset");
    $query->execute([$uid,$uid,$uid,$uid,(int)$hidden,$uid,(int)$hidden]);
    return array_map(static fn($row)=>['id'=>(int)$row['id'],'name'=>account_identity($row),'avatar'=>account_avatar_url($row),
        'title'=>$row['title'],'unread'=>(int)$row['unread'],'at'=>strtotime($row['updated_at'].' +0700')*1000,'preview'=>mb_substr($row['preview']??'Chưa có tin nhắn',0,120)],$query->fetchAll());
}
