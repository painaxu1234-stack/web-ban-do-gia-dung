<?php
// Uses isolated records and real checkout/accounting services. No network or live data.
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once __DIR__.'/../config/app.php';
require_once __DIR__.'/../includes/checkout_service.php';
require_once __DIR__.'/../includes/resale_service.php';
require_once __DIR__.'/../includes/revenue_service.php';
final class MoneyFixture extends PDO {
    public function prepare(string $query,array $options=[]): PDOStatement|false{return parent::prepare(str_replace(' FOR UPDATE','',$query),$options);}
}
$pdo=new MoneyFixture('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$pdo->sqliteCreateFunction('NOW',fn()=>'2026-11-21 09:00:00');
$pdo->sqliteCreateFunction('DATE_FORMAT',fn($d,$f)=>(new DateTimeImmutable($d))->format(strtr($f,['%Y'=>'Y','%m'=>'m','%d'=>'d'])));
$pdo->exec("CREATE TABLE products(id INT,name TEXT,price INT,discount INT,stock INT,image TEXT);
CREATE TABLE product_variants(id INT,product_id INT);
CREATE TABLE resale_listings(id INT,seller_id INT,product_id INT,title TEXT,price INT,commission_percent NUMERIC,state TEXT,
 policy_version TEXT,weight_grams INT,length_cm INT,width_cm INT,height_cm INT,pickup_area TEXT,quantity_total INT DEFAULT 1,fulfillment_mode TEXT DEFAULT 'both');
CREATE TABLE orders(id INTEGER PRIMARY KEY,status TEXT,payment_status TEXT,created_at TEXT,revenue_at TEXT,final_amount INT,total INT,shipping_fee INT);
CREATE TABLE seller_payout_requests(sale_id INT PRIMARY KEY);
CREATE TABLE resale_sales(id INTEGER PRIMARY KEY,listing_id INT,order_id INT,net_amount INT,commission_amount INT,seller_amount INT,paid_out_at TEXT,payout_reference TEXT,quantity INT DEFAULT 1);
INSERT INTO products VALUES(1,'Ấm siêu tốc của shop',100000,0,20,'fixture.jpg'),(2,'Máy xay đã dùng',500000,0,1,'fixture.jpg'),(3,'Đồ chợ thứ hai',120001,0,1,'fixture.jpg');
INSERT INTO resale_listings(id,seller_id,product_id,title,price,commission_percent,state,policy_version,weight_grams,length_cm,width_cm,height_cm,pickup_area) VALUES(1,7,2,'Máy xay đã dùng',500000,10,'approved','2026-11-20',1000,10,10,10,'Khu vực thử'),
 (2,8,3,'Đồ chợ thứ hai',120001,12.50,'approved','2026-11-20',1000,10,10,10,'Khu vực thử');");
$checks=0;
function money_check(bool $ok,string $label): void{global $checks;if(!$ok)throw new LogicException('FAIL '.$label);$checks++;echo 'PASS '.$label.PHP_EOL;}
function money_rejects(callable $fn): bool{try{$fn();return false;}catch(RuntimeException $e){if($e instanceof PDOException)throw $e;return true;}}
function money_sale(int $id): array{global $pdo;$q=$pdo->prepare('SELECT * FROM resale_sales WHERE id=?');$q->execute([$id]);return $q->fetch();}
function money_report(): array{global $pdo;return revenue_report($pdo,'day',new DateTimeImmutable('2026-11-21'),new DateTimeImmutable('2026-11-21'))[0];}
$_SESSION=['user_id'=>9];
$mixed=checkout_items($pdo,[['product_id'=>1,'qty'=>2],['product_id'=>2,'qty'=>1]]);
money_check(checkout_subtotal($mixed)===700000&&checkout_voucher_base($mixed)===200000,'Mixed carts expose only shop products to vouchers');
$voucher=['discount_type'=>'fixed','discount_value'=>50000,'min_order'=>100000];$discount=checkout_discount($voucher,checkout_voucher_base($mixed));
$fee=marketplace_shipping_quote($pdo,$mixed)['fee'];$total=checkout_subtotal($mixed)-$discount+$fee;
money_check($fee===30000&&$total===680000,'Buyer total is items minus eligible discount plus quoted shipping');
$pdo->exec("INSERT INTO orders VALUES(1,'completed','paid','2026-11-21','2026-11-21',680000,680000,30000)");
resale_record_sales($pdo,1,9,$mixed);$sale=money_sale(1);
money_check((int)$sale['net_amount']===500000&&(int)$sale['commission_amount']===50000&&(int)$sale['seller_amount']===450000,'Seller keeps 450000 and shop earns 50000 on the agreed 500000 sale');
$report=money_report();
money_check($report===['2026-11-21',1,680000.0,50000.0,450000.0,200000.0,30000.0],'Report separates shop revenue, seller money and delivery collection');
money_check($report[2]===$report[4]+$report[5]+$report[6],'Every collected đồng belongs to exactly one financial bucket');
money_check($report[5]-$report[3]===150000.0,'Retail sales alone absorb the 50000 shop voucher');
$summary=resale_financial_summary($pdo);
money_check($summary===['earned'=>50000.0,'payable'=>450000.0,'ready'=>450000.0,'paid_out'=>0.0],'Completed paid orders become a seller payable, not shop revenue');
$pdo->exec('UPDATE resale_listings SET commission_percent=1,price=900000 WHERE id=1');
money_check((int)money_sale(1)['seller_amount']===450000,'Later listing changes never reprice an existing sale or payout');
$onlyMarket=checkout_items($pdo,[['product_id'=>2,'qty'=>1]]);
money_check(checkout_voucher_base($onlyMarket)===0&&money_rejects(fn()=>checkout_discount($voucher,checkout_voucher_base($onlyMarket))),'Market-only carts cannot spend a shop voucher');
$full=['discount_type'=>'percent','discount_value'=>100,'min_order'=>0];
money_check(checkout_discount($full,checkout_voucher_base($mixed))===200000,'A 100 percent shop promotion cannot give away seller-owned goods');
money_check(money_rejects(fn()=>checkout_discount(array_replace($voucher,['min_order'=>300000]),checkout_voucher_base($mixed))),'Voucher minimum uses only eligible shop goods');
money_check(money_rejects(fn()=>resale_record_payout($pdo,1,'OUT-001')),'A payout requires explicit confirmation of real money received and sent');
money_check(money_rejects(fn()=>resale_record_payout($pdo,1,'',true)),'A payout requires a transaction reference');
$pdo->exec("UPDATE orders SET status='delivered' WHERE id=1");
money_check(money_rejects(fn()=>resale_record_payout($pdo,1,'OUT-001',true))&&!$pdo->inTransaction(),'Delivered orders earn fees but cannot yet pay out');
$summary=resale_financial_summary($pdo);
money_check($summary['payable']===450000.0&&$summary['ready']===0.0,'Accrued and ready-to-pay seller money are distinct');
$pdo->exec("UPDATE orders SET status='completed',payment_status='pending' WHERE id=1");
money_check(money_rejects(fn()=>resale_record_payout($pdo,1,'OUT-001',true))&&money_report()[5]===0.0,'Uncollected orders generate neither recognized revenue nor a payout');
$pdo->exec("UPDATE orders SET status='cancelled',payment_status='paid' WHERE id=1");
money_check(money_rejects(fn()=>resale_record_payout($pdo,1,'OUT-001',true))&&resale_financial_summary($pdo)['payable']===0.0,'Cancelled orders do not owe the seller or earn selling fees');
$pdo->exec("UPDATE orders SET status='completed',payment_status='paid' WHERE id=1");
$pdo->exec('INSERT INTO seller_payout_requests VALUES(1)');
resale_record_payout($pdo,1,'OUT-001',true);$summary=resale_financial_summary($pdo);
money_check(money_sale(1)['payout_reference']==='OUT-001'&&$summary['payable']===0.0&&$summary['ready']===0.0&&$summary['paid_out']===450000.0,'Confirmed payout moves liability to the paid ledger');
money_check(money_report()===$report,'Paying a seller does not reduce shop revenue a second time');
money_check(money_rejects(fn()=>resale_record_payout($pdo,1,'OUT-002',true))&&money_sale(1)['payout_reference']==='OUT-001','A second payout cannot overwrite the original receipt');
$pdo->exec("INSERT INTO orders VALUES(2,'completed','paid','2026-11-21','2026-11-21',120001,120001,0)");
$second=checkout_items($pdo,[['product_id'=>3,'qty'=>1]]);resale_record_sales($pdo,2,9,$second);$sale=money_sale(2);
money_check((int)$sale['commission_amount']===15000&&(int)$sale['seller_amount']===105001,'Decimal commission rounds once and conserves every đồng');
money_check(marketplace_shipping_quote($pdo,$second,'pickup')['fee']===0,'Pickup contributes no delivery charge');
$pdo->exec("UPDATE resale_listings SET commission_percent=NULL WHERE id=2");
money_check(money_rejects(fn()=>resale_record_sales($pdo,2,9,$second)),'Unapproved commission cannot silently become zero');
money_check(money_rejects(fn()=>resale_record_payout($pdo,999,'OUT-999',true))&&!$pdo->inTransaction(),'Missing payout rolls back cleanly');
$marketVoucher=array_replace($voucher,['applies_to'=>'market','discount_value'=>50000]);
money_check(checkout_voucher_base($mixed,$marketVoucher)===500000&&checkout_discount($marketVoucher,checkout_voucher_base($mixed,$marketVoucher))===50000,'Market vouchers use only seller-owned goods as the eligible base');
money_check(checkout_voucher_base($mixed,['applies_to'=>'all'])===700000,'All-product vouchers include both shop and market goods');
money_check(money_rejects(fn()=>checkout_voucher_base($mixed,['applies_to'=>'forged'])),'Unknown coupon scopes are rejected');
$beforeReport=money_report();$pdo->exec("UPDATE resale_listings SET commission_percent=10 WHERE id=2;INSERT INTO orders VALUES(3,'completed','paid','2026-11-21','2026-11-21',20001,20001,0)");
resale_record_sales($pdo,3,9,$second);$report=money_report();
money_check((int)money_sale(3)['seller_amount']===108001&&$report[5]-$beforeReport[5]===-88000.0,'A large shop-funded market discount records a shop loss without reducing seller proceeds');
money_check($report[2]===$report[4]+$report[5]+$report[6],'Financial buckets still balance when market promotions exceed shop commission');
echo 'Completed '.$checks.' marketplace money checks; live data untouched.'.PHP_EOL;
