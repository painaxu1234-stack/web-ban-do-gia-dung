<?php
require_once __DIR__.'/revenue_service.php';
require_once __DIR__.'/order_service.php';
function dashboard_data(PDO $pdo,int $days=30,?DateTimeImmutable $today=null): array {
    if(!in_array($days,[7,30,90],true)) throw new InvalidArgumentException('Khoảng thống kê không hợp lệ.');
    $today=($today??new DateTimeImmutable('today'))->setTime(0,0);$from=$today->modify('-'.($days-1).' days');$until=$today->modify('+1 day');
    $series=revenue_report($pdo,'day',$from,$today);
    $previous=revenue_report($pdo,'day',$from->modify('-'.$days.' days'),$from->modify('-1 day'));
    $counts=$pdo->query("SELECT
        (SELECT COUNT(*) FROM users WHERE role<>'admin') AS customers,
        (SELECT COUNT(*) FROM products p WHERE NOT EXISTS(SELECT 1 FROM resale_listings l WHERE l.product_id=p.id)) AS products,
        (SELECT COUNT(*) FROM products p WHERE stock BETWEEN 1 AND 10 AND NOT EXISTS(SELECT 1 FROM resale_listings l WHERE l.product_id=p.id)) AS low_stock,
        (SELECT COUNT(*) FROM products p WHERE stock=0 AND NOT EXISTS(SELECT 1 FROM resale_listings l WHERE l.product_id=p.id)) AS out_stock,
        (SELECT COUNT(*) FROM orders WHERE status='pending') AS pending_orders,
        (SELECT COUNT(*) FROM resale_listings WHERE state='pending') AS pending_listings,
        (SELECT COUNT(*) FROM support_requests WHERE answered_at IS NULL) AS pending_support")->fetch();
    $states=array_fill_keys(['pending','processing','shipping','delivered','completed','cancelled'],0);
    $q=$pdo->prepare('SELECT status,COUNT(*) AS n FROM orders WHERE created_at>=? AND created_at<? GROUP BY status');$q->execute([$from->format('Y-m-d'),$until->format('Y-m-d')]);
    foreach($q as $row) if(isset($states[$row['status']])) $states[$row['status']]=(int)$row['n'];
    $q=$pdo->prepare("SELECT oi.product_id,COALESCE(MAX(p.name),MIN(NULLIF(oi.product_name,'')),'Sản phẩm đã gỡ') AS name,SUM(oi.quantity) AS quantity
        FROM order_items oi JOIN orders o ON o.id=oi.order_id LEFT JOIN products p ON p.id=oi.product_id
        WHERE o.status IN ('delivered','completed') AND o.payment_status='paid'
          AND COALESCE(o.revenue_at,o.created_at)>=? AND COALESCE(o.revenue_at,o.created_at)<?
          AND NOT EXISTS(SELECT 1 FROM resale_listings l WHERE l.product_id=oi.product_id)
        GROUP BY oi.product_id ORDER BY quantity DESC,oi.product_id LIMIT 5");
    $q->execute([$from->format('Y-m-d'),$until->format('Y-m-d')]);$top=$q->fetchAll();
    $recent=$pdo->query('SELECT id,order_code,fullname,created_at,status,payment_status,COALESCE(NULLIF(final_amount,0),total,0) AS amount FROM orders ORDER BY created_at DESC,id DESC LIMIT 6')->fetchAll();
    $net=array_sum(array_column($series,5));$lastNet=array_sum(array_column($previous,5));$chat=0;
    try{$chat=(int)$pdo->query("SELECT COUNT(*) FROM chat_conversations WHERE state='waiting' AND deleted_at IS NULL")->fetchColumn();}catch(PDOException $e){}
    return ['from'=>$from,'to'=>$today,'days'=>$days,'counts'=>array_map('intval',$counts),'states'=>$states,'series'=>$series,
        'revenue'=>$net,'collected'=>array_sum(array_column($series,2)),'seller'=>array_sum(array_column($series,4)),
        'shipping'=>array_sum(array_column($series,6)),'commission'=>array_sum(array_column($series,3)),
        'recognized_orders'=>array_sum(array_column($series,1)),'orders'=>array_sum($states),'previous_revenue'=>$lastNet,
        'growth'=>$lastNet>0?round(($net-$lastNet)/$lastNet*100,1):null,'recent'=>$recent,'top'=>$top,'waiting_chats'=>$chat];
}
function dashboard_money(float $value): string {return number_format($value,0,',','.').' đ';}
function dashboard_axis(float $value): string {
    if(abs($value)>=1000000) return str_replace('.',',',(string)round($value/1000000,1)).' tr';
    if(abs($value)>=1000) return str_replace('.',',',(string)round($value/1000,1)).' nghìn';
    return number_format($value,0,',','.');
}
