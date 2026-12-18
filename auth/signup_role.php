<?php
require_once __DIR__.'/../includes/init.php';
require_once __DIR__.'/../includes/social_signup.php';
header('Cache-Control: no-store');
if(isLoggedIn()){header('Location: '.BASE_URL.'/index.php');exit;}
$pending=$_SESSION['social_signup']??[];
if(($pending['expires']??0)<time()||empty($pending['identity'])){unset($_SESSION['social_signup']);$_SESSION['oauth_error']='Phiên hoàn tất tài khoản đã hết hạn. Vui lòng đăng nhập lại.';header('Location: '.BASE_URL.'/auth/login.php');exit;}
try{$identity=social_identity($pending['identity']);}catch(RuntimeException $exception){unset($_SESSION['social_signup']);header('Location: '.BASE_URL.'/auth/login.php');exit;}
$error='';$role=$_POST['role']??'';
if($_SERVER['REQUEST_METHOD']==='POST') {
    try {
        if(!is_string($_POST['csrf']??null)||!hash_equals($_SESSION['csrf'],$_POST['csrf'])){http_response_code(403);throw new RuntimeException('Phiên đã hết hạn. Vui lòng tải lại trang.');}
        $user=social_complete_signup($pdo,$identity,is_string($role)?$role:'');
        unset($_SESSION['social_signup']);account_sign_in($user);header('Location: '.social_login_redirect(),true,303);exit;
    }catch(RuntimeException $exception){$error=$exception instanceof PDOException?'Chưa thể hoàn tất tài khoản. Vui lòng thử lại.':$exception->getMessage();}
}
$page_title='Hoàn tất tài khoản';require __DIR__.'/../includes/auth_header.php';
?>
<section class="auth-card"><span class="auth-provider-confirmed">Đã xác thực bằng <?= ucfirst($identity['provider']) ?></span><h1>Chào <?= sanitize($identity['display_name']) ?></h1><p class="auth-role-intro">Chọn cách bạn muốn sử dụng Gia Dụng Shop để hoàn tất tài khoản.</p>
<?php if($error): ?><p class="auth-alert error" role="alert"><?= sanitize($error) ?></p><?php endif; ?>
<form method="post"><input type="hidden" name="csrf" value="<?= sanitize($_SESSION['csrf']) ?>"><fieldset class="auth-roles"><legend>Loại tài khoản</legend><label><input type="radio" name="role" value="customer" <?= $role==='customer'?'checked':'' ?> required><span><strong>Người mua</strong><small>Mua hàng và trao đổi với người bán.</small></span></label><label><input type="radio" name="role" value="seller" <?= $role==='seller'?'checked':'' ?> required><span><strong>Người bán</strong><small>Được mua hàng, đăng bán và nhận tiền bán hàng.</small></span></label></fieldset><button class="auth-submit" type="submit">Hoàn tất và bắt đầu</button></form><p class="auth-switch"><a href="login.php">Quay lại đăng nhập</a></p></section>
<?php require __DIR__.'/../includes/auth_footer.php'; ?>
