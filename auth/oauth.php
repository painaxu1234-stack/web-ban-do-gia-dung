<?php
require_once __DIR__ . '/../config/oauth.php';
require_once __DIR__ . '/../includes/oauth_handoff.php';
oauth_no_store();
$name = $_GET['provider'] ?? '';
$registrationRole = $_GET['role'] ?? null;
if ($registrationRole!==null&&!in_array($registrationRole,['customer','seller'],true)) oauth_error('Loại tài khoản không hợp lệ.');
$_SESSION['oauth_registration_role'] = $registrationRole;
if (!in_array($name, ['facebook', 'google'], true)) { oauth_error('Nhà cung cấp đăng nhập không hợp lệ.'); }
if (!oauth_is_local_origin()) {
    header('Location: ' . oauth_local_url() . '/auth/oauth.php?provider=' . $name . ($registrationRole!==null?'&role='.$registrationRole:'')); exit;
}
try {
    if ($name === 'facebook' && oauth_facebook_handoff()) {
        if (!oauth_configured($name)) { throw new RuntimeException('Facebook chưa được cấu hình.'); }
        $callback = oauth_redirect_uri('facebook');
        oauth_require_facebook_gateway($callback);
        $https = substr($callback, 0, -strlen('/auth/oauth_callback.php'));
        $id = bin2hex(random_bytes(32)); $nonce = bin2hex(random_bytes(32));
        oauth_flow($id, function (&$data) use ($nonce, $callback, $registrationRole) {
            $data = ['status'=>'pending','binding'=>hash('sha256', $nonce),'expires'=>time()+600,'callback'=>$callback,'registration_role'=>$registrationRole];
        }, true);
        $_SESSION['facebook_flow'] = ['id'=>$id, 'nonce'=>$nonce];
        header('Location: ' . $https . '/auth/oauth_start.php?flow=' . $id); exit;
    }
    oauth_remember_redirect($name);
    $provider = oauth_provider($name);
    $url = $provider->getAuthorizationUrl(['scope' => $name === 'facebook' ? ['public_profile'] : ['openid', 'email', 'profile']]);
    $_SESSION['oauth_provider'] = $name;
    $_SESSION['oauth2state'] = $provider->getState();
    $_SESSION['oauth_started'] = time();
    header('Location: ' . $url);
    exit;
} catch (Throwable $e) { oauth_error($e->getMessage()); }
