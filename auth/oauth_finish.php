<?php
require_once __DIR__ . '/../includes/init.php';
require_once __DIR__ . '/../includes/oauth_handoff.php';
oauth_no_store();
try {
    if (!oauth_is_local_origin()) { throw new RuntimeException('Invalid origin'); }
    $flow = $_SESSION['facebook_flow'] ?? [];
    $id = (string)($_GET['flow'] ?? ''); $ticket = (string)($_GET['ticket'] ?? '');
    if (!$id || !hash_equals($flow['id'] ?? '', $id) || !preg_match('/^[a-f0-9]{64}$/D', $ticket)) { throw new RuntimeException('Invalid browser binding'); }
    $grant = oauth_flow($id, function (&$data) use ($flow, $ticket) {
        if ((!oauth_flow_valid($data,'ready')&&!oauth_flow_valid($data,'signup')) || !hash_equals($data['binding'], hash('sha256', $flow['nonce'] ?? '')) || !hash_equals($data['ticket'], hash('sha256', $ticket))) { throw new RuntimeException('Invalid login grant'); }
        $grant=['user_id'=>$data['user_id']??null,'identity'=>$data['identity']??null];
        $data['status'] = 'consumed'; unset($data['ticket'],$data['identity']); return $grant;
    });
    unset($_SESSION['facebook_flow']);
    if($grant['identity']){$_SESSION['social_signup']=['identity'=>$grant['identity'],'expires'=>time()+600];header('Location: '.BASE_URL.'/auth/signup_role.php',true,303);exit;}
    $uid=$grant['user_id'];
    $stmt = $pdo->prepare('SELECT * FROM users WHERE id=?'); $stmt->execute([$uid]); $user = $stmt->fetch();
    if (!$user) { throw new RuntimeException('Account unavailable'); }
    account_sign_in($user);
    $redirect = $_SESSION['redirect_after_login'] ?? BASE_URL . '/index.php'; unset($_SESSION['redirect_after_login']);
    if (!str_starts_with($redirect, BASE_URL . '/') || preg_match('/[\r\n]/', $redirect)) { $redirect = BASE_URL . '/index.php'; }
    header('Location: ' . $redirect); exit;
} catch (Throwable $e) { oauth_error('Phiên đăng nhập Facebook đã hết hạn hoặc không đúng trình duyệt. Vui lòng thử lại.'); }
