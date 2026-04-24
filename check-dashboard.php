<?php
// check_dashboard.php
echo "<h1>🔍 Dashboard File Check</h1>";

$baseDir = __DIR__ . '/dashboard';

echo "<h2>Checking Dashboard Folder:</h2>";
if (is_dir($baseDir)) {
    echo "✅ Dashboard folder exists at: " . $baseDir . "<br>";
    
    // Check main index
    $mainIndex = $baseDir . '/index.php';
    if (file_exists($mainIndex)) {
        echo "✅ dashboard/index.php exists<br>";
    } else {
        echo "❌ dashboard/index.php MISSING<br>";
    }
    
    // Check subfolders
    $folders = ['handyman', 'homeowner', 'admin'];
    foreach ($folders as $folder) {
        $folderPath = $baseDir . '/' . $folder;
        if (is_dir($folderPath)) {
            echo "✅ dashboard/$folder/ exists<br>";
            
            $indexPath = $folderPath . '/index.php';
            if (file_exists($indexPath)) {
                echo "&nbsp;&nbsp;✅ $folder/index.php exists<br>";
            } else {
                echo "&nbsp;&nbsp;❌ $folder/index.php MISSING<br>";
            }
        } else {
            echo "❌ dashboard/$folder/ MISSING<br>";
        }
    }
} else {
    echo "❌ Dashboard folder NOT found at: $baseDir<br>";
}

echo "<h2>Testing Dashboard Access:</h2>";
echo "<ul>";
echo "<li><a href='dashboard/'>Click to test dashboard/</a></li>";
echo "<li><a href='dashboard/admin/'>Click to test dashboard/admin/</a></li>";
echo "<li><a href='dashboard/handyman/'>Click to test dashboard/handyman/</a></li>";
echo "<li><a href='dashboard/homeowner/'>Click to test dashboard/homeowner/</a></li>";
echo "</ul>";

echo "<h2>Your Session:</h2>";
session_start();
echo "User Type: " . ($_SESSION['user_type'] ?? 'Not set') . "<br>";
echo "User ID: " . ($_SESSION['user_id'] ?? 'Not set') . "<br>";
?>