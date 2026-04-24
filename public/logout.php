<?php
// public/logout.php
ob_start();
require_once '../includes/config/constants.php';
require_once '../includes/config/session.php';

// Destroy session
session_destroy();

// Redirect to login
header('Location: ' . SITE_URL . 'login.php?logout=success');
exit();
?>