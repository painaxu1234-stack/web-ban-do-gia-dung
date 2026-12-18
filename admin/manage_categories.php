<?php
require_once __DIR__.'/../includes/init.php';
if(!isAdmin()){http_response_code(403);header('Location: ../index.php');exit;}
$page_title = "Quản lý danh mục";

require_once __DIR__.'/../includes/admin_catalog.php';
$success=$_SESSION['categories_success']??'';$error='';unset($_SESSION['categories_success']);
if($_SERVER['REQUEST_METHOD']==='POST'){
    try {
        if(!verifyCsrfToken($_POST['csrf']??null)){http_response_code(403);throw new RuntimeException('Phiên đã hết hạn. Tải lại trang để thử lại.');}
        if(isset($_POST['del'])) admin_catalog_delete($pdo,'categories',(int)$_POST['del']);
        else admin_catalog_save($pdo,'categories',max(0,(int)($_POST['id']??0)),trim($_POST['name']??''));
        $_SESSION['categories_success']='Đã lưu thay đổi.';
        header('Location: manage_categories.php',true,303);exit;
    }catch(RuntimeException $e){if(http_response_code()!==403)http_response_code(422);$error=$e instanceof PDOException?'Chưa lưu được thay đổi. Vui lòng thử lại.':$e->getMessage();}
}
$categories = $pdo->query("SELECT * FROM categories ORDER BY name")->fetchAll();
?>
<?php include 'includes/admin_header.php'; ?>

<div class="admin-section">
<?php if($success): ?><p class="alert alert-success" role="status"><?= sanitize($success) ?></p><?php endif; ?>
<?php if($error): ?><p class="alert alert-danger" role="alert"><?= sanitize($error) ?></p><?php endif; ?>
    <h1 class="mb-4 display-6 text-primary">Quản lý danh mục</h1>
    <div class="row">
        <div class="col-md-5">
            <div class="card shadow-lg">
                <div class="card-header bg-primary text-white">Thêm / Sửa danh mục</div>
                <div class="card-body">
                    <form method="POST">
                        <input type="hidden" name="csrf" value="<?=getCsrfToken()?>">
                        <input type="hidden" name="id" id="editId" value="<?= (int)($_POST['id']??0) ?>">
                        <div class="mb-3">
                            <input type="text" name="name" id="editName" value="<?= sanitize($_POST['name']??'') ?>" maxlength="100" class="form-control form-control-lg" placeholder="Tên danh mục" required>
                        </div>
                        <button type="submit" class="btn btn-success btn-lg">Lưu</button>
                        <button type="button" onclick="document.getElementById('editId').value='';document.getElementById('editName').value='';" class="btn btn-secondary">Hủy</button>
                    </form>
                </div>
            </div>
        </div>
        <div class="col-md-7">
            <div class="card shadow-lg">
                <div class="card-header bg-primary text-white">Danh sách danh mục</div>
                <div class="card-body">
                    <div class="table-responsive"><table class="table table-hover">
                        <thead class="table-dark"><tr><th>ID</th><th>Tên</th><th>Thao tác</th></tr></thead>
                        <tbody>
                            <?php foreach($categories as $c): ?>
                            <tr>
                                <td>#<?=$c['id']?></td>
                                <td><?= sanitize($c['name']) ?></td>
                                <td>
                                    <button type="button" data-id="<?= (int)$c['id'] ?>" data-name="<?= sanitize($c['name']) ?>"
                                            onclick="document.getElementById('editId').value=this.dataset.id;document.getElementById('editName').value=this.dataset.name"
                                            class="btn btn-warning btn-sm">Sửa</button>
                                    <form method="post" class="d-inline" onsubmit="return confirm('Xác nhận thao tác này?')"><input type="hidden" name="csrf" value="<?= getCsrfToken() ?>"><input type="hidden" name="del" value="<?= (int)$c['id'] ?>"><button class="btn btn-sm btn-outline-danger">Xóa</button></form>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table></div>
                </div>
            </div>
        </div>
    </div>
</div>
<?php include 'includes/admin_footer.php'; ?>
