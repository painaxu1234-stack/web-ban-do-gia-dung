<?php
require_once __DIR__.'/../includes/init.php';
require_once __DIR__.'/../includes/notification_service.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
function notification_response(array $data,int $status=200): void { http_response_code($status);echo json_encode($data,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);exit; }
if ($_SERVER['REQUEST_METHOD']!=='POST') notification_response(['success'=>false],405);
$input=json_decode(file_get_contents('php://input'),true);
if (!is_array($input)||!is_string($input['csrf']??null)||!hash_equals($_SESSION['csrf'],$input['csrf'])) notification_response(['success'=>false,'message'=>'Phiên đã hết hạn.'],403);
$uid=(int)($_SESSION['user_id']??0);$guestKey=$_SESSION['chat_guest_key']??'';$admin=isAdmin();
session_write_close();
try {
    if (($input['action']??'poll')==='read') {
        $kind=is_string($input['kind']??null)?$input['kind']:'';
        $id=filter_var($input['thread']??null,FILTER_VALIDATE_INT);$upto=filter_var($input['upto']??null,FILTER_VALIDATE_INT);
        notification_mark_read($pdo,$kind,$id?:0,$upto?:0,$uid,$guestKey,$admin);
        notification_response(['success'=>true]);
    }
    if (($input['action']??'poll')!=='poll') throw new RuntimeException('Thao tác không hợp lệ.');
    notification_response(array_merge(['success'=>true],notification_snapshot($pdo,$uid,$guestKey,$admin)));
} catch(DomainException $error) { notification_response(['success'=>false,'message'=>$error->getMessage()],404); }
catch(Throwable $error) { error_log('Notifications: '.get_class($error));notification_response(['success'=>false,'message'=>'Chưa tải được thông báo. Vui lòng thử lại.'],$error instanceof PDOException?503:422); }
