<?php
require_once __DIR__.'/../includes/init.php';
require_once __DIR__.'/../config/oauth.php';
header('Cache-Control: no-store, private');
header('Pragma: no-cache');
if(isset($_SESSION['user_id'])){header('Location: '.BASE_URL.'/');exit;}
if(isset($_GET['redirect']) && is_string($_GET['redirect'])){
    $target = parse_url($_GET['redirect']);
    $path = $target['path'] ?? '';
    if (!isset($target['host']) && !isset($target['scheme']) && str_starts_with($path, BASE_URL.'/')) {
        $redirect = $path.(isset($target['query']) ? '?'.$target['query'] : '');
        if (!preg_match('/[\x00-\x1f\x7f\\\\]/', $redirect)) {
            $_SESSION['redirect_after_login'] = $redirect;
        }
    }
}
$error=$_SESSION['oauth_error']??'';unset($_SESSION['oauth_error']);
if(($_GET['oauth_failed']??'')==='facebook') $error='Facebook chưa hoàn tất đăng nhập. Vui lòng thử lại; quản trị viên có thể kiểm tra kết nối tại trang cấu hình đăng nhập.';
$success=$_SESSION['auth_success']??'';unset($_SESSION['auth_success']);
$username=is_string($_POST['username']??null)?trim($_POST['username']):'';
if($_SERVER['REQUEST_METHOD']==='POST'){
    $password=is_string($_POST['password']??null)?$_POST['password']:'';
    if(!is_string($_POST['csrf']??null)||!hash_equals($_SESSION['csrf'],$_POST['csrf'])){$error='Phiên đã hết hạn. Vui lòng thử lại.';}
    elseif(!$username || !$password){$error='Vui lòng nhập tài khoản và mật khẩu.';}
    else{
        $q=$pdo->prepare('SELECT * FROM users WHERE username=? OR email=?');$q->execute([$username,$username]);$user=$q->fetch();
        if($user && !empty($user['password_enabled']) && password_verify($password,$user['password'])){
            account_sign_in($user);
            $redirect=$_SESSION['redirect_after_login']??BASE_URL.'/';unset($_SESSION['redirect_after_login']);
            if(!is_string($redirect)||!str_starts_with($redirect,BASE_URL.'/')||str_contains($redirect,"\r")||str_contains($redirect,"\n")){$redirect=BASE_URL.'/';}
            header('Location: '.$redirect);exit;
        }
        $error='Tài khoản hoặc mật khẩu chưa đúng.';
    }
}
$page_title='Đăng nhập';require __DIR__.'/../includes/auth_header.php';
?>
<section class="auth-card"><h1>Đăng nhập</h1>
<?php if($error): ?><p class="auth-alert error" role="alert"><?= sanitize($error) ?></p><?php endif; ?>
<?php if($success): ?><p class="auth-alert success" role="status"><?= sanitize($success) ?></p><?php endif; ?>
<form id="manualLogin" method="post" autocomplete="off"><input type="hidden" name="csrf" value="<?= sanitize($_SESSION['csrf']) ?>">
<label for="username">Email hoặc tên đăng nhập</label><input id="username" name="username" value="<?= sanitize($username) ?>" maxlength="100" autocomplete="off" autocapitalize="none" spellcheck="false" placeholder="Tự nhập email hoặc tên đăng nhập" required>
<div class="auth-label-row"><label for="password">Mật khẩu</label><a href="forgot.php">Quên mật khẩu?</a></div>
<div class="auth-password"><input id="password" name="password" type="password" autocomplete="off" required><button type="button" data-password="password" aria-label="Hiện mật khẩu" aria-pressed="false">Hiện</button></div>
<button type="submit" class="auth-submit">Đăng nhập</button></form>
<script>
(()=>{
    const form=document.getElementById('manualLogin');
    const username=form.querySelector('[name="username"]');
    const password=form.querySelector('[name="password"]');
    // Leave fresh visits empty even when returning through Chrome's page cache.
    // Unlock on focus so keyboard users can type and password managers remain optional.
    const fresh=<?= json_encode($_SERVER['REQUEST_METHOD']!=='POST') ?>;
    const clear=()=>{password.value='';if(fresh)username.value='';};
    clear();
    [username,password].forEach(field=>{
        field.readOnly=true;
        field.addEventListener('focus',()=>{field.readOnly=false;},{once:true});
    });
    window.addEventListener('pageshow',event=>{if(event.persisted)clear();});
})();
</script>
<?php require __DIR__.'/../includes/auth_social.php'; ?>
<p class="auth-switch">Chưa có tài khoản? <a href="register.php">Đăng ký</a></p>
</section><?php require __DIR__.'/../includes/auth_footer.php'; ?>
