<?php
require_once __DIR__.'/account_service.php';
require_once __DIR__.'/uploads.php';
require_once __DIR__.'/marketplace_shipping.php';

function resale_conditions(): array {
    return ['like_new'=>'Gần như mới','good'=>'Hoạt động tốt','fair'=>'Đã sử dụng nhiều, còn dùng được','repair'=>'Cần sửa chữa (phải ghi rõ lỗi)'];
}

function resale_package_input(array $input): array {
    $condition=$input['item_condition']??'good';
    $area=account_text($input['pickup_area']??'',150);
    if(!isset(resale_conditions()[$condition]) || mb_strlen($area)<5) throw new RuntimeException('Chọn tình trạng và nhập khu vực lấy hàng (phường/xã, tỉnh/thành phố).');
    $mode=$input['fulfillment_mode']??'both';
    if(!in_array($mode,['both','pickup'],true))throw new RuntimeException('Chọn hình thức giao hoặc nhận trực tiếp.');
    $package=['item_condition'=>$condition,'pickup_area'=>$area,'fulfillment_mode'=>$mode];
    foreach(['weight_grams'=>[100,500000],'length_cm'=>[1,200],'width_cm'=>[1,200],'height_cm'=>[1,200]] as $key=>[$min,$max]) {
        $value=$mode==='pickup'?0:filter_var($input[$key]??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>$min,'max_range'=>$max]]);
        if($value===false) throw new RuntimeException('Nhập cân nặng 100-500.000 g và kích thước kiện hàng 1-200 cm bằng số nguyên. Kiện trên 30 kg tính cước chỉ nhận trực tiếp.');
        $package[$key]=$value;
    }
    if(!isset($input['accept_policy'])) throw new RuntimeException('Cần đọc và đồng ý chính sách chợ trước khi đăng tin.');
    return $package;
}

function resale_commission_rate(string $value): float {
    if (!preg_match('/^(?:(?:[0-9]|[1-9][0-9])(?:\.[0-9]{1,2})?|100(?:\.00?)?)$/D',trim($value))) {
        throw new RuntimeException('Nhập tỷ lệ hoa hồng từ 0 đến 100%, tối đa 2 chữ số thập phân.');
    }
    return (float)$value;
}

function resale_details_input(PDO $pdo,int $uid,array $input): array {
    account_require_seller($pdo,$uid);
    $title = account_text($input['title'] ?? '', 180);
    $description = account_text($input['description'] ?? '', 4000);
    $price = filter_var($input['price'] ?? null, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1000,'max_range'=>999999999]]);
    $category = (int)($input['category_id'] ?? 0);
    if (mb_strlen($title) < 3 || mb_strlen($description) < 20 || $price === false || !$category) {
        throw new RuntimeException('Nhập tên, danh mục, tình trạng từ 20 ký tự và giá từ 1.000đ đến 999.999.999đ.');
    }
    $maxCommission = resale_commission_rate($input['max_commission_percent'] ?? '');
    $quantity=filter_var($input['quantity_total']??1,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>999]]);
    if($quantity===false)throw new RuntimeException('Số lượng phải từ 1 đến 999. Chỉ gộp các món giống nhau và cùng tình trạng.');
    $package=resale_package_input($input);
    $q=$pdo->prepare('SELECT id FROM categories WHERE id=?');$q->execute([$category]);
    if(!$q->fetchColumn()) throw new RuntimeException('Danh mục không còn tồn tại. Vui lòng chọn lại.');
    $q=$pdo->prepare('SELECT phone FROM users WHERE id=?');$q->execute([$uid]);
    if(!preg_match('/^0[0-9]{9}$/D',(string)$q->fetchColumn())) throw new RuntimeException('Vui lòng cập nhật số điện thoại hợp lệ trong hồ sơ để shop phối hợp lấy hàng.');
    return array_merge(['title'=>$title,'description'=>$description,'price'=>$price,'category_id'=>$category,
        'max_commission_percent'=>$maxCommission,'quantity_total'=>$quantity],$package,['policy_version'=>'2026-11-20']);
}

