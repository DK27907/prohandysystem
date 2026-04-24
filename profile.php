<?php
// profile.php
ob_start();
define('PAGE_TITLE', 'My Profile');

// Include required files with correct paths
require_once __DIR__ . '/includes/config/constants.php';
require_once __DIR__ . '/includes/config/database.php';
require_once __DIR__ . '/includes/config/session.php';
require_once __DIR__ . '/includes/functions/profile_functions.php';

requireLogin();

$user_id = $_SESSION['user_id'];
$base_url = '/handyman_platform';

// Redirect to appropriate dashboard profile based on user type
switch ($_SESSION['user_type']) {
    case 'admin':
        header('Location: ' . $base_url . '/dashboard/admin/profile.php');
        break;
    case 'handyman':
        header('Location: ' . $base_url . '/dashboard/handyman/profile.php');
        break;
    case 'homeowner':
        header('Location: ' . $base_url . '/dashboard/homeowner/profile.php');
        break;
    default:
        header('Location: ' . $base_url . '/index.php');
}
exit();
?>