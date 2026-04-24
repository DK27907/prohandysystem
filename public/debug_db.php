<?php
// public/debug_db.php
require_once '../includes/config/constants.php';
require_once '../includes/config/session.php';
require_once '../includes/functions/auth_functions.php';

$auth = getAuthInstance();

// Only allow in debug mode
if (!defined('MAIL_DEV_MODE') || !MAIL_DEV_MODE) {
    die('This page is only available in debug mode');
}

echo "<h1>Database Debug Information</h1>";

try {
    // Check connection
    echo "<h2>Connection Status:</h2>";
    echo $auth->checkConnection() ? "✅ Connected" : "❌ Not Connected";
    
    // Show tables
    echo "<h2>Tables in Database:</h2>";
    $tables = $auth->db->query("SHOW TABLES");
    echo "<ul>";
    while ($table = $tables->fetch(PDO::FETCH_NUM)) {
        echo "<li>" . $table[0] . "</li>";
    }
    echo "</ul>";
    
    // Show users table structure
    echo "<h2>Users Table Structure:</h2>";
    $columns = $auth->db->query("DESCRIBE users");
    echo "<table border='1' cellpadding='5'>";
    echo "<tr><th>Field</th><th>Type</th><th>Null</th><th>Key</th><th>Default</th></tr>";
    while ($col = $columns->fetch(PDO::FETCH_ASSOC)) {
        echo "<tr>";
        echo "<td>" . $col['Field'] . "</td>";
        echo "<td>" . $col['Type'] . "</td>";
        echo "<td>" . $col['Null'] . "</td>";
        echo "<td>" . $col['Key'] . "</td>";
        echo "<td>" . ($col['Default'] ?? 'NULL') . "</td>";
        echo "</tr>";
    }
    echo "</table>";
    
    // Show recent users
    echo "<h2>Recent Users (last 5):</h2>";
    $users = $auth->db->query("SELECT id, email, first_name, last_name, created_at FROM users ORDER BY id DESC LIMIT 5");
    echo "<table border='1' cellpadding='5'>";
    echo "<tr><th>ID</th><th>Email</th><th>Name</th><th>Created</th></tr>";
    while ($user = $users->fetch(PDO::FETCH_ASSOC)) {
        echo "<tr>";
        echo "<td>" . $user['id'] . "</td>";
        echo "<td>" . $user['email'] . "</td>";
        echo "<td>" . $user['first_name'] . " " . $user['last_name'] . "</td>";
        echo "<td>" . $user['created_at'] . "</td>";
        echo "</tr>";
    }
    echo "</table>";
    
    // Check for any test emails
    echo "<h2>Check Specific Email:</h2>";
    if (isset($_GET['email'])) {
        $email = $_GET['email'];
        $stmt = $auth->db->prepare("SELECT * FROM users WHERE email = ?");
        $stmt->execute([$email]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($user) {
            echo "<p style='color:red'>❌ Email EXISTS in database!</p>";
            echo "<pre>";
            print_r($user);
            echo "</pre>";
        } else {
            echo "<p style='color:green'>✅ Email is NOT in database!</p>";
        }
    }
    
    echo "<form>";
    echo "Check email: <input type='email' name='email'>";
    echo "<button type='submit'>Check</button>";
    echo "</form>";
    
} catch (Exception $e) {
    echo "<p style='color:red'>Error: " . $e->getMessage() . "</p>";
}
?>