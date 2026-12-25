<?php
/**
 * Aapnastore - Production Config Template
 * Copy to `config.production.php` (gitignored) on your Hostinger server and fill in real values.
 */
define('BASE_DOMAIN', 'your-domain.example');
define('APP_DEBUG', false);
define('APP_SECRET', 'replace_with_random_64_char_hex_secret');

define('DB_DRIVER', 'mysql');
define('DB_HOST', 'localhost');
define('DB_NAME', 'your_mysql_db');
define('DB_USER', 'your_mysql_user');
define('DB_PASS', 'your_mysql_password');
define('DB_PORT', 3306);

define('SUPERADMIN_USER', 'master');
define('SUPERADMIN_PASS', 'replace_with_strong_password');
