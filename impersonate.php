<?php
require __DIR__ . '/required/ui.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $do = $_POST['do'] ?? '';

    if ($do === 'stop') {
        stop_impersonation();
        redirect('dashboard.php');
    }

    if ($do === 'start') {
        if (!current_user()) redirect('a/login.php');
        if (!is_super_admin()) { http_response_code(403); exit('Only the super admin can log in as another user.'); }
        $id = (int) ($_POST['id'] ?? 0);
        if (start_impersonation($id)) {
            redirect('dashboard.php'); // require_login bounces publishers to pub/ automatically
        }
        flash('Could not log in as that user.', 'err');
        redirect('settings/users.php');
    }
}
redirect('dashboard.php');
