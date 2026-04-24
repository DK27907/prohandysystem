<?php
// setup.php - Run this once
echo "<h1>Handyman Platform Setup</h1>";

// Define paths
$base_dir = __DIR__ . '/PHASE_1_AUTHENTICATION';
$dirs = [
    'includes/config',
    'includes/functions', 
    'includes/components',
    'assets/css',
    'assets/js',
    'assets/images',
    'templates/email',
    'logs',
    'uploads'
];

// Create directories
foreach ($dirs as $dir) {
    $path = $base_dir . '/' . $dir;
    if (!is_dir($path)) {
        mkdir($path, 0777, true);
        echo "Created: $dir<br>";
    }
}

// Create minimal files
$files = [
    'includes/config/constants.php' => "<?php
define('BASE_URL', 'http://localhost/handyman_platform/PHASE_1_AUTHENTICATION/public/');
define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'handyman_platform');
define('DEBUG_MODE', true);
?>",
    
    'includes/config/database.php' => "<?php
class Database {
    public static function getConnection() {
        \$dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME;
        return new PDO(\$dsn, DB_USER, DB_PASS);
    }
}
?>",
    
    'public/index.php' => "<?php
echo '<h1>Handyman Platform - Phase 1</h1>';
echo '<p>If you see this, PHP is working!</p>';
echo '<a href=\"register.php\">Register</a> | <a href=\"login.php\">Login</a>';
?>"
];

foreach ($files as $file => $content) {
    $path = $base_dir . '/' . $file;
    file_put_contents($path, $content);
    echo "Created: $file<br>";
}

echo "<h2>Setup Complete!</h2>";
echo "<p>Access: <a href='http://localhost/handyman_platform/PHASE_1_AUTHENTICATION/public/'>http://localhost/handyman_platform/PHASE_1_AUTHENTICATION/public/</a></p>";
?>