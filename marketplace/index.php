<?php
require_once __DIR__.'/../includes/init.php';
require_once __DIR__.'/../includes/resale_service.php';
$page_title = 'Chợ công cộng';
$search=mb_substr(trim($_GET['search']??''),0,100);
$category=max(0,(int)($_GET['category']??0));$condition=$_GET['condition']??'';
$sort=$_GET['sort']??'newest';
$orders=['newest'=>'l.id DESC','price_asc'=>'l.price ASC,l.id DESC','price_desc'=>'l.price DESC,l.id DESC'];
if(!isset($orders[$sort]))$sort='newest';
$where=["l.state='approved'",'p.stock>0'];$params=[];
if($search!==''){$where[]='(l.title LIKE ? OR l.description LIKE ? OR l.pickup_area LIKE ?)';array_push($params,...array_fill(0,3,'%'.$search.'%'));}
if($category){$where[]='l.category_id=?';$params[]=$category;}
if(isset(resale_conditions()[$condition])){$where[]='l.item_condition=?';$params[]=$condition;}
$from=' FROM resale_listings l JOIN products p ON p.id=l.product_id JOIN users u ON u.id=l.seller_id LEFT JOIN categories c ON c.id=l.category_id WHERE '.implode(' AND ',$where);
$q=$pdo->prepare('SELECT COUNT(*)'.$from);$q->execute($params);$total=(int)$q->fetchColumn();
$pages=max(1,(int)ceil($total/12));$page=max(1,min($pages,(int)($_GET['page']??1)));$offset=($page-1)*12;
$q=$pdo->prepare('SELECT l.*,u.username,u.display_name,u.id AS user_id,c.name AS category_name'.$from.' ORDER BY '.$orders[$sort]." LIMIT 12 OFFSET $offset");$q->execute($params);$listings=$q->fetchAll();
$categories=$pdo->query('SELECT id,name FROM categories ORDER BY name')->fetchAll();
require __DIR__.'/../includes/header.php';
?>
<link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/marketplace.css?v=20261121">
<main class="container market-page">
    <header class="market-heading-row">
        <div>
            <h1>Chợ công cộng</h1>
            <p>Đồ gia dụng đã qua sử dụng, đăng bán từ thành viên.</p>
            <div class="d-flex flex-wrap gap-2">
                <?php if(account_can_sell()): ?><a class="btn btn-primary" href="<?= BASE_URL ?>/user/resale.php">Đăng bán</a>
                <?php elseif(!isLoggedIn()): ?><a class="btn btn-primary" href="<?= BASE_URL ?>/auth/register.php?role=seller">Đăng ký người bán</a><?php endif; ?>
                <a class="btn btn-outline-primary" href="policy.php">Phí sàn và giao hàng</a>
            </div>
        </div>
    </header>
    <section aria-labelledby="market-results">
        <div class="market-section-heading">
            <div><h2 id="market-results">Tin đang bán</h2><p><?= $total ?> món đồ</p></div>
            <a href="<?= BASE_URL ?>/products/">Xem hàng mới <i class="bi bi-arrow-up-right" aria-hidden="true"></i></a>
        </div>
        <form method="get" class="market-filters"><div class="row g-3">
