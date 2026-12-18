<?php
function voucher_scope_label(array $voucher): string {
    return ['shop'=>'Hàng của shop','market'=>'Đồ chợ công cộng','all'=>'Toàn bộ sản phẩm'][$voucher['applies_to']??'shop']??'Phạm vi chưa hợp lệ';
}
function voucher_has_orders(PDO $pdo, int $uid): bool {
    $q = $pdo->prepare('SELECT 1 FROM orders WHERE user_id=? LIMIT 1');
    $q->execute([$uid]);
    return (bool)$q->fetchColumn();
}

function voucher_find(PDO $pdo, string $code, bool $lock = false): ?array {
    $q = $pdo->prepare('SELECT * FROM vouchers WHERE code=?'.($lock ? ' FOR UPDATE' : ''));
    $q->execute([$code]);
    return $q->fetch() ?: null;
}

function voucher_window(array $voucher, ?string $birthday, DateTimeImmutable $now): bool {
    $current = $now->format('Y-m-d H:i:s');
    if (!$voucher['is_active'] || $voucher['used_count'] >= $voucher['max_usage']
        || ($voucher['starts_at'] && $current < $voucher['starts_at'])
        || ($voucher['expires_at'] && $current >= $voucher['expires_at'])) {
        return false;
    }
    return $voucher['campaign_type'] !== 'birthday' || ($birthday && substr($birthday, 5, 2) === $now->format('m'));
}

function voucher_birthday(PDO $pdo, int $uid): ?string {
    $q = $pdo->prepare('SELECT birth_date FROM users WHERE id=?');
    $q->execute([$uid]);
    return $q->fetchColumn() ?: null;
}

function voucher_expiry(array $voucher, DateTimeImmutable $now): ?string {
    if ($voucher['campaign_type'] !== 'birthday') {
        return $voucher['expires_at'];
    }
    $monthEnd = $now->modify('first day of next month')->format('Y-m-d 00:00:00');
    return $voucher['expires_at'] ? min($voucher['expires_at'], $monthEnd) : $monthEnd;
}

function voucher_account_state(PDO $pdo, array $voucher, int $uid, ?DateTimeImmutable $now = null): array {
    $now ??= new DateTimeImmutable();
    $sql = 'SELECT COUNT(*) FROM voucher_usage WHERE voucher_id=? AND user_id=?';
    $args = [$voucher['id'], $uid];
    if ($voucher['campaign_type'] === 'birthday') {
        $sql .= ' AND used_at>=? AND used_at<?';
        $args[] = $now->format('Y-01-01');
        $args[] = $now->modify('+1 year')->format('Y-01-01');
    }
    $q = $pdo->prepare($sql);
    $q->execute($args);
    $voucher['user_used'] = (int)$q->fetchColumn();
    $voucher['user_remaining'] = max(0, (int)$voucher['per_user_limit'] - $voucher['user_used']);
    $voucher['remaining'] = max(0, (int)$voucher['max_usage'] - (int)$voucher['used_count']);
    $voucher['expires_at'] = voucher_expiry($voucher, $now);
    return $voucher;
}

function voucher_assert_account(PDO $pdo, array $voucher, int $uid): array {
    $now = new DateTimeImmutable();
    $birthday = $voucher['campaign_type'] === 'birthday' ? voucher_birthday($pdo, $uid) : null;
    if (!voucher_window($voucher, $birthday, $now)) {
        throw new RuntimeException('Mã chưa đến thời gian áp dụng, đã hết hạn, hết lượt hoặc không phù hợp với tài khoản.');
    }
    $voucher = voucher_account_state($pdo, $voucher, $uid, $now);
    if (!$voucher['user_remaining']) {
        throw new RuntimeException('Bạn đã dùng hết '.$voucher['per_user_limit'].' lượt của mã này.');
    }
    if ($voucher['new_customer_only'] && voucher_has_orders($pdo, $uid)) {
        throw new RuntimeException('Mã chào mừng chỉ áp dụng cho đơn hàng đầu tiên của tài khoản.');
    }
    return $voucher;
}

