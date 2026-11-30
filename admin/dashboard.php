<?php
// Old URL, kept so bookmarks still work.
$q = isset($_GET["id"]) ? "" . (int) $_GET["id"] : "";
header("Location: /dashboard.php" . $q, true, 301);
exit;
