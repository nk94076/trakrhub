<?php
session_start();
$_SESSION = [];
session_destroy();
header('Location: /a/login.php');
exit;
