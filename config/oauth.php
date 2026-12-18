<?php
require_once __DIR__ . '/app.php';
require_once __DIR__ . '/../vendor/autoload.php';
function oauth_configured(string $name): bool {
    if (!in_array($name, ['google', 'facebook'], true)) { return false; }
    $prefix = $name === 'facebook' ? 'FB_APP_' : 'GOOGLE_CLIENT_';
    $id = (string)app_env($prefix . 'ID');
    $secret = (string)app_env($prefix . 'SECRET');
    return $id !== '' && $secret !== '' && stripos($id, 'xxxx') === false && stripos($secret, 'xxxx') === false
        && $id !== '123456789012345' && $secret !== 'abcdefghijklmnopqrstuvwxyz1234567890';
}
function oauth_provider(string $name) {
    $prefix = $name === 'facebook' ? 'FB_APP_' : 'GOOGLE_CLIENT_';
    $id = app_env($prefix . 'ID');
    $secret = app_env($prefix . 'SECRET');
    if (!oauth_configured($name)) {
        throw new RuntimeException('Đăng nhập ' . ucfirst($name) . ' chưa được cấu hình. Bạn có thể đăng nhập bằng email và mật khẩu.');
    }
    // The token exchange must use the exact URI used when starting the flow.
    if(isset($_SESSION['oauth_redirect_uri']) && ($_SESSION['oauth_provider_for_uri']??'') === $name) {
        $redirect=$_SESSION['oauth_redirect_uri'];
    } else { $redirect=oauth_redirect_uri($name); }
    $options = ['clientId' => $id, 'clientSecret' => $secret, 'redirectUri' => $redirect];
    if ($name === 'facebook') {
        $options['graphApiVersion'] = app_env('FB_GRAPH_VERSION', 'v25.0');
        $options['fields'] = ['id', 'name', 'picture.type(large){url,is_silhouette}'];
        return new League\OAuth2\Client\Provider\Facebook($options);
    }
    if ($name === 'google') { return new League\OAuth2\Client\Provider\Google($options); }
    throw new RuntimeException('Nhà cung cấp không hợp lệ.');
}
function oauth_local_url(): string {
    return rtrim((string)app_env('OAUTH_LOCAL_URL', APP_URL), '/');
}
function oauth_https_url(): string {
    $runtime = oauth_runtime_dir() . '/runtime.json';
    $data = is_file($runtime) ? json_decode(ltrim(file_get_contents($runtime), "\xEF\xBB\xBF"), true) : [];
    $origin = $data['public_origin'] ?? '';
    return preg_match('~^https://[a-z0-9-]+\.ngrok-free\.(?:app|dev)$~D', $origin) ? $origin . BASE_URL : '';
}
function oauth_runtime_dir(): string {
    return rtrim((string)app_env('OAUTH_RUNTIME_DIR', getenv('LOCALAPPDATA') . '/GiaDungSandbox'), '/\\');
}
function oauth_redirect_uri(string $name): string {
    if ($name === 'facebook') {
        $explicit=trim((string)app_env('FB_REDIRECT_URI'));
        if($explicit!=='') {
            $parts=parse_url($explicit);
            if(!$parts || ($parts['scheme']??'')!=='https' || empty($parts['host']) || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment']) || !str_ends_with($parts['path']??'','/auth/oauth_callback.php')) {
                throw new RuntimeException('URL chuyển hướng Facebook phải là HTTPS và trỏ tới auth/oauth_callback.php.');
            }
            return $explicit;
        }
        if(str_starts_with(oauth_local_url(),'https://')) return oauth_local_url().'/auth/oauth_callback.php';
        $https = oauth_https_url();
        if (!$https) { throw new RuntimeException('Kết nối Facebook qua HTTPS chưa sẵn sàng. Quản trị viên cần cấu hình URL chuyển hướng hoặc khởi động lại kết nối HTTPS.'); }
        return $https . '/auth/oauth_callback.php';
    }
    return oauth_local_url() . '/auth/oauth_callback.php';
}
function oauth_facebook_handoff(): bool {
    return !str_starts_with(oauth_local_url(),'https://');
}
function oauth_managed_tunnel_is_active(string $origin, array $tunnels): bool {
    foreach ($tunnels as $tunnel) {
        if (is_array($tunnel) && ($tunnel['proto'] ?? '') === 'https'
            && ($tunnel['public_url'] ?? '') === $origin) {
            return true;
        }
    }
    return false;
}
function oauth_require_facebook_gateway(string $callback): void {
    $managed = oauth_https_url();
    if (!$managed || $callback !== $managed.'/auth/oauth_callback.php') {
        return;
    }
    // The paired launcher already uses this loopback-only ngrok status API.
    $status = @file_get_contents('http://127.0.0.1:4040/api/tunnels', false, stream_context_create([
        'http' => ['timeout' => 1.0, 'follow_location' => 0],
    ]), 0, 131072);
    $tunnels = json_decode($status ?: '', true)['tunnels'] ?? [];
    $origin = substr($managed, 0, strlen($managed) - strlen(BASE_URL));
    if (!is_array($tunnels) || !oauth_managed_tunnel_is_active($origin, $tunnels)) {
        throw new RuntimeException('Đăng nhập Facebook đang tạm ngưng vì đường HTTPS ngrok chưa hoạt động. Bạn có thể dùng Google hoặc đăng nhập bằng mật khẩu.');
    }
}
function oauth_remember_redirect(string $name): void {
    unset($_SESSION['oauth_redirect_uri'],$_SESSION['oauth_provider_for_uri']);
    $_SESSION['oauth_redirect_uri']=oauth_redirect_uri($name);
    $_SESSION['oauth_provider_for_uri']=$name;
}
function oauth_is_local_origin(): bool {
    $parts = parse_url(oauth_local_url());
    $expected = $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '');
    $secure = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    return hash_equals($expected, strtolower($_SERVER['HTTP_HOST'] ?? '')) && $secure === (($parts['scheme'] ?? '') === 'https');
}
function oauth_error(string $message): void {
    if(!empty($_SERVER['GD_HTTPS_OAUTH'])) {
        // Return to the browser-bound local session, even for denied/failed consent.
        header('Location: '.oauth_local_url().'/auth/login.php?oauth_failed=facebook');exit;
    }
    $_SESSION['oauth_error'] = $message;
    header('Location: ' . BASE_URL . '/auth/login.php');
    exit;
}
