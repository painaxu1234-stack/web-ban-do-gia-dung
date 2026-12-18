"""Real HTTP and concurrent MySQL checks on a disposable database only."""
from pathlib import Path
import http.cookiejar
import json
import os
import re
import secrets
import socket
import subprocess
import tempfile
import time
import urllib.error
import urllib.parse
import urllib.request

ROOT = Path(__file__).resolve().parents[1]
PHP = os.environ.get('PHP_BINARY', 'D:/xampp/php/php.exe')
DATABASE = 'giadung_notify_' + secrets.token_hex(5)
BASE = 'http://127.0.0.1:18948/web-ban-do-gia-dung'
ENV = os.environ.copy()
ENV.update(DB_NAME=DATABASE, APP_URL=BASE, OAUTH_LOCAL_URL=BASE, MAIL_DISABLED='1', CHAT_API_KEY='',
           CHAT_FALLBACK_API_KEY='', VNPAY_TMN_CODE='', VNPAY_HASH_SECRET='', GOOGLE_CLIENT_ID='',
           GOOGLE_CLIENT_SECRET='', FB_APP_ID='', FB_APP_SECRET='')
checks = []


def sql(query, parameters=()):
    code = "require 'config/config.php';$q=$pdo->prepare($argv[1]);$q->execute(json_decode($argv[2],true));echo json_encode($q->columnCount()?$q->fetchAll():['id'=>$pdo->lastInsertId()]);"
    return json.loads(subprocess.check_output([PHP, '-r', code, query, json.dumps(parameters)], cwd=ROOT, env=ENV))


def check(value, label):
    assert value, label
    checks.append(label)
    print('PASS ' + label, flush=True)


