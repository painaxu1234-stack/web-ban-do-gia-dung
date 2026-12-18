<?php

function chat_find(PDO $pdo, string $column, $value, bool $lock = false): ?array
{
    if (!in_array($column, ['id', 'user_id', 'guest_key'], true)) {
        throw new InvalidArgumentException('Invalid conversation lookup');
    }
    $query = $pdo->prepare("SELECT * FROM chat_conversations WHERE $column = ?".($lock ? ' FOR UPDATE' : ''));
    $query->execute([$value]);
    return $query->fetch(PDO::FETCH_ASSOC) ?: null;
}

function chat_transaction(PDO $pdo, callable $work)
{
    $pdo->beginTransaction();
    try {
        $result = $work();
        $pdo->commit();
        return $result;
    } catch (Throwable $error) {
        $pdo->rollBack();
        throw $error;
    }
}

function chat_customer_thread(PDO $pdo, ?int $uid, string $guestKey, bool $create): ?array
{
    $column = $uid ? 'user_id' : 'guest_key';
    $value = $uid ?: $guestKey;
    if ($uid && chat_find($pdo, 'guest_key', $guestKey)) {
        return chat_transaction($pdo, function () use ($pdo, $uid, $guestKey) {
            $pdo->prepare('INSERT INTO chat_conversations (user_id) VALUES (?) ON DUPLICATE KEY UPDATE id=id')->execute([$uid]);
            $thread = chat_find($pdo, 'user_id', $uid, true);
            $guest = chat_find($pdo, 'guest_key', $guestKey, true);
            if (!$guest) return $thread;

            // The account thread keeps its identity across devices. Messages retain their global IDs.
            $pdo->prepare('INSERT IGNORE INTO chat_message_reads(message_id,reader_key,read_at)
                SELECT r.message_id,?,r.read_at FROM chat_message_reads r JOIN chat_messages m ON m.id=r.message_id
                WHERE m.conversation_id=? AND r.reader_key=?')->execute(['u:'.$uid,$guest['id'],'g:'.$guestKey]);
            $pdo->prepare('DELETE r FROM chat_message_reads r JOIN chat_messages m ON m.id=r.message_id WHERE m.conversation_id=? AND r.reader_key=?')
                ->execute([$guest['id'],'g:'.$guestKey]);
            $pdo->prepare('UPDATE chat_messages g JOIN chat_messages a ON a.conversation_id=? AND a.client_key=g.client_key
                SET g.client_key=NULL WHERE g.conversation_id=?')->execute([$thread['id'], $guest['id']]);
            $pdo->prepare('UPDATE chat_messages SET conversation_id=? WHERE conversation_id=?')->execute([$thread['id'], $guest['id']]);
            $pdo->prepare('UPDATE support_requests SET chat_conversation_id=? WHERE chat_conversation_id=?')->execute([$thread['id'],$guest['id']]);
            $priority = ['bot'=>0, 'waiting'=>1, 'staff'=>2];
            if ($priority[$guest['state']] > $priority[$thread['state']]) {
                chat_set_state($pdo, (int)$thread['id'], $guest['state']);
            } elseif ($guest['state'] === 'bot' && $thread['state'] === 'bot' && $guest['bot_turn_id']
                && (!$thread['bot_turn_id'] || strtotime($thread['bot_started_at']) <= time() - 50)) {
                $pdo->prepare('UPDATE chat_conversations SET bot_turn_id=?,bot_started_at=? WHERE id=?')
                    ->execute([$guest['bot_turn_id'], $guest['bot_started_at'], $thread['id']]);
            }
            $pdo->prepare('UPDATE chat_conversations SET timeline_version=timeline_version+1,updated_at=CURRENT_TIMESTAMP WHERE id=?')->execute([$thread['id']]);
            $pdo->prepare('DELETE FROM chat_conversations WHERE id=?')->execute([$guest['id']]);
            return chat_find($pdo, 'id', $thread['id']);
        });
    }

    if ($create) {
        $pdo->prepare("INSERT INTO chat_conversations ($column) VALUES (?) ON DUPLICATE KEY UPDATE id=id")->execute([$value]);
    }
    return chat_find($pdo, $column, $value);
}

function chat_set_state(PDO $pdo, int $id, string $state): void
{
    $pdo->prepare('UPDATE chat_conversations SET state=?,bot_turn_id=NULL,bot_started_at=NULL,updated_at=CURRENT_TIMESTAMP WHERE id=?')->execute([$state, $id]);
}

function chat_append(PDO $pdo, int $id, string $sender, string $body, array $products = [], bool $context = false, ?string $key = null): int
{
    $pdo->prepare('INSERT INTO chat_messages (conversation_id,sender,body,products,ai_context,client_key) VALUES (?,?,?,?,?,?)')
        ->execute([$id, $sender, $body, $products ? json_encode($products, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE) : null, (int)$context, $key]);
    $messageId = (int)$pdo->lastInsertId();
    $restore=in_array($sender,['customer','staff'],true)?',deleted_at=NULL':'';
    $pdo->prepare('UPDATE chat_conversations SET updated_at=CURRENT_TIMESTAMP'.$restore.' WHERE id=?')->execute([$id]);
    return $messageId;
}

function chat_page(PDO $pdo, ?array $thread, int $after = 0, int $version = 0): array
{
    if (!$thread) return ['id'=>0, 'version'=>0, 'state'=>'bot', 'messages'=>[], 'more'=>false];
    $person=chat_profile($pdo,$thread);
    if ((int)$thread['timeline_version'] !== $version) $after = 0;
    $query = $pdo->prepare('SELECT id,sender,body,products,created_at FROM chat_messages WHERE conversation_id=? AND id>? ORDER BY id LIMIT 81');
    $query->execute([$thread['id'], $after]);
    $rows = $query->fetchAll(PDO::FETCH_ASSOC);
    $messages = array_map(static function (array $row) use ($person) {
        return [
            'id'=>(int)$row['id'], 'role'=>$row['sender'], 'text'=>$row['body'],
            'products'=>json_decode($row['products'] ?? '', true) ?: [],
            'avatar'=>$row['sender']==='customer'?$person['avatar']:null,
            'at'=>strtotime($row['created_at'].' +0700') * 1000,
        ];
    }, array_slice($rows, 0, 80));
    return ['id'=>(int)$thread['id'], 'version'=>(int)$thread['timeline_version'], 'state'=>$thread['state'], 'name'=>$person['name'], 'avatar'=>$person['avatar'], 'messages'=>$messages, 'more'=>count($rows)>80];
}

function chat_private_question(string $normalized): bool
{
    return (bool)preg_match('/don hang|ma don|theo doi don|kiem tra don|\bgd[0-9]{8}\b/i', $normalized);
}

function chat_wants_staff(string $normalized): bool
{
    return (bool)preg_match('/(?:\b(?:gap|noi chuyen|chat|nhan tin|ket noi|lien he|chuyen|goi|nho|can|muon)\b.{0,35}\b(?:admin|nhan vien|nguoi that|tu van vien|nguoi ho tro)\b)|(?:\b(?:admin|nhan vien)\b.{0,20}\b(?:ho tro|tra loi)\b)|^(?:admin oi|gap shop|nguoi that|nhan vien)[!. ]*$|\b(?:gap|chat voi|noi chuyen voi)\s+shop\b/u', $normalized);
}

function chat_customer_send(PDO $pdo, int $id, string $action, string $message, string $key, bool $human, bool $context): int
{
    return chat_transaction($pdo, function () use ($pdo, $id, $action, $message, $key, $human, $context) {
        $thread = chat_find($pdo, 'id', $id, true);
        if (!$thread) throw new DomainException('Cuộc trò chuyện đã thay đổi. Vui lòng thử lại.');
        $seen = $pdo->prepare('SELECT id FROM chat_messages WHERE conversation_id=? AND client_key=?');
        $seen->execute([$id, $key]);
        if ($seen->fetchColumn()) return 0;

        $state = $thread['state'];
        if ($human) {
            if ($state !== 'bot' && $action === 'handoff') return 0;
            chat_append($pdo, $id, 'customer', $action === 'handoff' ? 'Tôi muốn gặp nhân viên hỗ trợ.' : $message, [], false, $key);
            if ($state === 'bot') {
                chat_set_state($pdo, $id, 'waiting');
                chat_append($pdo, $id, 'bot', 'Mình đã gửi yêu cầu cho nhân viên Gia Dụng Shop. Bạn đợi một chút nhé. Bạn có thể nhắn thêm thông tin ngay trong cuộc trò chuyện này.');
            }
            return 0;
        }

        if ($state === 'bot' && $thread['bot_turn_id'] && strtotime($thread['bot_started_at']) > time() - 50) {
            throw new DomainException('Trợ lý đang trả lời tin nhắn trước. Bạn thử lại sau ít giây nhé.');
        }
        $turn = chat_append($pdo, $id, 'customer', $message, [], $state === 'bot' && $context, $key);
        if ($state !== 'bot') return 0;
        $pdo->prepare('UPDATE chat_conversations SET bot_turn_id=?,bot_started_at=CURRENT_TIMESTAMP WHERE id=?')->execute([$turn, $id]);
        return $turn;
    });
}

function chat_ai_history(PDO $pdo, int $id, int $before): array
{
    $query = $pdo->prepare('SELECT sender,body,products FROM chat_messages WHERE conversation_id=? AND id<? AND ai_context=1 ORDER BY id DESC LIMIT 12');
    $query->execute([$id, $before]);
    return array_reverse($query->fetchAll(PDO::FETCH_ASSOC));
}

function chat_finish_turn(PDO $pdo, int $id, int $turn, string $reply, array $products, bool $context): void
{
    chat_transaction($pdo, function () use ($pdo, $id, $turn, $reply, $products, $context) {
        $thread = chat_find($pdo, 'id', $id, true);
        if (!$thread) {
            $owner = $pdo->prepare('SELECT conversation_id FROM chat_messages WHERE id=?');
            $owner->execute([$turn]);
            $id = (int)$owner->fetchColumn();
            $thread = chat_find($pdo, 'id', $id, true);
        }
        if (!$thread || $thread['state'] !== 'bot' || (int)$thread['bot_turn_id'] !== $turn) return;
        chat_append($pdo, $id, 'bot', $reply, $products, $context);
        chat_set_state($pdo, $id, 'bot');
    });
}

function chat_staff_action(PDO $pdo, int $id, string $action, string $body, string $key): void
{
    chat_transaction($pdo, function () use ($pdo, $id, $action, $body, $key) {
        $thread = chat_find($pdo, 'id', $id, true);
        if (!$thread) throw new DomainException('Không tìm thấy cuộc trò chuyện.');
        if ($action === 'resume') {
            if ($thread['state'] !== 'bot') {
                chat_set_state($pdo, $id, 'bot');
                chat_append($pdo, $id, 'system', 'Nhân viên đã kết thúc phiên hỗ trợ. Trợ lý tự động sẽ tiếp tục trả lời nếu bạn nhắn thêm.');
            }
            return;
        }
        $seen = $pdo->prepare('SELECT id FROM chat_messages WHERE conversation_id=? AND client_key=?');
        $seen->execute([$id, $key]);
        if ($seen->fetchColumn()) return;
        chat_set_state($pdo, $id, 'staff');
        chat_append($pdo, $id, 'staff', $body, [], false, $key);
        $pdo->prepare('UPDATE support_requests SET reply=?,answered_at=NOW() WHERE chat_conversation_id=? AND answered_at IS NULL')->execute([$body,$id]);
    });
}

function chat_staff_queue(PDO $pdo, int $page, bool $deleted=false, int $staffId=0): array
{
    $offset = ($page - 1) * 30;
    $condition=$deleted?'IS NOT NULL':'IS NULL';
    $query=$pdo->prepare("SELECT c.id,c.user_id,c.state,c.updated_at,c.guest_name,c.guest_phone,c.guest_email,u.display_name,u.username,u.avatar,
        (SELECT COUNT(*) FROM chat_messages x WHERE x.conversation_id=c.id AND x.sender='customer' AND c.state IN ('waiting','staff')
        AND NOT EXISTS (SELECT 1 FROM chat_message_reads r WHERE r.message_id=x.id AND r.reader_key=?)) AS unread,
        (SELECT body FROM chat_messages WHERE conversation_id=c.id ORDER BY id DESC LIMIT 1) AS preview
        FROM chat_conversations c LEFT JOIN users u ON u.id=c.user_id
        WHERE c.deleted_at $condition AND EXISTS (SELECT 1 FROM chat_messages WHERE conversation_id=c.id)
        ORDER BY CASE c.state WHEN 'waiting' THEN 0 WHEN 'staff' THEN 1 ELSE 2 END,c.updated_at DESC,c.id DESC LIMIT 31 OFFSET $offset");
    $query->execute(['u:'.$staffId]);return $query->fetchAll(PDO::FETCH_ASSOC);
}

function chat_profile(PDO $pdo, array $thread): array {
    if ($thread['user_id']) {
        $query=$pdo->prepare('SELECT id,username,display_name,avatar FROM users WHERE id=?');
        $query->execute([$thread['user_id']]);
        $user=$query->fetch();
        if ($user) return ['name'=>account_identity($user),'avatar'=>account_avatar_url($user)];
    }
    $contact=trim((string)($thread['guest_name']??''));
    return ['name'=>$contact!==''?$contact:'Khách chưa đăng nhập','avatar'=>null];
}
function chat_identity(PDO $pdo, array $thread): string { return chat_profile($pdo,$thread)['name']; }

function chat_trash(PDO $pdo, int $id, bool $restore): void {
    $query=$pdo->prepare('UPDATE chat_conversations SET deleted_at='.($restore?'NULL':'NOW()').' WHERE id=?');
    $query->execute([$id]);
}
