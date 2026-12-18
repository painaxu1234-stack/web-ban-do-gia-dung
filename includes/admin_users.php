<?php
function admin_users_lock(PDO $pdo,int $actor): array {
    $rows=$pdo->query("SELECT id FROM users WHERE role='admin' ORDER BY id FOR UPDATE")->fetchAll(PDO::FETCH_COLUMN);
    if(!in_array($actor,array_map('intval',$rows),true)) throw new RuntimeException('Bạn không có quyền quản trị.');
    return $rows;
}
function admin_user_role(PDO $pdo,int $actor,int $id,string $role): void {
    if(!in_array($role,['customer','seller','admin'],true)||$id<1) throw new RuntimeException('Vai trò không hợp lệ.');
    $pdo->beginTransaction();
    try {
        $admins=admin_users_lock($pdo,$actor);
        $q=$pdo->prepare('SELECT role FROM users WHERE id=? FOR UPDATE');$q->execute([$id]);$old=$q->fetchColumn();
        if($old===false)throw new RuntimeException('Tài khoản không tồn tại.');
        if ($old==='seller' && $role!=='seller') {
            $query=$pdo->prepare("SELECT 1 FROM resale_listings l WHERE l.seller_id=? AND (l.state IN ('pending','approved') OR EXISTS (SELECT 1 FROM resale_sales s JOIN orders o ON o.id=s.order_id WHERE s.listing_id=l.id AND o.status<>'cancelled' AND s.paid_out_at IS NULL)) LIMIT 1");
            $query->execute([$id]);
            if ($query->fetchColumn()) throw new RuntimeException('Người bán còn tin hoặc khoản tiền chưa xử lý. Hoàn tất các giao dịch trước khi đổi vai trò.');
        }
        if($role!=='admin'&&($id===1||$actor===$id||($old==='admin'&&count($admins)<=1)))throw new RuntimeException('Không thể hạ quyền chính mình hoặc quản trị viên được bảo vệ.');
        $pdo->prepare('UPDATE users SET role=? WHERE id=?')->execute([$role,$id]);$pdo->commit();
    }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
}
function admin_user_delete(PDO $pdo,int $actor,int $id): void {
    $pdo->beginTransaction();
    try {
        admin_users_lock($pdo,$actor);
        if($id<1||$id===1||$id===$actor)throw new RuntimeException('Không thể xóa tài khoản quản trị đang sử dụng hoặc tài khoản được bảo vệ.');
        $q=$pdo->prepare('SELECT id FROM users WHERE id=? FOR UPDATE');$q->execute([$id]);if(!$q->fetchColumn())throw new RuntimeException('Tài khoản không tồn tại.');
        foreach(['SELECT 1 FROM orders WHERE user_id=? LIMIT 1','SELECT 1 FROM resale_listings WHERE seller_id=? LIMIT 1','SELECT 1 FROM product_reviews WHERE user_id=? LIMIT 1'] as $sql){$q=$pdo->prepare($sql);$q->execute([$id]);if($q->fetchColumn())throw new RuntimeException('Tài khoản có lịch sử giao dịch hoặc nội dung cần lưu; chưa thể xóa.');}
        foreach (['SELECT 1 FROM marketplace_threads WHERE ? IN (buyer_id,seller_id) LIMIT 1','SELECT 1 FROM chat_conversations c WHERE c.user_id=? AND EXISTS (SELECT 1 FROM chat_messages m WHERE m.conversation_id=c.id) LIMIT 1'] as $sql) {
            $query=$pdo->prepare($sql);$query->execute([$id]);
            if ($query->fetchColumn()) throw new RuntimeException('Tài khoản có lịch sử trao đổi cần lưu.');
        }
        $pdo->prepare('DELETE FROM seller_bank_accounts WHERE user_id=?')->execute([$id]);
        $pdo->prepare('DELETE FROM users WHERE id=?')->execute([$id]);$pdo->commit();
    }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
}