<div class="col-lg-4"><label for="marketSearch" class="form-label">Tìm món đồ / khu vực</label><input class="form-control" id="marketSearch" name="search" maxlength="100" value="<?= sanitize($search) ?>" placeholder="Nồi cơm, máy xay, khu vực..."></div>
<div class="col-lg-2"><label class="form-label" for="marketCategory">Danh mục</label><select class="form-select" id="marketCategory" name="category"><option value="">Tất cả</option><?php foreach($categories as $c): ?><option value="<?= (int)$c['id'] ?>" <?= $category===(int)$c['id']?'selected':'' ?>><?= sanitize($c['name']) ?></option><?php endforeach; ?></select></div>
<div class="col-lg-2"><label class="form-label" for="marketCondition">Tình trạng</label><select class="form-select" id="marketCondition" name="condition"><option value="">Tất cả</option><?php foreach(resale_conditions() as $k=>$label): ?><option value="<?= $k ?>" <?= $condition===$k?'selected':'' ?>><?= $label ?></option><?php endforeach; ?></select></div>
<div class="col-lg-2"><label class="form-label" for="marketSort">Sắp xếp</label><select class="form-select" id="marketSort" name="sort"><?php foreach(['newest'=>'Mới đăng','price_asc'=>'Giá tăng dần','price_desc'=>'Giá giảm dần'] as $k=>$label): ?><option value="<?= $k ?>" <?= $sort===$k?'selected':'' ?>><?= $label ?></option><?php endforeach; ?></select></div><div class="col-lg-2 align-self-end"><button class="btn btn-primary w-100">Tìm kiếm</button></div>
</div></form>
        <?php if (!$listings): ?>
            <div class="market-empty">
                <i class="bi bi-search" aria-hidden="true"></i>
                <h3 class="h5">Chưa tìm thấy món đồ</h3>
                <p>Thử tìm bằng từ khóa khác hoặc bỏ bộ lọc.</p>
                <a class="btn btn-outline-primary" href="./">Xem tất cả tin</a>
            </div>
        <?php endif; ?>
        <div class="market-grid">
            <?php foreach ($listings as $listing): ?>
                <?php $listingUrl = BASE_URL.'/products/detail.php?id='.(int)$listing['product_id']; $isOwn=(int)$listing['seller_id']===(int)($_SESSION['user_id']??0); ?>
                <article class="market-listing">
                    <div class="market-photo-wrap">
                        <a href="<?= $listingUrl ?>" tabindex="-1" aria-hidden="true"><img class="market-photo" src="<?= UPLOAD_PATH.'/'.rawurlencode($listing['image']) ?>" alt="" loading="lazy"></a>
                        <span class="market-condition"><?= sanitize(($listing['policy_version']??'legacy')==='legacy'?'Đã qua sử dụng':(resale_conditions()[$listing['item_condition']] ?? 'Đã sử dụng')) ?></span>
                    </div>
                    <div class="market-listing-body">
                        <?php if ($listing['category_name']): ?><p class="market-category"><?= sanitize($listing['category_name']) ?></p><?php endif; ?>
                        <h3><a href="<?= $listingUrl ?>"><?= sanitize($listing['title']) ?></a></h3>
                        <p class="market-price"><?= number_format($listing['price'], 0, ',', '.') ?>đ</p>
                        <p class="market-listing-meta"><i class="bi bi-geo-alt" aria-hidden="true"></i> <?= sanitize($listing['pickup_area']) ?></p>
                        <p class="market-listing-meta"><i class="bi bi-person" aria-hidden="true"></i> <?= sanitize(account_identity($listing)) ?></p>
                        <a class="market-listing-action" href="<?= $isOwn?BASE_URL.'/user/resale.php?edit='.(int)$listing['id']:$listingUrl ?>" aria-label="<?= $isOwn?'Quản lý tin ':'Xem tin và đặt mua ' ?><?= sanitize($listing['title']) ?>"><?= $isOwn?'Quản lý tin của bạn':'Xem tin & đặt mua' ?> <i class="bi bi-arrow-right" aria-hidden="true"></i></a>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
<?php if($pages>1): ?><nav class="d-flex gap-2 justify-content-center mt-4" aria-label="Trang chợ"><?php for($i=max(1,$page-2);$i<=min($pages,$page+2);$i++): ?><a class="btn <?= $i===$page?'btn-primary':'btn-outline-primary' ?>" href="?<?= sanitize(http_build_query(['search'=>$search,'category'=>$category,'condition'=>$condition,'sort'=>$sort,'page'=>$i])) ?>" <?= $i===$page?'aria-current="page"':'' ?>><?= $i ?></a><?php endfor; ?></nav><?php endif; ?>
    </section>
</main>
<?php require __DIR__.'/../includes/footer.php'; ?>
