<?php
// dashboard_debug.php
session_start();
error_reporting(E_ALL);
ini_set('display_errors', 1);

require_once 'includes/config/database.php';
require_once 'includes/functions/auth_functions.php';

$auth = getAuthInstance();

echo "<h1>🔍 Dashboard Debug Tool</h1>";

// Check if user is logged in
if (!$auth->isLoggedIn()) {
    echo "<p style='color: red;'>❌ You are NOT logged in!</p>";
    echo "<p><a href='login.php'>Go to Login</a></p>";
    exit();
}

echo "<p style='color: green;'>✅ You ARE logged in!</p>";

// Get current user
$user = $auth->getCurrentUser();
echo "<h2>Current User:</h2>";
echo "<pre>";
print_r($user);
echo "</pre>";

// Check session data
echo "<h2>Session Data:</h2>";
echo "<pre>";
print_r($_SESSION);
echo "</pre>";

// Check user type for proper dashboard
echo "<h2>Dashboard Access:</h2>";
if ($auth->hasRole('handyman')) {
    echo "<p style='color: green;'>✅ User is a HANDYMAN</p>";
    echo "<p>Should be redirected to: <strong>dashboard/handyman/</strong></p>";
} elseif ($auth->hasRole('homeowner')) {
    echo "<p style='color: green;'>✅ User is a HOMEOWNER</p>";
    echo "<p>Should be redirected to: <strong>dashboard/homeowner/</strong></p>";
} elseif ($auth->hasRole('admin')) {
    echo "<p style='color: green;'>✅ User is an ADMIN</p>";
    echo "<p>Should be redirected to: <strong>dashboard/admin/</strong></p>";
} else {
    echo "<p style='color: orange;'>⚠️ User type: " . ($_SESSION['user_type'] ?? 'unknown') . "</p>";
}

// Test dashboard links
echo "<h2>Test Dashboard Links:</h2>";
echo "<ul>";
echo "<li><a href='dashboard/'>dashboard/</a> - Main dashboard folder</li>";
echo "<li><a href='dashboard/handyman/'>dashboard/handyman/</a> - Handyman dashboard</li>";
echo "<li><a href='dashboard/homeowner/'>dashboard/homeowner/</a> - Homeowner dashboard</li>";
echo "<li><a href='dashboard/admin/'>dashboard/admin/</a> - Admin dashboard</li>";
echo "</ul>";

// Check if dashboard folders exist
echo "<h2>Dashboard Folder Structure:</h2>";
$baseDir = __DIR__ . '/dashboard';
if (is_dir($baseDir)) {
    echo "<p>✅ Dashboard folder exists at: $baseDir</p>";
    
    $folders = scandir($baseDir);
    echo "<ul>";
    foreach ($folders as $folder) {
        if ($folder != '.' && $folder != '..' && is_dir($baseDir . '/' . $folder)) {
            echo "<li>📁 $folder/ - " . (is_file($baseDir . '/' . $folder . '/index.php') ? "✅ has index.php" : "❌ missing index.php") . "</li>";
        }
    }
    echo "</ul>";
} else {
    echo "<p style='color: red;'>❌ Dashboard folder NOT found at: $baseDir</p>";
}

// Check if there's an index.php in the main dashboard
echo "<h2>Main Dashboard Index:</h2>";
if (is_file(__DIR__ . '/dashboard/index.php')) {
    echo "<p>✅ dashboard/index.php exists</p>";
} else {
    echo "<p style='color: red;'>❌ dashboard/index.php does NOT exist</p>";
}

// Provide fix options
echo "<h2>🔧 Quick Fixes:</h2>";

// Create dashboard structure if missing
if (!is_dir($baseDir)) {
    echo "<p>To create the dashboard folder structure, run:</p>";
    echo "<pre style='background: #f4f4f4; padding: 10px;'>";
    echo "mkdir -p dashboard/handyman dashboard/homeowner dashboard/admin\n";
    echo "echo '<?php\n// dashboard/index.php - Main dashboard redirect\nrequire_once \"../includes/functions/auth_functions.php\";\n\$auth = getAuthInstance();\n\$auth->requireAuth();\n\n// Redirect based on user type\nif (\$auth->hasRole(\"handyman\")) {\n    header(\"Location: handyman/\");\n} elseif (\$auth->hasRole(\"homeowner\")) {\n    header(\"Location: homeowner/\");\n} elseif (\$auth->hasRole(\"admin\")) {\n    header(\"Location: admin/\");\n} else {\n    header(\"Location: ../login.php\");\n}\nexit();\n?>' > dashboard/index.php\n";
    echo "</pre>";
}

