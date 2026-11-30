<?php
// Legacy path: every click path must honour redirection_url (Google
// Transparent Click Tracker rule 2), so this simply runs the main tracker.
chdir(__DIR__ . '/..');
require __DIR__ . '/../click.php';
