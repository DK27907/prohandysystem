<?php
/**
 * CHECK USER TYPE
 * Run this to see what type user ID 7 has
 */
session_start();
require_once '../../includes/config/database.php';

$user_id = 7; // The user ID from your debug

$stmt = $pdo->prepare("SELECT id, email, user_type, is_verified FROM users WHERE id = ?");
$stmt->execute([$user_id]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

echo "<pre>";
echo "User ID: " . $user['id'] . "\n";
echo "Email: " . $user['email'] . "\n";
echo "User Type: " . ($user['user_type'] ?? 'not set') . "\n";
echo "Is Verified: " . ($user['is_verified'] ?? 'not set') . "\n";
echo "</pre>";

// Check all users to see available types
echo "<h3>All Users:</h3>";
$stmt = $pdo->query("SELECT id, email, user_type, is_verified FROM users LIMIT 10");
$users = $stmt->fetchAll(PDO::FETCH_ASSOC);
echo "<table border='1'>";
echo "<tr><th>ID</th><th>Email</th><th>User Type</th><th>Is Verified</th></tr>";
foreach ($users as $u) {
    echo "<tr>";
    echo "<td>" . $u['id'] . "</td>";
    echo "<td>" . $u['email'] . "</td>";
    echo "<td>" . ($u['user_type'] ?? 'NULL') . "</td>";
    echo "<td>" . ($u['is_verified'] ?? 'NULL') . "</td>";
    echo "</tr>";
}
echo "</table>";

// Fix user type if needed
echo "<h3>To fix user type, run:</h3>";
echo "<code>UPDATE users SET user_type = 'handyman' WHERE id = 7;</code>";
?>