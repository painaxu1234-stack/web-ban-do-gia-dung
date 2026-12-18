<?php
// Runs real services against isolated SQLite records. Does not connect to the shop DB.
// FOR UPDATE is removed for SQLite; database locking still needs MySQL verification.
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once __DIR__.'/../config/app.php';
require_once __DIR__.'/../includes/product_admin.php';
require_once __DIR__.'/../includes/admin_catalog.php';
require_once __DIR__.'/../includes/admin_users.php';
require_once __DIR__.'/../includes/dashboard_service.php';
require_once __DIR__.'/../includes/cart_service.php';
require_once __DIR__.'/../includes/shipment.php';
final class OperationsFixture extends PDO {
    public function prepare(string $query,array $options=[]): PDOStatement|false {return parent::prepare(str_replace([' FOR UPDATE',' <=> '],['',' IS '],$query),$options);}
    public function query(string $query,?int $fetchMode=null,...$fetchModeArgs): PDOStatement|false {return $fetchMode===null?parent::query(str_replace(' FOR UPDATE','',$query)):parent::query(str_replace(' FOR UPDATE','',$query),$fetchMode,...$fetchModeArgs);}
}
$pdo=new OperationsFixture('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$pdo->sqliteCreateFunction('NOW',fn()=>'2026-11-20 12:00:00',0);
$pdo->sqliteCreateFunction('DATE_FORMAT',fn($date,$format)=>(new DateTimeImmutable($date))->format(strtr($format,['%Y'=>'Y','%m'=>'m','%d'=>'d'])),2);
$pdo->exec("CREATE TABLE users(id INTEGER PRIMARY KEY,role TEXT,username TEXT,display_name TEXT,email TEXT,phone TEXT,birth_date TEXT);
CREATE TABLE categories(id INTEGER PRIMARY KEY,name TEXT,parent_id INT DEFAULT 0);
CREATE TABLE brands(id INTEGER PRIMARY KEY,name TEXT);
CREATE TABLE products(id INTEGER PRIMARY KEY,name TEXT,description TEXT,price NUMERIC,discount NUMERIC,image TEXT,images TEXT,
 category_id INT,brand_id INT,featured INT,bestseller INT,flash_sale_end TEXT,stock INT);
CREATE TABLE product_variants(id INTEGER PRIMARY KEY,product_id INT,sku TEXT,color TEXT,capacity TEXT,price_add NUMERIC,stock INT,image TEXT);
CREATE TABLE resale_listings(id INTEGER PRIMARY KEY,seller_id INT,product_id INT,category_id INT,state TEXT,price INT,quantity_total INT DEFAULT 1,fulfillment_mode TEXT DEFAULT 'both');
CREATE TABLE orders(id INTEGER PRIMARY KEY,user_id INT,order_code TEXT,fullname TEXT,created_at TEXT,status TEXT,payment_method TEXT,payment_status TEXT,
 final_amount INT,total INT,inventory_restored INT DEFAULT 0,cancel_reason TEXT,revenue_at TEXT,carrier TEXT,tracking_number TEXT);
CREATE TABLE order_items(id INTEGER PRIMARY KEY,order_id INT,product_id INT,variant_id INT,quantity INT,price INT,product_name TEXT,variant_name TEXT,fulfillment_method TEXT,fulfillment_area TEXT);
CREATE TABLE resale_sales(order_id INT,listing_id INT,commission_amount INT,seller_amount INT,quantity INT DEFAULT 1);
CREATE TABLE support_requests(id INT,answered_at TEXT);
CREATE TABLE product_reviews(id INT,user_id INT);
CREATE TABLE chat_conversations(id INT,user_id INT,state TEXT,deleted_at TEXT);
CREATE TABLE chat_messages(id INT,conversation_id INT);
CREATE TABLE marketplace_threads(id INT,buyer_id INT,seller_id INT);
CREATE TABLE seller_bank_accounts(user_id INT);
CREATE TABLE cart(id INTEGER PRIMARY KEY,user_id INT,product_id INT,variant_id INT,quantity INT);
INSERT INTO users(id,role) VALUES(1,'admin'),(2,'admin'),(3,'customer'),(4,'seller'),(5,'customer');
INSERT INTO categories VALUES(1,'Gia dụng',0);INSERT INTO brands VALUES(1,'Thương hiệu thử');");
$pdo->exec('ALTER TABLE orders ADD COLUMN shipping_fee INT DEFAULT 0');
$checks=0;
function op_check(bool $condition,string $message): void {global $checks;if(!$condition)throw new LogicException('FAIL '.$message);$checks++;echo 'PASS '.$message.PHP_EOL;}
function op_reject(callable $fn): bool {try{$fn();return false;}catch(RuntimeException|InvalidArgumentException $e){if($e instanceof PDOException)throw $e;return true;}}
function op_row(string $table,int $id): array {global $pdo;$q=$pdo->prepare("SELECT * FROM $table WHERE id=?");$q->execute([$id]);return $q->fetch()?:[];}
function op_order(int $id,string $state='pending',string $method='cod',string $payment='pending'): void {
 global $pdo;$pdo->prepare('INSERT INTO orders(id,user_id,order_code,fullname,created_at,status,payment_method,payment_status,final_amount,total) VALUES (?,3,?,?,?,?,?,?,?,?)')->execute([$id,'QA'.$id,'Khách thử','2026-11-20 10:00:00',$state,$method,$payment,100000,100000]);
}
$input=['name'=>'Nồi cơm thử','description'=>'Mô tả thử','price'=>'100000','discount'=>'10','category_id'=>'1','brand_id'=>'1','stock'=>'12'];
$pid=admin_save_product($pdo,0,$input,[]);
op_check((int)op_row('products',$pid)['stock']===12,'Create a simple product with usable stock');
admin_save_product($pdo,$pid,array_replace($input,['stock'=>'8','images_json'=>'[]']),[]);
op_check((int)op_row('products',$pid)['stock']===8,'Update simple stock without losing the product');
foreach([['price'=>'-1'],['price'=>'INF'],['discount'=>'100'],['category_id'=>'999'],['stock'=>'-1'],['flash_sale_end'=>'2026-02-30T12:00']] as $bad){op_check(op_reject(fn()=>admin_save_product($pdo,$pid,array_replace($input,$bad),[]))&&!$pdo->inTransaction(),'Reject invalid product input '.json_encode($bad));}
$pdo->exec("UPDATE products SET images='[\"gallery_existing.jpg\"]' WHERE id=$pid");
admin_save_product($pdo,$pid,array_replace($input,['images_json'=>'["gallery_existing.jpg"]']),[]);
op_check(json_decode(op_row('products',$pid)['images'],true)===['gallery_existing.jpg'],'Keep existing gallery filenames when editing');
op_check(op_reject(fn()=>admin_save_product($pdo,$pid,array_replace($input,['images_json'=>'["other_product.jpg"]']),[])),'Reject gallery images borrowed from other products');
$variantInput=array_replace($input,['name'=>'Nồi nhiều màu','v_color'=>['Đen','Trắng'],'v_capacity'=>['1 L','2 L'],'v_stock'=>['2','3'],'v_price_add'=>['0','20000'],'v_sku'=>['QA-BLACK','QA-WHITE']]);
$vp=admin_save_product($pdo,0,$variantInput,[]);$variants=$pdo->query("SELECT * FROM product_variants WHERE product_id=$vp ORDER BY id")->fetchAll();$v1=$variants[0]['id'];$v2=$variants[1]['id'];
op_check((int)op_row('products',$vp)['stock']===5&&count($variants)===2,'Variant stock is summed at product level');
op_check(op_reject(fn()=>admin_save_product($pdo,0,$variantInput,[])),'Duplicate SKU rolls back the new product');
$_SESSION=['user_id'=>3];
$items=checkout_items($pdo,[['product_id'=>$vp,'variant_id'=>$v2,'qty'=>2]]);
op_check($items[0]['price']===110000&&$items[0]['image']==='no-image.jpg','Checkout applies discount, variant surcharge and image fallback');
op_check(op_reject(fn()=>checkout_items($pdo,[['product_id'=>$vp,'qty'=>1]])),'Products with variants require a valid selection');
op_check(op_reject(fn()=>checkout_items($pdo,[['product_id'=>$pid,'variant_id'=>$v1,'qty'=>1]])),'A variant cannot be bought under another product');
op_check(op_reject(fn()=>checkout_items($pdo,[['product_id'=>$vp,'variant_id'=>'1abc','qty'=>1]])),'Malformed variant IDs are rejected');
op_check(op_reject(fn()=>checkout_items($pdo,[['product_id'=>$vp,'variant_id'=>$v2,'qty'=>2],['product_id'=>$vp,'variant_id'=>$v2,'qty'=>2]])),'Repeated cart lines cannot exceed variant stock');
$pdo->exec("UPDATE products SET stock=4 WHERE id=$vp");
op_check(op_reject(fn()=>checkout_items($pdo,[['product_id'=>$vp,'variant_id'=>$v1,'qty'=>2],['product_id'=>$vp,'variant_id'=>$v2,'qty'=>3]])),'Different variants cannot exceed total product stock');
$pdo->exec("UPDATE products SET stock=5 WHERE id=$vp");
op_order(1);$pdo->exec("INSERT INTO order_items(order_id,product_id,variant_id,quantity,price,product_name) VALUES(1,$vp,$v1,1,90000,'Tên lúc mua')");
$edit=array_replace($variantInput,['v_id'=>[$v2],'v_color'=>['Trắng'],'v_capacity'=>['2 L'],'v_stock'=>['3'],'v_price_add'=>['20000'],'v_sku'=>['QA-WHITE']]);
op_check(op_reject(fn()=>admin_save_product($pdo,$vp,$edit,[]))&&(int)op_row('products',$vp)['stock']===5,'Cannot retire a variant while an active order needs it');
op_check(op_reject(fn()=>admin_save_product($pdo,$vp,$input,[])),'Cannot accidentally erase every variant');
op_check(op_reject(fn()=>order_change_status($pdo,1,'completed')),'Orders cannot skip processing and delivery');
op_check(op_reject(fn()=>order_change_status($pdo,1,'cancelled',4)),'Customers cannot cancel other accounts’ orders');
$before=(int)op_row('products',$vp)['stock'];order_change_status($pdo,1,'cancelled',3,'Thử hủy');
op_check((int)op_row('products',$vp)['stock']===$before+1&&(int)op_row('product_variants',$v1)['stock']===3,'Cancellation returns product and variant stock together');
order_change_status($pdo,1,'cancelled');
op_check((int)op_row('products',$vp)['stock']===$before+1&&(int)op_row('orders',1)['inventory_restored']===1,'Repeated cancellation never restores stock twice');
op_check(op_reject(fn()=>order_change_status($pdo,1,'processing')),'Cancelled orders cannot be reopened');
admin_save_product($pdo,$vp,$edit,[]);
op_check((int)op_row('product_variants',$v1)['stock']===0&&(int)op_row('products',$vp)['stock']===3,'Omitted variants retain historical IDs but stop selling');
op_order(2);order_change_status($pdo,2,'processing');order_change_status($pdo,2,'shipping');
op_check(op_reject(fn()=>order_change_status($pdo,2,'cancelled',3)),'Customers cannot cancel an order already being delivered');
order_change_status($pdo,2,'delivered');
op_check(op_reject(fn()=>order_change_status($pdo,2,'completed')),'COD must be collected before completion');
order_change_status($pdo,2,'completed',null,'',true);
op_check(op_row('orders',2)['payment_status']==='paid'&&op_row('orders',2)['revenue_at']==='2026-11-20 12:00:00','COD completion records collection and revenue recognition');
op_order(3,'pending','bank_transfer');
op_check(op_reject(fn()=>order_change_status($pdo,3,'processing')),'Unpaid transfers cannot enter fulfillment');
order_change_status($pdo,3,'processing',null,'',false,true);
op_check(op_row('orders',3)['payment_status']==='paid','Confirmed bank transfer enters processing');
op_order(4,'pending','vnpay');
op_check(op_reject(fn()=>order_change_status($pdo,4,'processing',null,'',false,true))&&op_row('orders',4)['payment_status']==='pending','Manual transfer confirmation cannot impersonate a VNPAY payment');
op_order(5,'delivered','cod','refunded');
op_check(op_reject(fn()=>order_change_status($pdo,5,'completed',null,'',true)),'Refunded COD cannot be collected again');
shipment_save($pdo,2,'ghn','QA-12345');
op_check(op_row('orders',2)['tracking_number']==='QA-12345','Admin saves carrier and tracking together');
op_check(op_reject(fn()=>shipment_save($pdo,1,'ghn','QA-12345')),'Cancelled orders reject shipment updates');
op_check(op_reject(fn()=>shipment_save($pdo,2,'ghn','')),'Partial carrier details are rejected');
admin_catalog_save($pdo,'categories',0,'Danh mục mới');$category=(int)$pdo->lastInsertId();
op_check(op_row('categories',$category)['name']==='Danh mục mới','Create a category');
op_check(op_reject(fn()=>admin_catalog_save($pdo,'categories',0,'Danh mục mới')),'Duplicate category names are rejected');
op_check(op_reject(fn()=>admin_catalog_delete($pdo,'categories',1)),'Used categories cannot be deleted');
$pdo->exec("INSERT INTO categories(name,parent_id) VALUES('Danh mục con',$category)");
op_check(op_reject(fn()=>admin_catalog_delete($pdo,'categories',$category)),'Parent categories cannot lose their children');
admin_catalog_save($pdo,'brands',0,'Hãng mới');$brand=(int)$pdo->lastInsertId();admin_catalog_delete($pdo,'brands',$brand);
op_check(!op_row('brands',$brand),'Unused brands can be deleted');
op_check(op_reject(fn()=>admin_catalog_save($pdo,'brands',999,'Không có')),'Editing a missing catalog entry fails visibly');
op_check(op_reject(fn()=>admin_user_role($pdo,2,2,'customer')),'Admin cannot demote the current account');
op_check(op_reject(fn()=>admin_user_role($pdo,2,1,'customer')),'Default administrator remains protected');
op_check(op_reject(fn()=>admin_user_role($pdo,3,4,'admin')),'Customers cannot grant administrator privileges');
admin_user_role($pdo,1,4,'seller');
op_check(op_row('users',4)['role']==='seller','Authorized role updates succeed');
op_check(op_reject(fn()=>admin_user_delete($pdo,1,3)),'Deleting customers with orders is blocked');
op_check(op_reject(fn()=>admin_user_delete($pdo,2,2)),'Current administrator cannot be deleted');
admin_user_delete($pdo,1,5);op_check(!op_row('users',5),'An unused customer account can be deleted');
$pdo->exec("INSERT INTO products(id,name,stock,price,discount,image) VALUES(99,'Đồ chợ',1,200000,0,'resale.jpg');INSERT INTO resale_listings(id,seller_id,product_id,category_id,state,price) VALUES(1,4,99,1,'approved',200000)");
$_SESSION=['user_id'=>0];$merged=cart_for_login($pdo,4,[['product_id'=>99,'qty'=>1]]);
op_check(!$merged,'Login removes the seller’s own item from a guest cart');
$pdo->exec("INSERT INTO cart(user_id,product_id,quantity) VALUES(3,$pid,1)");
$merged=cart_for_login($pdo,3,[['product_id'=>$pid,'qty'=>2]]);
op_check($merged[$pid.'_0']['qty']===3,'Guest cart merges quantities with the saved customer cart');
cart_sync($pdo,3,$merged);
op_check((int)$pdo->query('SELECT quantity FROM cart WHERE user_id=3')->fetchColumn()===3,'The merged cart is persisted for that customer');
$pdo->exec("UPDATE orders SET status='cancelled' WHERE id<>2;INSERT INTO orders(id,user_id,created_at,status,payment_status,payment_method,final_amount,total,revenue_at) VALUES(10,3,'2026-09-01','completed','paid','cod',200000,200000,'2026-11-19');INSERT INTO resale_sales(order_id,listing_id,commission_amount,seller_amount) VALUES(10,1,10000,190000);INSERT INTO order_items(order_id,product_id,quantity,product_name) VALUES(2,$pid,2,'Tên mua'),(10,99,1,'Đồ chợ');INSERT INTO support_requests VALUES(1,NULL),(2,'2026-11-20');INSERT INTO chat_conversations(id,state) VALUES(1,'waiting'),(2,'closed');");
$dash=dashboard_data($pdo,7,new DateTimeImmutable('2026-11-20'));
op_check($dash['counts']['customers']===2&&$dash['counts']['products']===2,'Dashboard excludes admins and market listings from shop totals');
op_check($dash['revenue']===110000.0&&$dash['seller']===190000.0&&$dash['recognized_orders']===2,'Dashboard net revenue agrees with the accounting report');
op_check($dash['orders']===5&&count($dash['series'])===7,'New-order count and recognized revenue use their respective dates');
op_check(count($dash['top'])===1&&(int)$dash['top'][0]['quantity']===2,'Bestsellers exclude market items and uncollected orders');
op_check($dash['counts']['pending_support']===1&&$dash['waiting_chats']===1,'Dashboard action counts match actual outstanding work');
op_check(op_reject(fn()=>dashboard_data($pdo,14)),'Dashboard rejects unsupported reporting windows');
op_check(order_shipping_label(['shipping_method'=>'delivery','shipping_fee'=>30000])==='Phí vận chuyển: 30.000 đ','Order history displays actual shipping fees');
op_check(str_contains(order_shipping_label(['shipping_method'=>'pickup']),'Nhận trực tiếp'),'Pickup orders are distinguished from free delivery');
$pdo->exec('DELETE FROM orders;DELETE FROM order_items;DELETE FROM resale_sales');$empty=dashboard_data($pdo,30,new DateTimeImmutable('2026-11-20'));
op_check($empty['revenue']===0.0&&$empty['orders']===0&&count($empty['series'])===30&&$empty['growth']===null,'Empty dashboards render consistent zero totals');
echo 'Completed '.$checks.' operations checks; no live data changed.'.PHP_EOL;
