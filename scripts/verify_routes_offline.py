"""Exercise unchanged PHP routes with an isolated SQLite adapter, without sockets.

Copies PHP source to scratch and substitutes only config/config.php. This tests
request handlers, sessions, transactions and rendered HTML, but not browser layout,
HTTP-server configuration, MySQL locking or external payment/carrier integrations.
"""
from pathlib import Path
from html.parser import HTMLParser
import json, os, secrets, shutil, sqlite3, subprocess, tempfile

ROOT = Path(__file__).resolve().parents[1]
PHP = Path(os.environ.get('PHP_BINARY', 'D:/xampp/php/php.exe'))
WORK = Path(tempfile.mkdtemp(prefix='shop-route-check-', dir='D:/workspace'))
COPY = WORK / 'app'
for source in ROOT.rglob('*.php'):
    rel = source.relative_to(ROOT)
    if any(part in {'.git', '.codex', 'vendor', 'scripts'} or part.startswith('qa-shop-') for part in rel.parts):
        continue
    if rel.as_posix() in {'config/local.php', 'config/config.php'}:
        continue
    target = COPY / rel
    target.parent.mkdir(parents=True, exist_ok=True)
    shutil.copyfile(source, target)

# Headers version stylesheets by modification time, so retain those real assets.
for source in (ROOT / 'assets/css').glob('*.css'):
    target = COPY / source.relative_to(ROOT)
    target.parent.mkdir(parents=True, exist_ok=True)
    shutil.copyfile(source, target)

for source in (ROOT / 'assets/js').glob('*.js'):
    target = COPY / source.relative_to(ROOT)
    target.parent.mkdir(parents=True, exist_ok=True)
    shutil.copyfile(source, target)

