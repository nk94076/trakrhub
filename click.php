<?php
/**
 * Adzvio click endpoint.
 *
 * Every click is logged and answered with ONE server-side HTTP 302.
 * No JavaScript, no pixels, no 200 pages, no device/OS/referrer tricks,
 * no "safe" alternate destinations.
 *
 *  - Google Ads / transparent clicks (force_transparent=true or
 *    redirection_url present): 302 to the validated redirection_url,
 *    plus allowlisted tracking parameters and Adzvio click_id. Invalid target -> HTTP 400.
 *  - Plain tracking links: 302 to the campaign's destination URL, passing
 *    through incoming query parameters (minus blocked ones) + click_id.
 *    Paused campaign: 302 to its preview URL, if one is set.
 */
ini_set('display_errors', '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);

require_once __DIR__ . '/required/transparent.php';

function redirect302(string $url): void
{
    header('Cache-Control: no-store');
    header('Referrer-Policy: no-referrer-when-downgrade');
    header('Location: ' . $url, true, 302);
}

function plainError(int $code, string $msg): void
{
    http_response_code($code);
    header('Content-Type: text/plain; charset=utf-8');
    header('Cache-Control: no-store');
    echo $msg . "\n";
    exit;
}

// Query values are decoded once by PHP. Never decode them again.
function adzParam(string $key): string {
    $v = $_GET[$key] ?? '';
