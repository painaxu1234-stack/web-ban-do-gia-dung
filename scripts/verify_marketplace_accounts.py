"""Exercise registration, support, private messages and payouts on a disposable MySQL database."""
from pathlib import Path
import http.cookiejar
import json
import os
import re
import secrets
import subprocess
import tempfile
import time
import urllib.error
import urllib.parse
import urllib.request

ROOT = Path(__file__).resolve().parents[1]
PHP = os.environ.get('PHP_BINARY', 'D:/xampp/php/php.exe')
DATABASE = 'giadung_verify_' + secrets.token_hex(5)
BASE = 'http://127.0.0.1:18946/web-ban-do-gia-dung'
ENV = os.environ.copy()
ENV.update(DB_NAME=DATABASE, APP_URL=BASE, OAUTH_LOCAL_URL=BASE, MAIL_DISABLED='1',
           CHAT_API_KEY='', CHAT_FALLBACK_API_KEY='', GOOGLE_CLIENT_ID='', GOOGLE_CLIENT_SECRET='',
           FB_APP_ID='', FB_APP_SECRET='', VNPAY_TMN_CODE='', VNPAY_HASH_SECRET='')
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

    def request(self, path, data=None, payload=None):
        headers = {}
        if payload is not None:
            data = json.dumps(payload).encode()
            headers['Content-Type'] = 'application/json'
        elif data is not None:
            data = urllib.parse.urlencode(data).encode()
        try:
            response = self.client.open(urllib.request.Request(BASE + '/' + path, data, headers), timeout=15)
        except urllib.error.HTTPError as error:
            response = error
        with response:
            text = response.read().decode('utf-8')
            assert not re.search(r'Fatal error|Warning:|Uncaught \w+Error', text), text[:500]
            return response.status, text

    def field(self, html, name):
        return re.search(r'<input\b(?=[^>]*name="' + re.escape(name) + r'")(?=[^>]*value="([^"]*)")[^>]*>', html)[1]

    def binary(self, path):
        try:
            response=self.client.open(BASE+'/'+path,timeout=15)
        except urllib.error.HTTPError as error:
            response=error
        with response:
            return response.status,response.headers,response.read()

    def login(self, username):
        _, html = self.request('auth/login.php')
        status, html = self.request('auth/login.php', {'csrf':self.field(html, 'csrf'), 'username':username, 'password':'password'})
        assert status == 200 and 'Tài khoản hoặc mật khẩu chưa đúng' not in html
        self.csrf = re.search(r'id="shopChat"[^>]*data-csrf="([^"]+)"', html)[1]

    def register(self, username, role):
        _, html = self.request('auth/register.php')
        return self.request('auth/register.php', {'csrf':self.field(html, 'csrf'), 'username':username,
            'email':username+'@example.test', 'password':'password', 'confirm_password':'password', 'role':role})

    def api(self, endpoint, action, expected=200, **data):
        status, body = self.request(endpoint, payload={'csrf':self.csrf, 'action':action, **data})
        result = json.loads(body)
        assert status == expected, (endpoint, action, status, result)
        assert result['success'] == (expected == 200), result
        return result

    def chat(self, action, expected=200, **data):
        return self.api('ajax/chat.php', action, expected, **data)

    def message(self, action, expected=200, **data):
        return self.api('ajax/market_messages.php', action, expected, **data)


