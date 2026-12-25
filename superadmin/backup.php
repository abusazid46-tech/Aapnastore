<?php
/**
 * Galamaal.online - 1-Click SQLite Database Backup Downloader
 */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/auth.php';

require_superadmin();

if (defined('DB_DRIVER') && DB_DRIVER === 'sqlite' && defined('DB_FILE') && file_exists(DB_FILE)) {
    $filename = 'galamaal_backup_' . date('Y-m-d_His') . '.sqlite';
    
    // Clear any output buffer
    if (ob_get_level()) {
        ob_end_clean();
    }
    
    header('Content-Description: File Transfer');
    header('Content-Type: application/x-sqlite3');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Content-Transfer-Encoding: binary');
    header('Expires: 0');
    header('Cache-Control: must-revalidate, post-check=0, pre-check=0');
    header('Pragma: public');
    header('Content-Length: ' . filesize(DB_FILE));
    
    readfile(DB_FILE);
    exit;
} else {
    die("Database backup file not found or non-SQLite configuration.");
}

