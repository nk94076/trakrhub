<?php
/* POST actions on a link: pause, activate, delete. */
require __DIR__ . '/../required/ui.php';
require_login();
check_csrf();
$id   = (int) ($_POST['id'] ?? 0);
$link = load_link($id);   // 404 unless the user may see it

switch ($_POST['do'] ?? '') {
    case 'pause':
        db_exec("UPDATE campaigns SET status = 'paused' WHERE id = ?", 'i', [$id]);
        flash('Link paused. Google Ads clicks still reach the Final URL.');
        redirect('links/view.php?id=' . $id);
    case 'activate':
        db_exec("UPDATE campaigns SET status = 'active' WHERE id = ?", 'i', [$id]);
        flash('Link is active.');
        redirect('links/view.php?id=' . $id);
    case 'delete':
        db_exec("DELETE FROM campaigns WHERE id = ?", 'i', [$id]);
        flash('Link "' . $link['campaign_name'] . '" deleted.');
        redirect('links/');
}
http_response_code(400);
echo 'Unknown action.';
