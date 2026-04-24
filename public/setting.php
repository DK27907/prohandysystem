<?php
/**
 * ACCOUNT SETTINGS PAGE
 * Manage account settings and preferences
 * Phase 2 - Handyman Platform
 */

// Start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Include required files with error checking
$base_path = __DIR__ . '/../';
$required_files = [
    'includes/config/session.php',
    'includes/functions/profile_functions.php',
    'includes/components/header.php'
];

foreach ($required_files as $file) {
    $full_path = $base_path . $file;
    if (file_exists($full_path)) {
        require_once $full_path;
    } else {
        error_log("Required file not found: " . $full_path);
    }
}

// Define isLoggedIn function if it doesn't exist
if (!function_exists('isLoggedIn')) {
    function isLoggedIn() {
        return isset($_SESSION['user_id']) && !empty($_SESSION['user_id']);
    }
}

// Require login
if (!isLoggedIn()) {
    header('Location: login.php?redirect=settings.php');
    exit;
}

$user_id = $_SESSION['user_id'];

/**
 * Fallback function to get user profile
 */
if (!function_exists('getUserProfile')) {
    function getUserProfile($user_id) {
        global $pdo;
        
        $default_user = [
            'id' => $user_id,
            'first_name' => 'User',
            'last_name' => '',
            'email' => '',
            'phone' => '',
            'email_notifications' => true,
            'sms_notifications' => false,
            'profile_public' => true,
            'show_email' => false,
            'show_phone' => false
        ];
        
        if (!isset($pdo)) {
            return $default_user;
        }
        
        try {
            $stmt = $pdo->prepare("
                SELECT id, first_name, last_name, email, phone, 
                       email_notifications, sms_notifications,
                       profile_public, show_email, show_phone
                FROM users WHERE id = ?
            ");
            $stmt->execute([$user_id]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);
            
            return $user ? array_merge($default_user, $user) : $default_user;
        } catch (PDOException $e) {
            error_log("Error in getUserProfile fallback: " . $e->getMessage());
            return $default_user;
        }
    }
}

/**
 * Fallback function to update notification preferences
 */
if (!function_exists('updateNotificationPreferences')) {
    function updateNotificationPreferences($user_id, $email_notifications, $sms_notifications) {
        global $pdo;
        
        if (!isset($pdo)) {
            error_log("Database connection not available in updateNotificationPreferences");
            return false;
        }
        
        try {
            // Check if columns exist
            $columns_exist = true;
            
            // Check email_notifications column
            $stmt = $pdo->prepare("SHOW COLUMNS FROM users LIKE 'email_notifications'");
            $stmt->execute();
            if ($stmt->rowCount() == 0) {
                // Add the column if it doesn't exist
                $pdo->exec("ALTER TABLE users ADD COLUMN email_notifications TINYINT(1) DEFAULT 1");
            }
            
            // Check sms_notifications column
            $stmt = $pdo->prepare("SHOW COLUMNS FROM users LIKE 'sms_notifications'");
            $stmt->execute();
            if ($stmt->rowCount() == 0) {
                // Add the column if it doesn't exist
                $pdo->exec("ALTER TABLE users ADD COLUMN sms_notifications TINYINT(1) DEFAULT 0");
            }
            
            // Update preferences
            $stmt = $pdo->prepare("
                UPDATE users 
                SET email_notifications = ?, sms_notifications = ?
                WHERE id = ?
            ");
            
            $email_val = $email_notifications ? 1 : 0;
            $sms_val = $sms_notifications ? 1 : 0;
            
            return $stmt->execute([$email_val, $sms_val, $user_id]);
            
        } catch (PDOException $e) {
            error_log("Error in updateNotificationPreferences fallback: " . $e->getMessage());
            return false;
        }
    }
}

/**
 * Function to update privacy settings (placeholder)
 */
if (!function_exists('updatePrivacySettings')) {
    function updatePrivacySettings($user_id, $profile_public, $show_email, $show_phone) {
        global $pdo;
        
        if (!isset($pdo)) {
            return false;
        }
        
        try {
            // Check if columns exist
            $columns = ['profile_public', 'show_email', 'show_phone'];
            foreach ($columns as $column) {
                $stmt = $pdo->prepare("SHOW COLUMNS FROM users LIKE ?");
                $stmt->execute([$column]);
                if ($stmt->rowCount() == 0) {
                    // Add the column if it doesn't exist
                    $pdo->exec("ALTER TABLE users ADD COLUMN $column TINYINT(1) DEFAULT 1");
                }
            }
            
            // Update settings
            $stmt = $pdo->prepare("
                UPDATE users 
                SET profile_public = ?, show_email = ?, show_phone = ?
                WHERE id = ?
            ");
            
            return $stmt->execute([
                $profile_public ? 1 : 0,
                $show_email ? 1 : 0,
                $show_phone ? 1 : 0,
                $user_id
            ]);
            
        } catch (PDOException $e) {
            error_log("Error in updatePrivacySettings: " . $e->getMessage());
            return false;
        }
    }
}

$user = getUserProfile($user_id);
$success_message = '';
$error_message = '';

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action'])) {
        switch ($_POST['action']) {
            case 'update_notifications':
                $email_notifications = isset($_POST['email_notifications']);
                $sms_notifications = isset($_POST['sms_notifications']);
                
                if (updateNotificationPreferences($user_id, $email_notifications, $sms_notifications)) {
                    $success_message = 'Notification settings updated successfully';
                    // Refresh user data
                    $user = getUserProfile($user_id);
                } else {
                    $error_message = 'Failed to update notification settings';
                }
                break;
                
            case 'update_privacy':
                $profile_public = isset($_POST['profile_public']);
                $show_email = isset($_POST['show_email']);
                $show_phone = isset($_POST['show_phone']);
                
                if (updatePrivacySettings($user_id, $profile_public, $show_email, $show_phone)) {
                    $success_message = 'Privacy settings updated successfully';
                    // Refresh user data
                    $user = getUserProfile($user_id);
                } else {
                    $error_message = 'Failed to update privacy settings';
                }
                break;
                
            case 'deactivate_account':
                $password = $_POST['password'] ?? '';
                
                if (empty($password)) {
                    $error_message = 'Password is required';
                    break;
                }
                
                // Verify password
                global $pdo;
                if (!isset($pdo)) {
                    $error_message = 'Database connection error';
                    break;
                }
                
                try {
                    $stmt = $pdo->prepare("SELECT password FROM users WHERE id = ?");
                    $stmt->execute([$user_id]);
                    $db_user = $stmt->fetch(PDO::FETCH_ASSOC);
                    
                    if ($db_user && password_verify($password, $db_user['password'])) {
                        // Deactivate account
                        $deactivate = $pdo->prepare("UPDATE users SET account_status = 'deactivated', deleted_at = NOW() WHERE id = ?");
                        $deactivate->execute([$user_id]);
                        
                        // Logout
                        session_destroy();
                        header('Location: /login.php?message=account_deactivated');
                        exit;
                    } else {
                        $error_message = 'Invalid password';
                    }
                } catch (PDOException $e) {
                    error_log("Error in deactivate_account: " . $e->getMessage());
                    $error_message = 'An error occurred. Please try again.';
                }
                break;
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Account Settings - Handyman Platform</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body {
            background-color: #f8f9fa;
            min-height: 100vh;
            display: flex;
            flex-direction: column;
        }
        .card {
            border-radius: 10px;
            border: none;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }
        .card-header {
            background-color: white;
            border-bottom: 1px solid #eee;
            border-radius: 10px 10px 0 0 !important;
        }
        .list-group-item {
            border-left: none;
            border-right: none;
        }
        .list-group-item:first-child {
            border-top: none;
        }
        .list-group-item:last-child {
            border-bottom: none;
        }
        .list-group-item.active {
            background-color: #007bff;
            border-color: #007bff;
        }
        .form-switch {
            padding-left: 2.5em;
        }
        .form-switch .form-check-input {
            width: 2.5em;
            height: 1.5em;
            margin-left: -2.5em;
        }
        .border-danger {
            border: 1px solid #dc3545 !important;
        }
    </style>
</head>
<body>

<?php
// Include navbar
$navbar_path = __DIR__ . '/../includes/components/navbar.php';
if (file_exists($navbar_path)) {
    include $navbar_path;
} else {
    echo '<nav class="navbar navbar-expand-lg navbar-dark bg-primary mb-4">';
    echo '<div class="container">';
    echo '<a class="navbar-brand" href="/">Handyman Platform</a>';
    echo '<button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">';
    echo '<span class="navbar-toggler-icon"></span>';
    echo '</button>';
    echo '<div class="collapse navbar-collapse" id="navbarNav">';
    echo '<ul class="navbar-nav ms-auto">';
    echo '<li class="nav-item"><a class="nav-link" href="/profile.php">Profile</a></li>';
    echo '<li class="nav-item"><a class="nav-link" href="/logout.php">Logout</a></li>';
    echo '</ul>';
    echo '</div>';
    echo '</div>';
    echo '</nav>';
}
?>

<div class="container py-5">
    <div class="row">
        <!-- Sidebar -->
        <div class="col-lg-3">
            <div class="list-group shadow-sm">
                <a href="/profile.php" class="list-group-item list-group-item-action">
                    <i class="fas fa-user me-2"></i>My Profile
                </a>
                <a href="/change-password.php" class="list-group-item list-group-item-action">
                    <i class="fas fa-lock me-2"></i>Change Password
                </a>
                <a href="/settings.php" class="list-group-item list-group-item-action active">
                    <i class="fas fa-cog me-2"></i>Account Settings
                </a>
                <a href="/notifications.php" class="list-group-item list-group-item-action">
                    <i class="fas fa-bell me-2"></i>Notifications
                </a>
            </div>
        </div>
        
        <!-- Main Content -->
        <div class="col-lg-9">
            <?php if ($success_message): ?>
                <div class="alert alert-success alert-dismissible fade show">
                    <i class="fas fa-check-circle me-2"></i>
                    <?php echo htmlspecialchars($success_message); ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>
            
            <?php if ($error_message): ?>
                <div class="alert alert-danger alert-dismissible fade show">
                    <i class="fas fa-exclamation-circle me-2"></i>
                    <?php echo htmlspecialchars($error_message); ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>
            
            <!-- Notification Settings -->
            <div class="card shadow-sm mb-4">
                <div class="card-header bg-white">
                    <h5 class="mb-0"><i class="fas fa-bell me-2"></i>Notification Settings</h5>
                </div>
                <div class="card-body">
                    <form method="POST">
                        <input type="hidden" name="action" value="update_notifications">
                        
                        <div class="mb-3">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" id="email_notifications" 
                                       name="email_notifications" <?php echo isset($user['email_notifications']) && $user['email_notifications'] ? 'checked' : ''; ?>>
                                <label class="form-check-label" for="email_notifications">
                                    <strong>Email Notifications</strong>
                                    <p class="text-muted small mb-0">Receive updates about jobs, messages, and platform news via email</p>
                                </label>
                            </div>
                        </div>
                        
                        <div class="mb-3">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" id="sms_notifications" 
                                       name="sms_notifications" <?php echo isset($user['sms_notifications']) && $user['sms_notifications'] ? 'checked' : ''; ?>>
                                <label class="form-check-label" for="sms_notifications">
                                    <strong>SMS Notifications</strong>
                                    <p class="text-muted small mb-0">Receive text messages for urgent updates and booking confirmations</p>
                                </label>
                            </div>
                        </div>
                        
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-save me-2"></i>Save Settings
                        </button>
                    </form>
                </div>
            </div>
            
            <!-- Privacy Settings -->
            <div class="card shadow-sm mb-4">
                <div class="card-header bg-white">
                    <h5 class="mb-0"><i class="fas fa-shield-alt me-2"></i>Privacy Settings</h5>
                </div>
                <div class="card-body">
                    <form method="POST">
                        <input type="hidden" name="action" value="update_privacy">
                        
                        <div class="mb-3">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" id="profile_public" 
                                       name="profile_public" <?php echo isset($user['profile_public']) && $user['profile_public'] ? 'checked' : ''; ?>>
                                <label class="form-check-label" for="profile_public">
                                    Make my profile public
                                </label>
                            </div>
                        </div>
                        
                        <div class="mb-3">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" id="show_email" 
                                       name="show_email" <?php echo isset($user['show_email']) && $user['show_email'] ? 'checked' : ''; ?>>
                                <label class="form-check-label" for="show_email">
                                    Show my email address on profile
                                </label>
                            </div>
                        </div>
                        
                        <div class="mb-3">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" id="show_phone" 
                                       name="show_phone" <?php echo isset($user['show_phone']) && $user['show_phone'] ? 'checked' : ''; ?>>
                                <label class="form-check-label" for="show_phone">
                                    Show my phone number on profile
                                </label>
                            </div>
                        </div>
                        
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-save me-2"></i>Save Privacy Settings
                        </button>
                    </form>
                </div>
            </div>
            
            <!-- Danger Zone -->
            <div class="card shadow-sm border-danger">
                <div class="card-header bg-danger text-white">
                    <h5 class="mb-0"><i class="fas fa-exclamation-triangle me-2"></i>Danger Zone</h5>
                </div>
                <div class="card-body">
                    <h6>Deactivate Account</h6>
                    <p class="text-muted small">Once you deactivate your account, you will not be able to access it. You can reactivate by logging in again within 30 days.</p>
                    
                    <button type="button" class="btn btn-outline-danger" data-bs-toggle="modal" data-bs-target="#deactivateModal">
                        <i class="fas fa-power-off me-2"></i>Deactivate Account
                    </button>
                    
                    <hr>
                    
                    <h6>Delete Account</h6>
                    <p class="text-muted small">This action cannot be undone. All your data will be permanently deleted.</p>
                    
                    <button type="button" class="btn btn-danger" data-bs-toggle="modal" data-bs-target="#deleteModal" disabled>
                        <i class="fas fa-trash me-2"></i>Delete Account
                    </button>
                    <small class="text-muted ms-2">Coming soon</small>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Deactivate Account Modal -->
<div class="modal fade" id="deactivateModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Deactivate Account</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <input type="hidden" name="action" value="deactivate_account">
                <div class="modal-body">
                    <p>Are you sure you want to deactivate your account?</p>
                    <p class="text-warning">You will not be able to access your account until you log in again.</p>
                    
                    <div class="mb-3">
                        <label for="password" class="form-label">Enter your password to confirm:</label>
                        <input type="password" class="form-control" id="password" name="password" required>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-warning">Deactivate Account</button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php
// Include footer
$footer_path = __DIR__ . '/../includes/components/footer.php';
if (file_exists($footer_path)) {
    include $footer_path;
} else {
    echo '<footer class="mt-auto py-3 bg-light">';
    echo '<div class="container text-center">';
    echo '<span class="text-muted">&copy; ' . date('Y') . ' Handyman Platform. All rights reserved.</span>';
    echo '</div>';
    echo '</footer>';
}
?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>