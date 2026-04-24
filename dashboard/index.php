<?php
// dashboard/index.php - Main dashboard redirect
session_start();
require_once dirname(__DIR__) . "/includes/functions/auth_functions.php";

$auth = getAuthInstance();

// Check if user is logged in
if (!$auth->isLoggedIn()) {
    header("Location: " . dirname($_SERVER["SCRIPT_NAME"]) . "/../login.php");
    exit();
}

// Redirect based on user type
$userType = $_SESSION["user_type"] ?? "homeowner";

switch ($userType) {
    case "handyman":
        header("Location: handyman/");
        break;
    case "homeowner":
        header("Location: homeowner/");
        break;
    case "admin":
        header("Location: admin/");
        break;
    default:
        header("Location: homeowner/");
}
exit();
?>