function resale_submit(PDO $pdo, int $uid, array $input, array $file): int {
    $details=resale_details_input($pdo,$uid,$input);
    $dir = __DIR__.'/../assets/images/products';
    $image = shop_image_upload($file,$dir,'resale_');
    try {
        $pdo->beginTransaction();
        $pdo->prepare('SELECT id FROM users WHERE id=? FOR UPDATE')->execute([$uid]);
        account_require_seller($pdo,$uid);
        $q = $pdo->prepare("SELECT COUNT(*) FROM resale_listings WHERE seller_id=? AND state='pending'");
        $q->execute([$uid]);
        if ($q->fetchColumn() >= 10) {
            throw new RuntimeException('Bạn có 10 tin đang chờ duyệt. Hãy đợi shop xử lý hoặc rút bớt tin.');
        }
        $fields=array_merge(['seller_id'=>$uid,'image'=>$image],$details);
        $q=$pdo->prepare('INSERT INTO resale_listings('.implode(',',array_keys($fields)).') VALUES ('.implode(',',array_fill(0,count($fields),'?')).')');
        $q->execute(array_values($fields));
        $id = (int)$pdo->lastInsertId();
        $pdo->commit();
        return $id;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        shop_owned_file_delete($dir,$image,'resale_');
        throw $e;
    }
}

