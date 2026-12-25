<?php
/**
 * Galamaal.online - Super-Admin Logout
 */
require_once __DIR__ . '/../config.php';
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
unset($_SESSION['is_superadmin']);
unset($_SESSION['superadmin_user']);
if (!headers_sent()) {
    setcookie('is_superadmin', '', time() - 3600, '/');
}
header("Location: /superadmin/login.php");
exit;
