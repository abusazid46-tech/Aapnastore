<?php
/**
 * Galamaal.online - Super-Admin Authentication Guard
 */
require_once __DIR__ . '/../config.php';

function require_superadmin() {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    if (empty($_SESSION['is_superadmin']) || $_SESSION['is_superadmin'] !== true) {
        $curr = urlencode($_SERVER['REQUEST_URI'] ?? '/superadmin/');
        header("Location: /superadmin/login.php?redirect={$curr}");
        exit;
    }
}
