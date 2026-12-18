<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__.'/../config/app.php';
require_once __DIR__.'/../includes/checkout_service.php';
require_once __DIR__.'/../includes/resale_service.php';
require_once __DIR__.'/../includes/revenue_service.php';
require_once __DIR__.'/../includes/xlsx.php';

function check(bool $condition, string $label): void {
    if (!$condition) throw new LogicException('FAIL '.$label);
    echo 'PASS '.$label.PHP_EOL;
}

function rejects(callable $action, string $expected): bool {
    try {
        $action();
    } catch (RuntimeException $e) {
        return !$e instanceof PDOException && str_contains($e->getMessage(),$expected);
    }
    return false;
}

$start = new DateTimeImmutable('2026-12-24 08:00:00');
$end = new DateTimeImmutable('2026-12-26 00:00:00');
$campaign = ['is_active'=>1,'used_count'=>0,'max_usage'=>3,'campaign_type'=>'event',
    'starts_at'=>$start->format('Y-m-d H:i:s'),'expires_at'=>$end->format('Y-m-d H:i:s')];
check(!voucher_window($campaign,null,$start->modify('-1 second')), 'Event is hidden before its start');
check(voucher_window($campaign,null,$start), 'Event starts at the configured timestamp');
check(voucher_window($campaign,null,$end->modify('-1 second')) && !voucher_window($campaign,null,$end), 'Expiry excludes the exact endpoint');
check(!voucher_window(array_replace($campaign,['used_count'=>3]),null,$start), 'Shop-wide quota caps usage');
check(rejects(fn() => voucher_campaign_date('2026-02-30T08:00'),'không hợp lệ'), 'Invalid calendar dates are rejected');
$birthday = array_replace($campaign,['campaign_type'=>'birthday','expires_at'=>null,'starts_at'=>null]);
check(voucher_window($birthday,'2000-12-28',$start) && !voucher_window($birthday,'2000-11-28',$start)
    && !voucher_window($birthday,null,$start), 'Only accounts whose birthday month matches can use birthday vouchers');
check(voucher_expiry($birthday,$start)==='2027-01-01 00:00:00', 'Birthday window ends at the next month, including December');
check(voucher_expiry(array_replace($birthday,['expires_at'=>'2026-12-25 12:00:00']),$start)==='2026-12-25 12:00:00', 'Earlier campaign expiry wins');
check(voucher_window($birthday,'2000-02-29',new DateTimeImmutable('2027-02-05')), 'Leap-day birthdays work in non-leap years');
check(rejects(fn() => account_birth_date('2025-02-29'),'không hợp lệ'), 'Invalid birth dates are rejected');
check(checkout_discount(['discount_type'=>'fixed','discount_value'=>90000,'min_order'=>0],50000)===50000, 'Fixed discounts cap at the subtotal');
check(rejects(fn() => checkout_discount(['discount_type'=>'percent','discount_value'=>10,'min_order'=>100000],99999),'tối thiểu'), 'Minimum order is enforced on the server');