function resale_edit(PDO $pdo,int $uid,int $id,array $input,array $file=[]): void {
    $details=resale_details_input($pdo,$uid,$input);
    $q=$pdo->prepare('SELECT * FROM resale_listings WHERE id=? AND seller_id=?');$q->execute([$id,$uid]);$before=$q->fetch();
    if(!$before) throw new RuntimeException('Tin không tồn tại hoặc không thuộc tài khoản này.');
    $image=null;$dir=__DIR__.'/../assets/images/products';
    if(($file['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_NO_FILE) $image=shop_image_upload($file,$dir,'resale_');
    try {
        $pdo->beginTransaction();
        $pdo->prepare('SELECT id FROM users WHERE id=? FOR UPDATE')->execute([$uid]);
        account_require_seller($pdo,$uid);
        // Checkout also locks the account before the product and listing.
        if($before['product_id']) {
            $q=$pdo->prepare('SELECT stock FROM products WHERE id=? FOR UPDATE');$q->execute([$before['product_id']]);$stock=$q->fetchColumn();
        }
        $q=$pdo->prepare('SELECT * FROM resale_listings WHERE id=? AND seller_id=? FOR UPDATE');$q->execute([$id,$uid]);$current=$q->fetch();
        if(!$current || !in_array($current['state'],['pending','approved','rejected'],true)
            || $current['product_id']!==$before['product_id']) throw new RuntimeException('Trạng thái tin vừa thay đổi. Vui lòng tải lại.');
        if($current['state']!=='pending') {
            $q=$pdo->prepare("SELECT COUNT(*) FROM resale_listings WHERE seller_id=? AND state='pending'");$q->execute([$uid]);
            if((int)$q->fetchColumn()>=10) throw new RuntimeException('Bạn đã có 10 tin chờ duyệt. Chờ shop xử lý trước khi gửi thêm.');
        }
        $q=$pdo->prepare("SELECT 1 FROM resale_sales s JOIN orders o ON o.id=s.order_id WHERE s.listing_id=? AND o.status<>'cancelled' LIMIT 1");$q->execute([$id]);
        if($q->fetchColumn() || ($current['state']==='approved' && (int)($stock??0)!==(int)$current['quantity_total'])) throw new RuntimeException('Món đồ đã có đơn đặt mua. Không thể sửa tin đang giao dịch.');
        $fields=$details;if($image!==null) $fields['image']=$image;
        $q=$pdo->prepare("UPDATE resale_listings SET ".implode(',',array_map(static fn($f)=>$f.'=?',array_keys($fields))).",state='pending',review_note=NULL,commission_percent=NULL WHERE id=? AND seller_id=?");
        $q->execute(array_merge(array_values($fields),[$id,$uid]));
        if($current['product_id']) $pdo->prepare('UPDATE products SET stock=0 WHERE id=?')->execute([$current['product_id']]);
        $pdo->commit();
    } catch(Throwable $e) {
        if($pdo->inTransaction()) $pdo->rollBack();
        if($image!==null) shop_owned_file_delete($dir,$image,'resale_');
        throw $e;
    }
}

function resale_review(PDO $pdo, int $id, bool $approve, string $rate, string $note): void {
    $note = account_text($note, 500);
    $commission = $approve ? resale_commission_rate($rate) : null;
    if (!$approve && $note === '') {
        throw new RuntimeException('Ghi rõ lý do từ chối.');
    }
    $q=$pdo->prepare("SELECT product_id FROM resale_listings WHERE id=? AND state='pending'");$q->execute([$id]);$existingProduct=$q->fetchColumn();
    $pdo->beginTransaction();
    try {
        if($existingProduct) $pdo->prepare('SELECT id FROM products WHERE id=? FOR UPDATE')->execute([$existingProduct]);
        $q = $pdo->prepare("SELECT * FROM resale_listings WHERE id=? AND state='pending' FOR UPDATE");
        $q->execute([$id]);
        $listing = $q->fetch();
        if (!$listing) throw new RuntimeException('Tin đã được xử lý hoặc không tồn tại.');
        $product = $listing['product_id'];
        if ($approve) {
            if ($commission > (float)$listing['max_commission_percent']) {
                throw new RuntimeException('Hoa hồng vượt mức người bán đã đồng ý.');
            }
            if (!$listing['category_id']) {
                throw new RuntimeException('Danh mục đã bị xóa. Hãy từ chối để khách đăng lại với danh mục khác.');
            }
            $values=['Đồ cũ · '.$listing['title'],$listing['description'],$listing['price'],$listing['image'],$listing['category_id']];
            if($product) {
                $q=$pdo->prepare('UPDATE products SET name=?,description=?,price=?,image=?,category_id=?,discount=0,stock=? WHERE id=?');
                $q->execute(array_merge($values,[(int)$listing['quantity_total'],$product]));
            } else {
                $q=$pdo->prepare('INSERT INTO products(name,description,price,image,category_id,stock) VALUES (?,?,?,?,?,?)');
                $q->execute(array_merge($values,[(int)$listing['quantity_total']]));$product=(int)$pdo->lastInsertId();
            }
        }
        $pdo->prepare('UPDATE resale_listings SET state=?,product_id=?,commission_percent=?,review_note=? WHERE id=?')
            ->execute([$approve?'approved':'rejected',$product,$commission,$note ?: null,$id]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

function resale_withdraw(PDO $pdo, int $id, ?int $uid): void {
    if ($uid !== null) account_require_seller($pdo,$uid);
    $pdo->beginTransaction();
    try {
        $q = $pdo->prepare('SELECT * FROM resale_listings WHERE id=?');
        $q->execute([$id]);
        $before = $q->fetch();
        if (!$before || ($uid !== null && (int)$before['seller_id'] !== $uid)) {
            throw new RuntimeException('Tin không tồn tại hoặc không thuộc tài khoản này.');
        }
        if ($before['product_id']) {
            // Checkout and withdrawal both lock the product before the listing.
            $q = $pdo->prepare('SELECT stock FROM products WHERE id=? FOR UPDATE');
            $q->execute([$before['product_id']]);
            $stock=(int)$q->fetchColumn();
        }
        $q=$pdo->prepare('SELECT * FROM resale_listings WHERE id=? FOR UPDATE');$q->execute([$id]);$current=$q->fetch();
        if(!$current || $current['product_id']!==$before['product_id'] || !in_array($current['state'],['pending','approved'],true)) throw new RuntimeException('Tin vừa thay đổi trạng thái. Vui lòng tải lại trang.');
        $q=$pdo->prepare("SELECT 1 FROM resale_sales s JOIN orders o ON o.id=s.order_id WHERE s.listing_id=? AND o.status<>'cancelled' LIMIT 1");$q->execute([$id]);
        if($q->fetchColumn() || ($current['state']==='approved' && ($stock??0)!==(int)$current['quantity_total'])) throw new RuntimeException('Món đồ đang có đơn hoặc đã bán. Kiểm tra trạng thái đơn trước khi rút tin.');
        $q = $pdo->prepare("UPDATE resale_listings SET state='withdrawn' WHERE id=? AND state IN ('pending','approved') AND product_id <=> ?");
        $q->execute([$id,$before['product_id']]);
        if (!$q->rowCount()) throw new RuntimeException('Tin vừa thay đổi trạng thái. Vui lòng tải lại trang.');
        if ($before['product_id']) {
            $pdo->prepare('UPDATE products SET stock=0 WHERE id=?')->execute([$before['product_id']]);
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

function resale_listing_state(array $row): string {
    if($row['state']==='approved'&&isset($row['stock'])&&(int)$row['stock']>0)return 'Đang bán';
    return match ($row['state']) {
        'pending' => 'Chờ duyệt',
        'rejected' => 'Từ chối',
        'withdrawn' => 'Đã rút',
        default => match ($row['order_status'] ?? null) {
            'completed' => 'Đã bán',
            null => 'Đang bán',
            default => 'Đã có đơn',
        },
    };
}

function resale_record_sales(PDO $pdo, int $orderId, int $buyerId, array $items): void {
    $find = $pdo->prepare('SELECT id,seller_id,commission_percent,state FROM resale_listings WHERE product_id=?');
    $save = $pdo->prepare('INSERT INTO resale_sales(listing_id,order_id,net_amount,commission_amount,seller_amount,quantity) VALUES (?,?,?,?,?,?)');
    foreach ($items as $key => $item) {
        $find->execute([$item['product_id']]);
        $listing = $find->fetch();
        $find->closeCursor();
        if (!$listing) continue;
        if ((int)$listing['seller_id'] === $buyerId) {
            throw new RuntimeException('Bạn không thể đặt mua món đồ do chính mình ký gửi.');
        }
        if ($listing['state'] !== 'approved' || $item['qty'] < 1 || $item['qty'] > 999) {
            throw new RuntimeException('Món đồ ký gửi này hiện không thể đặt mua.');
        }
        if($listing['commission_percent']===null)throw new RuntimeException('Tin chợ chưa được chốt hoa hồng. Vui lòng liên hệ shop.');
        $rate=resale_commission_rate((string)$listing['commission_percent']);
        // Marketplace coupons are funded by the shop. Preserve the agreed seller proceeds.
        $net = (int)round($item['qty']*$item['price']);
        $commission = (int)round($net * ($rate / 100));
        $save->execute([$listing['id'],$orderId,$net,$commission,$net-$commission,(int)$item['qty']]);
    }
}

function resale_record_payout(PDO $pdo, int $saleId, string $reference, bool $confirmed=false): void {
    $reference = account_text($reference, 100);
    if ($reference === '') throw new RuntimeException('Nhập mã giao dịch hoặc số chứng từ đối soát.');
    if(!$confirmed)throw new RuntimeException('Chỉ ghi nhận sau khi shop đã nhận tiền và đã chuyển đủ phần của người bán.');
    $pdo->beginTransaction();
    try{
        $q=$pdo->prepare('SELECT order_id FROM resale_sales WHERE id=?');$q->execute([$saleId]);$orderId=$q->fetchColumn();
        if(!$orderId)throw new RuntimeException('Khoản đối soát không tồn tại.');
        $q=$pdo->prepare('SELECT status,payment_status FROM orders WHERE id=? FOR UPDATE');$q->execute([$orderId]);$order=$q->fetch();
        $q=$pdo->prepare('SELECT paid_out_at FROM resale_sales WHERE id=? FOR UPDATE');$q->execute([$saleId]);$sale=$q->fetch();
        if(!$order||!$sale||$order['status']!=='completed'||$order['payment_status']!=='paid'||$sale['paid_out_at'])throw new RuntimeException('Khoản này đã được đối soát hoặc đơn chưa hoàn thành và thu đủ.');
        $request=$pdo->prepare('SELECT sale_id FROM seller_payout_requests WHERE sale_id=? FOR UPDATE');$request->execute([$saleId]);
        if(!$request->fetchColumn())throw new RuntimeException('Người bán cần gửi yêu cầu thanh toán kèm tài khoản nhận tiền trước khi đối soát.');
        $pdo->prepare('UPDATE resale_sales SET paid_out_at=NOW(),payout_reference=? WHERE id=? AND paid_out_at IS NULL')->execute([$reference,$saleId]);
        $pdo->commit();
    }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
}

function resale_financial_summary(PDO $pdo): array {
    $row=$pdo->query("SELECT
        COALESCE(SUM(CASE WHEN o.status IN ('delivered','completed') AND o.payment_status='paid' THEN s.commission_amount ELSE 0 END),0) AS earned,
        COALESCE(SUM(CASE WHEN o.status IN ('delivered','completed') AND o.payment_status='paid' AND s.paid_out_at IS NULL THEN s.seller_amount ELSE 0 END),0) AS payable,
        COALESCE(SUM(CASE WHEN o.status='completed' AND o.payment_status='paid' AND s.paid_out_at IS NULL THEN s.seller_amount ELSE 0 END),0) AS ready,
        COALESCE(SUM(CASE WHEN s.paid_out_at IS NOT NULL THEN s.seller_amount ELSE 0 END),0) AS paid_out
        FROM resale_sales s JOIN orders o ON o.id=s.order_id")->fetch();
    return array_map('floatval',$row);
}