DB = WORK / 'fixture.sqlite'
db = sqlite3.connect(DB)
db.executescript("""
CREATE TABLE users(id INTEGER PRIMARY KEY,username TEXT,email TEXT,phone TEXT,avatar TEXT DEFAULT 'default_avatar.jpg',role TEXT,
 display_name TEXT,display_name_custom INT DEFAULT 1,password_enabled INT DEFAULT 1,auth_version INT DEFAULT 1,birth_date TEXT,created_at TEXT DEFAULT CURRENT_TIMESTAMP);
CREATE TABLE user_addresses(id INTEGER PRIMARY KEY,user_id INT,address TEXT,is_default INT);
CREATE TABLE categories(id INTEGER PRIMARY KEY,name TEXT,parent_id INT DEFAULT 0);
CREATE TABLE brands(id INTEGER PRIMARY KEY,name TEXT);
CREATE TABLE products(id INTEGER PRIMARY KEY,name TEXT,description TEXT,price INT,discount INT DEFAULT 0,image TEXT DEFAULT 'fixture.jpg',images TEXT DEFAULT '[]',
 category_id INT,brand_id INT,stock INT,featured INT DEFAULT 0,bestseller INT DEFAULT 0,flash_sale_end TEXT,created_at TEXT DEFAULT CURRENT_TIMESTAMP);
CREATE TABLE product_variants(id INTEGER PRIMARY KEY,product_id INT,sku TEXT,color TEXT,capacity TEXT,price_add INT DEFAULT 0,stock INT,image TEXT DEFAULT '');
CREATE TABLE resale_listings(id INTEGER PRIMARY KEY,seller_id INT,product_id INT,category_id INT,title TEXT,description TEXT,price INT,image TEXT,
 state TEXT,review_note TEXT,commission_percent NUMERIC,max_commission_percent NUMERIC,item_condition TEXT,pickup_area TEXT,
 weight_grams INT,length_cm INT,width_cm INT,height_cm INT,policy_version TEXT,created_at TEXT DEFAULT CURRENT_TIMESTAMP,quantity_total INT DEFAULT 1,fulfillment_mode TEXT DEFAULT 'both');
CREATE TABLE orders(id INTEGER PRIMARY KEY,user_id INT,order_code TEXT UNIQUE,fullname TEXT,phone TEXT,email TEXT,shipping_address TEXT,note TEXT,payment_method TEXT,
 payment_status TEXT,voucher_code TEXT,discount_amount INT DEFAULT 0,shipping_fee INT DEFAULT 0,shipping_method TEXT DEFAULT 'delivery',subtotal INT,
 final_amount INT,total INT,status TEXT,inventory_restored INT DEFAULT 0,cancel_reason TEXT,revenue_at TEXT,carrier TEXT,tracking_number TEXT,created_at TEXT DEFAULT CURRENT_TIMESTAMP);
CREATE TABLE order_items(id INTEGER PRIMARY KEY,order_id INT,product_id INT,variant_id INT,quantity INT,price INT,product_name TEXT,variant_name TEXT,fulfillment_method TEXT,fulfillment_area TEXT);
CREATE TABLE resale_sales(id INTEGER PRIMARY KEY,listing_id INT,order_id INT,net_amount INT,commission_amount INT,seller_amount INT,paid_out_at TEXT,payout_reference TEXT,quantity INT DEFAULT 1,UNIQUE(listing_id,order_id));
CREATE TABLE vouchers(id INTEGER PRIMARY KEY,code TEXT UNIQUE COLLATE NOCASE,discount_type TEXT,discount_value NUMERIC,min_order NUMERIC,max_usage INT,used_count INT DEFAULT 0,
 expires_at TEXT,is_active INT,per_user_limit INT,new_customer_only INT,campaign_type TEXT,campaign_name TEXT,starts_at TEXT,created_at TEXT DEFAULT CURRENT_TIMESTAMP,applies_to TEXT DEFAULT 'shop');
CREATE TABLE voucher_usage(id INTEGER PRIMARY KEY,voucher_id INT,user_id INT,order_id INT,used_at TEXT DEFAULT CURRENT_TIMESTAMP);
CREATE TABLE checkout_requests(user_id INT,request_key TEXT,order_id INT,UNIQUE(user_id,request_key));
CREATE TABLE cart(id INTEGER PRIMARY KEY,user_id INT,product_id INT,variant_id INT,quantity INT);
CREATE TABLE wishlist(id INTEGER PRIMARY KEY,user_id INT,product_id INT,created_at TEXT DEFAULT CURRENT_TIMESTAMP);
CREATE TABLE user_activities(id INTEGER PRIMARY KEY,user_id INT,action_type TEXT,description TEXT,ip_address TEXT,created_at TEXT DEFAULT CURRENT_TIMESTAMP);
CREATE TABLE support_requests(id INTEGER PRIMARY KEY,user_id INT,order_id INT,name TEXT,phone TEXT,email TEXT,message TEXT,reply TEXT,created_at TEXT DEFAULT CURRENT_TIMESTAMP,answered_at TEXT);
CREATE TABLE chat_conversations(id INTEGER PRIMARY KEY,user_id INT,state TEXT,deleted_at TEXT);
CREATE TABLE seller_payout_requests(sale_id INT PRIMARY KEY,seller_id INT,requested_at TEXT,bank_name TEXT,account_number TEXT,account_holder TEXT);
CREATE TABLE seller_bank_accounts(user_id INT,bank_name TEXT,account_number TEXT,account_holder TEXT);
CREATE TABLE marketplace_threads(id INT,buyer_id INT,seller_id INT);
CREATE TABLE chat_messages(id INT,conversation_id INT);
CREATE TABLE oauth_accounts(id INTEGER PRIMARY KEY,user_id INT,provider TEXT);
CREATE TABLE product_reviews(id INTEGER PRIMARY KEY,user_id INT,product_id INT,variant_id INT,order_id INT,rating INT,review TEXT,images TEXT,video TEXT,is_anonymous INT,is_approved INT,admin_reply TEXT,admin_reply_at TEXT,created_at TEXT DEFAULT CURRENT_TIMESTAMP);
INSERT INTO users(id,username,email,phone,role,display_name,birth_date) VALUES
 (1,'qa-admin','admin@example.test','0900000001','admin','Quản trị thử',NULL),
 (2,'qa-buyer','buyer@example.test','0900000002','customer','Khách thử',NULL),
 (3,'qa-seller','seller@example.test','0900000003','seller','Người bán thử',NULL),
 (4,'qa-other','other@example.test','0900000004','customer','Khách khác',NULL);
INSERT INTO categories VALUES(1,'Gia dụng',0);INSERT INTO brands VALUES(1,'Hãng thử');
INSERT INTO products(id,name,description,price,discount,category_id,brand_id,stock) VALUES
 (10,'Nồi nhiều màu','Sản phẩm thử',100000,10,1,1,6),(11,'Hàng shop đơn giản','Sản phẩm thử',200000,0,1,1,8),
 (20,'Máy xay đã dùng','Món đồ thử',500000,0,1,NULL,1),(21,'Tủ lạnh đã dùng','Món đồ nặng',800000,0,1,NULL,1);
INSERT INTO product_variants(id,product_id,sku,color,capacity,stock) VALUES(100,10,'QA-BLACK','Đen','1 L',3),(101,10,'QA-WHITE','Trắng','2 L',3);
INSERT INTO resale_listings(id,seller_id,product_id,category_id,title,description,price,image,state,commission_percent,max_commission_percent,item_condition,pickup_area,weight_grams,length_cm,width_cm,height_cm,policy_version) VALUES
 (1,3,20,1,'Máy xay đã dùng','Mô tả món đồ thử còn hoạt động tốt',500000,'fixture.jpg','approved',10,10,'good','Khu vực thử',1000,10,10,10,'2026-11-20'),
 (2,3,21,1,'Tủ lạnh đã dùng','Mô tả món đồ thử còn hoạt động tốt',800000,'fixture.jpg','approved',10,10,'good','Khu vực thử',50000,60,60,150,'2026-11-20');
INSERT INTO vouchers(id,code,discount_type,discount_value,min_order,max_usage,is_active,per_user_limit,new_customer_only,campaign_type) VALUES(1,'QA50','fixed',50000,100000,10,1,2,0,'standard');
INSERT INTO user_addresses VALUES(1,2,'Địa chỉ nhận hàng thử nghiệm',1);
""")
db.commit()

