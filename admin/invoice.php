<?php
require_once __DIR__.'/../includes/init.php';
if(!isAdmin()){http_response_code(403);exit('Bạn không có quyền truy cập.');}
$invoiceOwner=null;
require __DIR__.'/../includes/invoice_page.php';
