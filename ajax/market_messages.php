<?php
require_once __DIR__.'/../includes/init.php';
require_once __DIR__.'/../includes/market_messages.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
function market_message_response(array $data,int $status=200): void {
    http_response_code($status);echo json_encode($data,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);exit;
}
if ($_SERVER['REQUEST_METHOD']!=='POST') market_message_response(['success'=>false],405);
if (!isLoggedIn()) market_message_response(['success'=>false,'message'=>'Vui lòng đăng nhập.'],401);
$input=json_decode(file_get_contents('php://input'),true);
if (!is_array($input) || !is_string($input['csrf']??null) || !hash_equals($_SESSION['csrf'],$input['csrf'])) market_message_response(['success'=>false,'message'=>'Phiên đã hết hạn.'],403);
$action=$input['action']??'';
if (!in_array($action,['queue','start','read','send','delete','restore'],true)) market_message_response(['success'=>false,'message'=>'Thao tác không hợp lệ.'],422);
$uid=(int)$_SESSION['user_id'];
if ($action==='send') {
    $times=array_filter($_SESSION['market_message_times']??[],static fn($time)=>$time>time()-60);
    if (count($times)>=20) market_message_response(['success'=>false,'message'=>'Chờ một chút trước khi gửi tiếp.'],429);
    $times[]=time();$_SESSION['market_message_times']=array_values($times);
}
session_write_close();
try {
    if ($action==='queue') {
        $page=max(1,min(100000,(int)($input['page']??1)));
        $rows=market_message_queue($pdo,$uid,!empty($input['deleted']),$page);
        market_message_response(['success'=>true,'threads'=>array_slice($rows,0,30),'more'=>count($rows)>30]);
    }
    $id=filter_var($input[$action==='start'?'listing':'id']??null,FILTER_VALIDATE_INT);
    if (!$id || $id<1) throw new DomainException('Cuộc trò chuyện không hợp lệ.');
    if ($action==='start') {
        $order=filter_var($input['order']??0,FILTER_VALIDATE_INT);
        $id=$order>0?market_start_order_thread($pdo,$order,$id,$uid):market_start_thread($pdo,$id,$uid);
    }
    if ($action==='delete' || $action==='restore') {
        market_hide_thread($pdo,$id,$uid,$action==='delete');
        market_message_response(['success'=>true]);
    }
    if ($action==='send') {
        $message=account_text($input['message']??'',3000);
        $key=is_string($input['key']??null)?$input['key']:'';
        market_send_message($pdo,$id,$uid,$message,$key);
    }
    market_message_response(['success'=>true,'thread'=>market_thread_page($pdo,$id,$uid,max(0,(int)($input['after']??0)))]);
} catch(DomainException $error) {
    market_message_response(['success'=>false,'message'=>$error->getMessage()],404);
} catch(RuntimeException $error) {
    error_log('Marketplace messages: '.get_class($error));
    market_message_response(['success'=>false,'message'=>$error instanceof PDOException?'Chưa kết nối được tin nhắn.':$error->getMessage()],422);
}
