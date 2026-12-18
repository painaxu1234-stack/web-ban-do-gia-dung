"""Review editing and attachment cleanup on an isolated MariaDB database only."""
from pathlib import Path
import base64, html, http.cookiejar, json, os, re, secrets, subprocess, sys, tempfile, time
import urllib.request, urllib.parse, urllib.error

sys.stdout.reconfigure(encoding='utf-8')
ROOT=Path(__file__).resolve().parents[1]
PHP=os.environ.get('PHP_BINARY','D:/xampp/php/php.exe')
DB='giadung_review_'+secrets.token_hex(5)
BASE='http://127.0.0.1:18950/web-ban-do-gia-dung'
ENV=os.environ.copy();ENV.update(DB_NAME=DB,APP_URL=BASE,OAUTH_LOCAL_URL=BASE,MAIL_DISABLED='1',
 CHAT_API_KEY='',CHAT_FALLBACK_API_KEY='',GOOGLE_CLIENT_ID='',GOOGLE_CLIENT_SECRET='',FB_APP_ID='',FB_APP_SECRET='',VNPAY_TMN_CODE='',VNPAY_HASH_SECRET='')
created=[];checks=[];server=None
PNG=base64.b64decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aD1sAAAAASUVORK5CYII=')

def sql(query,args=()):
 code="require 'config/config.php';$q=$pdo->prepare($argv[1]);$q->execute(json_decode($argv[2],true));echo json_encode($q->columnCount()?$q->fetchAll():['id'=>$pdo->lastInsertId()]);"
 return json.loads(subprocess.check_output([PHP,'-r',code,query,json.dumps(args)],cwd=ROOT,env=ENV))
def check(ok,label):
 assert ok,label
 checks.append(label);print('PASS '+label,flush=True)
def field(body,name):
 return html.unescape(re.search(r'<input\b(?=[^>]*name="'+re.escape(name)+r'")(?=[^>]*value="([^"]*)")[^>]*>',body)[1])
