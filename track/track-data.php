<?php
// Old URL, kept so bookmarks still work.
$q = isset($_GET["id"]) ? "" . (int) $_GET["id"] : "";
header("Location: /reports/clicks.php" . $q, true, 301);
exit;
