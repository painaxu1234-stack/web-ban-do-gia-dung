<?php
function report_date(string $value): ?DateTimeImmutable {
    if (!preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/D',$value)) return null;
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    return $date && $date->format('Y-m-d') === $value && $value >= '1000-01-01' && $value < '9999-12-31' ? $date : null;
}

function revenue_report(PDO $pdo, string $group, DateTimeImmutable $from, DateTimeImmutable $to): array {
    $formats = ['day' => ['%Y-%m-%d', 'Y-m-d', '+1 day'], 'month' => ['%Y-%m', 'Y-m', 'first day of next month'], 'year' => ['%Y', 'Y', 'first day of January next year']];
    if(!isset($formats[$group])||$from>$to)throw new InvalidArgumentException('Khoảng báo cáo không hợp lệ.');
    [$sqlFormat, $phpFormat, $step] = $formats[$group];
    $q = $pdo->prepare("SELECT DATE_FORMAT(COALESCE(o.revenue_at,o.created_at),'$sqlFormat') AS period,
        COUNT(*) AS orders, SUM(COALESCE(NULLIF(o.final_amount,0),o.total,0)) AS collected,
        SUM(COALESCE(r.commission,0)) AS commission, SUM(COALESCE(r.seller,0)) AS seller,
        SUM(COALESCE(o.shipping_fee,0)) AS shipping
        FROM orders o LEFT JOIN (
            SELECT order_id, SUM(commission_amount) AS commission, SUM(seller_amount) AS seller
            FROM resale_sales GROUP BY order_id
        ) r ON r.order_id=o.id
        WHERE o.status IN ('delivered','completed') AND o.payment_status='paid'
          AND ((o.revenue_at>=? AND o.revenue_at<?) OR (o.revenue_at IS NULL AND o.created_at>=? AND o.created_at<?))
        GROUP BY period");
    $range = [$from->format('Y-m-d'), $to->modify('+1 day')->format('Y-m-d')];
    $q->execute([...$range, ...$range]);
    $data = $q->fetchAll(PDO::FETCH_UNIQUE);
    $rows = [];
    for ($date = $from; $date <= $to; $date = $date->modify($step)) {
        $period = $date->format($phpFormat);
        $entry = $data[$period] ?? [];
        $collected = (float)($entry['collected'] ?? 0);
        $seller = (float)($entry['seller'] ?? 0);
        $shipping=(float)($entry['shipping']??0);
        $rows[] = [$period, (int)($entry['orders'] ?? 0), $collected, (float)($entry['commission'] ?? 0), $seller, $collected - $seller - $shipping, $shipping];
    }
    return $rows;
}