class Session:
    def __init__(self):
        self.client = urllib.request.build_opener(urllib.request.ProxyHandler({}), urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
        self.csrf = ''

    def request(self, path, data=None, payload=None):
        headers = {}
        if payload is not None:
            data = json.dumps(payload).encode()
            headers['Content-Type'] = 'application/json'
        elif data is not None:
            data = urllib.parse.urlencode(data).encode()
        try:
            response = self.client.open(urllib.request.Request(BASE+'/'+path, data, headers), timeout=15)
        except urllib.error.HTTPError as error:
            response = error
        with response:
            body = response.read().decode('utf-8')
            assert not re.search(r'Fatal error|Warning:|Uncaught \w+Error', body), body[:300]
            match = re.search(r'data-csrf="([a-f0-9]+)"', body)
            if match:
                self.csrf = match[1]
            return response.status, body

    def field(self, html, name):
        return re.search(r'<input\b(?=[^>]*name="'+re.escape(name)+r'")(?=[^>]*value="([^"]*)")[^>]*>', html)[1]

    def token(self, path):
        return self.field(self.request(path)[1],'csrf')

    def register(self, name, role):
        _, page = self.request('auth/register.php')
        self.request('auth/register.php', {'csrf':self.field(page,'csrf'),'username':name,'email':name+'@example.test',
            'password':'password','confirm_password':'password','role':role})
        self.login(name)

    def login(self, name):
        _, page = self.request('auth/login.php')
        _, page = self.request('auth/login.php', {'csrf':self.field(page,'csrf'),'username':name,'password':'password'})
        assert self.csrf and 'Tài khoản hoặc mật khẩu chưa đúng' not in page

    def api(self, endpoint, action, expected=200, **data):
        status, body = self.request(endpoint, payload={'csrf':self.csrf,'action':action,**data})
        result = json.loads(body)
        assert status == expected and result['success'] == (expected == 200), (action,status,result)
        return result

    def message(self, action, expected=200, **data):
        return self.api('ajax/market_messages.php',action,expected,**data)

    def chat(self, action, **data):
        return self.api('ajax/chat.php',action,**data)

    def notify(self, action='poll', expected=200, **data):
        return self.api('ajax/notifications.php',action,expected,**data)

    def order(self, product):
        status, body = self.request('cart/add.php', {'csrf':self.csrf,'product_id':product,'quantity':1,'buy_now':1,'ajax':1})
        assert status == 200 and json.loads(body)['success'], body
        _, page = self.request('checkout.php')
        data = {'csrf':self.csrf,'request_key':self.field(page,'request_key'),'fullname':'QA Seller Buyer','phone':'0900000001',
            'address':'123 Isolated Test Address, Test City','payment_method':'cod','quoted_shipping_fee':'30000'}
        status, body = self.request('cart/place_order.php',data)
        result = json.loads(body)
        assert status == 200 and result['success'], result
        return result, data


def listing(owner, title):
    listing_id = int(sql("INSERT INTO resale_listings(seller_id,category_id,title,description,price,image,state,max_commission_percent,item_condition,pickup_area,weight_grams,length_cm,width_cm,height_cm,policy_version) VALUES (?,7,?,'Working used appliance for isolated tests only',500000,'electrolux_cl07_2.jpg','pending',10,'good','Test City',1500,20,20,20,'2026-11-20')", [owner,title])['id'])
    status, body = admin.request('admin/resale.php', {'csrf':admin.form_token,'id':listing_id,'action':'approve','commission':10})
    assert status == 200, (status,re.findall(r'<p class="alert[^>]*>(.*?)</p>',body,re.S))
    return listing_id, sql('SELECT product_id FROM resale_listings WHERE id=?',[listing_id])[0]['product_id']


def race_orders(user_ids, product, temporary, quantity=1):
    gate = temporary/'gate'
    worker = temporary/'worker.php'
    worker.write_text('''<?php
ini_set('session.save_path',__DIR__);session_id(bin2hex(random_bytes(20)));session_start();
$job=json_decode(file_get_contents($argv[1]),true);$_SESSION=$job['session'];$_POST=$job['post'];$_GET=[];$_FILES=[];
$_SERVER['REQUEST_METHOD']='POST';$_SERVER['SCRIPT_NAME']='/web-ban-do-gia-dung/cart/place_order.php';$_SERVER['REQUEST_URI']=$_SERVER['SCRIPT_NAME'];$_SERVER['REMOTE_ADDR']='127.0.0.1';
touch($argv[1].'.ready');$end=microtime(true)+12;while(!is_file($argv[2])){if(microtime(true)>$end)exit(2);usleep(10000);}
require 'cart/place_order.php';
''', encoding='utf-8')
    processes = []
    for index, uid in enumerate(user_ids):
        key = secrets.token_hex(16)
        cart = {f'{product}_0':{'product_id':product,'variant_id':0,'qty':quantity}}
        job = {'session':{'user_id':uid,'csrf':'a'*64,'checkout_request_key':key,'checkout_cart_override':cart,'checkout_mode':'direct'},
            'post':{'csrf':'a'*64,'request_key':key,'fullname':'Concurrent Seller','phone':'0900000001','address':'123 Isolated Test Address','payment_method':'cod','quoted_shipping_fee':str(30000*quantity)}}
        path = temporary/f'job{index}.json';path.write_text(json.dumps(job),encoding='utf-8')
        processes.append(subprocess.Popen([PHP,str(worker),str(path),str(gate)],cwd=ROOT,env=ENV,stdout=subprocess.PIPE,stderr=subprocess.PIPE,creationflags=getattr(subprocess,'CREATE_NO_WINDOW',0)))
    deadline = time.monotonic()+10
    while len(list(temporary.glob('*.ready'))) < len(processes):
        if time.monotonic()>deadline:
            raise TimeoutError('Concurrent checkout workers did not become ready')
        time.sleep(.01)
    gate.touch()
    result=[]
    for process in processes:
        out, error = process.communicate(timeout=20)
        assert process.returncode == 0, error.decode(errors='replace')
        result.append(json.loads(out))
    return result


server = None
with tempfile.TemporaryDirectory(prefix='shop-notify-check-') as directory:
    temporary = Path(directory)
    log = open(temporary/'server.log','w',encoding='utf-8')
    try:
        with socket.socket() as probe:
            probe.bind(('127.0.0.1',18948))
        subprocess.run([PHP,'scripts/setup.php'],cwd=ROOT,env=ENV,check=True,stdout=subprocess.DEVNULL)
        server = subprocess.Popen([PHP,'-S','127.0.0.1:18948','-t',str(ROOT.parent)],cwd=ROOT,env=ENV,stdout=log,stderr=log,creationflags=getattr(subprocess,'CREATE_NO_WINDOW',0))
        admin = Session()
        for attempt in range(30):
            try:
                admin.request('auth/login.php');break
            except OSError:
                time.sleep(.1)
        assert server.poll() is None
        admin.login('admin')
        admin.form_token=admin.token('admin/manage_users.php')
        a,b,c,foreign = Session(),Session(),Session(),Session()
        a.register('notify_seller_a','seller');b.register('notify_seller_b','seller');c.register('notify_seller_c','seller');foreign.register('notify_buyer','customer')
        ids = {row['username']:row['id'] for row in sql("SELECT id,username FROM users WHERE username LIKE 'notify_%'")}
        aid,bid,cid = (ids['notify_seller_'+letter] for letter in ['a','b','c'])
        sql("UPDATE users SET phone='0900000001' WHERE id IN (?,?,?)",[aid,bid,cid])
        item,product = listing(bid,'Seller B used fan')
        own,own_product = listing(aid,'Seller A own appliance')
        check(a.notify()['total']==0 and b.notify()['total']==0,'new accounts start with no unread notifications')
        thread = a.message('start',listing=item)['thread']['id']
        check(a.message('read',id=thread)['thread']['name']=='@notify_seller_b','a seller can contact another seller as a buyer')
        key=secrets.token_hex(16)
        first=a.message('send',id=thread,message='Message one',key=key)['thread']['messages'][-1]['id']
        a.message('send',id=thread,message='Message one',key=key)
        check(b.notify()['total']==1 and a.notify()['total']==0,'incoming messages notify only their recipient and retries do not duplicate alerts')
        a.message('send',422,id=thread,message='Changed payload',key=key)
        b.message('send',422,id=thread,message='Different sender',key=key)
        check(b.notify()['total']==1,'conflicting reuse of a send key is rejected')
        second=a.message('send',id=thread,message='Message two',key=secrets.token_hex(16))['thread']['messages'][-1]['id']
        b.notify('read',kind='market',thread=thread,upto=first)
        check(b.notify()['total']==1 and b.notify()['items'][0]['message_id']==second,'reading an older cursor cannot consume a newer arrival')
        b.notify('read',kind='market',thread=thread,upto=second)
        b.notify('read',kind='market',thread=thread,upto=first)
        check(b.notify()['total']==0,'read cursors are monotonic and repeated acknowledgements are safe')
        another=Session();another.login('notify_seller_b')
        check(another.notify()['total']==0,'read state persists across independent login sessions')
        foreign.notify('read',404,kind='market',thread=thread,upto=second)
        foreign.notify('read',404,kind='staff',thread=1,upto=1)
        foreign.notify('poll',403,csrf='forged')
        check(foreign.notify()['total']==0,'unrelated users cannot see or acknowledge private messages, and CSRF is enforced')
        b.message('delete',id=thread)
        b.message('restore',id=thread)
        check(b.notify()['total']==0,'restoring a dismissed conversation does not resurrect old unread messages')
        b.message('delete',id=thread)
        a.message('send',id=thread,message='New after deletion',key=secrets.token_hex(16))
        check(b.notify()['total']==1 and b.message('queue')['threads'][0]['unread']==1,'new messages reopen deleted conversations with exactly the new unread count')
        b.notify('read',kind='market',thread=thread,upto=b.message('read',id=thread)['thread']['messages'][-1]['id'])
        values=[]
        for index in range(85):values.extend([thread,aid,'History '+str(index),secrets.token_hex(16)])
        sql('INSERT INTO marketplace_messages(thread_id,sender_id,body,client_key) VALUES '+','.join(['(?,?,?,?)']*85),values)
        page=b.message('read',id=thread)['thread']
        b.notify('read',kind='market',thread=thread,upto=page['messages'][-1]['id'])
        expected=sum(row['id']>page['messages'][-1]['id'] for row in sql('SELECT id FROM marketplace_messages WHERE thread_id=?',[thread]))
        check(page['more'] and b.notify()['total']==expected,'paginated history acknowledges only the page actually delivered')
        last=sql('SELECT MAX(id) AS id FROM marketplace_messages WHERE thread_id=?',[thread])[0]['id']
        b.notify('read',kind='market',thread=thread,upto=last)

        support=a.chat('handoff',key=secrets.token_hex(16))['thread']['id']
        check(any(x['kind']=='staff' and x['thread_id']==support for x in admin.notify()['items']),'customer handoff notifies support staff')
        admin_last=admin.chat('thread',id=support)['thread']['messages'][-1]['id']
        admin.notify('read',kind='staff',thread=support,upto=admin_last)
        check(not any(x['thread_id']==support and x['kind']=='staff' for x in admin.notify()['items']),'staff reading clears the support unread marker')
        admin.chat('reply',id=support,message='Staff response',key=secrets.token_hex(16))
        check(any(x['kind']=='support' for x in a.notify()['items']),'staff replies notify the customer on any page')
        response=a.chat('sync')['thread']['messages'][-1]['id']
        foreign.notify('read',404,kind='support',thread=support,upto=response)
        a.notify('read',kind='support',thread=support,upto=response)
        check(a.notify()['total']==0,'support read receipts belong to the actual conversation owner')
        admin2=Session();admin2.register('notify_staff_two','customer')
        sql("UPDATE users SET role='admin' WHERE username='notify_staff_two'")
        admin2.request('admin/chat.php')
        check(any(x['kind']=='staff' for x in admin2.notify()['items']),'one administrator reading does not clear another administrator unread state')
        anonymous=Session();anonymous.request('pages/support.php')
        guest_thread=anonymous.chat('handoff',key=secrets.token_hex(16))['thread']['id']
        admin.chat('reply',id=guest_thread,message='First guest reply',key=secrets.token_hex(16))
        guest_reply=anonymous.chat('sync')['thread']['messages'][-1]['id']
        anonymous.notify('read',kind='support',thread=guest_thread,upto=guest_reply)
        admin.chat('reply',id=guest_thread,message='Unread guest reply',key=secrets.token_hex(16))
        anonymous.login('notify_seller_a');anonymous.chat('sync')
        check(anonymous.notify()['total']==1 and anonymous.notify()['items'][0]['preview']=='Unread guest reply','guest history merging preserves both read and unread support receipts')
        a.notify('read',kind='support',thread=support,upto=a.chat('sync')['thread']['messages'][-1]['id'])

        status,body=a.request('cart/add.php',{'csrf':a.csrf,'product_id':own_product,'quantity':1,'ajax':1})
        check(status==422 and not json.loads(body)['success'],'seller self-purchase is blocked at the server')
        order,submitted=a.order(product)
        oid=order['order_id']
        check(sql('SELECT user_id FROM orders WHERE id=?',[oid])[0]['user_id']==aid,'a seller can purchase another seller listing through real checkout')
        sale=sql('SELECT * FROM resale_sales WHERE order_id=?',[oid])[0]
        check(str(sale['seller_amount'])=='450000.00' and sql('SELECT shipping_fee FROM orders WHERE id=?',[oid])[0]['shipping_fee']=='30000.00','seller-to-seller checkout preserves commission and delivery charges')
        _,retry=a.request('cart/place_order.php',submitted)
        check(json.loads(retry)['order_id']==oid and sql('SELECT stock FROM products WHERE id=?',[product])[0]['stock']==0,'duplicate seller checkout creates one order and one stock deduction')
        check('Nhắn người bán' in a.request('user/orders.php?id='+str(oid))[1] and b.message('start',listing=item,order=oid)['thread']['id']==thread,'both sides retain the same direct conversation after a seller purchase')
        cancel_token=a.token('user/orders.php?id='+str(oid))
        a.request('user/orders.php?id='+str(oid),{'csrf':cancel_token,'cancel_order':1,'cancel_reason':'Kiểm thử hủy đơn','other_reason':''})
        a.request('user/orders.php?id='+str(oid),{'csrf':cancel_token,'cancel_order':1,'cancel_reason':'Kiểm thử hủy đơn','other_reason':''})
        check(sql('SELECT stock FROM products WHERE id=?',[product])[0]['stock']==1,'seller cancellation restores the used item once')
        replacement,_=a.order(product);replacement_id=replacement['order_id']
        for state in ['processing','shipping','delivered','completed']:
            admin.request('admin/order_detail.php?id='+str(replacement_id),{'csrf':admin.form_token,'status':state,**({'confirm_cod':1} if state=='completed' else {})})
        wallet_token=b.token('user/seller-wallet.php')
        b.request('user/seller-wallet.php',{'csrf':wallet_token,'action':'bank','bank_name':'QA Bank','account_number':'00123456789','account_holder':'QA Seller B'})
        replacement_sale=sql('SELECT id FROM resale_sales WHERE order_id=?',[replacement_id])[0]['id']
        status,_=b.request('user/seller-wallet.php',{'csrf':wallet_token,'action':'request','sale_id':replacement_sale})
        admin.request('admin/resale.php?view=sales',{'csrf':admin.form_token,'action':'payout','id':replacement_sale,'reference':'QA-SELLER-TO-SELLER','confirm_payout':1})
        check(status==200 and 'QA-SELLER-TO-SELLER' in b.request('user/seller-wallet.php')[1],'seller-to-seller order completion and seller payout follow the full workflow')
        check('Tin bán của tôi' in a.request('user/profile.php')[1] and sql('SELECT role FROM users WHERE id=?',[aid])[0]['role']=='seller','buying from another seller preserves the buyer selling rights')
        competing,competing_product=listing(bid,'One used item for concurrent sellers')
        raced=race_orders([aid,cid],competing_product,temporary)
        check(sum(bool(x['success']) for x in raced)==1 and sql('SELECT stock FROM products WHERE id=?',[competing_product])[0]['stock']==0,'two sellers competing concurrently for one used item cannot oversell')
        check(len(sql('SELECT id FROM resale_sales WHERE listing_id=?',[competing]))==1,'concurrent checkout leaves one consistent seller ledger entry')
        multiple,multiple_product=listing(bid,'Three identical used items for concurrent buyers')
        sql('UPDATE resale_listings SET quantity_total=3 WHERE id=?',[multiple]);sql('UPDATE products SET stock=3 WHERE id=?',[multiple_product])
        batch=temporary/'multiple';batch.mkdir()
        raced=race_orders([aid,cid],multiple_product,batch,quantity=2)
        check(sum(bool(x['success']) for x in raced)==1 and sql('SELECT stock FROM products WHERE id=?',[multiple_product])[0]['stock']==1,'concurrent buyers reserving two out of three used units cannot oversell')
        record=sql('SELECT quantity,seller_amount FROM resale_sales WHERE listing_id=?',[multiple])
        check(len(record)==1 and record[0]['quantity']==2 and str(record[0]['seller_amount'])=='900000.00','concurrent multi-unit purchase produces one correctly totaled seller entitlement')
        b.message('send',id=thread,message='Pending after migration',key=secrets.token_hex(16))
        unread=a.notify()['total']
        subprocess.run([PHP,'scripts/setup.php'],cwd=ROOT,env=ENV,check=True,stdout=subprocess.DEVNULL)
        check(unread>0 and a.notify()['total']==unread,'re-running migrations preserves new unread notifications')
        print(f'Completed {len(checks)} notification and seller workflow checks. Live data untouched.',flush=True)
    finally:
        if server:
            server.terminate();server.wait(timeout=10)
        log.close()
        assert re.fullmatch(r'giadung_notify_[a-f0-9]{10}',DATABASE)
        subprocess.run([PHP,'-r',"require 'config/config.php';$pdo->exec('DROP DATABASE `'.$argv[1].'`');",DATABASE],cwd=ROOT,env=ENV,check=True)
