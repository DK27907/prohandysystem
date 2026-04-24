<?php
// create_dashboard.php
error_reporting(E_ALL);
ini_set('display_errors', 1);

echo "<h1>🔧 Creating Dashboard Structure...</h1>";

// Base paths
$baseDir = __DIR__ . '/dashboard';
$handymanDir = $baseDir . '/handyman';
$homeownerDir = $baseDir . '/homeowner';
$adminDir = $baseDir . '/admin';

// Create main dashboard folder
if (!is_dir($baseDir)) {
    mkdir($baseDir, 0777, true);
    echo "✅ Created main dashboard folder<br>";
}

// Create subfolders
foreach ([$handymanDir, $homeownerDir, $adminDir] as $dir) {
    if (!is_dir($dir)) {
        mkdir($dir, 0777, true);
        echo "✅ Created " . basename($dir) . " dashboard folder<br>";
    }
}

// Create main dashboard index.php with redirect
$mainIndex = '<?php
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
?>';

file_put_contents($baseDir . '/index.php', $mainIndex);
echo "✅ Created main dashboard index.php<br>";

// Create handyman dashboard
$handymanIndex = '<?php
// dashboard/handyman/index.php
session_start();
require_once dirname(__DIR__, 2) . "/includes/functions/auth_functions.php";

$auth = getAuthInstance();