(COPY / 'config/config.php').write_text(r'''<?php
require_once __DIR__.'/app.php';
class RouteFixture extends PDO {
 public function prepare(string $sql,array $options=[]): PDOStatement|false{return parent::prepare(str_replace([' FOR UPDATE',' <=> '],['',' IS '],$sql),$options);}
}
$pdo=new RouteFixture('sqlite:'.getenv('SHOP_ROUTE_DB'),null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$pdo->sqliteCreateFunction('NOW',fn()=>date('Y-m-d H:i:s'));
$pdo->sqliteCreateFunction('DATE_FORMAT',fn($d,$f)=>(new DateTimeImmutable($d))->format(strtr($f,['%Y'=>'Y','%m'=>'m','%d'=>'d'])));
$pdo->sqliteCreateFunction('CONCAT',fn(...$args)=>implode('',$args));
$pdo->sqliteCreateFunction('CONCAT_WS',fn($sep,...$args)=>implode($sep,array_filter($args,fn($x)=>$x!==null)));
$pdo->sqliteCreateFunction('SUBSTRING',fn($s,$a,$n)=>substr($s,$a-1,$n));
''', encoding='utf-8')

RUNNER = WORK / 'request.php'
RUNNER.write_text(r'''<?php
ini_set('session.save_path',dirname(__FILE__));session_start();
$input=json_decode(file_get_contents($argv[1]),true);
$_SESSION=$input['session'];$_GET=$input['get'];$_POST=$input['post'];$_FILES=[];
$_SERVER['REQUEST_METHOD']=$input['method'];$_SERVER['SCRIPT_NAME']='/web-ban-do-gia-dung/'.$input['route'];$_SERVER['PHP_SELF']=$_SERVER['SCRIPT_NAME'];$_SERVER['REQUEST_URI']=$_SERVER['SCRIPT_NAME'];$_SERVER['REMOTE_ADDR']='127.0.0.1';
chdir(getenv('SHOP_ROUTE_ROOT').'/'.dirname($input['route']));http_response_code(200);ob_start();
set_error_handler(function($severity,$message,$file,$line){if(!(error_reporting()&$severity))return false;throw new ErrorException($message,0,$severity,$file,$line);});
register_shutdown_function(function()use($argv){file_put_contents($argv[2],json_encode(['status'=>http_response_code(),'body'=>ob_get_contents(),'session'=>$_SESSION,'fatal'=>error_get_last()],JSON_INVALID_UTF8_SUBSTITUTE));});
require getenv('SHOP_ROUTE_ROOT').'/'.$input['route'];
''', encoding='utf-8')
ENV = os.environ.copy()
ENV.update(SHOP_ROUTE_DB=str(DB), SHOP_ROUTE_ROOT=str(COPY), VNPAY_TMN_CODE='', VNPAY_HASH_SECRET='',
           BANK_ACCOUNT='', BANK_BIN='', BANK_ACCOUNT_NAME='', CHAT_API_KEY='', CHAT_FALLBACK_API_KEY='',RESALE_SHIPPING_BASE='30000',RESALE_SHIPPING_EXTRA_KG='5000')
