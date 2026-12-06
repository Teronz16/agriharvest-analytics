<?php
require 'config/config.php';

// Logout needs the CSRF token, so another website cannot log a user out by linking here.
if (hash_equals(csrf(), $_GET['t'] ?? '')) {
    $_SESSION = [];
    session_destroy();
}

header('Location: index.php');