// Require handyman role
if (!$auth->hasRole("handyman")) {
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
    <title>Handyman Dashboard - ProHandyman</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: "Inter", -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            background: linear-gradient(145deg, #f3f4f6 0%, #e5e7eb 100%);
            min-height: 100vh;
        }
        
        .dashboard-container {
            display: flex;
            min-height: 100vh;
        }
        
        /* Sidebar */
        .sidebar {
            width: 280px;
            background: linear-gradient(180deg, #1a1c2e 0%, #2d2f42 100%);
            color: white;
            padding: 30px 0;
            box-shadow: 2px 0 20px rgba(0,0,0,0.1);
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
            margin-bottom: 5px;
        }
        
        .sidebar-header p {
            color: #a0aec0;
            font-size: 14px;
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
            transition: all 0.3s;
            border-left: 4px solid transparent;
        }
        
        .menu-item:hover, .menu-item.active {
            background: rgba(102, 126, 234, 0.1);
            color: white;
            border-left-color: #667eea;
        }
        
        .menu-item i {
            width: 24px;
            margin-right: 12px;
            font-size: 18px;
        }
        
        /* Main Content */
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
        
        .header h1 {
            font-size: 28px;
            color: #1e293b;
            font-weight: 600;
        }
        
        .header-right {
            display: flex;
            align-items: center;
            gap: 20px;
        }
        
        .user-info {
            text-align: right;
        }
        
        .user-name {
            font-weight: 600;
            color: #1e293b;
        }
        
        .user-type {
            font-size: 12px;
            color: #667eea;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        
        .logout-btn {
            background: linear-gradient(145deg, #667eea 0%, #764ba2 100%);
            color: white;
            border: none;
            padding: 10px 24px;
            border-radius: 8px;
            cursor: pointer;
            font-weight: 500;
            text-decoration: none;
            transition: transform 0.3s;
        }
        
        .logout-btn:hover {
            transform: translateY(-2px);
        }
        
        /* Stats Cards */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 25px;
            margin-bottom: 30px;
        }
        
        .stat-card {
            background: white;
            padding: 25px;
            border-radius: 15px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.05);
            transition: transform 0.3s;
        }
        
        .stat-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 25px rgba(102, 126, 234, 0.15);
        }
        
        .stat-title {
            color: #64748b;
            font-size: 14px;
            margin-bottom: 10px;
        }
        
        .stat-value {
            font-size: 32px;
            font-weight: 700;
            color: #1e293b;
        }
        
        /* Job Cards */
        .section-title {
            font-size: 20px;
            color: #1e293b;
            margin: 30px 0 20px;
        }
        
        .jobs-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 20px;
        }
        
        .job-card {
            background: white;
            padding: 20px;
            border-radius: 12px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.05);
            border-left: 4px solid #667eea;
        }
        
        .job-title {
            font-size: 18px;
            font-weight: 600;
            color: #1e293b;
            margin-bottom: 10px;
        }
        
        .job-meta {
            display: flex;
            gap: 15px;
            color: #64748b;
            font-size: 14px;
            margin: 10px 0;
        }
        
        .job-actions {
            display: flex;
            gap: 10px;
            margin-top: 15px;
        }
        
        .btn {
            padding: 8px 16px;
            border: none;
            border-radius: 6px;
            font-weight: 500;
            cursor: pointer;
            text-decoration: none;
            display: inline-block;
            font-size: 14px;
        }
        
        .btn-primary {
            background: linear-gradient(145deg, #667eea 0%, #764ba2 100%);
            color: white;
        }
        
        .btn-secondary {
            background: #e2e8f0;
            color: #1e293b;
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
        
        .welcome-message h2 {
            font-size: 32px;
            margin-bottom: 10px;
            position: relative;
            z-index: 1;
        }
        
        .welcome-message p {
            font-size: 16px;
            opacity: 0.9;
            position: relative;
            z-index: 1;
        }
        
        .welcome-message::before {
            content: "🔧";
            position: absolute;
            right: 20px;
            bottom: -10px;
            font-size: 120px;
            opacity: 0.2;
            transform: rotate(-15deg);
        }
    </style>
</head>
<body>
    <div class="dashboard-container">
        <!-- Sidebar -->
        <div class="sidebar">
            <div class="sidebar-header">
                <h2>ProHandyman</h2>
                <p>Handyman Portal</p>
            </div>
            
            <div class="sidebar-menu">
                <a href="index.php" class="menu-item active">
                    <i>📊</i> Dashboard
                </a>
                <a href="jobs.php" class="menu-item">
                    <i>🔨</i> Available Jobs
                </a>
                <a href="my-jobs.php" class="menu-item">
                    <i>📋</i> My Jobs
                </a>
                <a href="applications.php" class="menu-item">
                    <i>📝</i> Applications
                </a>
                <a href="earnings.php" class="menu-item">
                    <i>💰</i> Earnings
                </a>
                <a href="profile.php" class="menu-item">
                    <i>👤</i> Profile
                </a>
                <a href="messages.php" class="menu-item">
                    <i>💬</i> Messages
                </a>
                <a href="reviews.php" class="menu-item">
                    <i>⭐</i> Reviews
                </a>
                <a href="settings.php" class="menu-item">
                    <i>⚙️</i> Settings
                </a>
            </div>
        </div>
        
        <!-- Main Content -->
        <div class="main-content">
            <div class="header">
                <h1>Welcome back, <?php echo htmlspecialchars($_SESSION["user_name"] ?? "Handyman"); ?>! 👋</h1>
                <div class="header-right">
                    <div class="user-info">
                        <div class="user-name"><?php echo htmlspecialchars($_SESSION["user_name"] ?? ""); ?></div>
                        <div class="user-type">Handyman</div>
                    </div>
                    <a href="../../logout.php" class="logout-btn">Logout</a>
                </div>
            </div>
            
            <!-- Welcome Message -->
            <div class="welcome-message">
                <h2>Ready to work? 🔨</h2>
                <p>Browse available jobs and start earning today!</p>
            </div>
            
            <!-- Stats -->
            <div class="stats-grid">
                <div class="stat-card">
                    <div class="stat-title">Active Jobs</div>
                    <div class="stat-value">3</div>
                </div>
                <div class="stat-card">
                    <div class="stat-title">Completed Jobs</div>
                    <div class="stat-value">12</div>
                </div>
                <div class="stat-card">
                    <div class="stat-title">Total Earnings</div>
                    <div class="stat-value">$1,250</div>
                </div>
                <div class="stat-card">
                    <div class="stat-title">Rating</div>
                    <div class="stat-value">4.8 ⭐</div>
                </div>
            </div>
            
            <!-- Available Jobs -->
            <h2 class="section-title">📢 Recent Available Jobs</h2>
            <div class="jobs-grid">
                <div class="job-card">
                    <div class="job-title">Plumbing Repair</div>
                    <div class="job-meta">
                        <span>📍 Kitchen sink</span>
                        <span>💰 $85</span>
                    </div>
                    <p>Leaking pipe under kitchen sink needs repair</p>
                    <div class="job-actions">
                        <a href="job-details.php?id=1" class="btn btn-primary">View Details</a>
                        <a href="apply.php?id=1" class="btn btn-secondary">Apply</a>
                    </div>
                </div>
                
                <div class="job-card">
                    <div class="job-title">Electrical Work</div>
                    <div class="job-meta">
                        <span>📍 Living room</span>
                        <span>💰 $120</span>
                    </div>
                    <p>Install new light fixtures and switches</p>
                    <div class="job-actions">
                        <a href="job-details.php?id=2" class="btn btn-primary">View Details</a>
                        <a href="apply.php?id=2" class="btn btn-secondary">Apply</a>
                    </div>
                </div>
                
                <div class="job-card">
                    <div class="job-title">Painting</div>
                    <div class="job-meta">
                        <span>📍 Bedroom</span>
                        <span>💰 $200</span>
                    </div>
                    <p>Paint one bedroom, walls and ceiling</p>
                    <div class="job-actions">
                        <a href="job-details.php?id=3" class="btn btn-primary">View Details</a>
                        <a href="apply.php?id=3" class="btn btn-secondary">Apply</a>
                    </div>
                </div>
            </div>
            
            <!-- Quick Actions -->
            <h2 class="section-title">⚡ Quick Actions</h2>
            <div style="display: flex; gap: 15px; flex-wrap: wrap;">
                <a href="browse-jobs.php" class="btn btn-primary" style="padding: 12px 30px;">Browse All Jobs</a>
                <a href="my-applications.php" class="btn btn-secondary" style="padding: 12px 30px;">My Applications</a>
                <a href="earnings.php" class="btn btn-secondary" style="padding: 12px 30px;">View Earnings</a>
            </div>
        </div>
    </div>
</body>
</html>';

file_put_contents($handymanDir . '/index.php', $handymanIndex);
echo "✅ Created handyman dashboard<br>";

// Create simple placeholder for homeowner
$homeownerIndex = '<?php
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
</html>';

file_put_contents($homeownerDir . '/index.php', $homeownerIndex);
echo "✅ Created homeowner dashboard<br>";

// Create admin dashboard placeholder
$adminIndex = '<?php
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
</html>';

file_put_contents($adminDir . '/index.php', $adminIndex);
echo "✅ Created admin dashboard<br>";

// Create logout.php in root
$logoutFile = '<?php
// logout.php
session_start();

// Clear all session data
$_SESSION = array();

// Destroy the session cookie
if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();
    setcookie(session_name(), "", time() - 42000,
        $params["path"], $params["domain"],
        $params["secure"], $params["httponly"]
    );
}

// Destroy the session
session_destroy();

// Redirect to login page
header("Location: login.php");
exit();
?>';

file_put_contents(__DIR__ . '/logout.php', $logoutFile);
echo "✅ Created logout.php<br>";

echo "<h2 style='color: green; margin-top: 30px;'>✅ Dashboard Structure Created Successfully!</h2>";
echo "<p>You can now access:</p>";
echo "<ul>";
echo "<li><a href='dashboard/'>Main Dashboard</a> (redirects based on user type)</li>";
echo "<li><a href='dashboard/handyman/'>Handyman Dashboard</a></li>";
echo "<li><a href='dashboard/homeowner/'>Homeowner Dashboard</a></li>";
echo "<li><a href='dashboard/admin/'>Admin Dashboard</a></li>";
echo "<li><a href='logout.php'>Logout</a></li>";
echo "</ul>";
echo "<p>Your user type is: <strong>" . ($_SESSION['user_type'] ?? 'Not logged in') . "</strong></p>";
echo "<p><a href='dashboard/' style='padding: 10px 20px; background: #667eea; color: white; text-decoration: none; border-radius: 5px;'>Go to Dashboard →</a></p>";
?>