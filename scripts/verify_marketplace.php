<?php
// Offline SQLite fixtures only. Does not connect to the configured shop DB.
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once __DIR__.'/../config/app.php';
require_once __DIR__.'/../includes/checkout_service.php';
require_once __DIR__.'/../includes/resale_service.php';
require_once __DIR__.'/../includes/event_calendar.php';
require_once __DIR__.'/../includes/invoice_service.php';
require_once __DIR__.'/../includes/order_service.php';
$checks=0;
function expect(bool $value,string $label): void {global $checks;if(!$value)throw new LogicException('FAIL '.$label);$checks++;echo 'PASS '.$label.PHP_EOL;}
function fails(callable $action,string $contains=''): bool {try{$action();return false;}catch(RuntimeException $e){return !$e instanceof PDOException&&str_contains($e->getMessage(),$contains);}}
$pdo=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$pdo->sqliteCreateFunction('CONCAT_WS',static fn($separator,...$values)=>implode($separator,array_filter($values,fn($v)=>$v!==null)));
$pdo->exec("CREATE TABLE vouchers(id INTEGER PRIMARY KEY AUTOINCREMENT,code TEXT UNIQUE,discount_type TEXT,discount_value NUMERIC,min_order NUMERIC,max_usage INTEGER,expires_at TEXT,is_active INTEGER,per_user_limit INTEGER,new_customer_only INTEGER,campaign_type TEXT,campaign_name TEXT,starts_at TEXT,used_count INTEGER DEFAULT 0,applies_to TEXT DEFAULT 'shop');
CREATE TABLE products(id INTEGER PRIMARY KEY,name TEXT,description TEXT,stock INTEGER,price NUMERIC,discount NUMERIC,image TEXT);
CREATE TABLE product_variants(id INTEGER PRIMARY KEY,product_id INTEGER,color TEXT,capacity TEXT,stock INTEGER,price_add NUMERIC,image TEXT);
CREATE TABLE resale_listings(id INTEGER PRIMARY KEY,product_id INTEGER,seller_id INTEGER,state TEXT,title TEXT,pickup_area TEXT,weight_grams INTEGER,length_cm INTEGER,width_cm INTEGER,height_cm INTEGER,commission_percent NUMERIC,quantity_total INT DEFAULT 1,fulfillment_mode TEXT DEFAULT 'both');
CREATE TABLE orders(id INTEGER PRIMARY KEY,user_id INTEGER,order_code TEXT,fullname TEXT,phone TEXT,email TEXT,shipping_address TEXT,shipping_method TEXT,created_at TEXT,status TEXT,payment_status TEXT,payment_method TEXT,final_amount NUMERIC,total NUMERIC,subtotal NUMERIC,discount_amount NUMERIC,shipping_fee NUMERIC,voucher_code TEXT);
CREATE TABLE order_items(id INTEGER PRIMARY KEY,order_id INTEGER,product_id INTEGER,variant_id INTEGER,product_name TEXT,variant_name TEXT,quantity INTEGER,price NUMERIC,fulfillment_method TEXT,fulfillment_area TEXT);");
$input=['code'=>' summer_26 ','discount_type'=>'percent','discount_value'=>'12.50','min_order'=>'1234.50','max_usage'=>'100','per_user_limit'=>'2','is_active'=>'1'];
voucher_admin_save($pdo,$input);$voucher=$pdo->query('SELECT * FROM vouchers')->fetch();
expect($voucher['code']==='SUMMER_26'&&(float)$voucher['min_order']===1234.5,'Create voucher with normalized code and decimal money');
expect(fails(fn()=>voucher_admin_save($pdo,$input),'đã tồn tại')&&(int)$pdo->query('SELECT COUNT(*) FROM vouchers')->fetchColumn()===1,'Duplicate create gives a specific error and preserves records');
voucher_admin_save($pdo,array_replace($input,['discount_value'=>'20']),1);
expect((float)$pdo->query('SELECT discount_value FROM vouchers WHERE id=1')->fetchColumn()===20.0,'Existing voucher updates successfully');
expect(fails(fn()=>voucher_admin_input(array_replace($input,['max_usage'=>'1e2'])),'số nguyên'),'Reject a non-integer issue quota');
expect(fails(fn()=>voucher_admin_input(array_replace($input,['discount_value'=>'20abc'])),'Giá trị giảm'),'Reject numeric strings with trailing junk');
expect(fails(fn()=>voucher_admin_input(array_replace($input,['discount_value'=>'101'])),'100%'),'Percent is bounded by 100');
expect(fails(fn()=>voucher_admin_input(array_replace($input,['campaign_type'=>'birthday'])),'1 lượt'),'Reject a two-use birthday voucher');
$birthday=array_replace($input,['code'=>'BIRTHDAY','campaign_type'=>'birthday','per_user_limit'=>'1']);
voucher_admin_save($pdo,$birthday);
expect($pdo->query("SELECT campaign_type FROM vouchers WHERE code='BIRTHDAY'")->fetchColumn()==='birthday','Birthday voucher saves with annual one-use policy');
expect(voucher_campaign_date('2026-11-20T10:30:15')==='2026-11-20 10:30:15','Accept native datetime-local values with seconds');
expect(fails(fn()=>voucher_campaign_date('2026-02-30T10:30'),'không hợp lệ'),'Reject nonexistent calendar dates');
$event=array_replace($input,['code'=>'EVENT','campaign_type'=>'event','campaign_name'=>'Ngày Nhà giáo','starts_at'=>'2026-11-20T00:00','expires_at'=>'2026-11-21T00:00']);
voucher_admin_save($pdo,$event);
expect(fails(fn()=>voucher_admin_input(array_replace($event,['expires_at'=>'2026-11-19T00:00'])),'sau'),'Reject reversed event dates');
$pdo->exec('UPDATE vouchers SET used_count=5 WHERE id=1');
expect(fails(fn()=>voucher_admin_save($pdo,array_replace($input,['max_usage'=>'4']),1),'ít hơn'),'Cannot reduce quota below redemptions');
expect(fails(fn()=>voucher_admin_save($pdo,array_replace($input,['code'=>'RENAMED']),1),'cố định'),'Used voucher identity is immutable');
expect(!$pdo->inTransaction(),'Failed voucher writes leave no transaction open');

foreach([2025=>'2025-01-29',2026=>'2026-02-17',2027=>'2027-02-06',2028=>'2028-01-26'] as $year=>$date)expect(shop_event_calendar($year)['lunar-01-01']['date']===$date,'Lunar New Year '.$year);
$calendar=shop_event_calendar(2026);
expect(count($calendar)>=50&&$calendar['lunar-03-10']['date']==='2026-04-26'&&$calendar['lunar-08-15']['date']==='2026-09-25','Holiday calendar includes Vietnamese lunar festivals');
expect($calendar['black-friday']['date']==='2026-11-27'&&$calendar['cyber-monday']['date']==='2026-11-30','Retail dates use weekday rules');
expect($calendar['mothers-day']['date']==='2026-05-10'&&$calendar['fathers-day']['date']==='2026-06-21','Family observances use weekday rules');
expect(isset($calendar['solar-04-30'],$calendar['solar-05-01'],$calendar['solar-09-02'],$calendar['solar-10-20'],$calendar['solar-11-20'],$calendar['solar-12-25']),'Requested holidays and other major occasions are present');
foreach([2026,2027,2030,2040] as $year){$dates=array_column(shop_event_calendar($year),'date');$sorted=$dates;sort($sorted);expect($dates===$sorted,'Events are chronologically sorted in '.$year);}

$pdo->exec("INSERT INTO products VALUES (90,'Nồi cơm cũ','Đồ đã qua sử dụng',1,500000,0,'no-image.jpg'),(91,'Máy xay mới','Hàng shop',5,200000,10,'no-image.jpg');
INSERT INTO resale_listings(id,product_id,seller_id,state,title,pickup_area,weight_grams,length_cm,width_cm,height_cm,commission_percent) VALUES(1,90,1,'approved','Nồi cơm cũ','Phường 1, TP HCM',1000,10,10,10,10);
INSERT INTO product_variants VALUES(10,91,'Trắng','1L',5,10000,'no-image.jpg');");
$_SESSION=['user_id'=>2];
$items=checkout_items($pdo,[['product_id'=>90,'variant_id'=>0,'qty'=>1]]);
expect($items[0]['variant_id']===null&&$items[0]['price']===500000,'Unique resale item is purchasable without a variant');
expect(fails(fn()=>checkout_items($pdo,[['product_id'=>91,'variant_id'=>0,'qty'=>1]]),'chọn phân loại'),'Regular multi-variant products still require a real variant');
$regular=checkout_items($pdo,[['product_id'=>91,'variant_id'=>10,'qty'=>1,'price'=>1]]);
expect($regular[0]['price']===190000,'Authoritative price ignores forged client prices');
$pdo->exec("INSERT INTO product_variants VALUES(11,90,'Phân loại cũ','',1,99999,'no-image.jpg')");
expect(checkout_items($pdo,[['product_id'=>90,'variant_id'=>0,'qty'=>1]])[0]['variant_id']===null,'Resale ignores obsolete variant rows');
expect(fails(fn()=>checkout_items($pdo,[['product_id'=>90,'variant_id'=>11,'qty'=>1]]),'Món đồ chợ'),'Cannot apply a leftover variant to a resale item');
$_SESSION['user_id']=1;
expect(fails(fn()=>checkout_items($pdo,[['product_id'=>90,'qty'=>1]]),'chính mình'),'Seller cannot buy their own listing');
$_SESSION['user_id']=2;$pdo->exec("UPDATE resale_listings SET state='withdrawn'");
expect(fails(fn()=>checkout_items($pdo,[['product_id'=>90,'qty'=>1]]),'ngừng bán'),'Withdrawn listing is rejected before checkout');
$pdo->exec("UPDATE resale_listings SET state='approved'");
$quote=marketplace_shipping_quote($pdo,[...$items,...$regular]);
expect($quote['fee']===30000&&$quote['packages']===1,'Mixed cart charges shipping for the resale package only');
expect(marketplace_shipping_quote($pdo,$regular)['fee']===0,'Shop-only orders retain free shipping');
expect(marketplace_shipping_quote($pdo,$items,'pickup')['fee']===0,'In-person pickup is free');
expect(fails(fn()=>marketplace_shipping_quote($pdo,$items,'forged'),'không hợp lệ'),'Reject forged delivery methods');
$package=['weight_grams'=>2001,'length_cm'=>10,'width_cm'=>10,'height_cm'=>10];
expect(marketplace_package_fee($package)===35000,'Weight rounds upward for additional kilograms');
$package=['weight_grams'=>1000,'length_cm'=>40,'width_cm'=>40,'height_cm'=>40];
expect(marketplace_chargeable_kg($package)===13&&marketplace_package_fee($package)===85000,'Bulky package uses volumetric weight');
expect(fails(fn()=>marketplace_package_fee(array_replace($package,['length_cm'=>200])),'vượt'),'Oversize items require pickup');
$validPackage=['pickup_area'=>'Phường 1, TP HCM','item_condition'=>'good','weight_grams'=>'1500','length_cm'=>'20','width_cm'=>'20','height_cm'=>'30','accept_policy'=>'1'];
expect(resale_package_input($validPackage)['weight_grams']===1500,'Listing accepts a measured, disclosed package');
unset($validPackage['accept_policy']);expect(fails(fn()=>resale_package_input($validPackage),'đồng ý'),'Listing requires explicit fee/policy acknowledgement');

$pdo->exec("INSERT INTO orders VALUES(1,2,'GD00000001','Trần Thị Nhã Linh','0909123456','customer@example.test','Phường 1, TP HCM','delivery','2026-11-20 10:30:00','pending','pending','cod',480000,480000,500000,50000,30000,'TEST10');
INSERT INTO order_items(id,order_id,product_id,variant_id,product_name,variant_name,quantity,price) VALUES(1,1,90,NULL,'Nồi cơm tại lúc mua','',1,500000);");
expect(invoice_load($pdo,1,1)===null&&invoice_load($pdo,999,2)===null,'Invoice ownership and missing orders are indistinguishable');
$invoice=invoice_load($pdo,1,2);
expect($invoice['items'][0]['name']==='Nồi cơm tại lúc mua'&&$invoice['total']===480000,'Invoice uses saved product name and final order total');
$pdf=invoice_pdf($invoice);
expect(str_starts_with($pdf,'%PDF-1.4')&&str_ends_with($pdf,"%%EOF\n")&&str_contains($pdf,'/ToUnicode'),'Invoice PDF embeds Unicode extraction mapping');
expect(str_contains($pdf,strtoupper(bin2hex(mb_convert_encoding('Trần Thị Nhã Linh','UTF-16BE','UTF-8')))),'Vietnamese customer text is encoded losslessly');
preg_match('/startxref\n(\d+)\n%%EOF/',$pdf,$match);
expect(substr($pdf,(int)$match[1],4)==='xref','PDF cross-reference pointer is correct');
$invoice['items']=array_fill(0,150,$invoice['items'][0]);$longPdf=invoice_pdf($invoice);
preg_match('~/Type /Pages /Count (\d+)~',$longPdf,$match);
expect((int)$match[1]>1,'Long invoices paginate automatically');
$pdo->exec('UPDATE orders SET final_amount=0,total=0,discount_amount=500000,shipping_fee=0');
expect(invoice_load($pdo,1,2)['total']===0,'Fully discounted invoices preserve a zero total');
echo "Completed $checks offline checks; live shop database untouched.".PHP_EOL;
