<?php
require_once __DIR__.'/../includes/init.php';
require_once __DIR__.'/../includes/chat_service.php';
require_once __DIR__.'/../includes/chat_answer.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function chat_response(array $data, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    chat_response(['success'=>false,'message'=>'Chỉ chấp nhận POST.'], 405);
}
$input = json_decode(file_get_contents('php://input'), true);
if (!is_array($input) || !is_string($input['csrf'] ?? null) || !hash_equals($_SESSION['csrf'], $input['csrf'])) {
    chat_response(['success'=>false,'message'=>'Phiên đã hết hạn. Bạn tải lại trang nhé.'], 403);
}

$action = $input['action'] ?? 'send';
$customerActions = ['sync','send','handoff'];
$staffActions = ['queue','thread','reply','resume','delete','restore'];
if (!in_array($action, [...$customerActions, ...$staffActions], true)) {
    chat_response(['success'=>false,'message'=>'Thao tác không hợp lệ.'], 422);
}

$staff = in_array($action, $staffActions, true);
if ($staff && !isAdmin()) {
    chat_response(['success'=>false,'message'=>'Bạn không có quyền xem cuộc trò chuyện.'], 403);
}
$uid = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null;
$guestKey = '';
if (!$staff) {
    $guestKey = $_SESSION['chat_guest_key'] ??= bin2hex(random_bytes(32));
}
$message = is_string($input['message'] ?? null) ? trim($input['message']) : '';
$key = $input['key'] ?? (!array_key_exists('action', $input) ? bin2hex(random_bytes(16)) : '');
if (in_array($action, ['send','handoff','reply'], true)) {
    $max = $staff ? 3000 : 1000;
    if (($action !== 'handoff' && ($message === '' || mb_strlen($message) > $max)) || !is_string($key) || !preg_match('/^[a-f0-9]{32}$/D', $key)) {
        chat_response(['success'=>false,'message'=>'Tin nhắn không hợp lệ hoặc vượt quá giới hạn ký tự.'], 422);
    }
    if (!$staff) {
        $times = array_values(array_filter($_SESSION['chat_times'] ?? [], fn($time) => $time > time() - 60));
        if (count($times) >= 15) {
            chat_response(['success'=>false,'message'=>'Bạn gửi hơi nhanh. Bạn đợi một chút rồi thử lại nhé.'], 429);
        }
        $times[] = time();
        $_SESSION['chat_times'] = $times;
    }
}
session_write_close();
try {
    $after = max(0, (int)($input['after'] ?? 0));
    $version = (int)($input['version'] ?? 0);
    if ($staff) {
        if ($action === 'queue') {
            $page = max(1, min(100000, (int)($input['page'] ?? 1)));
            $queue = chat_staff_queue($pdo, $page, !empty($input['deleted']),$uid??0);
            $threads = array_map(static function (array $row) {
                return [
                    'id'=>(int)$row['id'], 'state'=>$row['state'],
                    'at'=>strtotime($row['updated_at'].' +0700')*1000,
                    'unread'=>(int)$row['unread'],
                    'avatar'=>$row['user_id']?account_avatar_url($row):null,
                    'name'=>$row['user_id'] ? account_identity($row) : (trim($row['guest_name']??'')?:'Khách chưa đăng nhập'),
                    'contact'=>trim(($row['guest_phone']??'').' '.($row['guest_email']??'')),
                    'preview'=>mb_substr($row['preview'], 0, 140),
                ];
            }, array_slice($queue, 0, 30));
            chat_response(['success'=>true,'threads'=>$threads,'more'=>count($queue)>30]);
        }
        $threadId = (int)($input['id'] ?? 0);
        $thread = chat_find($pdo, 'id', $threadId);
        if (!$thread) chat_response(['success'=>false,'message'=>'Không tìm thấy cuộc trò chuyện.'], 404);
        if (in_array($action,['delete','restore'],true)) {
            chat_trash($pdo,$threadId,$action==='restore');
            chat_response(['success'=>true]);
        }
        if ($action !== 'thread') {
            chat_staff_action($pdo, $threadId, $action, $message, $key);
            $thread = chat_find($pdo, 'id', $threadId);
        }
        chat_response(['success'=>true,'thread'=>chat_page($pdo, $thread, $after, $version)]);
    }

    $thread = chat_customer_thread($pdo, $uid, $guestKey, $action !== 'sync');
    $reply = '';
    $products = [];
    $mode = 'shop';
    if ($thread && $action !== 'sync') {
        ignore_user_abort(true);
        $id = (int)$thread['id'];
        $text = chat_normalize($message);
        $context = !chat_private_question($text);
        $turn = chat_customer_send($pdo, $id, $action, $message, $key, $action === 'handoff' || chat_wants_staff($text), $context);
        if ($turn) {
            try {
                [$reply, $products, $mode] = chat_answer($pdo, $message, $uid, chat_ai_history($pdo, $id, $turn));
            } catch (Throwable $error) {
                error_log('Chat reply failed: '.get_class($error));
                $reply = 'Mình chưa trả lời được câu này. Bạn có thể hỏi lại hoặc chọn Gặp nhân viên.';
            }
            chat_finish_turn($pdo, $id, $turn, $reply, $products, $context);
        }
        $thread = chat_customer_thread($pdo, $uid, $guestKey, false);
    }
    if ((int)($input['thread'] ?? 0) !== (int)($thread['id'] ?? 0)) $after = 0;
    chat_response(['success'=>true,'thread'=>chat_page($pdo, $thread, $after, $version),'reply'=>$reply,'products'=>$products,'mode'=>$mode]);
} catch (DomainException $error) {
    chat_response(['success'=>false,'message'=>$error->getMessage()], 409);
} catch (Throwable $error) {
    error_log('Chat request failed: '.get_class($error).' '.$error->getCode());
    chat_response(['success'=>false,'message'=>'Chat đang gián đoạn. Vui lòng thử lại sau.'], 503);
}
