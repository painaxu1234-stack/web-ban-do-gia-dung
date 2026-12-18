<?php
require_once __DIR__ . '/../../includes/init.php';
if (!isAdmin()) {
    header('Location: ../../index.php');
    exit;
}
$base = BASE_URL;

$pending_count = $pdo->query("SELECT COUNT(*) FROM orders WHERE status='pending'")->fetchColumn();
$support_pending = $pdo->query("SELECT COUNT(*) FROM chat_conversations WHERE state='waiting' AND deleted_at IS NULL")->fetchColumn();
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($page_title ?? 'Admin') ?> - Gia Dụng Shop Admin</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.6.0/css/all.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/aos@2.3.4/dist/aos.css" rel="stylesheet">
    <link href="<?= $base ?>/assets/css/style.css?v=<?= filemtime(__DIR__.'/../../assets/css/style.css') ?>" rel="stylesheet">

    <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/admin-theme.css?v=<?= filemtime(__DIR__.'/../../assets/css/admin-theme.css') ?>">
</head>
<body class="admin-body">
<a class="admin-skip" href="#adminMain">Đến nội dung chính</a>

<div class="admin-header-wrapper">
    <div class="admin-topbar">
       <div class="admin-topbar-title"><button id="adminMenuToggle" type="button" class="admin-menu-toggle" aria-controls="adminSidebar" aria-expanded="false" aria-label="Mở menu quản trị"><i class="fas fa-bars" aria-hidden="true"></i></button><span>Không gian quản trị</span></div>
        <div class="admin-utils">
            <a href="<?= $base ?>/index.php" class="back-to-site" target="_blank">
                <i class="fas fa-external-link-alt"></i> Xem trang khách
            </a>
            <?php require __DIR__.'/../../includes/notification_bell.php'; ?>
            <div class="dropdown user-dropdown">
                <a class="dropdown-toggle" href="#" role="button" data-bs-toggle="dropdown">
<?php
$admin_avatar = 'default_avatar.jpg';
$admin_avatar_version = time();

if (isset($_SESSION['user_id'])) {
    try {
        $stmt = $pdo->prepare("SELECT avatar FROM users WHERE id = ? LIMIT 1");
        $stmt->execute([$_SESSION['user_id']]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($user && !empty($user['avatar'])) {
            $fullPath = __DIR__ . '/../../assets/images/avatars/' . $user['avatar'];
            if (file_exists($fullPath)) {
                $admin_avatar = $user['avatar'];
                $admin_avatar_version = filemtime($fullPath);
            }
        }
    } catch (Exception $e) {}
}
?>
<img src="<?= $base ?>/assets/images/avatars/<?= htmlspecialchars($admin_avatar) ?>?v=<?= $admin_avatar_version ?>"
     alt="Admin Avatar"
     class="rounded-circle"

     onerror="this.onerror=null;this.src='<?= $base ?>/assets/images/avatars/default_avatar.jpg'">                    <span><?= htmlspecialchars($_SESSION['display_name'] ?? $_SESSION['username'] ?? 'Admin') ?></span>
                </a>
                <ul class="dropdown-menu dropdown-menu-end shadow-lg">
                    <li><a class="dropdown-item" href="<?= $base ?>/auth/logout.php"><i class="fas fa-sign-out-alt"></i> Đăng xuất</a></li>
                </ul>
            </div>
        </div>
    </div>
</div>

<button class="admin-backdrop" id="adminBackdrop" aria-label="Đóng menu quản trị" hidden></button>
<aside class="admin-sidebar" id="adminSidebar" aria-label="Menu quản trị">
    <div class="sidebar-header">
        <a href="index.php" class="admin-brand"><span class="admin-brand-icon"><i class="fas fa-couch" aria-hidden="true"></i></span><span>Gia Dụng Shop<small>QUẢN LÝ CỬA HÀNG</small></span></a>
    </div>
    <nav class="sidebar-nav mt-3">
        <a href="index.php" class="nav-link <?= basename($_SERVER['PHP_SELF']) == 'index.php' ? 'active' : '' ?>">
            <i class="fas fa-tachometer-alt"></i> <span>Tổng quan</span>
        </a>

        <a href="manage_orders.php" class="nav-link <?= in_array(basename($_SERVER['PHP_SELF']), ['manage_orders.php','order_detail.php']) ? 'active' : '' ?>">
            <i class="fas fa-shopping-bag"></i> <span>Đơn hàng</span>
            <?php if($pending_count > 0): ?>
                <span class="badge-floating"><?= $pending_count ?></span>
            <?php endif; ?>
        </a>
        <a href="revenue.php" class="nav-link <?= basename($_SERVER['PHP_SELF']) === 'revenue.php' ? 'active' : '' ?>">
            <i class="fas fa-chart-column"></i> <span>Doanh thu</span>
        </a>
        <a href="chat.php" class="nav-link <?= in_array(basename($_SERVER['PHP_SELF']),['chat.php','support_requests.php'],true)?'active':'' ?>">
            <i class="fas fa-headset" aria-hidden="true"></i><span>Hỗ trợ khách hàng</span>
            <?php if($support_pending): ?><span class="badge-floating"><?= (int)$support_pending ?></span><?php endif; ?>
        </a>
        <a href="resale.php" class="nav-link <?= basename($_SERVER['PHP_SELF']) === 'resale.php' ? 'active' : '' ?>">
            <i class="fas fa-recycle"></i> <span>Chợ công cộng</span>
        </a>

        <a href="manage_products.php" class="nav-link <?= in_array(basename($_SERVER['PHP_SELF']), ['manage_products.php','product_add.php','product_edit.php']) ? 'active' : '' ?>">
            <i class="fas fa-box"></i> <span>Sản phẩm</span>
        </a>

        <a href="manage_categories.php" class="nav-link <?= basename($_SERVER['PHP_SELF']) == 'manage_categories.php' ? 'active' : '' ?>">
            <i class="fas fa-folder-open"></i> <span>Danh mục</span>
        </a>

        <a href="manage_brands.php" class="nav-link <?= basename($_SERVER['PHP_SELF']) == 'manage_brands.php' ? 'active' : '' ?>">
            <i class="fas fa-copyright"></i> <span>Thương hiệu</span>
        </a>

        <a href="manage_vouchers.php" class="nav-link <?= basename($_SERVER['PHP_SELF']) == 'manage_vouchers.php' ? 'active' : '' ?>">
            <i class="fas fa-ticket-alt"></i> <span>Voucher</span>
        </a>

        <a href="manage_users.php" class="nav-link <?= basename($_SERVER['PHP_SELF']) == 'manage_users.php' ? 'active' : '' ?>">
            <i class="fas fa-users"></i> <span>Người dùng</span>
        </a>

        <a href="manage_reviews.php" class="nav-link <?= basename($_SERVER['PHP_SELF']) == 'manage_reviews.php' ? 'active' : '' ?>">
            <i class="fas fa-star"></i> <span>Đánh giá</span>
        </a>

        <hr class="bg-white opacity-25 my-4 mx-3">

        <a href="<?= $base ?>/index.php" class="nav-link" target="_blank">
            <i class="fas fa-home"></i> <span>Trang chủ khách</span>
        </a>

        <a href="<?= $base ?>/auth/logout.php" class="nav-link text-danger">
            <i class="fas fa-sign-out-alt"></i> <span>Đăng xuất</span>
        </a>
    </nav>
</aside>

<main class="main-content" id="adminMain">
