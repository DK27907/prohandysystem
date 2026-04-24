<?php
// public/cleanup_emails.php
require_once '../includes/config/constants.php';
require_once '../includes/config/session.php';
require_once '../includes/functions/auth_functions.php';

$auth = getAuthInstance();
$email = $_GET['email'] ?? '';

// Only allow in debug mode
if (!defined('MAIL_DEV_MODE') || !MAIL_DEV_MODE) {
    die('This script is only available in debug mode');
}
?>
<!DOCTYPE html>
<html>
<head>
    <title>Email Cleanup</title>
    <style>
        body { font-family: Arial; padding: 20px; background: #f0f2f5; }
        .container { max-width: 600px; margin: 0 auto; background: white; padding: 20px; border-radius: 10px; }
        input, button { padding: 10px; margin: 5px; }
        .success { color: green; }
        .error { color: red; }
    </style>
</head>
<body>
    <div class="container">
        <h1>Email Cleanup Tool</h1>
        
        <form method="POST">
            <h3>Check if email exists:</h3>
            <input type="email" name="check_email" placeholder="Enter email to check" required>
            <button type="submit" name="action" value="check">Check Email</button>
        </form>
        
        <form method="POST">
            <h3>Delete email from users table:</h3>
            <input type="email" name="delete_email" placeholder="Enter email to delete" required>
            <button type="submit" name="action" value="delete" onclick="return confirm('Are you sure?')">Delete Email</button>
        </form>
        
        <?php
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $action = $_POST['action'] ?? '';
            
            try {
                if ($action === 'check' && isset($_POST['check_email'])) {
                    $email = $_POST['check_email'];
                    $stmt = $auth->db->prepare("SELECT id, email, created_at FROM users WHERE email = ?");
                    $stmt->execute([$email]);
                    $user = $stmt->fetch(PDO::FETCH_ASSOC);
                    
                    if ($user) {
                        echo "<p class='error'>✓ Email found! ID: {$user['id']}, Created: {$user['created_at']}</p>";
                    } else {
                        echo "<p class='success'>✓ Email is available!</p>";
                    }
                }
                
                if ($action === 'delete' && isset($_POST['delete_email'])) {
                    $email = $_POST['delete_email'];
                    $stmt = $auth->db->prepare("DELETE FROM users WHERE email = ?");
                    $result = $stmt->execute([$email]);
                    
                    if ($result && $stmt->rowCount() > 0) {
                        echo "<p class='success'>✓ Email deleted successfully!</p>";
                    } else {
                        echo "<p class='error'>✗ Email not found or could not be deleted.</p>";
                    }
                }
            } catch (Exception $e) {
                echo "<p class='error'>Error: " . $e->getMessage() . "</p>";
            }
        }
        ?>
        
        <hr>
        <h3>Recent registrations:</h3>
        <?php
        $stmt = $auth->db->query("SELECT email, created_at FROM users ORDER BY created_at DESC LIMIT 5");
        $recent = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        if ($recent) {
            echo "<ul>";
            foreach ($recent as $user) {
                echo "<li>{$user['email']} - {$user['created_at']}</li>";
            }
            echo "</ul>";
        } else {
            echo "<p>No users found.</p>";
        }
        ?>
    </div>
</body>
</html>