<?php
require_once __DIR__ . '/../config.php';
unset($_SESSION['aapnastore_customer'], $_SESSION['galamaal_customer']);
header('Location: /');
exit;