TOKEN = 'a' * 64
checks = 0

def check(ok, label):
    global checks
    if not ok:
        raise AssertionError(label)
    checks += 1
    print('PASS ' + label, flush=True)

class FormInspector(HTMLParser):
    def __init__(self):
        super().__init__()
        self.ids=set()
        self.errors=[]
        self.forms=0
    def handle_starttag(self, tag, attrs):
        attrs=dict(attrs)
        identifier=attrs.get('id')
        if identifier:
            if identifier in self.ids:self.errors.append('duplicate id '+identifier)
            self.ids.add(identifier)
        if tag=='form':
            if self.forms:self.errors.append('nested form')
            self.forms+=1
    def handle_endtag(self, tag):
        if tag=='form':self.forms-=1

def inspect_html(body, label):
    parser=FormInspector()
    parser.feed(body)
    if parser.errors or parser.forms:raise AssertionError(label+': '+str(parser.errors)+'; unclosed forms='+str(parser.forms))

def session(uid=2, **extra):
    return dict(user_id=uid, auth_version=1, csrf=TOKEN, csrf_token=TOKEN, **extra)

def request(route, method='GET', get=None, post=None, state=None):
    source = WORK / 'input.json'
    result = WORK / 'output.json'
    source.write_text(json.dumps(dict(route=route, method=method, get=get or {}, post=post or {}, session=state if state is not None else session())), encoding='utf-8')
    if result.exists():
        result.unlink()
    proc = subprocess.run([str(PHP), str(RUNNER), str(source), str(result)], env=ENV, capture_output=True, timeout=15)
    if not result.exists():
        raise AssertionError(proc.stderr.decode('utf-8', errors='replace'))
    response = json.loads(result.read_text(encoding='utf-8'))
    if proc.returncode or response['fatal']:
        raise AssertionError(f"{route}: {response['fatal']} {proc.stderr.decode('utf-8', errors='replace')}")
    return response

def scalar(sql, args=()):
    return db.execute(sql, args).fetchone()[0]

def basket(*products):
    return {f'{pid}_{vid}': dict(product_id=pid, variant_id=vid, qty=qty) for pid, vid, qty in products}

def order(cart, state=None, **changes):
    key = secrets.token_hex(16)
    state = state or session(checkout_cart_override=cart, cart=cart, checkout_request_key=key, checkout_mode='cart')
    data = dict(csrf=TOKEN, request_key=state.get('checkout_request_key', key), fullname='Khách thử', phone='0900000002', email='', address='Địa chỉ thử nghiệm, phường xã', order_note='', payment_method='cod', shipping_method='delivery', quoted_shipping_fee='0', voucher_code='')
    data.update(changes)
    response = request('cart/place_order.php', 'POST', post=data, state=state)
    return response, json.loads(response['body']), data, state

