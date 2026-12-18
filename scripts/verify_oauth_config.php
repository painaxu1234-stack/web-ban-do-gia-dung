<?php
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
// Configuration and URL assembly only. No request is sent to Meta/Google.
putenv('APP_URL=https://shop.example.test/web-ban-do-gia-dung');
putenv('OAUTH_LOCAL_URL=https://shop.example.test/web-ban-do-gia-dung');
putenv('FB_REDIRECT_URI=');putenv('FB_APP_ID=offline-app-id');putenv('FB_APP_SECRET=offline-fixture-secret');
$dir=sys_get_temp_dir().'/shop-oauth-check-'.bin2hex(random_bytes(5));mkdir($dir);
putenv('OAUTH_RUNTIME_DIR='.$dir);
require_once __DIR__.'/../config/oauth.php';
$n=0;
function oauth_check(bool $ok,string $label): void {global $n;if(!$ok)throw new LogicException('FAIL '.$label);$n++;echo 'PASS '.$label.PHP_EOL;}
function invalid_callback(string $uri): bool {putenv('FB_REDIRECT_URI='.$uri);try{oauth_redirect_uri('facebook');return false;}catch(RuntimeException){return true;}}
try {
    $expected='https://shop.example.test/web-ban-do-gia-dung/auth/oauth_callback.php';
    oauth_check(oauth_redirect_uri('facebook')===$expected&&!oauth_facebook_handoff(),'Stable HTTPS website works without temporary tunnel metadata');
    oauth_check(invalid_callback('http://shop.example.test/auth/oauth_callback.php'),'Reject insecure Facebook callback');
    oauth_check(invalid_callback('https://user:password@shop.example.test/auth/oauth_callback.php'),'Reject credentials in callback URL');
    oauth_check(invalid_callback($expected.'?code=unexpected'),'Reject callback query/fragment parameters');
    putenv('FB_REDIRECT_URI='.$expected);
    $_SESSION=[];oauth_remember_redirect('facebook');
    putenv('FB_REDIRECT_URI=https://changed.example.test/auth/oauth_callback.php');
    $provider=oauth_provider('facebook');$url=$provider->getAuthorizationUrl(['scope'=>['public_profile']]);parse_str(parse_url($url,PHP_URL_QUERY),$query);
    oauth_check($query['redirect_uri']===$expected,'OAuth token/client configuration keeps the original exact callback');
    oauth_check(str_contains($query['scope'],'public_profile')&&!str_contains($query['scope'],'email'),'Facebook asks only for public_profile');
    oauth_check(!empty($query['state'])&&strlen($query['state'])>=16,'Authorization URL includes unpredictable state');
    putenv('OAUTH_LOCAL_URL=http://localhost/web-ban-do-gia-dung');putenv('FB_REDIRECT_URI=');
    oauth_check(oauth_facebook_handoff(),'Local HTTP website uses browser-bound HTTPS handoff');
    try{oauth_redirect_uri('facebook');$blocked=false;}catch(RuntimeException){$blocked=true;}
    oauth_check($blocked,'Missing local HTTPS bridge reports unavailable');
    file_put_contents($dir.'/runtime.json',json_encode(['public_origin'=>'https://offline-test.ngrok-free.app']));
    oauth_check(oauth_redirect_uri('facebook')==='https://offline-test.ngrok-free.app'.BASE_URL.'/auth/oauth_callback.php','Local bridge assembles the exact registered callback');
    $origin='https://offline-test.ngrok-free.app';
    oauth_check(!oauth_managed_tunnel_is_active($origin, []), 'Offline managed endpoint is rejected');
    oauth_check(!oauth_managed_tunnel_is_active($origin, [['proto'=>'https','public_url'=>'https://another.ngrok-free.app']]), 'Another active endpoint cannot replace the registered callback');
    oauth_check(oauth_managed_tunnel_is_active($origin, [['proto'=>'https','public_url'=>$origin]]), 'Exact active HTTPS endpoint passes');
    $_SERVER['HTTP_HOST']='localhost';unset($_SERVER['HTTPS']);
    oauth_check(oauth_is_local_origin(),'Canonical local host accepted');
    $_SERVER['HTTP_HOST']='untrusted.example.test';
    oauth_check(!oauth_is_local_origin(),'Noncanonical host rejected');
    echo "Completed $n offline OAuth checks; no external login attempted.".PHP_EOL;
} finally {
    if(is_file($dir.'/runtime.json'))unlink($dir.'/runtime.json');rmdir($dir);
}
