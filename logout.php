<?php
declare(strict_types=1);
session_start();
require_once __DIR__ . '/src/helpers/auth.php';
logoutUser();
header('Location: index.php');
exit;
