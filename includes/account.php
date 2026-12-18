<?php
function account_avatar_url(array $user, bool $includeDefault=false): ?string {
    $file=(string)($user['avatar']??'');
    if ($file!==basename($file) || !preg_match('/^[a-zA-Z0-9_.-]+\.(?:jpe?g|png|webp|gif)$/iD',$file) || !is_file(__DIR__.'/../assets/images/avatars/'.$file)) $file='default_avatar.jpg';
    if ($file==='default_avatar.jpg' && !$includeDefault) return null;
    $path=__DIR__.'/../assets/images/avatars/'.$file;
    return BASE_URL.'/assets/images/avatars/'.rawurlencode($file).'?v='.(is_file($path)?filemtime($path):0);
}
function account_can_sell(?array $user = null): bool {
    $current = $user ?? account_user();
    return ($current['role'] ?? '') === 'seller';
}
function account_identity(array $user): string {
    $username = (string)($user['username'] ?? '');
    $name = account_display_name($user);
    if ($username !== '' && !preg_match('/^(google|facebook)_[a-f0-9]{16}$/D', $username)) {
        return $name === $username ? '@'.$username : $name.' (@'.$username.')';
    }
    return $name;
}
function account_require_seller(PDO $pdo, int $uid): void {
    $query = $pdo->prepare('SELECT role FROM users WHERE id=?');
    $query->execute([$uid]);
    if ($query->fetchColumn() !== 'seller') throw new RuntimeException('Chức năng này chỉ dành cho tài khoản người bán.');
}
function account_display_name(array $user): string {
    $name=trim((string)($user['display_name']??''));
    if($name!==''){return $name;}
    $username=(string)($user['username']??'');
    if(preg_match('/^(google|facebook)_[a-f0-9]{16}$/D',$username,$m)){return 'Khách hàng '.ucfirst($m[1]);}
    return $username!==''?$username:'Khách hàng';
}
function account_public_email(array $user): string {
    $email=(string)($user['email']??'');
    return str_ends_with(strtolower($email),'@social.invalid')?'':$email;
}
function account_sign_in(array $user): void {
    global $pdo;
    require_once __DIR__.'/cart_service.php';
    $previous=(int)($_SESSION['user_id']??0);
    $guest=$previous===0?($_SESSION['cart']??[]):[];
    if(isset($pdo)){
        $cart=cart_for_login($pdo,(int)$user['id'],$guest);
        if($guest){cart_sync($pdo,(int)$user['id'],$cart);}
        $_SESSION['cart']=$cart;$_SESSION['selected_cart_items']=array_keys($cart);
    }
    unset($_SESSION['checkout_mode'],$_SESSION['checkout_cart_override'],$_SESSION['checkout_request_key'],$_SESSION['direct_buy']);
    if(session_status()===PHP_SESSION_ACTIVE){session_regenerate_id(true);}
    $_SESSION['user_id']=(int)$user['id'];$_SESSION['username']=$user['username'];$_SESSION['role']=$user['role'];
    $_SESSION['display_name']=account_display_name($user);$_SESSION['user_avatar']=$user['avatar']??'default_avatar.jpg';
    $_SESSION['auth_version']=(int)($user['auth_version']??1);
    unset($_SESSION['chat_history'],$_SESSION['chat_search'],$_SESSION['chat_last_products']);
}
function account_user(bool $refresh=false): ?array {
    global $pdo;
    static $cachedId=null,$cachedUser=null;
    $uid=(int)($_SESSION['user_id']??0);
    if(!$uid||!isset($pdo)){return null;}
    if(!$refresh&&$cachedId===$uid){return $cachedUser;}
    $q=$pdo->prepare('SELECT id,username,email,phone,avatar,role,display_name,display_name_custom,password_enabled,auth_version,birth_date FROM users WHERE id=?');$q->execute([$uid]);$user=$q->fetch();
    if(!$user||(isset($_SESSION['auth_version'])&&(int)$_SESSION['auth_version']!==(int)$user['auth_version'])){
        foreach(['user_id','username','display_name','role','user_avatar','auth_version','cart','selected_cart_items','checkout_mode','direct_buy','chat_history','chat_search','chat_last_products','checkout_request_key','checkout_cart_override','facebook_flow'] as $key){unset($_SESSION[$key]);}
        $cachedId=null;$cachedUser=null;return null;
    }
    $_SESSION['username']=$user['username'];$_SESSION['display_name']=account_display_name($user);$_SESSION['role']=$user['role'];$_SESSION['user_avatar']=$user['avatar'];$_SESSION['auth_version']=(int)$user['auth_version'];
    $cachedId=$uid;$cachedUser=$user;return $user;
}
