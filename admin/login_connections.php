<?php
require_once __DIR__.'/../includes/init.php';
if(!isAdmin()){http_response_code(403);exit;}
header('Location: '.BASE_URL.'/admin/index.php',true,302);
exit;
