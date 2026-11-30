<?php
date_default_timezone_set('Asia/Kolkata'); // India ke liye
// Server-only settings (DB password etc.), not in git: required/local-config.php
if (is_file(__DIR__ . '/local-config.php')) {
    require __DIR__ . '/local-config.php';
}
$host = getenv('DB_HOST') ?: "localhost";
$dbname = getenv('DB_NAME') ?: "u340685552_trakrhub";
$username = getenv('DB_USER') ?: "u340685552_trakrhub";
$password = getenv('DB_PASSWORD') ?: "";

// Database connection
mysqli_report(MYSQLI_REPORT_OFF);
$conn = @new mysqli($host, $username, $password, $dbname);

// Check connection
if ($conn->connect_error) {
    error_log("DB connection failed: " . $conn->connect_error);
    // Transparent Google Ads clicks still go to their validated next hop.
    if (!empty($GLOBALS['isGoogleAdsClick']) && !empty($GLOBALS['redirectionUrl'])) {
        header('Location: ' . $GLOBALS['redirectionUrl'], true, 302);
        exit;
    }
    die("Service temporarily unavailable");
}

?>