$pdo = new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$pdo->sqliteCreateFunction('DATE_FORMAT',static function (string $date,string $format): string {
    return (new DateTimeImmutable($date))->format(strtr($format,['%Y'=>'Y','%m'=>'m','%d'=>'d']));
},2);
$pdo->exec("CREATE TABLE users(id INT, birth_date TEXT);
    CREATE TABLE vouchers(id INT, code TEXT, campaign_type TEXT, is_active INT, starts_at TEXT, expires_at TEXT,
        max_usage INT, used_count INT, per_user_limit INT, new_customer_only INT, discount_value INT,applies_to TEXT DEFAULT 'shop');
    CREATE TABLE voucher_usage(voucher_id INT, user_id INT, used_at TEXT);
    CREATE TABLE orders(id INT, user_id INT, status TEXT, payment_status TEXT, created_at TEXT, revenue_at TEXT, final_amount INT, total INT);
    CREATE TABLE resale_listings(id INT, seller_id INT, product_id INT, commission_percent NUMERIC, state TEXT,quantity_total INT DEFAULT 1,fulfillment_mode TEXT DEFAULT 'both');
    CREATE TABLE resale_sales(listing_id INT, order_id INT, net_amount INT, commission_amount INT, seller_amount INT,quantity INT DEFAULT 1);");
$now = new DateTimeImmutable();
$q = $pdo->prepare('INSERT INTO users VALUES (1,?),(2,NULL)');
$q->execute([$now->format('2000-m-10')]);
$pdo->exec("INSERT INTO vouchers(id,code,campaign_type,is_active,starts_at,expires_at,max_usage,used_count,per_user_limit,new_customer_only,discount_value) VALUES (1,'BDAY','birthday',1,NULL,NULL,10,1,1,0,10000)");
$q = $pdo->prepare('INSERT INTO voucher_usage VALUES (1,1,?)');
$q->execute([$now->modify('-1 year')->format('Y-m-d H:i:s')]);
check(count(voucher_available($pdo,1))===1 && !voucher_available($pdo,2) && !voucher_available($pdo,null),
    'Last year’s use resets the personal birthday allowance, while visitors and other accounts see no birthday offer');
$q->execute([$now->format('Y-m-d H:i:s')]);
$voucher = voucher_find($pdo,'BDAY');
check(!voucher_available($pdo,1) && rejects(fn() => voucher_assert_account($pdo,$voucher,1),'hết 1 lượt'),
    'Both display and server-side redemption enforce the yearly allowance');

$items = [
    'resale'=>['product_id'=>90,'qty'=>1,'price'=>120000],
    'store'=>['product_id'=>91,'qty'=>2,'price'=>40000],
];
check(checkout_voucher_base([['qty'=>1,'price'=>120000,'is_resale'=>true],['qty'=>2,'price'=>40000,'is_resale'=>false]])===80000,'Shop voucher base excludes resale items');
check(rejects(fn()=>checkout_discount(['discount_type'=>'fixed','discount_value'=>10000,'min_order'=>0],0),'phạm vi áp dụng'),'Market-only baskets cannot redeem shop vouchers');
check(resale_commission_rate('12.50')===12.5 && resale_commission_rate('0')===0.0
    && rejects(fn() => resale_commission_rate('100.01'),'hoa hồng'), 'Commission supports cents of a percent and rejects invalid rates');
$pdo->exec("INSERT INTO resale_listings(id,seller_id,product_id,commission_percent,state) VALUES (70,1,90,12.50,'approved')");
check(rejects(fn() => resale_record_sales($pdo,400,1,$items),'chính mình'), 'Seller cannot purchase their own item');
resale_record_sales($pdo,400,2,$items);
$sale = $pdo->query('SELECT net_amount,commission_amount,seller_amount FROM resale_sales')->fetch();
check(array_map('intval',array_values($sale))===[120000,15000,105000], 'Commission and seller entitlement preserve the agreed resale price');

$pdo->exec("INSERT INTO orders VALUES
    (400,2,'delivered','paid','2026-10-29','2026-11-03',166667,166667),
    (401,2,'cancelled','paid','2026-11-03','2026-11-03',5000,5000),
    (402,2,'delivered','pending','2026-11-03','2026-11-03',10000,10000),
    (403,2,'completed','paid','2026-11-04',NULL,0,24000),
    (404,2,'completed','paid','2026-11-05','2026-11-05',1000,1000)");
$pdo->exec('ALTER TABLE orders ADD COLUMN shipping_fee INT DEFAULT 0');
$from = report_date('2026-11-02');
$to = report_date('2026-11-04');
$rows = revenue_report($pdo,'day',$from,$to);
check($rows===[
    ['2026-11-02',0,0.0,0.0,0.0,0.0,0.0],
    ['2026-11-03',1,166667.0,15000.0,105000.0,61667.0,0.0],
    ['2026-11-04',1,24000.0,0.0,0.0,24000.0,0.0],
], 'Report fills empty days, uses recognition date, excludes unpaid and cancelled, and handles legacy totals');
check(revenue_report($pdo,'month',$from,$to)===[['2026-11',2,190667.0,15000.0,105000.0,85667.0,0.0]], 'Monthly aggregation respects the day range');
check(revenue_report($pdo,'year',$from,report_date('2027-02-13'))[1][0]==='2027', 'Year bucket advances across January');

$filename = tempnam(sys_get_temp_dir(),'gdtest_');
try {
    xlsx_write($filename,['Tên','Số tiền'],[['=1+2',1234],['Đồ cũ & ký gửi',0]]);
    $zip = new ZipArchive();
    check($zip->open($filename,ZipArchive::CHECKCONS)===true && $zip->numFiles===5, 'XLSX ZIP package has a valid structure');
    $xml = new SimpleXMLElement($zip->getFromName('xl/worksheets/sheet1.xml'));
    $zip->close();
    check((string)$xml->sheetData->row[1]->c[0]['t']==='inlineStr'
        && (string)$xml->sheetData->row[1]->c[0]->is->t==='=1+2'
        && (string)$xml->sheetData->row[1]->c[1]->v==='1234'
        && (string)$xml->sheetData->row[2]->c[0]->is->t==='Đồ cũ & ký gửi',
        'XLSX preserves UTF-8, numeric cells, and formula-like input as text');
} finally {
    unlink($filename);
}
