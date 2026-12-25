<?php
require_once __DIR__ . '/../config.php';
unset($_SESSION['galamaal_agent']);
header("Location: /agent/login.php");
exit;
