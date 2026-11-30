<?php
// Old URL, kept so bookmarks still work.
$q = isset($_GET["id"]) ? "?id=" . (int) $_GET["id"] : "";
header("Location: /links/view.php" . $q, true, 301);
exit;