function voucher_available(PDO $pdo, ?int $uid): array {
    $now = new DateTimeImmutable();
    $q = $pdo->prepare(<<<'SQL'
        SELECT v.*, COALESCE(CASE WHEN v.campaign_type='birthday' THEN u.yearly ELSE u.total END,0) AS user_used
        FROM vouchers v LEFT JOIN (
            SELECT voucher_id,COUNT(*) AS total,SUM(used_at>=? AND used_at<?) AS yearly
            FROM voucher_usage WHERE user_id=? GROUP BY voucher_id
        ) u ON u.voucher_id=v.id
        WHERE v.is_active=1 AND v.used_count<v.max_usage
          AND (v.starts_at IS NULL OR v.starts_at<=?) AND (v.expires_at IS NULL OR v.expires_at>?)
        ORDER BY v.discount_value DESC,v.id
        SQL);
    $current = $now->format('Y-m-d H:i:s');
    $q->execute([$now->format('Y-01-01'),$now->modify('+1 year')->format('Y-01-01'),$uid ?? 0,$current,$current]);
    $campaigns = $q->fetchAll();
    $birthday = $uid ? voucher_birthday($pdo, $uid) : null;
    $hasOrders = $uid && voucher_has_orders($pdo, $uid);
    $available = [];
    foreach ($campaigns as $voucher) {
        if (!voucher_window($voucher, $birthday, $now) || ($hasOrders && $voucher['new_customer_only'])) {
            continue;
        }
        $voucher['user_remaining'] = max(0, (int)$voucher['per_user_limit'] - (int)$voucher['user_used']);
        $voucher['remaining'] = (int)$voucher['max_usage'] - (int)$voucher['used_count'];
        $voucher['expires_at'] = voucher_expiry($voucher, $now);
        if ($voucher['user_remaining']) {
            $available[] = $voucher;
        }
    }
    return $available;
}

function voucher_campaign_date(string $value): ?string {
    if ($value === '') {
        return null;
    }
    $format = strlen($value) === 19 ? 'Y-m-d\TH:i:s' : 'Y-m-d\TH:i';
    $date = DateTimeImmutable::createFromFormat('!'.$format, $value);
    if (!$date || $date->format($format) !== $value || $date->format('Y') < '1000') {
        throw new RuntimeException('Thời gian chiến dịch không hợp lệ.');
    }
    return $date->format('Y-m-d H:i:s');
}

function voucher_admin_input(array $input): array {
    $scope=$input['applies_to']??'shop';
    if(!in_array($scope,['shop','market','all'],true))throw new RuntimeException('Chọn phạm vi sản phẩm áp dụng voucher.');
    $code = strtoupper(trim($input['code'] ?? ''));
    if (!preg_match('/^[A-Z0-9_-]{1,50}$/D',$code)) throw new RuntimeException('Mã gồm 1–50 chữ cái không dấu, chữ số, dấu gạch ngang hoặc gạch dưới.');
    $type=$input['discount_type'] ?? 'fixed';
    if(!in_array($type,['fixed','percent'],true)) throw new RuntimeException('Chọn loại giảm giá hợp lệ.');
    $numbers=[];
    foreach(['discount_value'=>'Giá trị giảm','min_order'=>'Đơn tối thiểu'] as $field=>$label) {
        $raw=trim((string)($input[$field] ?? ($field==='min_order'?'0':'')));
        if(!preg_match('/^[0-9]+(?:\.[0-9]{1,2})?$/D',$raw) || !is_finite((float)$raw) || (float)$raw>9999999999) {
            throw new RuntimeException($label.' phải là số không âm; nhập số liền, không có dấu phân cách hàng nghìn.');
        }
        $numbers[$field]=(float)$raw;
    }
    if($numbers['discount_value']<=0 || ($type==='percent' && $numbers['discount_value']>100)) throw new RuntimeException('Giá trị giảm phải lớn hơn 0; giảm phần trăm không được quá 100%.');
    $max=filter_var($input['max_usage'] ?? 100,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>2147483647]]);
    $limit=filter_var($input['per_user_limit'] ?? 1,FILTER_VALIDATE_INT);
    if($max===false || !in_array($limit,[1,2],true)) throw new RuntimeException('Tổng lượt phát hành phải là số nguyên dương; mỗi tài khoản chọn 1 hoặc 2 lượt.');
    $new=isset($input['new_customer_only'])?1:0;
    $campaign=$input['campaign_type'] ?? 'standard'; $name=trim($input['campaign_name'] ?? '');
    $start=voucher_campaign_date($input['starts_at'] ?? ''); $end=voucher_campaign_date($input['expires_at'] ?? '');
    if(!in_array($campaign,['standard','event','birthday'],true) || mb_strlen($name)>100) throw new RuntimeException('Kiểm tra loại và tên chiến dịch (tối đa 100 ký tự).');
    if($start && $end && $start >= $end) throw new RuntimeException('Ngày hết hạn phải sau ngày bắt đầu.');
    if($campaign==='event' && (!$start || !$end || $name==='')) throw new RuntimeException('Voucher sự kiện cần tên, ngày bắt đầu và ngày hết hạn. Có thể chọn nhanh từ lịch sự kiện.');
    if(($new && $limit!==1) || ($campaign==='birthday' && ($new || $limit!==1))) throw new RuntimeException('Mã đơn đầu tiên và mã sinh nhật dùng 1 lượt/tài khoản. Mã sinh nhật áp dụng cả khách đã mua.');
    // XAMPP also ships PHP 8.0, which cannot unpack arrays with string keys.
    return ['code'=>$code,'discount_type'=>$type,'discount_value'=>$numbers['discount_value'],
        'min_order'=>$numbers['min_order'],'max_usage'=>$max,'expires_at'=>$end,
        'is_active'=>isset($input['is_active'])?1:0,'per_user_limit'=>$limit,'new_customer_only'=>$new,
        'campaign_type'=>$campaign,'campaign_name'=>$name!==''?$name:null,'starts_at'=>$start,'applies_to'=>$scope];
}