server = None
with tempfile.TemporaryDirectory(prefix='shop-accounts-audit-') as temporary:
    log = open(Path(temporary)/'server.log', 'w', encoding='utf-8')
    try:
        subprocess.run([PHP, 'scripts/setup.php'], cwd=ROOT, env=ENV, check=True, stdout=subprocess.DEVNULL)
        server = subprocess.Popen([PHP, '-S', '127.0.0.1:18946', '-t', str(ROOT.parent)], cwd=ROOT, env=ENV,
                                  stdout=log, stderr=log, creationflags=getattr(subprocess, 'CREATE_NO_WINDOW', 0))
        guest = Session()
        for attempt in range(30):
            try:
                guest.request('auth/register.php')
                break
            except OSError:
                time.sleep(0.1)
        buyer, seller, other, admin = Session(), Session(), Session(), Session()
        buyer.register('qa_buyer', 'customer')
        seller.register('qa_seller', 'seller')
        other.register('qa_other', 'customer')
        guest.register('qa_forged', 'admin')
        check(not sql("SELECT id FROM users WHERE username='qa_forged'"), 'registration rejects an administrator role')
        roles = {row['username']:row['role'] for row in sql("SELECT username,role FROM users WHERE username IN ('qa_buyer','qa_seller')")}
        check(roles == {'qa_buyer':'customer','qa_seller':'seller'}, 'registration persists the selected buyer or seller role')
        for session, name in [(buyer,'qa_buyer'), (seller,'qa_seller'), (other,'qa_other'), (admin,'admin')]:
            session.login(name)
        buyer_id = sql("SELECT id FROM users WHERE username='qa_buyer'")[0]['id']
        seller_id = sql("SELECT id FROM users WHERE username='qa_seller'")[0]['id']
        check(buyer.request('user/resale.php')[0] == 403 and buyer.request('user/seller-wallet.php')[0] == 403, 'buyers cannot open selling or bank-account pages')
        _, form = buyer.request('user/profile.php')
        buyer_csrf = buyer.field(form, 'csrf')
        check(buyer.request('user/resale.php', {'csrf':buyer_csrf, 'title':'Forged sale'})[0] == 403, 'forged buyer POST cannot create a listing')
        check('Tin bán của tôi' not in form and 'Tiền bán hàng' not in form, 'buyer navigation exposes purchase and messaging functions')
        check(seller.request('user/resale.php')[0] == 200, 'seller accounts can open selling functions')

        sql("UPDATE users SET phone='0900000001' WHERE id=?", [seller_id])
        listing_id = int(sql("INSERT INTO resale_listings(seller_id,category_id,title,description,price,image,state,max_commission_percent,item_condition,pickup_area,weight_grams,length_cm,width_cm,height_cm,policy_version) VALUES (?,7,'QA Fan','A working fan for an isolated test only',500000,'electrolux_cl07_2.jpg','pending',10,'good','Test area',1500,20,20,20,'2026-11-20')", [seller_id])['id'])
        _, page = admin.request('admin/resale.php')
        admin_csrf = admin.field(page, 'csrf')
        admin.request('admin/resale.php', {'csrf':admin_csrf, 'id':listing_id, 'action':'approve', 'commission':10})
        product_id = sql('SELECT product_id FROM resale_listings WHERE id=?', [listing_id])[0]['product_id']
        status, _ = admin.request('admin/manage_users.php', {'csrf':admin_csrf,'user_id':seller_id,'role':'customer'})
        check(status == 422 and sql('SELECT role FROM users WHERE id=?',[seller_id])[0]['role'] == 'seller', 'active sellers retain selling rights when an incompatible role change is attempted')
        check('@qa_seller' in buyer.request('products/detail.php?id='+str(product_id))[1], 'listings identify the seller by their account name')
        check(buyer.message('start', listing=listing_id)['thread']['name'] == '@qa_seller', 'buyers can start a direct conversation with the listing seller')
        thread_id = buyer.message('start', listing=listing_id)['thread']['id']
        key = secrets.token_hex(16)
        buyer.message('send', id=thread_id, message='Is this fan available?', key=key)
        buyer.message('send', id=thread_id, message='Is this fan available?', key=key)
        check(len(seller.message('read', id=thread_id)['thread']['messages']) == 1, 'message retries do not duplicate the message')
        check(seller.message('queue')['threads'][0]['name'] == '@qa_buyer', 'sellers see the buyer account name in their inbox')
        seller.message('send', id=thread_id, message='Yes, it is available.', key=secrets.token_hex(16))
        check(buyer.message('read', id=thread_id)['thread']['messages'][-1]['name'] == '@qa_seller', 'direct replies show the actual sender account')
        other.message('read', 404, id=thread_id)
        other.message('send', 404, id=thread_id, message='Forged', key=secrets.token_hex(16))
        other.message('delete', 404, id=thread_id)
        buyer.message('send', 403, id=thread_id, message='Bad CSRF', key=secrets.token_hex(16), csrf='bad')
        check(len(buyer.message('read', id=thread_id)['thread']['messages']) == 2, 'unrelated accounts cannot read, write or delete the conversation')
        buyer.message('delete', id=thread_id)
        check(not buyer.message('queue')['threads'] and seller.message('queue')['threads'], 'deleting a conversation hides it only for that participant')
        buyer.message('restore', id=thread_id)
        check(buyer.message('queue')['threads'], 'participants can restore a deleted conversation')

        guidance = buyer.chat('send', message='Mình muốn liên hệ với người bán', key=secrets.token_hex(16))
        check(guidance['thread']['state'] == 'bot' and 'Nhắn người bán' in guidance['reply'], 'seller contact questions direct buyers to the seller instead of requesting shop staff')
        guidance = buyer.chat('send', message='Người bán nhận tiền bằng cách nào?', key=secrets.token_hex(16))
        check('Tiền bán hàng' in guidance['reply'] and 'chuyển khoản bên ngoài' in guidance['reply'], 'chat explains the actual seller payout process')
        buyer.chat('handoff', key=secrets.token_hex(16))
        support_thread = buyer.chat('sync')['thread']['id']
        _, page = buyer.request('pages/support.php')
        buyer.request('pages/support.php', {'csrf':buyer.field(page,'csrf'), 'request_token':buyer.field(page,'request_token'),
            'name':'QA Buyer', 'phone':'0900000002', 'email':'buyer@example.test', 'message':'Please help with this isolated test request.'})
        support = buyer.chat('sync')['thread']
        check(support['id'] == support_thread and any('isolated test request' in message['text'] for message in support['messages']), 'support forms and chat share the same conversation')
        check(any(item['name'] == '@qa_buyer' for item in admin.chat('queue')['threads']), 'support inbox displays the account name')
        sql('UPDATE users SET username=?,display_name=? WHERE id=?',['facebook_'+'a'*16,'vamp king',buyer_id])
        named=next(item for item in admin.chat('queue')['threads'] if item['id']==support_thread)
        check(named['name']=='vamp king' and admin.chat('thread',id=support_thread)['thread']['name']=='vamp king', 'social customer names have no internal number in the inbox or conversation')
        sql('UPDATE users SET username=?,display_name=? WHERE id=?',['qa_buyer','qa_buyer',buyer_id])
        admin.chat('reply', id=support_thread, message='The shop has received your request.', key=secrets.token_hex(16))
        check(buyer.chat('sync')['thread']['messages'][-1]['text'] == 'The shop has received your request.', 'shop replies reach the same customer chat')
        admin.chat('delete', id=support_thread)
        check(all(item['id'] != support_thread for item in admin.chat('queue')['threads']), 'deleted support conversations leave the active inbox')
        check(any(item['id'] == support_thread for item in admin.chat('queue', deleted=True)['threads']), 'deleted support conversations remain recoverable in trash')
        admin.chat('restore', id=support_thread)
        buyer.chat('delete', 403, id=support_thread)
        check(buyer.chat('sync')['thread']['messages'], 'admin deletion preserves customer support history')

        buyer.request('cart/add.php', {'csrf':buyer.csrf, 'product_id':product_id, 'quantity':1, 'ajax':1})
        _, page = buyer.request('checkout.php')
        status, body = buyer.request('cart/place_order.php', {'csrf':buyer.csrf, 'request_key':buyer.field(page,'request_key'),
            'fullname':'QA Buyer', 'phone':'0900000002', 'address':'123 Test Address, Test City', 'payment_method':'cod', 'quoted_shipping_fee':'30000'})
        order = json.loads(body)
        check(status == 200 and order['success'], 'a buyer can purchase the seller listing through checkout')
        order_id = order['order_id']
        owner_invoice=buyer.request('user/invoice.php?id='+str(order_id))
        admin_invoice=admin.request('admin/invoice.php?id='+str(order_id))
        check(owner_invoice[0]==admin_invoice[0]==200 and all('assets/css/invoice.css' in page and 'invoice-paper' in page for page in [owner_invoice[1],admin_invoice[1]]), 'customer and administrator invoices use the shared invoice layout')
        pdf_status,pdf_headers,pdf_bytes=buyer.binary('user/invoice.php?id='+str(order_id)+'&format=pdf')
        check(pdf_status==200 and pdf_headers.get_content_type()=='application/pdf' and pdf_bytes.startswith(b'%PDF-1.4') and 'no-store' in pdf_headers['Cache-Control'], 'the owner downloads a private valid PDF invoice')
        denied,_,denied_bytes=other.binary('user/invoice.php?id='+str(order_id)+'&format=pdf')
        check(denied==404 and not denied_bytes.startswith(b'%PDF'), 'another customer cannot download the invoice PDF')
        admin_status,_,admin_pdf=admin.binary('admin/invoice.php?id='+str(order_id)+'&format=pdf')
        check(admin_status==200 and admin_pdf==pdf_bytes, 'administrator and customer downloads preserve exactly the same invoice data and rendering')
        sale_id = sql('SELECT id FROM resale_sales WHERE order_id=?', [order_id])[0]['id']
        check('Nhắn người bán' in buyer.request('user/orders.php?id='+str(order_id))[1], 'order details retain a direct seller contact link')
        check(seller.message('start', listing=listing_id, order=order_id)['thread']['id'] == thread_id, 'seller order contact returns the same buyer conversation')
        other.message('start', 404, listing=listing_id, order=order_id)
        _, page = seller.request('user/seller-wallet.php')
        seller_csrf = seller.field(page, 'csrf')
        seller.request('user/seller-wallet.php', {'csrf':seller_csrf, 'action':'bank', 'bank_name':'Test Bank', 'account_number':'00123456789', 'account_holder':'QA Seller'})
        check(sql('SELECT account_number FROM seller_bank_accounts WHERE user_id=?',[seller_id])[0]['account_number'] == '00123456789', 'seller bank details preserve leading zeroes')
        status, _ = seller.request('user/seller-wallet.php', {'csrf':seller_csrf, 'action':'request', 'sale_id':sale_id})
        check(status == 422, 'payout requests are blocked before completed paid fulfillment')
        for state in ['processing','shipping','delivered','completed']:
            data = {'csrf':admin_csrf, 'status':state}
            if state == 'completed': data['confirm_cod'] = 1
            admin.request('admin/order_detail.php?id='+str(order_id), data)
        status, _ = admin.request('admin/resale.php?view=sales', {'csrf':admin_csrf, 'action':'payout', 'id':sale_id, 'reference':'QA-TRANSFER', 'confirm_payout':1})
        check(status == 422, 'admin settlement requires the seller destination request')
        status, _ = seller.request('user/seller-wallet.php', {'csrf':seller_csrf, 'action':'request', 'sale_id':sale_id})
        check(status == 200, 'seller can request payment for a completed collected order')
        seller.request('user/seller-wallet.php', {'csrf':seller_csrf, 'action':'bank', 'bank_name':'Different Bank', 'account_number':'999999999', 'account_holder':'QA Seller'})
        check(sql('SELECT account_number FROM seller_payout_requests WHERE sale_id=?',[sale_id])[0]['account_number'] == '00123456789', 'submitted payout destinations are frozen against later profile changes')
        check('00123456789' in admin.request('admin/resale.php?view=sales')[1], 'admin sees the exact bank destination to pay')
        data = {'csrf':admin_csrf,'action':'payout','id':sale_id,'reference':'QA-TRANSFER','confirm_payout':1}
        check(admin.request('admin/resale.php?view=sales',data)[0] == 200, 'admin can record an explicitly confirmed external transfer')
        check(admin.request('admin/resale.php?view=sales',data)[0] == 422, 'settlement cannot be recorded twice')
        check('QA-TRANSFER' in seller.request('user/seller-wallet.php')[1], 'seller sees paid status and the transfer reference')
        check(sql('SELECT seller_amount FROM resale_sales WHERE id=?',[sale_id])[0]['seller_amount'] == '450000.00', 'seller proceeds retain the agreed price less commission')
        shop_item = sql('SELECT p.id,v.id AS variant FROM products p JOIN product_variants v ON v.product_id=p.id WHERE p.stock>0 AND v.stock>0 AND p.id NOT IN (SELECT product_id FROM resale_listings WHERE product_id IS NOT NULL) LIMIT 1')[0]
        seller.request('cart/add.php', {'csrf':seller.csrf, 'product_id':shop_item['id'], 'variant_id':shop_item['variant'], 'quantity':1, 'ajax':1})
        _, page = seller.request('checkout.php')
        status, body = seller.request('cart/place_order.php', {'csrf':seller.csrf, 'request_key':seller.field(page,'request_key'),
            'fullname':'QA Seller', 'phone':'0900000001', 'address':'123 Test Address, Test City', 'payment_method':'cod', 'quoted_shipping_fee':'0'})
        check(status == 200 and json.loads(body)['success'], 'seller accounts can also buy shop products')
        sql("INSERT INTO support_requests(request_token,name,phone,email,message,reply,answered_at) VALUES (?,'Named Guest','0900000003','guest@example.test','Legacy guest support request','Legacy staff answer',NOW())", [secrets.token_hex(16)])
        subprocess.run([PHP,'scripts/setup.php'],cwd=ROOT,env=ENV,check=True,stdout=subprocess.DEVNULL)
        check(len(buyer.chat('sync')['thread']['messages']) == len(support['messages'])+1, 're-running migrations preserves messages without duplicating imported requests')
        legacy = next(item for item in admin.chat('queue')['threads'] if item['name']=='Named Guest')
        legacy_messages = admin.chat('thread', id=legacy['id'])['thread']['messages']
        check([message['text'] for message in legacy_messages][-1] == 'Legacy staff answer', 'legacy named guest requests and staff replies migrate into the unified inbox')
        check(sql('SELECT role FROM users WHERE id=?',[buyer_id])[0]['role'] == 'customer', 're-running migrations preserves buyer-only accounts')
        print(f'Completed {len(checks)} marketplace account checks. Live data untouched.', flush=True)
    finally:
        if server:
            server.terminate()
            server.wait(timeout=10)
        log.close()
        assert re.fullmatch(r'giadung_verify_[a-f0-9]{10}', DATABASE)
        subprocess.run([PHP,'-r',"require 'config/config.php';$pdo->exec('DROP DATABASE `'.$argv[1].'`');",DATABASE],cwd=ROOT,env=ENV,check=True)
