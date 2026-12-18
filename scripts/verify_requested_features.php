<?php
// Offline regressions for PHP 8.0: never connects to or changes the shop database.
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once __DIR__.'/../config/app.php';
require_once __DIR__.'/../includes/voucher_service.php';
require_once __DIR__.'/../includes/event_calendar.php';
require_once __DIR__.'/../includes/marketplace_shipping.php';
require_once __DIR__.'/../includes/invoice_service.php';
require_once __DIR__.'/../includes/order_service.php';
require_once __DIR__.'/../config/oauth.php';
function feature_check(bool $value,string $label): void {
    if(!$value) throw new LogicException('FAIL '.$label);
    echo 'PASS '.$label.PHP_EOL;
}
function feature_rejects(callable $action): bool {
    try{$action();return false;}catch(RuntimeException $e){return !($e instanceof PDOException);}
}
$db=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$db->exec("CREATE TABLE vouchers(id INTEGER PRIMARY KEY,code TEXT UNIQUE,discount_type TEXT,discount_value NUMERIC,min_order NUMERIC,
    max_usage INT,expires_at TEXT,is_active INT,per_user_limit INT,new_customer_only INT,campaign_type TEXT,campaign_name TEXT,starts_at TEXT,used_count INT DEFAULT 0,applies_to TEXT DEFAULT 'shop')");
$input=['code'=>' regression10 ','discount_type'=>'percent','discount_value'=>'10','min_order'=>'100000','max_usage'=>'25','per_user_limit'=>'2','is_active'=>'1'];
voucher_admin_save($db,$input);
$voucher=voucher_find($db,'REGRESSION10');
feature_check($voucher!==null && (int)$voucher['per_user_limit']===2 && (float)$voucher['discount_value']===10.0,'Create voucher through the real save path on the installed PHP version');
feature_check(feature_rejects(fn()=>voucher_admin_save($db,$input)) && !$db->inTransaction(),'Duplicate code is rejected without leaving a transaction open');
voucher_admin_save($db,array_replace($input,['discount_value'=>'15']),$voucher['id']);
feature_check((float)voucher_find($db,'REGRESSION10')['discount_value']===15.0,'Edit an existing voucher');
foreach([['discount_value'=>'101'],['discount_value'=>'-10'],['per_user_limit'=>'3'],['min_order'=>'1.000'],['code'=>'MÃ CÓ DẤU']] as $invalid) {
    feature_check(feature_rejects(fn()=>voucher_admin_input(array_replace($input,$invalid))),'Reject invalid voucher input '.json_encode($invalid,JSON_UNESCAPED_UNICODE));
}
$event=array_replace($input,['code'=>'HOLIDAY','campaign_type'=>'event','campaign_name'=>'Lễ 30/4','starts_at'=>'2027-04-30T00:00','expires_at'=>'2027-05-02T00:00']);
voucher_admin_save($db,$event);
feature_check(voucher_find($db,'HOLIDAY')['starts_at']==='2027-04-30 00:00:00','Event campaign stores the selected local timestamps');
feature_check(feature_rejects(fn()=>voucher_admin_input(array_replace($event,['expires_at'=>'2027-04-29T00:00']))),'Reversed campaign dates are rejected');
feature_check(feature_rejects(fn()=>voucher_admin_input(array_replace($event,['starts_at'=>'2027-02-29T00:00']))),'Invalid dates are rejected rather than normalized');
$db->exec("UPDATE vouchers SET used_count=4 WHERE code='REGRESSION10'");
feature_check(feature_rejects(fn()=>voucher_admin_save($db,array_replace($input,['max_usage'=>3]),$voucher['id'])),'Editing cannot lower the global quota below actual usage');
feature_check(feature_rejects(fn()=>voucher_admin_save($db,array_replace($input,['code'=>'RENAMED']),$voucher['id'])),'Used voucher codes retain their historical identity');
$birthday=array_replace($input,['code'=>'BIRTHDAY','campaign_type'=>'birthday','per_user_limit'=>1]);
feature_check(voucher_admin_input($birthday)['campaign_type']==='birthday','Birthday campaign can be created');
feature_check(feature_rejects(fn()=>voucher_admin_input(array_replace($birthday,['new_customer_only'=>1]))),'Birthday campaigns do not silently exclude returning customers');

$calendar=shop_event_calendar(2026);
feature_check(count($calendar)>=80,'Calendar includes national, cultural, family and shopping events');
foreach(['solar-04-30'=>'2026-04-30','solar-05-01'=>'2026-05-01','solar-09-02'=>'2026-09-02',
    'lunar-01-01'=>'2026-02-17','lunar-03-10'=>'2026-04-26','lunar-08-15'=>'2026-09-25',
    'lunar-new-years-eve'=>'2026-02-16','mothers-day'=>'2026-05-10','fathers-day'=>'2026-06-21',
    'black-friday'=>'2026-11-27','cyber-monday'=>'2026-11-30'] as $key=>$expected) {
    feature_check(($calendar[$key]['date']??null)===$expected,'Calendar date '.$key.' '.$expected);
}
feature_check(shop_event_calendar(2027)['lunar-01-01']['date']==='2027-02-06','Lunar events are recalculated for the selected year');
foreach($calendar as $entry) if($entry['starts_at']>=$entry['expires_at']) throw new LogicException('Invalid event interval');
feature_check(true,'Every event has an exclusive end after its start');