function voucher_admin_save(PDO $pdo,array $input,int $id=0): void {
    $values=voucher_admin_input($input);
    $pdo->beginTransaction();
    try {
        if($id>0) {
            $q=$pdo->prepare('SELECT * FROM vouchers WHERE id=?'.($pdo->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql'?' FOR UPDATE':''));
            $q->execute([$id]); $current=$q->fetch();
            if(!$current) throw new RuntimeException('Voucher không tồn tại.');
            if($values['max_usage']<$current['used_count']) throw new RuntimeException('Tổng phát hành không thể ít hơn số lượt đã dùng.');
            if($current['used_count']>0 && ($values['code']!==$current['code'] || $values['campaign_type']!==$current['campaign_type'])) throw new RuntimeException('Mã và loại chiến dịch được cố định sau lần sử dụng đầu tiên.');
        }
        $q=$pdo->prepare('SELECT id FROM vouchers WHERE code=? AND id<>?'); $q->execute([$values['code'],$id]);
        if($q->fetchColumn()) throw new RuntimeException('Mã voucher đã tồn tại. Hãy chọn mã khác hoặc sửa mã hiện có.');
        $fields=array_keys($values);
        $sql=$id>0 ? 'UPDATE vouchers SET '.implode(',',array_map(fn($f)=>$f.'=?',$fields)).' WHERE id=?'
            : 'INSERT INTO vouchers ('.implode(',',$fields).') VALUES ('.implode(',',array_fill(0,count($fields),'?')).')';
        $pdo->prepare($sql)->execute([...array_values($values),...($id>0?[$id]:[])]);
        $pdo->commit();
    } catch(Throwable $e) {
        if($pdo->inTransaction()) $pdo->rollBack();
        if($e instanceof PDOException) {
            error_log('Voucher save SQLSTATE: '.$e->getCode().' driver: '.($e->errorInfo[1]??''));
            $driver=(int)($e->errorInfo[1]??0);
            if($driver===1062) throw new RuntimeException('Mã voucher đã tồn tại. Hãy dùng mã khác.');
            if(in_array($driver,[1054,1146],true)) throw new RuntimeException('Cấu trúc dữ liệu voucher chưa được cập nhật. Cần chạy scripts/setup.php bằng PHP của XAMPP.');
            throw new RuntimeException('Chưa lưu được voucher. Vui lòng thử lại; chi tiết đã được ghi vào nhật ký máy chủ.');
        }
        throw $e;
    }
}
