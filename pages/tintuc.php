<?php
require_once __DIR__.'/../includes/init.php';
$page_title = 'Tin tức & kinh nghiệm';
$articles = require __DIR__.'/../includes/news_articles.php';
$search = mb_substr(trim($_GET['q'] ?? ''), 0, 100);
$topic = $_GET['topic'] ?? '';
$topics = ['promotion'=>'Khuyến mãi', 'refrigerator'=>'Tủ lạnh', 'washing'=>'Máy giặt', 'interior'=>'Nội thất & sofa'];
$articleTopics = [
    'top-10-tu-lanh-tiet-kiem-dien-2025'=>'refrigerator',
    'sale-cuoi-nam-giam-50-qua-5-trieu'=>'promotion',
    'may-giat-cua-truoc-hay-cua-tren'=>'washing',
    'meo-chon-sofa-khong-lun'=>'interior',
    'black-friday-2025'=>'promotion',
    'may-giat-duoi-10-trieu'=>'washing',
];
if (!isset($topics[$topic])) $topic = '';
$results = array_filter($articles, static function (array $article, string $slug) use ($search, $topic, $articleTopics): bool {
    return ($topic === '' || $articleTopics[$slug] === $topic)
        && ($search === '' || mb_stripos($article['title'].' '.$article['desc'], $search) !== false);
}, ARRAY_FILTER_USE_BOTH);
require __DIR__.'/../includes/header.php';
$banner = ['title'=>'Tin tức & kinh nghiệm', 'description'=>'Gợi ý chọn mua và sử dụng đồ gia dụng.', 'image'=>'news-hero.jpg'];
require __DIR__.'/../includes/page_banner.php';
?>
<main class="container news-page info-page py-5">
    <form class="news-filters" action="<?= BASE_URL ?>/pages/tintuc.php" method="get">
        <div>
            <label for="newsSearch">Tìm kiếm tin tức</label>
            <input id="newsSearch" class="form-control" type="search" name="q" maxlength="100" value="<?= sanitize($search) ?>" placeholder="Nhập từ khóa...">
        </div>
        <div>
            <label for="newsTopic">Chuyên mục</label>
            <select id="newsTopic" name="topic" class="form-select">
                <option value="">Tất cả chuyên mục</option>
                <?php foreach ($topics as $key=>$label): ?>
                    <option value="<?= $key ?>" <?= $topic===$key?'selected':'' ?>><?= $label ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <button class="btn btn-primary" type="submit">Tìm tin</button>
        <?php if ($search!=='' || $topic!==''): ?><a href="<?= BASE_URL ?>/pages/tintuc.php">Xóa bộ lọc</a><?php endif; ?>
    </form>
    <p class="news-result-count" role="status"><?= count($results) ?> bài viết<?= $search!==''?' phù hợp với “'.sanitize($search).'”':'' ?></p>
    <?php if (!$results): ?>
        <section class="shop-panel text-center py-5">
            <h2>Chưa tìm thấy bài viết</h2>
            <p>Thử từ khóa khác hoặc chọn tất cả chuyên mục.</p>
            <a class="btn btn-outline-primary" href="<?= BASE_URL ?>/pages/tintuc.php">Xem tất cả tin tức</a>
        </section>
    <?php else: ?>
        <div class="news-grid">
            <?php foreach ($results as $slug=>$article): $url=BASE_URL.'/pages/tintuc-detail.php?slug='.rawurlencode($slug); ?>
                <article class="news-card">
                    <a class="news-card-image" href="<?= sanitize($url) ?>" tabindex="-1" aria-hidden="true">
                        <img src="<?= BASE_URL ?>/assets/images/<?= sanitize($article['img']) ?>" alt="" loading="lazy">
                    </a>
                    <div class="news-card-content">
                        <div class="news-card-meta"><span><?= $topics[$articleTopics[$slug]] ?></span><time><?= sanitize($article['date']) ?></time></div>
                        <h2><a href="<?= sanitize($url) ?>"><?= sanitize($article['title']) ?></a></h2>
                        <p><?= sanitize($article['desc']) ?></p>
                        <a class="news-read" href="<?= sanitize($url) ?>" aria-label="Đọc bài <?= sanitize($article['title']) ?>">Đọc bài viết</a>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</main>
<?php require __DIR__.'/../includes/footer.php'; ?>
