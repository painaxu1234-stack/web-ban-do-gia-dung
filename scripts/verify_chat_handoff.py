"""End-to-end chat test. Run only against a fresh, isolated shop database on port 18942."""
import http.cookiejar
import json
import re
import secrets
import urllib.error
import urllib.parse
import urllib.request

BASE = 'http://127.0.0.1:18942/web-ban-do-gia-dung'


class ShopSession:
    def __init__(self):
        self.browser = urllib.request.build_opener(
            urllib.request.ProxyHandler({}),
            urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()),
        )
        self.token = None

    def request(self, path, data=None, is_json=False):
        headers = {}
        payload = None
        if data is not None:
            payload = json.dumps(data).encode() if is_json else urllib.parse.urlencode(data).encode()
            headers['Content-Type'] = 'application/json' if is_json else 'application/x-www-form-urlencoded'
        req = urllib.request.Request(BASE + '/' + path, payload, headers)
        try:
            response = self.browser.open(req, timeout=38)
        except urllib.error.HTTPError as error:
            response = error
        with response:
            return response.status, response.read().decode('utf-8')

    def widget(self):
        status, html = self.request('pages/support.php')
        assert status == 200, html[:200]
        assert 'Hotline miễn phí' in html and 'faqPro' in html and 'chatHandoff' in html
        self.token = re.search(r'id="shopChat"[^>]*data-csrf="([^"]+)"', html)[1]
        return html

    def login(self, user, password='password'):
        status, html = self.request('auth/login.php')
        assert status == 200
        csrf = re.search(r'name="csrf" value="([^"]+)"', html)[1]
        status, html = self.request('auth/login.php', {'username':user, 'password':password, 'csrf':csrf})
        assert status == 200 and 'Tài khoản hoặc mật khẩu chưa đúng' not in html
        self.widget()

    def register(self, username, password):
        status, html = self.request('auth/register.php')
        assert status == 200
        csrf = re.search(r'name="csrf" value="([^"]+)"', html)[1]
        status, html = self.request('auth/register.php', {
            'username': username, 'email': username + '@example.test',
            'password': password, 'confirm_password': password, 'csrf': csrf,
        })
        assert status == 200 and 'Tạo tài khoản thành công' in html

    def chat(self, action, expected=200, **payload):
        status, html = self.request('ajax/chat.php', {'action':action, 'csrf':self.token, **payload}, True)
        reply = json.loads(html)
        assert status == expected, (status, reply)
        assert reply['success'] == (expected == 200), reply
        return reply

    def send(self, message, **kwargs):
        return self.chat('send', message=message, key=secrets.token_hex(16), **kwargs)


def entries(thread):
    return [(entry['role'], entry['text']) for entry in thread['messages']]


staff = ShopSession()
staff.login('admin')
status, html = staff.request('admin/chat.php')
assert status == 200 and 'Hỗ trợ khách hàng' in html and 'admin-chat.js' in html

username = 'qa_chat_' + secrets.token_hex(4)
password = 'fixture-' + secrets.token_hex(8)
customer = ShopSession()
customer.register(username, password)
customer.login(username, password)
assert customer.request('admin/chat.php')[0] == 403
assert customer.chat('sync')['thread']['id'] == 0
customer.chat('queue', 403)
customer.chat('send', 403, csrf='wrong')
customer.chat('send', 422, message='x'*1001, key=secrets.token_hex(16))
initial = customer.send('Xin chào')['thread']
thread_id = initial['id']
assert [entry[0] for entry in entries(initial)] == ['customer','bot']
assert staff.chat('thread', id=thread_id)['thread']['messages'] == initial['messages']
print('PASS: customer sees bot reply and administrator sees complete initial transcript', flush=True)

catalog = customer.send('Tư vấn tủ lạnh dưới 10 triệu')
assert catalog['reply'] and catalog['thread']['id'] == thread_id
assert catalog['products'] and all(0 < item['price'] <= 10000000 for item in catalog['products'])
print('PASS: catalog advice and product links (response mode: '+catalog['mode']+')', flush=True)

