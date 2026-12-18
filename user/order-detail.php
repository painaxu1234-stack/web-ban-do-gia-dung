<?php
require_once __DIR__.'/../includes/init.php';
requireLogin();
$id=max(0,(int)($_GET['id']??0));
header('Location: orders.php'.($id?'?id='.$id:''),true,302);exit;
