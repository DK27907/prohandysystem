<?php
// dashboard/admin/index.php
session_start();
require_once dirname(__DIR__, 2) . "/includes/functions/auth_functions.php";

$auth = getAuthInstance();

// Require admin role
if (!$auth->hasRole("admin")) {
    header("Location: ../");
    exit();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard - ProHandyman</title>
</head>
<body>
    <h1>Admin Dashboard</h1>
    <p>Welcome, <?php echo htmlspecialchars($_SESSION["user_name"] ?? "Admin"); ?>!</p>
    <a href="../../logout.php">Logout</a>
</body>
</html>