// Create sample handyman dashboard
if (!is_file(__DIR__ . '/dashboard/handyman/index.php')) {
    echo "<p>To create a sample handyman dashboard:</p>";
    echo "<pre style='background: #f4f4f4; padding: 10px;'>";
    echo "echo '<?php\n// dashboard/handyman/index.php\nrequire_once \"../../includes/functions/auth_functions.php\";\n\$auth = getAuthInstance();\n\$auth->requireRole(\"handyman\");\n\$user = \$auth->getCurrentUser();\n?>\n&lt;!DOCTYPE html&gt;\n&lt;html&gt;\n&lt;head&gt;\n    &lt;title&gt;Handyman Dashboard&lt;/title&gt;\n    &lt;link rel=\"stylesheet\" href=\"../../assets/css/style.css\"&gt;\n&lt;/head&gt;\n&lt;body&gt;\n    &lt;div class=\"container\"&gt;\n        &lt;h1&gt;Welcome &lt;?php echo \$_SESSION[\"user_name\"]; ?&gt;!&lt;/h1&gt;\n        &lt;p&gt;This is your handyman dashboard.&lt;/p&gt;\n        &lt;a href=\"../../logout.php\"&gt;Logout&lt;/a&gt;\n    &lt;/div&gt;\n&lt;/body&gt;\n&lt;/html&gt;' > dashboard/handyman/index.php\n";
    echo "</pre>";
}

// Create sample homeowner dashboard
if (!is_file(__DIR__ . '/dashboard/homeowner/index.php')) {
    echo "<p>To create a sample homeowner dashboard:</p>";
    echo "<pre style='background: #f4f4f4; padding: 10px;'>";
    echo "echo '<?php\n// dashboard/homeowner/index.php\nrequire_once \"../../includes/functions/auth_functions.php\";\n\$auth = getAuthInstance();\n\$auth->requireRole(\"homeowner\");\n\$user = \$auth->getCurrentUser();\n?>\n&lt;!DOCTYPE html&gt;\n&lt;html&gt;\n&lt;head&gt;\n    &lt;title&gt;Homeowner Dashboard&lt;/title&gt;\n    &lt;link rel=\"stylesheet\" href=\"../../assets/css/style.css\"&gt;\n&lt;/head&gt;\n&lt;body&gt;\n    &lt;div class=\"container\"&gt;\n        &lt;h1&gt;Welcome &lt;?php echo \$_SESSION[\"user_name\"]; ?&gt;!&lt;/h1&gt;\n        &lt;p&gt;This is your homeowner dashboard.&lt;/p&gt;\n        &lt;a href=\"../../logout.php\"&gt;Logout&lt;/a&gt;\n    &lt;/div&gt;\n&lt;/body&gt;\n&lt;/html&gt;' > dashboard/homeowner/index.php\n";
    echo "</pre>";
}

// Fix logout button
echo "<h2>Logout Button Fix:</h2>";
echo "<p>Create a logout.php file in your root directory:</p>";
echo "<pre style='background: #f4f4f4; padding: 10px;'>";
echo "&lt;?php\n// logout.php\nsession_start();\nrequire_once 'includes/functions/auth_functions.php';\n\n\$auth = getAuthInstance();\n\$auth->logout();\n\n// Redirect to login page\nheader('Location: login.php');\nexit();\n?>";
echo "</pre>";

// Navigation fix
echo "<h2>Navigation Menu Fix:</h2>";
echo "<p>Add this to your navigation menu (header.php):</p>";
echo "<pre style='background: #f4f4f4; padding: 10px;'>";
echo "&lt;?php\n// Check if user is logged in\nif (isset(\$_SESSION['user_id'])): ?&gt;\n    &lt;li&gt;&lt;a href=\"dashboard/\"&gt;Dashboard&lt;/a&gt;&lt;/li&gt;\n    &lt;li&gt;&lt;a href=\"profile.php\"&gt;Profile&lt;/a&gt;&lt;/li&gt;\n    &lt;li&gt;&lt;a href=\"logout.php\"&gt;Logout&lt;/a&gt;&lt;/li&gt;\n&lt;?php else: ?&gt;\n    &lt;li&gt;&lt;a href=\"login.php\"&gt;Login&lt;/a&gt;&lt;/li&gt;\n    &lt;li&gt;&lt;a href=\"register.php\"&gt;Register&lt;/a&gt;&lt;/li&gt;\n&lt;?php endif; ?&gt;";
echo "</pre>";

// Button fix example
echo "<h2>Button Functionality Fix:</h2>";
echo "<p>Make sure your buttons have proper links:</p>";
echo "<pre style='background: #f4f4f4; padding: 10px;'>";
echo "&lt;!-- Correct way to create functional buttons --&gt;\n&lt;a href=\"dashboard/jobs.php\" class=\"btn btn-primary\"&gt;View Jobs&lt;/a&gt;\n&lt;a href=\"dashboard/profile.php\" class=\"btn btn-secondary\"&gt;Edit Profile&lt;/a&gt;\n&lt;a href=\"dashboard/messages.php\" class=\"btn btn-info\"&gt;Messages&lt;/a&gt;";
echo "</pre>";