try:
    cart = basket((11, 0, 1), (20, 0, 1))
    page = request('checkout.php', state=session(cart=cart))
    check(page['status']==200 and '500.000' in page['body'] and '30.000' in page['body'], 'Mixed checkout renders authoritative prices and per-package shipping')
    inspect_html(page['body'],'Checkout markup')
    check('data-discount="50000"' in page['body'] and 'name="payment_method" value="momo"' not in page['body'], 'Checkout offers eligible voucher and hides unavailable wallet methods')
    checkout_html=WORK/'checkout.html'
    checkout_html.write_text(page['body'],encoding='utf-8')
    interaction=subprocess.run(['node',str(ROOT/'scripts/verify_checkout_ui.cjs'),str(checkout_html)],capture_output=True,text=True,encoding='utf-8',errors='replace')
    if interaction.returncode:raise AssertionError(interaction.stdout+interaction.stderr)
    print(interaction.stdout,end='')
    response, data, posted, original = order(cart, page['session'], voucher_code='QA50', quoted_shipping_fee='30000')
    check(response['status']==200 and data['success'], 'The real checkout route creates a mixed COD order')
    oid = int(data['order_id'])
    check(scalar('SELECT final_amount FROM orders WHERE id=?',(oid,))==680000, 'Stored total equals 200000 + 500000 - 50000 + 30000')
    check(scalar('SELECT seller_amount FROM resale_sales WHERE order_id=?',(oid,))==450000 and scalar('SELECT stock FROM products WHERE id=20')==0, 'Checkout freezes the seller amount and reserves the unique item')
    repeat=request('cart/place_order.php','POST',post=posted,state=response['session'])
    check(int(json.loads(repeat['body'])['order_id'])==int(data['order_id']) and scalar('SELECT COUNT(*) FROM orders')==1 and scalar('SELECT used_count FROM vouchers')==1, 'Retry returns the existing order without double stock or voucher use')
    bad=request('cart/place_order.php','POST',post=dict(posted,csrf='bad'),state=original)
    check(bad['status']==403, 'Checkout enforces CSRF even on an idempotent retry')
    denied=request('admin/revenue.php',state=session())
    check(denied['status']==403, 'A customer cannot read administrator revenue')
    missing=request('user/invoice.php',get={'id':str(oid)},state=session(4))
    check(missing['status']==404, 'Another customer cannot read the invoice')
    invoice=request('user/invoice.php',get={'id':str(oid)})
    check(invoice['status']==200 and '680.000' in invoice['body'], 'The owner invoice uses the stored total')
    cancel=request('user/orders.php','POST',get={'id':str(oid)},post={'csrf':TOKEN,'cancel_order':'1','cancel_reason':'Không còn nhu cầu','other_reason':''})
    check(cancel['status']==200 and scalar('SELECT stock FROM products WHERE id=20')==1 and scalar('SELECT stock FROM products WHERE id=11')==8, 'Customer cancellation restores both shop and market stock')
    request('user/orders.php','POST',get={'id':str(oid)},post={'csrf':TOKEN,'cancel_order':'1','cancel_reason':'Không còn nhu cầu','other_reason':''})
    check(scalar('SELECT stock FROM products WHERE id=20')==1, 'Repeating cancellation cannot restore a second unit')
    count=scalar('SELECT COUNT(*) FROM orders')
    response,data,_,_=order(basket((20,0,1)),voucher_code='QA50',quoted_shipping_fee='30000')
    check(response['status']==422 and not data['success'] and scalar('SELECT COUNT(*) FROM orders')==count and scalar('SELECT stock FROM products WHERE id=20')==1, 'A market-only voucher attempt rolls back the whole order')
    response,data,_,_=order(basket((20,0,1)),quoted_shipping_fee='0')
    check(response['status']==422 and not data['success'], 'A forged zero shipping quote is rejected')
    response,data,_,_=order(basket((21,0,1)),quoted_shipping_fee='30000')
    check(response['status']==422 and scalar('SELECT stock FROM products WHERE id=21')==1, 'Heavy goods cannot silently use ordinary parcel delivery')
    response,data,_,_=order(basket((21,0,1)),shipping_method='pickup',quoted_shipping_fee='0')
    check(data['success'] and scalar('SELECT shipping_fee FROM orders WHERE id=?',(data['order_id'],))==0, 'Heavy goods can be ordered for direct pickup')
    pickup_id=int(data['order_id'])
    for state in ['processing','shipping','delivered']:
        result=request('admin/order_detail.php','POST',get={'id':str(pickup_id)},post={'csrf':TOKEN,'status':state},state=session(1))
        check(result['status']==200 and scalar('SELECT status FROM orders WHERE id=?',(pickup_id,))==state,'Administrator advances an order to '+state)
    request('admin/order_detail.php','POST',get={'id':str(pickup_id)},post={'csrf':TOKEN,'status':'completed','confirm_cod':'1'},state=session(1))
    check(scalar('SELECT payment_status FROM orders WHERE id=?',(pickup_id,))=='paid' and scalar('SELECT revenue_at FROM orders WHERE id=?',(pickup_id,)) is not None,'Completing COD records confirmed receipt and revenue date')
    sale_id=int(scalar('SELECT id FROM resale_sales WHERE order_id=?',(pickup_id,)))
    db.execute("INSERT INTO seller_payout_requests(sale_id,seller_id,requested_at,bank_name,account_number,account_holder) VALUES (?,3,CURRENT_TIMESTAMP,'QA Bank','00123456789','QA SELLER')",(sale_id,))
    db.commit()
    payout=request('admin/resale.php','POST',get={'view':'sales'},post={'csrf':TOKEN,'id':str(sale_id),'action':'payout','reference':'QA-TRANSFER','confirm_payout':'1'},state=session(1))
    check(payout['status']==303 and scalar('SELECT payout_reference FROM resale_sales WHERE id=?',(sale_id,))=='QA-TRANSFER','The admin payout form stores a completed real-money confirmation')
    repeated=request('admin/resale.php','POST',get={'view':'sales'},post={'csrf':TOKEN,'id':str(sale_id),'action':'payout','reference':'SECOND','confirm_payout':'1'},state=session(1))
    check(repeated['status']==422 and scalar('SELECT payout_reference FROM resale_sales WHERE id=?',(sale_id,))=='QA-TRANSFER','The payout form rejects a second settlement')
    response,data,_,_=order(basket((10,100,2)))
    check(data['success'] and scalar('SELECT stock FROM product_variants WHERE id=100')==1 and scalar('SELECT stock FROM products WHERE id=10')==4, 'Variant checkout decrements variant and shared stock atomically')
    before=scalar('SELECT COUNT(*) FROM orders')
    response,data,_,_=order(basket((10,100,2)))
    check(response['status']==422 and scalar('SELECT COUNT(*) FROM orders')==before, 'An out-of-stock variant leaves no partial order')
    for route in ['admin/index.php','admin/revenue.php','admin/manage_orders.php','admin/manage_products.php','admin/manage_brands.php','admin/manage_categories.php','admin/manage_users.php','admin/resale.php']:
        rendered=request(route,state=session(1))
        check(rendered['status']==200 and '<html lang="vi">' in rendered['body'], 'Admin page renders without PHP warnings: '+route)
        inspect_html(rendered['body'],route)
        (WORK/(route.replace('/','-')+'.html')).write_text(rendered['body'],encoding='utf-8')
    sales=request('admin/resale.php',get={'view':'sales'},state=session(1))
    check(sales['status']==200 and 'Còn phải trả người bán' in sales['body'], 'Payout overview renders the actual liability summary')
    for route in ['marketplace/index.php','marketplace/policy.php','user/resale.php','user/orders.php','user/profile.php','pages/support.php']:
        rendered=request(route,state=session(3) if route=='user/resale.php' else None)
        check(rendered['status']==200 and '<html lang="vi">' in rendered['body'], 'Customer page renders without PHP warnings: '+route)
        inspect_html(rendered['body'],route)
        (WORK/(route.replace('/','-')+'.html')).write_text(rendered['body'],encoding='utf-8')
    for tab in ['all','birthday','events']:
        rendered=request('admin/manage_vouchers.php',get={'tab':tab},state=session(1))
        check(rendered['status']==200 and 'Voucher' in rendered['body'],'Voucher tab renders: '+tab)
        inspect_html(rendered['body'],'Voucher '+tab)
        (WORK/('voucher-'+tab+'.html')).write_text(rendered['body'],encoding='utf-8')
    values={'csrf':TOKEN,'code':'QA_NEW','discount_type':'percent','discount_value':'5','min_order':'100000','max_usage':'20','per_user_limit':'1','campaign_type':'standard','is_active':'1'}
    saved=request('admin/manage_vouchers.php','POST',post=values,state=session(1))
    check(saved['status'] in [302,303] and scalar("SELECT COUNT(*) FROM vouchers WHERE code='QA_NEW'")==1,'The admin voucher form creates a real voucher')
    duplicate=request('admin/manage_vouchers.php','POST',post=values,state=session(1))
    check(duplicate['status']==422 and scalar("SELECT COUNT(*) FROM vouchers WHERE code='QA_NEW'")==1,'Duplicate voucher submission preserves the original record')
    # New marketplace inventory, per-listing fulfillment and shop-funded coupons.
    db.execute("UPDATE products SET stock=5 WHERE id=20")
    db.execute("UPDATE resale_listings SET quantity_total=5 WHERE product_id=20")
    db.execute("UPDATE products SET stock=1 WHERE id=21")
    db.execute("INSERT INTO vouchers(code,discount_type,discount_value,min_order,max_usage,is_active,per_user_limit,new_customer_only,campaign_type,applies_to) VALUES ('MARKET50','fixed',50000,100000,20,1,2,0,'standard','market')")
    db.commit()
    response,data,_,_=order(basket((20,0,2),(21,0,1)),voucher_code='MARKET50',shipping_selection=json.dumps({'20':'delivery','21':'pickup'}),quoted_shipping_fee='60000')
    multi_id=int(data.get('order_id',0))
    check(response['status']==200 and data['success'] and scalar('SELECT stock FROM products WHERE id=20')==3,'Multi-quantity used goods reserve the requested number of units')
    check(scalar('SELECT shipping_method FROM orders WHERE id=?',(multi_id,))=='mixed' and scalar('SELECT shipping_fee FROM orders WHERE id=?',(multi_id,))==60000,'Each listing chooses its own fulfillment and delivery charges multiply by units')
    check(scalar('SELECT quantity FROM resale_sales WHERE order_id=? AND listing_id=1',(multi_id,))==2 and scalar('SELECT seller_amount FROM resale_sales WHERE order_id=? AND listing_id=1',(multi_id,))==900000,'Seller ledger snapshots total quantity and preserves the agreed proceeds after a market voucher')
    check(scalar('SELECT fulfillment_method FROM order_items WHERE order_id=? AND product_id=21',(multi_id,))=='pickup' and bool(scalar('SELECT fulfillment_area FROM order_items WHERE order_id=? AND product_id=21',(multi_id,))),'Each order item stores its selected fulfillment and pickup area')
    detail=request('user/orders.php',get={'id':str(multi_id)})
    check(detail['status']==200 and 'Hẹn nhận trực tiếp' in detail['body'] and 'Giao đến địa chỉ nhận' in detail['body'],'Customer order shows the delivery choice for every item')
    confirmation=request('checkout/thankyou.php',get={'order_id':str(multi_id),'code':scalar('SELECT order_code FROM orders WHERE id=?',(multi_id,))})
    check(confirmation['status']==200 and 'MARKET50' in confirmation['body'] and 'Hẹn nhận trực tiếp' in confirmation['body'],'Order confirmation displays the stored voucher and per-item fulfillment')
    missing=request('checkout/thankyou.php',get={'order_id':'999999','code':'missing'})
    check(missing['status']==404 and 'Không tìm thấy đơn hàng' in missing['body'],'Missing confirmation pages return a clean 404 without an invoice link or PHP warning')
    request('user/orders.php','POST',get={'id':str(multi_id)},post={'csrf':TOKEN,'cancel_order':'1','cancel_reason':'Kiểm thử số lượng','other_reason':''})
    check(scalar('SELECT stock FROM products WHERE id=20')==5 and scalar('SELECT stock FROM products WHERE id=21')==1,'Cancelling a multi-quantity order restores exactly its reserved units')
    response,data,_,_=order(basket((20,0,6)),quoted_shipping_fee='180000')
    check(response['status']==422 and scalar('SELECT stock FROM products WHERE id=20')==5,'Quantity above actual stock is rejected without a partial order')
    response,data,_,_=order(basket((20,0,1)),address='',shipping_selection=json.dumps({'20':'pickup'}),quoted_shipping_fee='0')
    check(data['success'] and scalar('SELECT shipping_method FROM orders WHERE id=?',(data['order_id'],))=='pickup','Pickup-only orders do not require a delivery address')
    response,data,_,_=order(basket((20,0,1)),shipping_selection=json.dumps({'999':'pickup'}),quoted_shipping_fee='0')
    check(response['status']==422,'A forged fulfillment entry for a product outside the basket is rejected')
    rendered_js=subprocess.run(['node',str(ROOT/'scripts/verify_inline_js.cjs'),str(WORK)],capture_output=True,text=True,encoding='utf-8',errors='replace')
    if rendered_js.returncode:raise AssertionError(rendered_js.stdout+rendered_js.stderr)
    print(rendered_js.stdout,end='')
    print(f'Completed {checks} route checks. SQLite adapter; no live data, browser or external service accessed.')
    print('Diagnostics:',WORK)
finally:
    db.close()
