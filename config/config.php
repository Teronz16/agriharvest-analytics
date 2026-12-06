<?php
declare(strict_types=1);
if (session_status() === PHP_SESSION_NONE) { session_start(); }

define('APP_NAME', 'AgriHarvest Analytics');
define('BASE_URL', '/agriharvest-analytics'); // Change if your folder name differs.
define('DB_HOST', 'localhost');
define('DB_NAME', 'agriharvest_analytics');
define('DB_USER', 'root');
define('DB_PASS', ''); // Default XAMPP MySQL password is usually blank.
date_default_timezone_set('Asia/Manila');
