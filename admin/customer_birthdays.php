<?php
require_once __DIR__.'/../includes/init.php';
if(!isAdmin()){http_response_code(403);exit;}
$args=['tab'=>'birthday'];
foreach(['month','view','search','page'] as $key) if(isset($_GET[$key]) && is_string($_GET[$key])) $args['birthday_'.$key]=$_GET[$key];
header('Location: '.BASE_URL.'/admin/manage_vouchers.php?'.http_build_query($args).'#birthday-vouchers',true,302);
exit;