class Client:
 def __init__(self):self.browser=urllib.request.build_opener(urllib.request.ProxyHandler({}),urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
 def request(self,path,data=None,file=None):
  headers={}
  if file:
   boundary='ReviewAudit'+secrets.token_hex(12);chunks=[]
   for k,v in data.items():chunks.append(f'--{boundary}\r\nContent-Disposition: form-data; name="{k}"\r\n\r\n{v}\r\n'.encode())
   chunks.append(f'--{boundary}\r\nContent-Disposition: form-data; name="file"; filename="image.png"\r\nContent-Type: image/png\r\n\r\n'.encode()+file+b'\r\n')
   data=b''.join(chunks)+f'--{boundary}--\r\n'.encode();headers['Content-Type']='multipart/form-data; boundary='+boundary
  elif data is not None:data=urllib.parse.urlencode(data).encode()
  try:r=self.browser.open(urllib.request.Request(BASE+'/'+path,data,headers),timeout=15)
  except urllib.error.HTTPError as e:r=e
  with r:body=r.read().decode('utf-8');status=r.status
  assert not re.search(r'Fatal error|Warning:|Parse error|Uncaught \w+Error',body),path
  return status,body
 def login(self,name):
  token=field(self.request('auth/login.php')[1],'csrf')
  _,body=self.request('auth/login.php',{'csrf':token,'username':name,'password':'password'})
  self.csrf=re.search(r'data-csrf="([a-f0-9]+)"',body)[1]
 def upload(self):
  status,body=self.request('ajax/upload_review_media.php',{'csrf':self.csrf},PNG)
  result=json.loads(body);assert status==200 and result['success'],body
  path=ROOT/result['path'];created.append(path);return result['path']
 def delete(self,rid,csrf=None):return self.request('ajax/delete_review.php',{'csrf':self.csrf if csrf is None else csrf,'id':rid})

with tempfile.TemporaryDirectory(prefix='shop-review-audit-') as temporary:
 log=open(Path(temporary)/'server.log','w',encoding='utf-8')
 try:
  subprocess.run([PHP,'scripts/setup.php'],cwd=ROOT,env=ENV,check=True,stdout=subprocess.DEVNULL)
  server=subprocess.Popen([PHP,'-S','127.0.0.1:18950','-t',str(ROOT.parent)],cwd=ROOT,env=ENV,stdout=log,stderr=log,creationflags=getattr(subprocess,'CREATE_NO_WINDOW',0))
  buyer=Client()
  for _ in range(30):
   try:buyer.request('auth/login.php');break
   except OSError:time.sleep(.1)
  buyer.login('user');admin=Client();admin.login('admin')
  def order():
   return int(sql("INSERT INTO orders(user_id,fullname,phone,shipping_address,payment_method,payment_status,status,subtotal,final_amount,total) VALUES (2,'Review fixture','0900000000','Test address','cod','paid','delivered',400000,400000,400000)")['id'])
  oid=order();other=order()
  variants=sql('SELECT id FROM product_variants WHERE product_id=1 ORDER BY id LIMIT 2')
  for variant,quantity in zip(variants,[1,2]):sql('INSERT INTO order_items(order_id,product_id,variant_id,quantity,price,product_name) VALUES (?,1,?,?,100000,?)',[oid,variant['id'],quantity,'Tên sản phẩm đã mua'])
  sql("INSERT INTO order_items(order_id,product_id,quantity,price,product_name) VALUES (?,2,1,100000,'Sản phẩm thứ hai')",[oid])
  sql("INSERT INTO order_items(order_id,product_id,quantity,price,product_name) VALUES (?,1,1,100000,'Tên sản phẩm đã mua')",[other])
  route='user/review.php?order_id='+str(oid)
  page=buyer.request(route)[1]
  check(page.count('id="media_1"')==1 and page.count('id="s5_1"')==1,'multiple variants produce one review form per purchased product')
  paths=[buyer.upload() for _ in range(6)]
  def media(*items):return json.dumps([{'type':'image','path':p} for p in items])
  payload={'csrf':buyer.csrf,'rating[1]':5,'comment[1]':'First review','media[1]':media(*paths[:2]),'rating[2]':4,'comment[2]':'Second review','media[2]':media(paths[2])}
  status,_=buyer.request(route,payload)
  rows=sql('SELECT * FROM product_reviews WHERE order_id=? ORDER BY product_id',[oid]);rid=rows[0]['id'];second_id=rows[1]['id']
  check(status==200 and len(rows)==2,'one submission saves two product reviews with their own attachments')
  edit=route+'&edit_review_id='+str(rid)
  page=buyer.request(edit)[1]
  check('name="rating[1]"' in page and 'name="rating[2]"' not in page and json.loads(field(page,'media[1]'))==json.loads(media(*paths[:2])),'editing one review loads its existing attachments and excludes other products')
  check(buyer.request('user/review.php?order_id='+str(other)+'&edit_review_id='+str(rid))[0]==404,'an edit identifier cannot select a review from a different order')
  shared=int(sql('INSERT INTO product_reviews(user_id,product_id,order_id,rating,review,images) VALUES (2,1,?,5,?,?)',[other,'Other purchase sharing a photo',json.dumps([paths[0]])])['id'])
  status,_=buyer.request(edit,{'csrf':buyer.csrf,'rating[1]':4,'comment[1]':'Edited only first','media[1]':media(paths[0])})
  check(status==200 and sql('SELECT review,images FROM product_reviews WHERE id=?',[second_id])[0]['review']=='Second review','saving an edited review leaves the other product review unchanged')
  check(not (ROOT/paths[1]).exists() and (ROOT/paths[0]).is_file() and (ROOT/paths[2]).is_file(),'saving removes discarded files while preserving current and other-product attachments')
  edit_payload={'csrf':buyer.csrf,'rating[1]':4,'comment[1]':'Invalid edit','media[1]':media(*paths)}
  status,_=buyer.request(edit,edit_payload)
  check(status==422 and sql('SELECT review FROM product_reviews WHERE id=?',[rid])[0]['review']=='Edited only first','too many image attachments cannot partially overwrite a saved review')
  # Re-upload the removed image so all six paths exist and exercise the count itself.
  paths[1]=buyer.upload();edit_payload['media[1]']=media(*paths)
  check(buyer.request(edit,edit_payload)[0]==422,'the server enforces five images even when all six files are valid')
  edit_payload['media[1]']=media(paths[0]);edit_payload['rating[1]']='4.5'
  check(buyer.request(edit,edit_payload)[0]==422,'fractional star ratings are rejected')
  videos=[]
  for _ in range(2):
   path=ROOT/'assets/uploads/review'/('review_2_'+str(int(time.time()))+'_'+secrets.token_hex(8)+'.mp4');path.write_bytes(b'isolated-video-fixture');created.append(path);videos.append({'type':'video','path':path.relative_to(ROOT).as_posix()})
  edit_payload['rating[1]']=4;edit_payload['media[1]']=json.dumps(videos)
  check(buyer.request(edit,edit_payload)[0]==422,'the server rejects two videos rather than silently keeping only one')
  status,body=buyer.delete(rid,'invalid')
  check(status==403 and not json.loads(body)['success'] and bool(sql('SELECT id FROM product_reviews WHERE id=?',[rid])),'review deletion requires the current CSRF token')
  foreign=int(sql('INSERT INTO product_reviews(user_id,product_id,order_id,rating,review) VALUES (1,2,?,5,?)',[other,'Foreign owner review'])['id'])
  check(not json.loads(buyer.delete(foreign)[1])['success'] and bool(sql('SELECT id FROM product_reviews WHERE id=?',[foreign])),'a customer cannot delete another account review')
  check(json.loads(buyer.delete(rid)[1])['success'] and (ROOT/paths[0]).is_file(),'deleting a review preserves an attachment still used by another review')
  check(json.loads(buyer.delete(shared)[1])['success'] and not (ROOT/paths[0]).exists(),'deleting the final reference removes the owned attachment')
  check(json.loads(buyer.delete(second_id)[1])['success'] and not (ROOT/paths[2]).exists(),'customer review deletion removes its unused uploaded image')
  admin_image=buyer.upload()
  admin_rid=int(sql('INSERT INTO product_reviews(user_id,product_id,order_id,rating,review,images) VALUES (2,2,?,5,?,?)',[oid,'Admin cleanup fixture',json.dumps([admin_image])])['id'])
  admin_token=field(admin.request('admin/manage_reviews.php')[1],'csrf')
  admin.request('admin/manage_reviews.php',{'csrf':admin_token,'action':'delete','review_id':admin_rid})
  check(not sql('SELECT id FROM product_reviews WHERE id=?',[admin_rid]) and not (ROOT/admin_image).exists(),'administrator deletion also cleans up unused review attachments')
  print(f'Completed {len(checks)} review workflow checks. Live database unchanged.',flush=True)
  if os.environ.get('SHOP_REVIEW_KEEP_UI')=='1':
   # Leave only disposable review fixtures for a subsequent browser inspection.
   first_photo=buyer.upload();second_photo=buyer.upload()
   sql('INSERT INTO product_reviews(user_id,product_id,order_id,rating,review,images) VALUES (2,1,?,5,?,?)',[oid,'Ảnh và đánh giá sản phẩm đầu tiên',json.dumps([first_photo])])
   sql('INSERT INTO product_reviews(user_id,product_id,order_id,rating,review,images) VALUES (2,2,?,4,?,?)',[oid,'Đánh giá sản phẩm thứ hai',json.dumps([second_photo])])
   work=Path(os.environ['SHOP_REVIEW_UI_DIR']);stop=work/'stop-review-ui'
   (work/'review-ui.json').write_text(json.dumps({'base':BASE,'order_id':oid,'database':DB,'stop_file':str(stop)}),encoding='utf-8')
   print('UI_READY '+route,flush=True)
   deadline=time.time()+1800
   while time.time()<deadline and not stop.exists():time.sleep(1)
 finally:
  if server:server.terminate();server.wait(timeout=10)
  log.close()
  allowed=(ROOT/'assets/uploads/review').resolve()
  for path in created:
   target=path.resolve()
   if target.parent==allowed and re.fullmatch(r'review_2_[0-9]+_[a-f0-9]{16}\.(png|mp4)',target.name):target.unlink(missing_ok=True)
  assert re.fullmatch(r'giadung_review_[a-f0-9]{10}',DB)
  subprocess.run([PHP,'-r',"require 'config/config.php';$pdo->exec('DROP DATABASE `'.$argv[1].'`');",DB],cwd=ROOT,env=ENV,check=True)
