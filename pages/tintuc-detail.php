<?php 
require_once __DIR__.'/../includes/init.php';
$base = BASE_URL;

$slug = $_GET['slug'] ?? '';

$articles = require __DIR__.'/../includes/news_articles.php';

$current = $articles[$slug] ?? null;
$page_title = $current ? $current['title'] : 'Bài viết không tồn tại';

if (!$current) http_response_code(404);
require_once '../includes/header.php';
?>

<section class="py-5 bg-light">
    <div class="container">
        <div class="row justify-content-center">
            <div class="col-lg-10">

                <?php if ($current): ?>
                    <article>
                        <h1 class="display-4 fw-bold text-primary text-center mb-4">
                            <?= htmlspecialchars($current['title']) ?>
                        </h1>
                        <div class="text-center text-muted mb-5">
                            <span><i class="far fa-calendar-alt me-2"></i><?= $current['date'] ?></span>
                            <span class="mx-3">•</span>
                            <span><i class="far fa-eye me-2"></i><?= $current['views'] ?> lượt xem</span>
                        </div>

                        <img src="<?= $base ?>/assets/images/<?= $current['img'] ?>" 
                             class="img-fluid rounded-4 shadow-lg mb-5" style="max-height:520px; object-fit:cover; width:100%;" 
                             alt="<?= htmlspecialchars($current['title']) ?>">

                        <div class="bg-white rounded-4 shadow p-5">
                            <p class="lead fs-4 text-muted"><?= $current['desc'] ?></p>
                            <hr>
                            <p class="fs-5 text-muted">Nội dung chi tiết đang được cập nhật trong thời gian sớm nhất!</p>
                            <p class="fs-5">Bạn cần tư vấn ngay? Gọi hotline <strong class="text-danger">0365539435</strong> (miễn phí) hoặc inbox Zalo/Fanpage để được hỗ trợ 24/7 nhé!</p>
                        </div>

                        <div class="text-center mt-5">
                            <a href="<?= $base ?>/pages/tintuc.php" class="btn btn-outline-primary btn-lg px-5 rounded-pill">
                                Quay lại tin tức
                            </a>
                        </div>
                    </article>

                <?php else: ?>
                    <div class="text-center py-5">
                        <h1 class="display-3 text-danger">404 - Không tìm thấy bài viết</h1>
                        <p class="fs-3 text-muted">Xin lỗi, bài viết bạn cần tìm không tồn tại hoặc đã bị xóa.</p>
                        <a href="<?= $base ?>/pages/tintuc.php" class="btn btn-primary btn-lg px-5 mt-3">Về trang tin tức</a>
                    </div>
                <?php endif; ?>

            </div>
        </div>
    </div>
</section>

<?php require_once '../includes/footer.php'; ?>
