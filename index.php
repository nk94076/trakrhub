<?php
// app.adstrackio.com/ -> dashboard (logged in) or login
session_start();
header('Location: /' . (empty($_SESSION['user_id']) ? 'a/login.php' : 'dashboard.php'));
exit;
