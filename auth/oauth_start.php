<?php
require_once __DIR__ . '/../includes/oauth_handoff.php';
oauth_no_store();
try {
    if (empty($_SERVER['GD_HTTPS_OAUTH'])) { throw new RuntimeException('HTTPS gateway required'); }
    $id = (string)($_GET['flow'] ?? '');
    $callback = oauth_redirect_uri('facebook');
    oauth_flow($id, function (&$data) use ($callback) {
        if (!oauth_flow_valid($data, 'pending') || ($data['callback'] ?? '') !== $callback) {
            throw new RuntimeException('Expired or changed login flow');
        }
        $data['status'] = 'started';
        $_SESSION['oauth_registration_role'] = $data['registration_role'] ?? null;
    });
    session_regenerate_id(true);
    $_SESSION['oauth_redirect_uri'] = $callback;
    $_SESSION['oauth_provider_for_uri'] = 'facebook';
    $provider = oauth_provider('facebook');
    $url = $provider->getAuthorizationUrl(['scope'=>['public_profile']]);
    $_SESSION['facebook_flow_id'] = $id;
    $_SESSION['oauth_provider'] = 'facebook';
    $_SESSION['oauth2state'] = $provider->getState();
    $_SESSION['oauth_started'] = time();
    header('Location: ' . $url); exit;
} catch (Throwable $e) {
    http_response_code(400); exit('Phiên đăng nhập không hợp lệ. Vui lòng quay lại website localhost và thử lại.');
}
