<?php
require_once __DIR__.'/../includes/init.php';
require_once __DIR__.'/../config/oauth.php';
if(isset($_SESSION['user_id'])){header('Location: '.BASE_URL.'/');exit;}
$error='';$username=is_string($_POST['username']??null)?trim($_POST['username']):'';$email=is_string($_POST['email']??null)?trim($_POST['email']):'';
$registrationRole = $_POST['role'] ?? $_GET['role'] ?? 'customer';
if ($_SERVER['REQUEST_METHOD']!=='POST'&&!in_array($registrationRole,['customer','seller'],true))$registrationRole='customer';
if($_SERVER['REQUEST_METHOD']==='POST'){
    $password=is_string($_POST['password']??null)?$_POST['password']:'';$confirm=is_string($_POST['confirm_password']??null)?$_POST['confirm_password']:'';
    if(!is_string($_POST['csrf']??null)||!hash_equals($_SESSION['csrf'],$_POST['csrf'])){$error='Phiên đã hết hạn. Vui lòng thử lại.';}
    elseif(!in_array($registrationRole,['customer','seller'],true)){$error='Vui lòng chọn tài khoản người mua hoặc người bán.';}
    elseif(mb_strlen($username)<3 || mb_strlen($username)>50 || preg_match('/[<>\x00-\x1f]/u',$username)){$error='Tên đăng nhập cần từ 3 đến 50 ký tự hợp lệ.';}
    elseif(!filter_var($email,FILTER_VALIDATE_EMAIL)||strlen($email)>100){$error='Vui lòng nhập email hợp lệ.';}
    elseif(strlen($password)<8||strlen($password)>72){$error='Mật khẩu cần từ 8 đến 72 ký tự.';}
    elseif($password!==$confirm){$error='Mật khẩu xác nhận chưa khớp.';}
    else{
        try{
            $q=$pdo->prepare('SELECT id FROM users WHERE username=? OR email=?');$q->execute([$username,$email]);
            if($q->fetchColumn()){$error='Tên đăng nhập hoặc email đã được sử dụng.';}
            else{
                $pdo->prepare('INSERT INTO users(username,email,password,role,display_name) VALUES (?,?,?,?,?)')->execute([$username,$email,password_hash($password,PASSWORD_DEFAULT),$registrationRole,$username]);
                $_SESSION['auth_success']='Tạo tài khoản thành công. Bạn có thể đăng nhập.';header('Location: '.BASE_URL.'/auth/login.php');exit;
            }
        }catch(PDOException $e){error_log('Registration: '.$e->getMessage());$error='Chưa thể tạo tài khoản. Vui lòng thử lại.';}
    }
}
$page_title='Đăng ký';require __DIR__.'/../includes/auth_header.php';
?>
<section class="auth-card"><h1>Tạo tài khoản</h1>
<?php if($error): ?><p class="auth-alert error" role="alert"><?= sanitize($error) ?></p><?php endif; ?>
<form method="post"><input type="hidden" name="csrf" value="<?= sanitize($_SESSION['csrf']) ?>">
<fieldset class="auth-roles"><legend>Loại tài khoản</legend>
<label><input type="radio" name="role" value="customer" <?= $registrationRole==='customer'?'checked':'' ?> required><span><strong>Người mua</strong><small>Mua sản phẩm và nhắn tin với người bán.</small></span></label>
<label><input type="radio" name="role" value="seller" <?= $registrationRole==='seller'?'checked':'' ?> required><span><strong>Người bán</strong><small>Được mua hàng, đăng bán và nhận tiền bán hàng.</small></span></label>
</fieldset>
<label for="username">Tên đăng nhập</label><input id="username" name="username" minlength="3" maxlength="50" value="<?= sanitize($username) ?>" autocomplete="username" required>
<label for="email">Email</label><input id="email" name="email" type="email" maxlength="100" value="<?= sanitize($email) ?>" autocomplete="email" required>
<label for="password">Mật khẩu</label><div class="auth-password"><input id="password" name="password" type="password" minlength="8" maxlength="72" placeholder="Ít nhất 8 ký tự" autocomplete="new-password" required><button type="button" data-password="password" aria-label="Hiện mật khẩu" aria-pressed="false">Hiện</button></div>
<label for="confirm_password">Nhập lại mật khẩu</label><input id="confirm_password" name="confirm_password" type="password" minlength="8" maxlength="72" autocomplete="new-password" required>
<button type="submit" class="auth-submit">Tạo tài khoản</button></form>
<?php require __DIR__.'/../includes/auth_social.php'; ?>
<script>document.querySelectorAll('.auth-provider[href]').forEach(link=>{const original=link.href;link.addEventListener('click',()=>{const url=new URL(original);url.searchParams.set('role',document.querySelector('[name="role"]:checked')?.value||'customer');link.href=url.href;});});</script>
<p class="auth-switch">Đã có tài khoản? <a href="login.php">Đăng nhập</a></p>
</section><?php require __DIR__.'/../includes/auth_footer.php'; ?>
