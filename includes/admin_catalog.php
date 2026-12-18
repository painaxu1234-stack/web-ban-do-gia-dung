<?php
require_once __DIR__.'/account_service.php';
function admin_catalog_save(PDO $pdo,string $table,int $id,string $name): void {
    if(!in_array($table,['categories','brands'],true)) throw new InvalidArgumentException('Invalid catalog.');
    $name=account_text($name,100);if($name==='') throw new RuntimeException('Vui lòng nhập tên.');
    $pdo->beginTransaction();
    try {
        if($id>0){$q=$pdo->prepare("SELECT id FROM $table WHERE id=? FOR UPDATE");$q->execute([$id]);if(!$q->fetchColumn())throw new RuntimeException('Mục này không còn tồn tại.');}
        $q=$pdo->prepare("SELECT id FROM $table WHERE LOWER(name)=LOWER(?) AND id<>?");$q->execute([$name,$id]);
        if($q->fetchColumn())throw new RuntimeException('Tên này đã tồn tại. Chọn tên khác hoặc sửa mục đang có.');
        $q=$pdo->prepare($id>0?"UPDATE $table SET name=? WHERE id=?":"INSERT INTO $table(name) VALUES (?)");
        $q->execute($id>0?[$name,$id]:[$name]);$pdo->commit();
    }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
}
function admin_catalog_delete(PDO $pdo,string $table,int $id): void {
    if(!in_array($table,['categories','brands'],true))throw new InvalidArgumentException('Invalid catalog.');
    if($id<1)throw new RuntimeException('Mã mục không hợp lệ.');
    $pdo->beginTransaction();
    try {
        $q=$pdo->prepare("SELECT id FROM $table WHERE id=? FOR UPDATE");$q->execute([$id]);if(!$q->fetchColumn())throw new RuntimeException('Mục này không còn tồn tại.');
        $field=$table==='categories'?'category_id':'brand_id';$q=$pdo->prepare("SELECT 1 FROM products WHERE $field=? LIMIT 1");$q->execute([$id]);
        if($q->fetchColumn())throw new RuntimeException('Mục này đang có sản phẩm; chưa thể xóa.');
        if($table==='categories')foreach(['SELECT 1 FROM categories WHERE parent_id=? LIMIT 1','SELECT 1 FROM resale_listings WHERE category_id=? LIMIT 1'] as $sql){$q=$pdo->prepare($sql);$q->execute([$id]);if($q->fetchColumn())throw new RuntimeException('Danh mục đang có mục con hoặc tin chợ; chưa thể xóa.');}
        $pdo->prepare("DELETE FROM $table WHERE id=?")->execute([$id]);$pdo->commit();
    }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
}
