<?php
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once __DIR__.'/../config/app.php';
require_once __DIR__.'/../includes/social_signup.php';
$pdo=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$pdo->exec("CREATE TABLE users(id INTEGER PRIMARY KEY,username TEXT UNIQUE,email TEXT UNIQUE,password TEXT,role TEXT,display_name TEXT,password_enabled INT,phone TEXT,birth_date TEXT,avatar TEXT,display_name_custom INT DEFAULT 0,auth_version INT DEFAULT 1);CREATE TABLE oauth_accounts(user_id INT,provider TEXT,provider_id TEXT,UNIQUE(provider,provider_id));");
$checks=0;
function social_check(bool $ok,string $label):void{global $checks;if(!$ok)throw new LogicException($label);$checks++;echo 'PASS '.$label.PHP_EOL;}
function social_reject(callable $f):bool{try{$f();return false;}catch(RuntimeException $e){if($e instanceof PDOException)throw $e;return true;}}
$identity=['provider'=>'google','provider_id'=>'fixture-verified-identity','display_name'=>'Người bán Google','email'=>'seller@example.test'];
social_check(social_reject(fn()=>social_complete_signup($pdo,$identity,'admin'))&&(int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn()===0,'Social signup cannot grant administrator privileges');
social_check(social_reject(fn()=>social_complete_signup($pdo,$identity,'')),'First-time social signup requires an explicit role');
$seller=social_complete_signup($pdo,$identity,'seller');
social_check($seller['role']==='seller'&&account_can_sell($seller)&&!$seller['password_enabled'],'Google identity can explicitly create a seller account without enabling a random password');
$replay=social_complete_signup($pdo,$identity,'customer');
social_check($replay['id']===$seller['id']&&$replay['role']==='seller','Repeated social login preserves the existing account and role');
social_check(social_reject(fn()=>social_complete_signup($pdo,array_replace($identity,['provider'=>'facebook','provider_id'=>'other']),'seller')),'Matching email cannot silently link a different provider identity');
social_check(!$pdo->inTransaction()&&(int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn()===1,'Rejected linking rolls back without an orphan account');
$buyer=social_complete_signup($pdo,['provider'=>'facebook','provider_id'=>'no-email','display_name'=>'Người mua Facebook'],'customer');
social_check($buyer['role']==='customer'&&!account_can_sell($buyer)&&str_ends_with($buyer['email'],'@social.invalid'),'Facebook without email can explicitly create a buyer account');
$_SESSION=['user_id'=>$buyer['id']];account_enable_selling($pdo,(int)$buyer['id']);
social_check($pdo->query('SELECT role FROM users WHERE id='.(int)$buyer['id'])->fetchColumn()==='seller','Existing buyer can explicitly enable selling');
social_check(social_reject(fn()=>social_complete_signup($pdo,array_replace($identity,['provider'=>'unknown']),'seller')),'Unknown providers cannot create users');
$_SESSION=['redirect_after_login'=>'https://untrusted.example/'];social_check(social_login_redirect()===BASE_URL.'/index.php','Role completion rejects an external login redirect');
echo 'Completed '.$checks.' social signup checks; no provider requests or live data changes.'.PHP_EOL;