order = customer.send('Theo dõi đơn hàng')
assert order['reply'] and order['thread']['messages'][-2]['text'] == 'Theo dõi đơn hàng'
waiting = customer.send('Cho mình nói chuyện với nhân viên hỗ trợ nhé')['thread']
assert waiting['id'] == thread_id and waiting['state'] == 'waiting'
assert 'đợi một chút' in waiting['messages'][-1]['text']
queue = staff.chat('queue')['threads']
assert queue[0]['id'] == thread_id and queue[0]['state'] == 'waiting'
handoff_key = secrets.token_hex(16)
assert customer.chat('handoff', key=handoff_key)['thread']['messages'] == waiting['messages']
print('PASS: typed human handoff, wait acknowledgement, queue priority, duplicate handoff suppressed', flush=True)

extra = customer.send('Kiểm thử: khách nhắn thêm khi chờ')['thread']
assert extra['state'] == 'waiting' and len(extra['messages']) == len(waiting['messages']) + 1
reply_key = secrets.token_hex(16)
answer = 'Kiểm thử: nhân viên đã tiếp nhận và đang hỗ trợ.'
staff_reply = staff.chat('reply', id=thread_id, message=answer, key=reply_key)['thread']
assert staff_reply['state'] == 'staff' and entries(staff_reply)[-1] == ('staff', answer)
repeated = staff.chat('reply', id=thread_id, message=answer, key=reply_key)['thread']
assert repeated['messages'] == staff_reply['messages']
increment = customer.chat('sync', thread=thread_id, version=extra['version'], after=extra['messages'][-1]['id'])['thread']
assert entries(increment) == [('staff',answer)]
second = customer.send('Kiểm thử: khách tiếp tục nhắn sau khi admin trả lời')['thread']
assert second['state'] == 'staff' and len(second['messages']) == len(staff_reply['messages']) + 1
assert staff.chat('thread', id=thread_id)['thread']['messages'] == second['messages']
print('PASS: bidirectional messages, push via polling cursor, deduplication and no bot interruption during human support', flush=True)

reset = staff.chat('resume', id=thread_id)['thread']
assert reset['state'] == 'bot' and reset['messages'][-1]['role'] == 'system'
assert customer.send('Cảm ơn')['thread']['messages'][-1]['role'] == 'bot'
other_device = ShopSession()
other_device.login(username, password)
assert other_device.chat('sync')['thread']['id'] == thread_id
assert ('staff', answer) in entries(other_device.chat('sync')['thread'])
print('PASS: staff closes handoff, bot resumes, transcript persists across independent login sessions', flush=True)

foreign = ShopSession()
foreign.widget()
assert foreign.chat('sync', thread=thread_id)['thread']['id'] == 0
foreign.chat('thread', 403, id=thread_id)
foreign.chat('reply', 403, id=thread_id, message='Không được gửi', key=secrets.token_hex(16))
anonymous = foreign.chat('handoff', key=secrets.token_hex(16))['thread']
assert anonymous['id'] != thread_id and anonymous['state'] == 'waiting'
foreign.send('Kiểm thử: khách vãng lai nhắn thêm')
assert not any('vãng lai' in text for _, text in entries(customer.chat('sync')['thread']))
foreign.login(username, password)
merged = foreign.chat('sync')['thread']
assert merged['id'] == thread_id and merged['version'] > extra['version']
assert ('staff', answer) in entries(merged)
assert any('vãng lai' in text for _, text in entries(merged))
assert staff.chat('thread', 404, id=anonymous['id'])
assert sum(thread['id'] == thread_id for thread in staff.chat('queue')['threads']) == 1
print('PASS: customer isolation, forged ID ignored, unauthorized staff operations blocked, guest history merged into the same customer thread', flush=True)

status, html = customer.request('pages/support.php')
csrf = re.search(r'name="csrf" value="([^"]+)"', html)[1]
req_key = re.search(r'name="request_token" value="([^"]+)"', html)[1]
status, html = customer.request('pages/support.php', {
    'csrf':csrf, 'request_token':req_key, 'name':'Khach QA', 'phone':'0901008888',
    'email':'qa-support@example.test', 'message':'Kiểm thử biểu mẫu cũ sau khi khôi phục giao diện.',
})
assert status == 200 and 'Đã gửi yêu cầu #' in html
assert any('Kiểm thử biểu mẫu cũ' in text for _, text in entries(customer.chat('sync')['thread']))
print('PASS: support form appends to the same support conversation', flush=True)
