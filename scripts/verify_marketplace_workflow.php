<?php
// Exercises the real listing -> edit -> moderation -> checkout services offline.
// SQLite omits row locks; concurrency still needs MySQL integration verification.
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once __DIR__.'/../config/app.php';
ini_set('session.save_path',sys_get_temp_dir());
require_once __DIR__.'/../includes/functions.php';
require_once __DIR__.'/../includes/resale_service.php';
require_once __DIR__.'/../includes/checkout_service.php';
final class WorkflowFixture extends PDO {
    public function prepare(string $query,array $options=[]): PDOStatement|false {
        return parent::prepare(str_replace([' FOR UPDATE',' <=> '],['',' IS '],$query),$options);
    }
}
$checks=0;
function workflow_check(bool $value,string $label): void {
    global $checks;if(!$value)throw new LogicException('FAIL '.$label);$checks++;echo 'PASS '.$label.PHP_EOL;
}
function workflow_rejects(callable $action): bool {
    try{$action();return false;}catch(RuntimeException $e){return !($e instanceof PDOException);}
}
$pdo=new WorkflowFixture('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$pdo->exec("CREATE TABLE users(id INT,username TEXT,display_name TEXT,email TEXT,phone TEXT,role TEXT,birth_date TEXT);
CREATE TABLE categories(id INT,name TEXT);
CREATE TABLE products(id INTEGER PRIMARY KEY,name TEXT,description TEXT,price INT,image TEXT,category_id INT,stock INT,discount INT DEFAULT 0);
CREATE TABLE product_variants(id INT,product_id INT,stock INT,color TEXT,capacity TEXT,price_add INT,image TEXT);
CREATE TABLE resale_listings(id INTEGER PRIMARY KEY,seller_id INT,product_id INT,category_id INT,title TEXT,description TEXT,price INT,image TEXT,
    state TEXT,max_commission_percent NUMERIC,commission_percent NUMERIC,review_note TEXT,item_condition TEXT,pickup_area TEXT,
    weight_grams INT,length_cm INT,width_cm INT,height_cm INT,policy_version TEXT,quantity_total INT DEFAULT 1,fulfillment_mode TEXT DEFAULT 'both');
CREATE TABLE resale_sales(listing_id INT,order_id INT,net_amount INT,commission_amount INT,seller_amount INT,quantity INT DEFAULT 1);
CREATE TABLE orders(id INT,status TEXT);
INSERT INTO users VALUES(1,'seller','Người bán thử','seller@example.test','0900000001','seller',NULL),
    (2,'buyer','Người mua thử','buyer@example.test','0900000002','customer',NULL);
INSERT INTO categories VALUES(1,'Đồ gia dụng');
INSERT INTO products VALUES(33,'Tên cũ','Mô tả cũ',100000,'fixture.jpg',1,1,20);
INSERT INTO resale_listings(id,seller_id,product_id,category_id,title,description,price,image,state,max_commission_percent,commission_percent,review_note,item_condition,pickup_area,weight_grams,length_cm,width_cm,height_cm,policy_version) VALUES(5,1,33,1,'Tên cũ','Mô tả cũ',100000,'fixture.jpg','approved',10,10,NULL,'good','TP HCM',1000,10,10,10,'legacy');");
$details=['title'=>'Tủ lạnh đã cập nhật','description'=>'Tủ lạnh vẫn hoạt động, có vết xước nhỏ ở cánh cửa.',
    'price'=>'120000','category_id'=>'1','max_commission_percent'=>'8','item_condition'=>'good',
    'pickup_area'=>'Phường Bến Thành, TP HCM','weight_grams'=>'60000','length_cm'=>'50','width_cm'=>'50','height_cm'=>'100','accept_policy'=>'1'];
workflow_check(workflow_rejects(fn()=>marketplace_package_fee($pdo->query('SELECT * FROM resale_listings WHERE id=5')->fetch())),'Legacy listings do not quote shipping from invented package defaults');
resale_edit($pdo,1,5,$details);
$listing=$pdo->query('SELECT * FROM resale_listings WHERE id=5')->fetch();
workflow_check($listing['state']==='pending' && $listing['policy_version']==='2026-11-20' && (int)$listing['price']===120000,'Seller updates an existing listing and submits it for moderation');
workflow_check($listing['image']==='fixture.jpg' && $listing['commission_percent']===null,'Keeping the old photo needs no upload; commission needs fresh approval');
workflow_check((int)$pdo->query('SELECT stock FROM products WHERE id=33')->fetchColumn()===0,'Pending edits temporarily hide the old product');
$_SESSION=['user_id'=>2];
workflow_check(workflow_rejects(fn()=>checkout_items($pdo,[['product_id'=>33,'qty'=>1]])),'A pending revision cannot be purchased');
workflow_check(workflow_rejects(fn()=>resale_review($pdo,5,true,'9','')) && !$pdo->inTransaction(),'Moderation cannot exceed the seller’s newly accepted commission');
resale_review($pdo,5,true,'5','Thông tin đã rõ');
$listing=$pdo->query('SELECT * FROM resale_listings WHERE id=5')->fetch();$product=$pdo->query('SELECT * FROM products WHERE id=33')->fetch();
workflow_check($listing['state']==='approved' && (int)$listing['product_id']===33 && (int)$pdo->query('SELECT COUNT(*) FROM products')->fetchColumn()===1,'Reapproval preserves the product ID without duplicate products');
workflow_check((int)$product['price']===120000 && (int)$product['stock']===1 && (int)$product['discount']===0,'Approved details and price are republished with one available item');
$items=checkout_items($pdo,[['product_id'=>33,'variant_id'=>0,'qty'=>1]]);
workflow_check($items[0]['price']===120000 && $items[0]['variant_id']===null,'Buyer purchases the approved item without selecting a variant');
$pdo->exec('UPDATE products SET price=999,discount=99 WHERE id=33');
workflow_check(checkout_items($pdo,[['product_id'=>33,'qty'=>1]])[0]['price']===120000,'Listing price stays authoritative if the mirrored catalog price changes');
workflow_check(workflow_rejects(fn()=>marketplace_shipping_quote($pdo,$items)) && marketplace_shipping_quote($pdo,$items,'pickup')['fee']===0,'Heavy furniture and appliances remain purchasable through free direct pickup');
workflow_check(workflow_rejects(fn()=>resale_edit($pdo,2,5,$details)),'Another customer cannot edit the seller’s listing');
$details['weight_grams']='1000';$details['length_cm']=$details['width_cm']=$details['height_cm']='10';
resale_edit($pdo,1,5,$details);resale_review($pdo,5,true,'5','');
$items=checkout_items($pdo,[['product_id'=>33,'qty'=>1]]);
workflow_check(marketplace_shipping_quote($pdo,$items)['fee']===marketplace_shipping_policy()['base'],'A confirmed small package receives the disclosed delivery quote');
$pdo->exec("INSERT INTO orders VALUES(10,'pending');INSERT INTO resale_sales(listing_id,order_id,net_amount,commission_amount,seller_amount) VALUES(5,10,120000,6000,114000);UPDATE products SET stock=0 WHERE id=33");
workflow_check(workflow_rejects(fn()=>resale_edit($pdo,1,5,array_replace($details,['price'=>'90000']))) && !$pdo->inTransaction(),'A reserved item cannot be edited or repriced');
workflow_check((int)$pdo->query('SELECT price FROM resale_listings WHERE id=5')->fetchColumn()===120000,'Rejected changes preserve the agreed price');
$pdo->exec("UPDATE orders SET status='cancelled';UPDATE products SET stock=1 WHERE id=33");
resale_edit($pdo,1,5,$details);resale_review($pdo,5,false,'','Cần ảnh rõ hơn');
workflow_check($pdo->query('SELECT state FROM resale_listings WHERE id=5')->fetchColumn()==='rejected' && (int)$pdo->query('SELECT stock FROM products WHERE id=33')->fetchColumn()===0,'Rejected revisions remain unavailable and retain their identity');
resale_edit($pdo,1,5,$details);resale_review($pdo,5,true,'5','');
workflow_check((int)$pdo->query('SELECT COUNT(*) FROM products')->fetchColumn()===1,'Seller can correct a rejected revision and obtain approval again');
$pdo->exec("INSERT INTO resale_listings SELECT 6,seller_id,NULL,category_id,title,description,price,image,'pending',max_commission_percent,NULL,NULL,item_condition,pickup_area,weight_grams,length_cm,width_cm,height_cm,policy_version,quantity_total,fulfillment_mode FROM resale_listings WHERE id=5");
resale_review($pdo,6,true,'5','');
$newProduct=(int)$pdo->query('SELECT product_id FROM resale_listings WHERE id=6')->fetchColumn();
workflow_check($newProduct!==33 && checkout_items($pdo,[['product_id'=>$newProduct,'qty'=>1]])[0]['price']===120000,'First approval publishes a new listing that a different customer can buy');
for($id=100;$id<110;$id++) $pdo->exec("INSERT INTO resale_listings SELECT $id,seller_id,NULL,category_id,title,description,price,image,'pending',max_commission_percent,NULL,NULL,item_condition,pickup_area,weight_grams,length_cm,width_cm,height_cm,policy_version,quantity_total,fulfillment_mode FROM resale_listings WHERE id=5");
workflow_check(workflow_rejects(fn()=>resale_edit($pdo,1,5,$details)) && (int)$pdo->query('SELECT stock FROM products WHERE id=33')->fetchColumn()===1,'Resubmission respects the pending-listing limit without hiding the current item');
$pdo->exec('DELETE FROM resale_listings WHERE id>=100');
resale_edit($pdo,1,5,$details);
workflow_check(workflow_rejects(fn()=>resale_withdraw($pdo,5,2)),'Customers cannot withdraw someone else’s pending revision');
resale_withdraw($pdo,5,1);
workflow_check($pdo->query('SELECT state FROM resale_listings WHERE id=5')->fetchColumn()==='withdrawn' && (int)$pdo->query('SELECT stock FROM products WHERE id=33')->fetchColumn()===0,'Seller can withdraw an edited listing while it awaits moderation');

// Render the integrated birthday panel with real queries against isolated fixtures.
$pdo->sqliteCreateFunction('CONCAT',static fn(...$parts)=>in_array(null,$parts,true)?null:implode('',$parts));
$pdo->sqliteCreateFunction('DATE_FORMAT',static fn($date,$format)=>$date===null?null:(new DateTimeImmutable($date))->format(strtr($format,['%m'=>'m','%d'=>'d'])));
$pdo->sqliteCreateFunction('SUBSTRING',static fn($text,$start,$length=null)=>$text===null?null:mb_substr($text,$start-1,$length));
$today=new DateTimeImmutable();$soon=$today->modify('+5 days');
$q=$pdo->prepare('UPDATE users SET birth_date=? WHERE id=?');$q->execute([$today->format('2000-m-d'),1]);$q->execute([$soon->format('2000-m-d'),2]);
$pdo->exec("INSERT INTO users VALUES(3,'missing','Chưa có sinh nhật','missing@example.test','','customer',NULL)");
$_GET=['birthday_view'=>'today'];ob_start();require __DIR__.'/../admin/includes/voucher_birthdays.php';$html=ob_get_clean();
workflow_check(str_contains($html,'Người bán thử') && !str_contains($html,'Người mua thử') && str_contains($html,'name="tab" value="birthday"'),'Birthday today filters inside Voucher and preserves its tab on submit');
$_GET=['birthday_view'=>'upcoming'];ob_start();require __DIR__.'/../admin/includes/voucher_birthdays.php';$html=ob_get_clean();
workflow_check(str_contains($html,'Người bán thử') && str_contains($html,'Người mua thử'),'Integrated panel finds upcoming birthdays across month and year boundaries');
$_GET=['birthday_view'=>'missing'];ob_start();require __DIR__.'/../admin/includes/voucher_birthdays.php';$html=ob_get_clean();
workflow_check(str_contains($html,'Chưa có sinh nhật') && !str_contains($html,'Người bán thử'),'Integrated panel identifies customers missing birth dates');
session_write_close();
echo "Completed $checks workflow checks; no live accounts, listings or orders changed.".PHP_EOL;
