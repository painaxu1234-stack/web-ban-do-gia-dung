<?php
require_once __DIR__.'/../includes/init.php';
requireLogin();
$invoiceOwner=(int)$_SESSION['user_id'];
require __DIR__.'/../includes/invoice_page.php';
