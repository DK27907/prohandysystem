<?php
// dashboard/homeowner/index.php
session_start();
require_once dirname(__DIR__, 2) . "/includes/functions/auth_functions.php";

$auth = getAuthInstance();

// Require homeowner role
if (!$auth->hasRole("homeowner")) {
    header("Location: ../");
    exit();
}

$user = $auth->getCurrentUser();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Homeowner Dashboard - ProHandyman</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: "Inter", sans-serif;
            background: linear-gradient(145deg, #f3f4f6 0%, #e5e7eb 100%);
            min-height: 100vh;
        }
        .dashboard-container {
            display: flex;
            min-height: 100vh;
        }
        .sidebar {
            width: 280px;
            background: linear-gradient(180deg, #1a1c2e 0%, #2d2f42 100%);
            color: white;
            padding: 30px 0;
        }
        .sidebar-header {
            padding: 0 25px 30px;
            border-bottom: 1px solid rgba(255,255,255,0.1);
        }
        .sidebar-header h2 {
            font-size: 24px;
            font-weight: 700;
            background: linear-gradient(145deg, #667eea 0%, #764ba2 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
        }
        .sidebar-menu {
            padding: 30px 0;
        }
        .menu-item {
            padding: 12px 25px;
            display: flex;
            align-items: center;
            color: #cbd5e0;
            text-decoration: none;
            border-left: 4px solid transparent;
        }
        .menu-item:hover {
            background: rgba(102, 126, 234, 0.1);
            color: white;
            border-left-color: #667eea;
        }
        .menu-item i { width: 24px; margin-right: 12px; }
        .main-content {
            flex: 1;
            padding: 30px;
            background: #f8fafc;
        }
        .header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 30px;
            padding-bottom: 20px;
            border-bottom: 2px solid #e2e8f0;
        }
        .header h1 { color: #1e293b; }
        .logout-btn {
            background: linear-gradient(145deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 10px 24px;
            border-radius: 8px;
            text-decoration: none;
        }
        .welcome-message {
            background: linear-gradient(145deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 40px;
            border-radius: 15px;
            margin-bottom: 30px;
            position: relative;
            overflow: hidden;
        }
        .welcome-message h2 { font-size: 32px; margin-bottom: 10px; }
        .welcome-message::before {
            content: "🏠";
            position: absolute;
            right: 20px;
            bottom: -10px;
            font-size: 120px;
            opacity: 0.2;
        }
    </style>
</head>
<body>
    <div class="dashboard-container">
        <div class="sidebar">
            <div class="sidebar-header">
                <h2>ProHandyman</h2>
                <p>Homeowner Portal</p>
            </div>
            <div class="sidebar-menu">
                <a href="index.php" class="menu-item active"><i>📊</i> Dashboard</a>
                <a href="post-job.php" class="menu-item"><i>📝</i> Post a Job</a>
                <a href="my-jobs.php" class="menu-item"><i>📋</i> My Jobs</a>
                <a href="applications.php" class="menu-item"><i>👥</i> Applications</a>
                <a href="handymen.php" class="menu-item"><i>🔧</i> Find Handymen</a>
                <a href="messages.php" class="menu-item"><i>💬</i> Messages</a>
                <a href="profile.php" class="menu-item"><i>👤</i> Profile</a>
            </div>
        </div>
        <div class="main-content">
            <div class="header">
                <h1>Welcome back, <?php echo htmlspecialchars($_SESSION["user_name"] ?? "Homeowner"); ?>!</h1>
                <a href="../../logout.php" class="logout-btn">Logout</a>
            </div>
            <div class="welcome-message">
                <h2>Need help with a task? 🏠</h2>
                <p>Post a job and get quotes from qualified handymen</p>
            </div>
            <div style="text-align: center; margin-top: 50px;">
                <a href="post-job.php" style="display: inline-block; padding: 15px 40px; background: linear-gradient(145deg, #667eea 0%, #764ba2 100%); color: white; text-decoration: none; border-radius: 10px; font-size: 18px;">➕ Post a New Job</a>
            </div>
        </div>
    </div>
</body>
</html>