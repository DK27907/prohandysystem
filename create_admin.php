<?php
// create_admin.php - Run this once to create admin

// Database configuration
$host = 'localhost';
$dbname = 'handyman_platform';
$username = 'root';
$password = '';

try {
    // Connect to database
    $dsn = "mysql:host=$host;dbname=$dbname;charset=utf8mb4";
    $pdo = new PDO($dsn, $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    echo "<h2>Creating Admin User</h2>";
    
    // Password to use
    $plain_password = 'Admin123!'; // Strong password
    $hashed_password = password_hash($plain_password, PASSWORD_DEFAULT);
    
    // Admin details
    $admin_data = [
        'email' => 'admin@prohandyman.com',
        'password' => $hashed_password,
        'first_name' => 'System',
        'last_name' => 'Administrator',
        'user_type' => 'admin',
        'phone' => '+254700000000',
        'is_verified' => 1
    ];
    
    // Check if admin exists
    $stmt = $pdo->prepare("SELECT id FROM users WHERE email = ?");
    $stmt->execute([$admin_data['email']]);
    $existing = $stmt->fetch();
    
    if ($existing) {
        // Update existing admin
        $stmt = $pdo->prepare("UPDATE users SET password = ?, first_name = ?, last_name = ?, user_type = ?, is_verified = ? WHERE email = ?");
        $stmt->execute([
            $admin_data['password'],
            $admin_data['first_name'],
            $admin_data['last_name'],
            $admin_data['user_type'],
            $admin_data['is_verified'],
            $admin_data['email']
        ]);
        echo "<p style='color: green;'>✓ Admin user updated successfully!</p>";
    } else {
        // Insert new admin
        $stmt = $pdo->prepare("INSERT INTO users (email, password, first_name, last_name, user_type, phone, is_verified) VALUES (?, ?, ?, ?, ?, ?, ?)");
        $stmt->execute([
            $admin_data['email'],
            $admin_data['password'],
            $admin_data['first_name'],
            $admin_data['last_name'],
            $admin_data['user_type'],
            $admin_data['phone'],
            $admin_data['is_verified']
        ]);
        echo "<p style='color: green;'>✓ Admin user created successfully!</p>";
    }
    
    // Show admin credentials
    echo "<h3>Admin Credentials:</h3>";
    echo "<p><strong>Email:</strong> " . $admin_data['email'] . "</p>";
    echo "<p><strong>Password:</strong> " . $plain_password . "</p>";
    echo "<p><strong>Note:</strong> Use these credentials to login at <a href='public/login.php'>login.php</a></p>";
    
    // Verify the admin was created
    $stmt = $pdo->prepare("SELECT id, email, first_name, last_name, user_type, is_verified FROM users WHERE user_type = 'admin'");
    $stmt->execute();
    $admins = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    echo "<h3>All Admin Users:</h3>";
    if (count($admins) > 0) {
        echo "<table border='1' cellpadding='10'>";
        echo "<tr><th>ID</th><th>Email</th><th>Name</th><th>Type</th><th>Verified</th></tr>";
        foreach ($admins as $admin) {
            echo "<tr>";
            echo "<td>" . $admin['id'] . "</td>";
            echo "<td>" . htmlspecialchars($admin['email']) . "</td>";
            echo "<td>" . htmlspecialchars($admin['first_name'] . ' ' . $admin['last_name']) . "</td>";
            echo "<td>" . $admin['user_type'] . "</td>";
            echo "<td>" . ($admin['is_verified'] ? 'Yes' : 'No') . "</td>";
            echo "</tr>";
        }
        echo "</table>";
    } else {
        echo "<p style='color: red;'>No admin users found!</p>";
    }
    
} catch(PDOException $e) {
    echo "<p style='color: red;'>Error: " . $e->getMessage() . "</p>";
    echo "<p>Check your database configuration in constants.php</p>";
}
?>