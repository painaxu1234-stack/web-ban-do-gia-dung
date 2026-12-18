<?php
                    
require_once __DIR__ . '/../includes/init.php';
require_once __DIR__ . '/../includes/reviews.php';
if($_SERVER['REQUEST_METHOD']!=='POST'){http_response_code(405);exit(json_encode(['success'=>false]));}
  

header('Content-Type: application/json');

if (empty($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Chưa đăng nhập']);
    exit;
}

$user_id = $_SESSION['user_id'];
$id = (int)($_POST['id'] ?? 0);

if ($id <= 0) {
    echo json_encode(['success' => false, 'message' => 'ID không hợp lệ']);
    exit;
}

if (!is_string($_POST['csrf']??null) || !hash_equals($_SESSION['csrf'],$_POST['csrf'])) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Phiên đã hết hạn. Vui lòng tải lại trang.']);
    exit;
}

try {
    $pdo->beginTransaction();
    $pdo->prepare('SELECT id FROM users WHERE id=? FOR UPDATE')->execute([$user_id]);
    $stmt=$pdo->prepare('SELECT images,video FROM product_reviews WHERE id=? AND user_id=? FOR UPDATE');
    $stmt->execute([$id,$user_id]);$review=$stmt->fetch();
    if(!$review){$pdo->rollBack();exit(json_encode(['success'=>false,'message'=>'Không tìm thấy hoặc không có quyền']));}
    $pdo->prepare('DELETE FROM product_reviews WHERE id=? AND user_id=?')->execute([$id,$user_id]);
    $pdo->commit();
    try{review_delete_media($review,$pdo);}catch(Throwable $e){error_log('REVIEW_MEDIA_CLEANUP_FAILED');}
    echo json_encode(['success'=>true]);
}catch(Throwable $e){
    if($pdo->inTransaction())$pdo->rollBack();
    http_response_code(503);echo json_encode(['success'=>false,'message'=>'Chưa thể xóa đánh giá. Vui lòng thử lại.']);
}
exit;
?>
