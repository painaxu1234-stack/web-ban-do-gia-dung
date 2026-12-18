<?php
require_once __DIR__.'/account_service.php';
function social_identity(array $identity): array {
    $provider=$identity['provider']??'';$id=$identity['provider_id']??'';
    if(!in_array($provider,['google','facebook'],true)||!is_string($id)||$id===''||strlen($id)>191)throw new RuntimeException('Thông tin đăng nhập xã hội không hợp lệ.');
    $name=account_text($identity['display_name']??'',100);
    if($name==='')$name='Khách hàng '.ucfirst($provider);
    $email=$identity['email']??'';
    if(!is_string($email)||strlen($email)>100||!filter_var($email,FILTER_VALIDATE_EMAIL))$email=$provider.'_'.hash('sha256',$id).'@social.invalid';
    return ['provider'=>$provider,'provider_id'=>$id,'display_name'=>$name,'email'=>$email];
}
function social_complete_signup(PDO $pdo,array $identity,string $role): array {
    if(!in_array($role,['customer','seller'],true))throw new RuntimeException('Chọn tài khoản người mua hoặc người bán.');
    $identity=social_identity($identity);
    $find=static function()use($pdo,$identity){$q=$pdo->prepare('SELECT u.* FROM users u JOIN oauth_accounts a ON a.user_id=u.id WHERE a.provider=? AND a.provider_id=?');$q->execute([$identity['provider'],$identity['provider_id']]);return $q->fetch();};
    $pdo->beginTransaction();
    try {
        if($existing=$find()){$pdo->commit();return $existing;}
        $q=$pdo->prepare('SELECT id FROM users WHERE email=?');$q->execute([$identity['email']]);
        if($q->fetchColumn())throw new RuntimeException('Email này đã có tài khoản. Hãy đăng nhập bằng phương thức đã liên kết để bảo vệ tài khoản hiện có.');
        $username=$identity['provider'].'_'.bin2hex(random_bytes(8));
        $pdo->prepare('INSERT INTO users(username,email,password,role,display_name,password_enabled) VALUES (?,?,?,?,?,0)')
            ->execute([$username,$identity['email'],password_hash(bin2hex(random_bytes(32)),PASSWORD_DEFAULT),$role,$identity['display_name']]);
        $id=(int)$pdo->lastInsertId();
        $pdo->prepare('INSERT INTO oauth_accounts(user_id,provider,provider_id) VALUES (?,?,?)')->execute([$id,$identity['provider'],$identity['provider_id']]);
        $q=$pdo->prepare('SELECT * FROM users WHERE id=?');$q->execute([$id]);$user=$q->fetch();
        $pdo->commit();return $user;
    } catch(Throwable $error) {
        if($pdo->inTransaction())$pdo->rollBack();
        if($error instanceof PDOException && ($existing=$find()))return $existing;
        throw $error;
    }
}
function social_login_redirect(): string {
    $target=$_SESSION['redirect_after_login']??BASE_URL.'/index.php';unset($_SESSION['redirect_after_login']);
    return is_string($target)&&str_starts_with($target,BASE_URL.'/')&&!preg_match('/[\r\n]/',$target)?$target:BASE_URL.'/index.php';
}
