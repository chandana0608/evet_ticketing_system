<?php
// Database configuration
define('DB_HOST', 'localhost');
define('DB_PORT', '3306');
define('DB_NAME', 'event_ticketing');
define('DB_USER', 'root');
define('DB_PASS', '');

// Application settings
define('HOLD_DURATION_MINUTES', 10);
define('SITE_URL', 'http://localhost/event-ticketing-system');

// Session settings
ini_set('session.cookie_httponly', 1);
session_start();
?>