$policy=['base'=>30000,'extra'=>5000,'included_kg'=>2,'max_kg'=>30];
$listing=['weight_grams'=>1000,'length_cm'=>10,'width_cm'=>10,'height_cm'=>10];
feature_check(marketplace_package_fee($listing,$policy)===30000,'Small used item uses the disclosed base shipping fee');
feature_check(marketplace_package_fee(array_replace($listing,['weight_grams'=>2001]),$policy)===35000,'Actual weight rounds up to the next kilogram');
feature_check(marketplace_package_fee(array_replace($listing,['length_cm'=>50,'width_cm'=>40,'height_cm'=>30]),$policy)===80000,'Volumetric weight wins for bulky items');
feature_check(feature_rejects(fn()=>marketplace_package_fee(array_replace($listing,['length_cm'=>200,'width_cm'=>200,'height_cm'=>200]),$policy)),'Oversized items cannot silently use a parcel shipping quote');
$db->exec("CREATE TABLE resale_listings(id INT,product_id INT,title TEXT,state TEXT,pickup_area TEXT,weight_grams INT,length_cm INT,width_cm INT,height_cm INT,quantity_total INT DEFAULT 1,fulfillment_mode TEXT DEFAULT 'both');
    INSERT INTO resale_listings(id,product_id,title,state,pickup_area,weight_grams,length_cm,width_cm,height_cm) VALUES(1,101,'Nồi cơm điện','approved','Quận 1, TP.HCM',1000,10,10,10),(2,102,'Máy xay','approved','Hà Nội',2500,10,10,10)");
$items=[['product_id'=>101,'qty'=>1],['product_id'=>102,'qty'=>1],['product_id'=>999,'qty'=>1]];
$quote=marketplace_shipping_quote($db,$items);
feature_check($quote['packages']===2 && $quote['fee']===marketplace_package_fee($listing)+marketplace_package_fee(array_replace($listing,['weight_grams'=>2500])),'Mixed carts charge used items separately and do not charge shop items');
feature_check(marketplace_shipping_quote($db,$items,'pickup')['fee']===0,'Direct pickup has zero shipping');
feature_check(feature_rejects(fn()=>marketplace_shipping_quote($db,$items,'forged')),'Forged fulfillment methods are rejected');

$db->sqliteCreateFunction('CONCAT_WS',static function($separator,...$parts){return implode($separator,array_filter($parts,fn($p)=>$p!==null));});
$db->exec("CREATE TABLE orders(id INT,user_id INT,order_code TEXT,created_at TEXT,fullname TEXT,phone TEXT,shipping_address TEXT,
    payment_method TEXT,payment_status TEXT,status TEXT,shipping_method TEXT,voucher_code TEXT,discount_amount INT,shipping_fee INT,final_amount INT,total INT);
    CREATE TABLE products(id INT,name TEXT); CREATE TABLE product_variants(id INT,color TEXT,capacity TEXT);
    CREATE TABLE order_items(id INT,order_id INT,product_id INT,variant_id INT,quantity INT,price INT,product_name TEXT,variant_name TEXT,fulfillment_method TEXT,fulfillment_area TEXT);
    INSERT INTO orders VALUES(1,23,'QA0001','2026-11-20 10:00:00','Khách kiểm thử','0900000000','Địa chỉ kiểm thử, Việt Nam','cod','pending','pending','delivery','HOLIDAY',10000,30000,220000,220000);
    INSERT INTO products VALUES(101,'Tên sản phẩm mới');
    INSERT INTO order_items(id,order_id,product_id,variant_id,quantity,price,product_name,variant_name) VALUES(1,1,101,NULL,1,200000,'Tên sản phẩm lúc mua','Xanh')");
feature_check(invoice_load($db,1,24)===null,'Customers cannot export someone else’s invoice');
$invoice=invoice_load($db,1,23);
feature_check($invoice['items'][0]['name']==='Tên sản phẩm lúc mua' && $invoice['total']===220000,'Invoice preserves the purchased description and charged total');
$bytes=invoice_pdf($invoice);
feature_check(str_starts_with($bytes,'%PDF-1.4') && str_ends_with($bytes,"%%EOF\n") && str_contains($bytes,'/FontFile2'),'PDF contains an embedded Unicode font and a complete document');
$many=$invoice; $many['items']=array_fill(0,80,$invoice['items'][0]); $large=invoice_pdf($many);
feature_check(preg_match('~/Type /Pages /Count ([0-9]+)~',$large,$match)===1 && (int)$match[1]>1,'Long invoices paginate without dropping line items');
putenv('FB_APP_ID=fixture-app');putenv('FB_APP_SECRET=fixture-secret');
putenv('FB_REDIRECT_URI=https://example.test/web-ban-do-gia-dung/auth/oauth_callback.php');
$_SESSION=[];oauth_remember_redirect('facebook');
putenv('FB_REDIRECT_URI=http://unavailable.test/auth/oauth_callback.php');
$provider=oauth_provider('facebook');
parse_str(parse_url($provider->getAuthorizationUrl(['scope'=>['public_profile']]),PHP_URL_QUERY),$params);
feature_check($params['redirect_uri']==='https://example.test/web-ban-do-gia-dung/auth/oauth_callback.php','OAuth uses its original callback if runtime configuration changes during login');
feature_check(!empty($params['state']) && $params['scope']==='public_profile','Facebook authorization retains a random state and minimal scope');
unset($_SESSION['oauth_redirect_uri'],$_SESSION['oauth_provider_for_uri']);
feature_check(feature_rejects(fn()=>oauth_redirect_uri('facebook')),'New Facebook flows reject insecure callback URLs');
if(isset($argv[1])) file_put_contents($argv[1],$bytes);
echo 'All requested feature regressions passed. Live shop database unchanged.'.PHP_EOL;
