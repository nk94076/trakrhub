<?php
// Old URL, kept so bookmarks still work.
$q = isset($_GET["id"]) ? "" . (int) $_GET["id"] : "";
header("Location: /links/" . $q, true, 301);
exit;
