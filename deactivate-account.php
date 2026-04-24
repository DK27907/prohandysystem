<?php
// deactivate-account.php
ob_start();

// Include required files
require_once __DIR__ . '/includes/config/constants.php';
require_once __DIR__ . '/includes/config/database.php';
require_once __DIR__ . '/includes/config/session.php';
require_once __DIR__ . '/includes/functions/profile_functions.php';
require_once __DIR__ . '/includes/functions/admin_functions.php';

// Make $pdo global
global $pdo;

requireLogin();

$user_id = $_SESSION['user_id'];
$base_url = '/handyman_platform';

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $password = $_POST['password'] ?? '';
    $confirm = $_POST['confirm'] ?? '';
    
    $error_message = '';
    $success_message = '';
    
    // Validate
    if (empty($password)) {
        $error_message = 'Password is required';
    } elseif ($confirm !== 'yes') {
        $error_message = 'Please confirm that you want to deactivate your account';
    } else {
        // Verify password
        try {
            $stmt = $pdo->prepare("SELECT password FROM users WHERE id = ?");
            $stmt->execute([$user_id]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($user && password_verify($password, $user['password'])) {
                // Begin transaction
                $pdo->beginTransaction();
                
                // Update user status to deactivated
                $stmt = $pdo->prepare("UPDATE users SET account_status = 'deactivated', updated_at = NOW() WHERE id = ?");
                $stmt->execute([$user_id]);
                
                // Log the activity if table exists
                try {
                    $tables = $pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
                    if (in_array('activity_logs', $tables)) {
                        $log_stmt = $pdo->prepare("
                            INSERT INTO activity_logs (user_id, action, details, ip_address, created_at) 
                            VALUES (?, 'deactivate_account', 'Account deactivated', ?, NOW())
                        ");
                        $log_stmt->execute([$user_id, $_SERVER['REMOTE_ADDR'] ?? null]);
                    }
                } catch (PDOException $e) {
                    // Log table might not exist, continue
                }
                
                // End all active sessions
                if (in_array('user_sessions', $tables)) {
                    $session_stmt = $pdo->prepare("
                        UPDATE user_sessions SET is_active = 0, logout_time = NOW() 
                        WHERE user_id = ? AND is_active = 1
                    ");
                    $session_stmt->execute([$user_id]);
                }
                
                $pdo->commit();
                
                // Destroy session
                session_destroy();
                
                // Redirect to login page with message
                header('Location: ' . $base_url . '/login.php?message=account_deactivated');
                exit();
                
            } else {
                $error_message = 'Invalid password';
            }
        } catch (PDOException $e) {
            $pdo->rollBack();
            $error_message = 'Database error: ' . $e->getMessage();
            error_log("Error deactivating account: " . $e->getMessage());
        }
    }
}

// If not POST or error occurred, show the form
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Deactivate Account - Handyman Platform</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            font-family: 'Inter', sans-serif;
            padding: 20px;
        }
        .deactivate-card {
            background: white;
            border-radius: 20px;
            padding: 40px;
            max-width: 500px;
            width: 100%;
            box-shadow: 0 20px 40px rgba(0,0,0,0.2);
            animation: slideUp 0.5s ease;
        }
        @keyframes slideUp {
            from {
                opacity: 0;
                transform: translateY(20px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }
        .warning-icon {
            width: 80px;
            height: 80px;
            background: #fee2e2;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 20px;
            color: #dc2626;
            font-size: 40px;
        }
        h2 {
            text-align: center;
            font-weight: 700;
            color: #1f2937;
            margin-bottom: 10px;
        }
        .warning-text {
            text-align: center;
            color: #6b7280;
            margin-bottom: 30px;
        }
        .alert-box {
            background: #fee2e2;
            border-left: 4px solid #dc2626;
            padding: 15px;
            border-radius: 10px;
            margin-bottom: 25px;
        }
        .alert-box ul {
            margin: 10px 0 0 0;
            padding-left: 20px;
            color: #991b1b;
        }
        .form-group {
            margin-bottom: 20px;
        }
        .form-group label {
            font-weight: 600;
            margin-bottom: 8px;
            display: block;
            color: #374151;
        }
        .form-control {
            width: 100%;
            padding: 12px 15px;
            border: 2px solid #e5e7eb;
            border-radius: 10px;
            transition: all 0.3s;
        }
        .form-control:focus {
            border-color: #667eea;
            box-shadow: 0 0 0 4px rgba(102,126,234,0.1);
            outline: none;
        }
        .btn-deactivate {
            width: 100%;
            padding: 14px;
            background: #dc2626;
            color: white;
            border: none;
            border-radius: 10px;
            font-weight: 600;
            font-size: 16px;
            transition: all 0.3s;
            margin-top: 20px;
        }
        .btn-deactivate:hover {
            background: #b91c1c;
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(220,38,38,0.3);
        }
        .btn-cancel {
            width: 100%;
            padding: 14px;
            background: #6b7280;
            color: white;
            border: none;
            border-radius: 10px;
            font-weight: 600;
            font-size: 16px;
            transition: all 0.3s;
            margin-top: 10px;
            text-decoration: none;
            display: block;
            text-align: center;
        }
        .btn-cancel:hover {
            background: #4b5563;
            transform: translateY(-2px);
            color: white;
        }
        .checkbox-group {
            background: #f9fafb;
            padding: 15px;
            border-radius: 10px;
            margin-bottom: 20px;
        }
        .checkbox-group label {
            display: flex;
            align-items: center;
            gap: 10px;
            cursor: pointer;
        }
        .checkbox-group input[type="checkbox"] {
            width: 20px;
            height: 20px;
            cursor: pointer;
        }
    </style>
</head>
<body>
    <div class="deactivate-card">
        <div class="warning-icon">
            <i class="fas fa-exclamation-triangle"></i>
        </div>
        
        <h2>Deactivate Account</h2>
        <p class="warning-text">This action cannot be undone. Please read carefully.</p>
        
        <?php if (!empty($error_message)): ?>
            <div class="alert alert-danger">
                <i class="fas fa-exclamation-circle me-2"></i><?php echo htmlspecialchars($error_message); ?>
            </div>
        <?php endif; ?>
        
        <div class="alert-box">
            <strong><i class="fas fa-exclamation-circle me-2"></i>Before you deactivate:</strong>
            <ul>
                <li>You will not be able to access your account</li>
                <li>Your profile will be hidden from public view</li>
                <li>You can reactivate by logging in again within 30 days</li>
                <li>All your data will be preserved for 30 days</li>
            </ul>
        </div>
        
        <form method="POST" action="">
            <div class="form-group">
                <label for="password">Enter your password to confirm:</label>
                <input type="password" class="form-control" id="password" name="password" required>
            </div>
            
            <div class="checkbox-group">
                <label>
                    <input type="checkbox" name="confirm" value="yes" required>
                    <span>I understand that deactivating my account will restrict access and I can reactivate within 30 days by logging in again.</span>
                </label>
            </div>
            
            <button type="submit" class="btn-deactivate">
                <i class="fas fa-power-off me-2"></i>Yes, Deactivate My Account
            </button>
            
            <a href="javascript:history.back()" class="btn-cancel">
                <i class="fas fa-arrow-left me-2"></i>Cancel and Go Back
            </a>
        </form>
    </div>
</body>
</html>
<?php ob_end_flush(); ?>