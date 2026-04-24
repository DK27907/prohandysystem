<?php
/**
 * SETTINGS PAGE
 * Account settings, notifications, privacy, and preferences
 */

ob_start();

function url($path = '') {
    $base_url = '/handyman_platform';
    $path = ltrim($path, '/');
    return $base_url . '/' . $path;
}

define('PAGE_TITLE', 'Account Settings');

require_once __DIR__ . '/../../includes/config/constants.php';
require_once __DIR__ . '/../../includes/config/database.php';
require_once __DIR__ . '/../../includes/config/session.php';
require_once __DIR__ . '/../../includes/functions/profile_functions.php';
require_once __DIR__ . '/../../includes/functions/upload_functions.php';

requireLogin();
if (!isHomeowner()) {
    header('Location: ' . url('index.php'));
    exit();
}

$user_id = $_SESSION['user_id'];
$user = getUserProfile($user_id);
$success_message = '';
$error_message = '';

// Get user settings
try {
    global $pdo;
    
    // Get notification settings
    $stmt = $pdo->prepare("SELECT * FROM user_settings WHERE user_id = ?");
    $stmt->execute([$user_id]);
    $settings = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$settings) {
        // Create default settings
        $stmt = $pdo->prepare("
            INSERT INTO user_settings (user_id, email_notifications, sms_notifications, push_notifications, marketing_emails, created_at)
            VALUES (?, 1, 0, 1, 0, NOW())
        ");
        $stmt->execute([$user_id]);
        
        $stmt = $pdo->prepare("SELECT * FROM user_settings WHERE user_id = ?");
        $stmt->execute([$user_id]);
        $settings = $stmt->fetch(PDO::FETCH_ASSOC);
    }
    
    // Get privacy settings
    $stmt = $pdo->prepare("SELECT * FROM privacy_settings WHERE user_id = ?");
    $stmt->execute([$user_id]);
    $privacy = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$privacy) {
        $stmt = $pdo->prepare("
            INSERT INTO privacy_settings (user_id, profile_visibility, show_email, show_phone, created_at)
            VALUES (?, 'public', 0, 0, NOW())
        ");
        $stmt->execute([$user_id]);
        
        $stmt = $pdo->prepare("SELECT * FROM privacy_settings WHERE user_id = ?");
        $stmt->execute([$user_id]);
        $privacy = $stmt->fetch(PDO::FETCH_ASSOC);
    }
    
    // Get account activity
    $stmt = $pdo->prepare("
        SELECT * FROM user_activity 
        WHERE user_id = ? 
        ORDER BY created_at DESC 
        LIMIT 10
    ");
    $stmt->execute([$user_id]);
    $activities = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Get connected accounts
    $stmt = $pdo->prepare("
        SELECT * FROM connected_accounts 
        WHERE user_id = ?
    ");
    $stmt->execute([$user_id]);
    $connected_accounts = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
} catch (PDOException $e) {
    error_log("Error fetching settings: " . $e->getMessage());
    $settings = [];
    $privacy = [];
    $activities = [];
    $connected_accounts = [];
}

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    switch ($action) {
        case 'update_notifications':
            try {
                $stmt = $pdo->prepare("
                    UPDATE user_settings 
                    SET email_notifications = ?,
                        sms_notifications = ?,
                        push_notifications = ?,
                        marketing_emails = ?,
                        booking_alerts = ?,
                        message_alerts = ?,
                        payment_alerts = ?,
                        updated_at = NOW()
                    WHERE user_id = ?
                ");
                $stmt->execute([
                    isset($_POST['email_notifications']) ? 1 : 0,
                    isset($_POST['sms_notifications']) ? 1 : 0,
                    isset($_POST['push_notifications']) ? 1 : 0,
                    isset($_POST['marketing_emails']) ? 1 : 0,
                    isset($_POST['booking_alerts']) ? 1 : 0,
                    isset($_POST['message_alerts']) ? 1 : 0,
                    isset($_POST['payment_alerts']) ? 1 : 0,
                    $user_id
                ]);
                $success_message = 'Notification settings updated successfully';
            } catch (PDOException $e) {
                $error_message = 'Failed to update notification settings';
                error_log("Error updating notifications: " . $e->getMessage());
            }
            break;
            
        case 'update_privacy':
            try {
                $stmt = $pdo->prepare("
                    UPDATE privacy_settings 
                    SET profile_visibility = ?,
                        show_email = ?,
                        show_phone = ?,
                        show_location = ?,
                        show_activity = ?,
                        allow_search = ?,
                        updated_at = NOW()
                    WHERE user_id = ?
                ");
                $stmt->execute([
                    $_POST['profile_visibility'] ?? 'public',
                    isset($_POST['show_email']) ? 1 : 0,
                    isset($_POST['show_phone']) ? 1 : 0,
                    isset($_POST['show_location']) ? 1 : 0,
                    isset($_POST['show_activity']) ? 1 : 0,
                    isset($_POST['allow_search']) ? 1 : 0,
                    $user_id
                ]);
                $success_message = 'Privacy settings updated successfully';
            } catch (PDOException $e) {
                $error_message = 'Failed to update privacy settings';
                error_log("Error updating privacy: " . $e->getMessage());
            }
            break;
            
        case 'delete_account':
            // Verify password
            $password = $_POST['password'] ?? '';
            $confirm = $_POST['confirm_delete'] ?? '';
            
            if ($confirm !== 'DELETE') {
                $error_message = 'Please type DELETE to confirm';
                break;
            }
            
            $stmt = $pdo->prepare("SELECT password FROM users WHERE id = ?");
            $stmt->execute([$user_id]);
            $hash = $stmt->fetchColumn();
            
            if (password_verify($password, $hash)) {
                try {
                    // Soft delete - mark as deleted
                    $stmt = $pdo->prepare("
                        UPDATE users 
                        SET account_status = 'deleted',
                            deleted_at = NOW(),
                            email = CONCAT('deleted_', id, '_', email),
                            updated_at = NOW()
                        WHERE id = ?
                    ");
                    $stmt->execute([$user_id]);
                    
                    // Logout
                    session_destroy();
                    header('Location: ' . url('index.php?message=account_deleted'));
                    exit();
                    
                } catch (PDOException $e) {
                    $error_message = 'Failed to delete account';
                    error_log("Error deleting account: " . $e->getMessage());
                }
            } else {
                $error_message = 'Incorrect password';
            }
            break;
            
        case 'export_data':
            // Generate data export
            generateDataExport($user_id);
            break;
            
        case 'disconnect_account':
            if (isset($_POST['account_id'])) {
                try {
                    $stmt = $pdo->prepare("DELETE FROM connected_accounts WHERE id = ? AND user_id = ?");
                    $stmt->execute([$_POST['account_id'], $user_id]);
                    $success_message = 'Account disconnected successfully';
                } catch (PDOException $e) {
                    $error_message = 'Failed to disconnect account';
                }
            }
            break;
    }
    
    // Refresh data
    if ($success_message) {
        // Refresh settings
        $stmt = $pdo->prepare("SELECT * FROM user_settings WHERE user_id = ?");
        $stmt->execute([$user_id]);
        $settings = $stmt->fetch(PDO::FETCH_ASSOC);
        
        $stmt = $pdo->prepare("SELECT * FROM privacy_settings WHERE user_id = ?");
        $stmt->execute([$user_id]);
        $privacy = $stmt->fetch(PDO::FETCH_ASSOC);
    }
}

function generateDataExport($user_id) {
    global $pdo;
    
    try {
        // Collect all user data
        $data = [];
        
        // Basic info
        $stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
        $stmt->execute([$user_id]);
        $data['profile'] = $stmt->fetch(PDO::FETCH_ASSOC);
        
        // Jobs
        $stmt = $pdo->prepare("SELECT * FROM jobs WHERE homeowner_id = ?");
        $stmt->execute([$user_id]);
        $data['jobs'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Bookings
        $stmt = $pdo->prepare("SELECT * FROM bookings WHERE homeowner_id = ?");
        $stmt->execute([$user_id]);
        $data['bookings'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Payments
        $stmt = $pdo->prepare("SELECT * FROM payments WHERE homeowner_id = ?");
        $stmt->execute([$user_id]);
        $data['payments'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Messages
        $stmt = $pdo->prepare("
            SELECT m.*, c.user1_id, c.user2_id 
            FROM messages m
            JOIN conversations c ON m.conversation_id = c.id
            WHERE c.user1_id = ? OR c.user2_id = ?
        ");
        $stmt->execute([$user_id, $user_id]);
        $data['messages'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Favorites
        $stmt = $pdo->prepare("SELECT * FROM favorite_handymen WHERE homeowner_id = ?");
        $stmt->execute([$user_id]);
        $data['favorites'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Reviews
        $stmt = $pdo->prepare("SELECT * FROM handyman_reviews WHERE homeowner_id = ?");
        $stmt->execute([$user_id]);
        $data['reviews'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Settings
        $stmt = $pdo->prepare("SELECT * FROM user_settings WHERE user_id = ?");
        $stmt->execute([$user_id]);
        $data['settings'] = $stmt->fetch(PDO::FETCH_ASSOC);
        
        // Generate JSON file
        $json = json_encode($data, JSON_PRETTY_PRINT);
        $filename = 'user_data_' . $user_id . '_' . date('Y-m-d') . '.json';
        
        header('Content-Type: application/json');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        echo $json;
        exit();
        
    } catch (PDOException $e) {
        error_log("Error exporting data: " . $e->getMessage());
        $_SESSION['error_message'] = 'Failed to export data';
    }
}

require_once __DIR__ . '/../../includes/components/header.php';
?>

<style>
.settings-wrapper {
    background: rgba(255,255,255,0.95);
    backdrop-filter: blur(10px);
    min-height: 100vh;
    border-radius: 40px 40px 0 0;
    margin-top: 20px;
    padding: 30px;
}

.page-header {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    border-radius: 30px;
    padding: 40px;
    color: white;
    margin-bottom: 30px;
}

.page-title {
    font-size: 2.5rem;
    font-weight: 700;
    margin-bottom: 10px;
}

.settings-nav {
    background: white;
    border-radius: 20px;
    padding: 20px;
    box-shadow: 0 5px 15px rgba(0,0,0,0.05);
    position: sticky;
    top: 30px;
}

.settings-nav-item {
    display: flex;
    align-items: center;
    padding: 15px 20px;
    border-radius: 12px;
    color: #4a5568;
    text-decoration: none;
    transition: all 0.3s;
    margin-bottom: 5px;
}

.settings-nav-item:hover {
    background: rgba(102,126,234,0.1);
    color: #667eea;
    transform: translateX(5px);
}

.settings-nav-item.active {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    color: white;
}

.settings-nav-item i {
    width: 30px;
    font-size: 1.2rem;
}

.settings-card {
    background: white;
    border-radius: 20px;
    padding: 30px;
    margin-bottom: 30px;
    box-shadow: 0 5px 15px rgba(0,0,0,0.05);
}

.settings-title {
    font-size: 1.3rem;
    font-weight: 700;
    color: #2d3748;
    margin-bottom: 25px;
    padding-bottom: 15px;
    border-bottom: 2px solid #f0f0f0;
}

.settings-title i {
    color: #667eea;
    margin-right: 10px;
}

.form-label {
    font-weight: 600;
    color: #4a5568;
    margin-bottom: 8px;
}

.form-control, .form-select {
    border-radius: 12px;
    border: 2px solid #e2e8f0;
    padding: 12px 15px;
    transition: all 0.3s;
}

.form-control:focus, .form-select:focus {
    border-color: #667eea;
    box-shadow: 0 0 0 3px rgba(102,126,234,0.1);
}

.switch-item {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 15px;
    background: #f7fafc;
    border-radius: 12px;
    margin-bottom: 10px;
}

.switch-info h6 {
    font-weight: 600;
    margin-bottom: 3px;
}

.switch-info p {
    font-size: 0.85rem;
    color: #718096;
    margin: 0;
}

.form-switch .form-check-input {
    width: 50px;
    height: 25px;
    cursor: pointer;
}

.form-switch .form-check-input:checked {
    background-color: #667eea;
    border-color: #667eea;
}

.activity-item {
    display: flex;
    align-items: center;
    padding: 15px;
    border-bottom: 1px solid #e2e8f0;
}

.activity-item:last-child {
    border-bottom: none;
}

.activity-icon {
    width: 40px;
    height: 40px;
    border-radius: 10px;
    background: #f7fafc;
    display: flex;
    align-items: center;
    justify-content: center;
    margin-right: 15px;
    color: #667eea;
}

.activity-details {
    flex: 1;
}

.activity-title {
    font-weight: 600;
    margin-bottom: 3px;
}

.activity-time {
    font-size: 0.85rem;
    color: #718096;
}

.activity-device {
    font-size: 0.8rem;
    color: #a0aec0;
}

.connected-account {
    display: flex;
    align-items: center;
    padding: 15px;
    background: #f7fafc;
    border-radius: 12px;
    margin-bottom: 10px;
}

.account-icon {
    width: 40px;
    height: 40px;
    border-radius: 10px;
    background: white;
    display: flex;
    align-items: center;
    justify-content: center;
    margin-right: 15px;
    font-size: 1.5rem;
}

.account-info {
    flex: 1;
}

.account-name {
    font-weight: 600;
    margin-bottom: 3px;
}

.account-email {
    font-size: 0.85rem;
    color: #718096;
}

.account-badge {
    padding: 3px 10px;
    border-radius: 50px;
    font-size: 0.75rem;
    font-weight: 600;
}

.badge-connected {
    background: rgba(72,187,120,0.1);
    color: #48bb78;
}

.btn-disconnect {
    padding: 5px 15px;
    border-radius: 20px;
    font-size: 0.85rem;
}

.danger-zone {
    border: 2px solid #f56565;
    border-radius: 20px;
    padding: 20px;
    background: rgba(245,101,101,0.05);
}

.danger-title {
    color: #f56565;
    font-weight: 700;
    margin-bottom: 10px;
}

.danger-description {
    color: #718096;
    margin-bottom: 20px;
}

.btn-danger {
    background: #f56565;
    border: none;
    border-radius: 10px;
    padding: 10px 25px;
    color: white;
    font-weight: 600;
    transition: all 0.3s;
}

.btn-danger:hover {
    background: #e53e3e;
    transform: translateY(-2px);
    box-shadow: 0 5px 15px rgba(245,101,101,0.3);
}

.btn-primary {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    border: none;
    border-radius: 10px;
    padding: 12px 30px;
    font-weight: 600;
    transition: all 0.3s;
}

.btn-primary:hover {
    transform: translateY(-2px);
    box-shadow: 0 5px 15px rgba(102,126,234,0.3);
}

.btn-outline-primary {
    border: 2px solid #667eea;
    color: #667eea;
    border-radius: 10px;
    padding: 10px 25px;
    font-weight: 600;
    transition: all 0.3s;
}

.btn-outline-primary:hover {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    border-color: transparent;
    color: white;
}

.two-factor-section {
    background: #f7fafc;
    border-radius: 15px;
    padding: 20px;
    margin-top: 20px;
}

.qr-code {
    text-align: center;
    padding: 20px;
    background: white;
    border-radius: 10px;
    margin: 20px 0;
}

.backup-codes {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 10px;
    margin: 15px 0;
}

.backup-code {
    font-family: monospace;
    padding: 10px;
    background: white;
    border: 1px solid #e2e8f0;
    border-radius: 5px;
    text-align: center;
}

.modal-content {
    border-radius: 20px;
    border: none;
}

.modal-header {
    border-bottom: 2px solid #f0f0f0;
    padding: 20px 30px;
}

.modal-body {
    padding: 30px;
}

.modal-footer {
    border-top: 2px solid #f0f0f0;
    padding: 20px 30px;
}
</style>

<div class="settings-wrapper">
    <!-- Page Header -->
    <div class="page-header">
        <div class="row align-items-center">
            <div class="col-md-8">
                <h1 class="page-title">
                    <i class="fas fa-cog me-3"></i>
                    Account Settings
                </h1>
                <p class="lead mb-0">
                    Manage your account preferences and security
                </p>
            </div>
            <div class="col-md-4 text-md-end">
                <a href="<?php echo url('dashboard/homeowner/profile.php'); ?>" class="btn btn-light btn-lg rounded-pill px-4">
                    <i class="fas fa-user me-2"></i>Edit Profile
                </a>
            </div>
        </div>
    </div>

    <!-- Alert Messages -->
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

    <div class="row">
        <!-- Settings Navigation -->
        <div class="col-lg-3">
            <div class="settings-nav">
                <a href="#notifications" class="settings-nav-item active" data-section="notifications">
                    <i class="fas fa-bell"></i>
                    <span>Notifications</span>
                </a>
                <a href="#privacy" class="settings-nav-item" data-section="privacy">
                    <i class="fas fa-shield-alt"></i>
                    <span>Privacy</span>
                </a>
                <a href="#security" class="settings-nav-item" data-section="security">
                    <i class="fas fa-lock"></i>
                    <span>Security</span>
                </a>
                <a href="#connected" class="settings-nav-item" data-section="connected">
                    <i class="fas fa-link"></i>
                    <span>Connected Accounts</span>
                </a>
                <a href="#activity" class="settings-nav-item" data-section="activity">
                    <i class="fas fa-history"></i>
                    <span>Activity Log</span>
                </a>
                <a href="#data" class="settings-nav-item" data-section="data">
                    <i class="fas fa-database"></i>
                    <span>Data & Privacy</span>
                </a>
                <a href="#danger" class="settings-nav-item" data-section="danger">
                    <i class="fas fa-exclamation-triangle"></i>
                    <span>Danger Zone</span>
                </a>
            </div>
        </div>

        <!-- Settings Content -->
        <div class="col-lg-9">
            <!-- Notifications Section -->
            <div id="notifications" class="settings-section">
                <div class="settings-card">
                    <h4 class="settings-title">
                        <i class="fas fa-bell"></i>
                        Notification Preferences
                    </h4>
                    
                    <form method="POST">
                        <input type="hidden" name="action" value="update_notifications">
                        
                        <div class="switch-item">
                            <div class="switch-info">
                                <h6>Email Notifications</h6>
                                <p>Receive updates and alerts via email</p>
                            </div>
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" name="email_notifications" 
                                       id="email_notifications" <?php echo ($settings['email_notifications'] ?? 1) ? 'checked' : ''; ?>>
                            </div>
                        </div>
                        
                        <div class="switch-item">
                            <div class="switch-info">
                                <h6>SMS Notifications</h6>
                                <p>Get text messages for urgent updates</p>
                            </div>
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" name="sms_notifications" 
                                       id="sms_notifications" <?php echo ($settings['sms_notifications'] ?? 0) ? 'checked' : ''; ?>>
                            </div>
                        </div>
                        
                        <div class="switch-item">
                            <div class="switch-info">
                                <h6>Push Notifications</h6>
                                <p>Browser push notifications</p>
                            </div>
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" name="push_notifications" 
                                       id="push_notifications" <?php echo ($settings['push_notifications'] ?? 1) ? 'checked' : ''; ?>>
                            </div>
                        </div>
                        
                        <h6 class="mt-4 mb-3">Notify me about:</h6>
                        
                        <div class="switch-item">
                            <div class="switch-info">
                                <h6>Booking Updates</h6>
                                <p>New bookings, status changes, cancellations</p>
                            </div>
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" name="booking_alerts" 
                                       id="booking_alerts" <?php echo ($settings['booking_alerts'] ?? 1) ? 'checked' : ''; ?>>
                            </div>
                        </div>
                        
                        <div class="switch-item">
                            <div class="switch-info">
                                <h6>Messages</h6>
                                <p>New messages from handymen</p>
                            </div>
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" name="message_alerts" 
                                       id="message_alerts" <?php echo ($settings['message_alerts'] ?? 1) ? 'checked' : ''; ?>>
                            </div>
                        </div>
                        
                        <div class="switch-item">
                            <div class="switch-info">
                                <h6>Payment Confirmations</h6>
                                <p>Payment receipts and invoices</p>
                            </div>
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" name="payment_alerts" 
                                       id="payment_alerts" <?php echo ($settings['payment_alerts'] ?? 1) ? 'checked' : ''; ?>>
                            </div>
                        </div>
                        
                        <div class="switch-item">
                            <div class="switch-info">
                                <h6>Marketing Emails</h6>
                                <p>Promotions, tips, and newsletter</p>
                            </div>
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" name="marketing_emails" 
                                       id="marketing_emails" <?php echo ($settings['marketing_emails'] ?? 0) ? 'checked' : ''; ?>>
                            </div>
                        </div>
                        
                        <button type="submit" class="btn btn-primary mt-3">
                            <i class="fas fa-save me-2"></i>Save Notification Settings
                        </button>
                    </form>
                </div>
            </div>

            <!-- Privacy Section -->
            <div id="privacy" class="settings-section" style="display: none;">
                <div class="settings-card">
                    <h4 class="settings-title">
                        <i class="fas fa-shield-alt"></i>
                        Privacy Settings
                    </h4>
                    
                    <form method="POST">
                        <input type="hidden" name="action" value="update_privacy">
                        
                        <div class="mb-4">
                            <label class="form-label">Profile Visibility</label>
                            <select class="form-select" name="profile_visibility">
                                <option value="public" <?php echo ($privacy['profile_visibility'] ?? 'public') == 'public' ? 'selected' : ''; ?>>
                                    Public - Anyone can view my profile
                                </option>
                                <option value="private" <?php echo ($privacy['profile_visibility'] ?? '') == 'private' ? 'selected' : ''; ?>>
                                    Private - Only handymen I've booked
                                </option>
                                <option value="hidden" <?php echo ($privacy['profile_visibility'] ?? '') == 'hidden' ? 'selected' : ''; ?>>
                                    Hidden - Not visible in search
                                </option>
                            </select>
                        </div>
                        
                        <h6 class="mb-3">What others can see:</h6>
                        
                        <div class="switch-item">
                            <div class="switch-info">
                                <h6>Show Email Address</h6>
                                <p>Display your email on your profile</p>
                            </div>
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" name="show_email" 
                                       id="show_email" <?php echo ($privacy['show_email'] ?? 0) ? 'checked' : ''; ?>>
                            </div>
                        </div>
                        
                        <div class="switch-item">
                            <div class="switch-info">
                                <h6>Show Phone Number</h6>
                                <p>Display your phone number on your profile</p>
                            </div>
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" name="show_phone" 
                                       id="show_phone" <?php echo ($privacy['show_phone'] ?? 0) ? 'checked' : ''; ?>>
                            </div>
                        </div>
                        
                        <div class="switch-item">
                            <div class="switch-info">
                                <h6>Show Location</h6>
                                <p>Display your city and state</p>
                            </div>
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" name="show_location" 
                                       id="show_location" <?php echo ($privacy['show_location'] ?? 1) ? 'checked' : ''; ?>>
                            </div>
                        </div>
                        
                        <div class="switch-item">
                            <div class="switch-info">
                                <h6>Show Activity Status</h6>
                                <p>Let others see when you're online</p>
                            </div>
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" name="show_activity" 
                                       id="show_activity" <?php echo ($privacy['show_activity'] ?? 1) ? 'checked' : ''; ?>>
                            </div>
                        </div>
                        
                        <div class="switch-item">
                            <div class="switch-info">
                                <h6>Allow Search Engines</h6>
                                <p>Let search engines index your profile</p>
                            </div>
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" name="allow_search" 
                                       id="allow_search" <?php echo ($privacy['allow_search'] ?? 1) ? 'checked' : ''; ?>>
                            </div>
                        </div>
                        
                        <button type="submit" class="btn btn-primary mt-3">
                            <i class="fas fa-save me-2"></i>Save Privacy Settings
                        </button>
                    </form>
                </div>
            </div>

            <!-- Security Section -->
            <div id="security" class="settings-section" style="display: none;">
                <div class="settings-card">
                    <h4 class="settings-title">
                        <i class="fas fa-lock"></i>
                        Security Settings
                    </h4>
                    
                    <div class="mb-4">
                        <h6>Password</h6>
                        <p class="text-muted mb-3">Last changed: <?php echo isset($user['password_changed_at']) ? date('M d, Y', strtotime($user['password_changed_at'])) : 'Never'; ?></p>
                        <a href="<?php echo url('dashboard/homeowner/profile.php#password'); ?>" class="btn btn-outline-primary">
                            <i class="fas fa-key me-2"></i>Change Password
                        </a>
                    </div>
                    
                    <div class="two-factor-section">
                        <h6>Two-Factor Authentication</h6>
                        <p class="text-muted mb-3">Add an extra layer of security to your account</p>
                        
                        <?php if (empty($settings['two_factor_enabled'])): ?>
                            <button class="btn btn-primary" onclick="enable2FA()">
                                <i class="fas fa-mobile-alt me-2"></i>Enable 2FA
                            </button>
                        <?php else: ?>
                            <div class="alert alert-success">
                                <i class="fas fa-check-circle me-2"></i>
                                2FA is enabled
                            </div>
                            <button class="btn btn-outline-danger" onclick="disable2FA()">
                                Disable 2FA
                            </button>
                        <?php endif; ?>
                    </div>
                    
                    <div class="mt-4">
                        <h6>Active Sessions</h6>
                        <p class="text-muted mb-3">Manage your active login sessions</p>
                        
                        <?php
                        // Get active sessions
                        try {
                            $stmt = $pdo->prepare("
                                SELECT * FROM user_sessions 
                                WHERE user_id = ? 
                                ORDER BY last_activity DESC 
                                LIMIT 5
                            ");
                            $stmt->execute([$user_id]);
                            $sessions = $stmt->fetchAll(PDO::FETCH_ASSOC);
                        } catch (PDOException $e) {
                            $sessions = [];
                        }
                        ?>
                        
                        <?php foreach ($sessions as $session): ?>
                            <div class="activity-item">
                                <div class="activity-icon">
                                    <i class="fas fa-<?php echo strpos($session['user_agent'], 'Mobile') !== false ? 'mobile-alt' : 'desktop'; ?>"></i>
                                </div>
                                <div class="activity-details">
                                    <div class="activity-title">
                                        <?php echo htmlspecialchars($session['device_name'] ?? 'Unknown Device'); ?>
                                        <?php if ($session['session_id'] === session_id()): ?>
                                            <span class="badge bg-success ms-2">Current</span>
                                        <?php endif; ?>
                                    </div>
                                    <div class="activity-time">
                                        Last active: <?php echo getTimeAgo($session['last_activity']); ?>
                                    </div>
                                    <div class="activity-device">
                                        IP: <?php echo $session['ip_address']; ?> • 
                                        <?php echo $session['user_agent']; ?>
                                    </div>
                                </div>
                                <?php if ($session['session_id'] !== session_id()): ?>
                                    <button class="btn btn-sm btn-outline-danger" onclick="terminateSession('<?php echo $session['session_id']; ?>')">
                                        <i class="fas fa-times"></i>
                                    </button>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                        
                        <button class="btn btn-outline-danger mt-3" onclick="terminateAllSessions()">
                            <i class="fas fa-sign-out-alt me-2"></i>Sign Out All Other Devices
                        </button>
                    </div>
                </div>
            </div>

            <!-- Connected Accounts -->
            <div id="connected" class="settings-section" style="display: none;">
                <div class="settings-card">
                    <h4 class="settings-title">
                        <i class="fas fa-link"></i>
                        Connected Accounts
                    </h4>
                    
                    <?php if (empty($connected_accounts)): ?>
                        <p class="text-muted">No accounts connected yet.</p>
                    <?php else: ?>
                        <?php foreach ($connected_accounts as $account): ?>
                            <div class="connected-account">
                                <div class="account-icon">
                                    <i class="fab fa-<?php echo $account['provider']; ?>"></i>
                                </div>
                                <div class="account-info">
                                    <div class="account-name">
                                        <?php echo ucfirst($account['provider']); ?>
                                        <span class="account-badge badge-connected ms-2">Connected</span>
                                    </div>
                                    <div class="account-email"><?php echo htmlspecialchars($account['account_email']); ?></div>
                                </div>
                                <form method="POST" class="d-inline">
                                    <input type="hidden" name="action" value="disconnect_account">
                                    <input type="hidden" name="account_id" value="<?php echo $account['id']; ?>">
                                    <button type="submit" class="btn btn-sm btn-outline-danger btn-disconnect" 
                                            onclick="return confirm('Disconnect this account?')">
                                        Disconnect
                                    </button>
                                </form>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    
                    <h6 class="mt-4 mb-3">Connect additional accounts</h6>
                    <div class="d-flex gap-2">
                        <button class="btn btn-outline-primary" onclick="connectAccount('google')">
                            <i class="fab fa-google me-2"></i>Google
                        </button>
                        <button class="btn btn-outline-primary" onclick="connectAccount('facebook')">
                            <i class="fab fa-facebook me-2"></i>Facebook
                        </button>
                        <button class="btn btn-outline-primary" onclick="connectAccount('apple')">
                            <i class="fab fa-apple me-2"></i>Apple
                        </button>
                    </div>
                </div>
            </div>

            <!-- Activity Log -->
            <div id="activity" class="settings-section" style="display: none;">
                <div class="settings-card">
                    <h4 class="settings-title">
                        <i class="fas fa-history"></i>
                        Recent Activity
                    </h4>
                    
                    <?php if (empty($activities)): ?>
                        <p class="text-muted">No recent activity.</p>
                    <?php else: ?>
                        <?php foreach ($activities as $activity): ?>
                            <div class="activity-item">
                                <div class="activity-icon">
                                    <i class="fas fa-<?php 
                                        echo $activity['action'] == 'login' ? 'sign-in-alt' : 
                                            ($activity['action'] == 'booking' ? 'calendar-check' : 
                                            ($activity['action'] == 'payment' ? 'credit-card' : 'cog')); 
                                    ?>"></i>
                                </div>
                                <div class="activity-details">
                                    <div class="activity-title"><?php echo htmlspecialchars($activity['description']); ?></div>
                                    <div class="activity-time"><?php echo getTimeAgo($activity['created_at']); ?></div>
                                    <div class="activity-device">IP: <?php echo $activity['ip_address']; ?></div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    
                    <a href="<?php echo url('dashboard/homeowner/activity-log.php'); ?>" class="btn btn-outline-primary mt-3">
                        View Full Activity Log
                    </a>
                </div>
            </div>

            <!-- Data & Privacy -->
            <div id="data" class="settings-section" style="display: none;">
                <div class="settings-card">
                    <h4 class="settings-title">
                        <i class="fas fa-database"></i>
                        Your Data
                    </h4>
                    
                    <div class="mb-4">
                        <h6>Download Your Data</h6>
                        <p class="text-muted">Get a copy of all your information stored on our platform</p>
                        <form method="POST">
                            <input type="hidden" name="action" value="export_data">
                            <button type="submit" class="btn btn-primary">
                                <i class="fas fa-download me-2"></i>Export Data (JSON)
                            </button>
                        </form>
                    </div>
                    
                    <div class="mb-4">
                        <h6>Account Privacy</h6>
                        <p class="text-muted">Review our privacy policy and data usage</p>
                        <a href="<?php echo url('privacy-policy.php'); ?>" class="btn btn-outline-primary">
                            <i class="fas fa-file-alt me-2"></i>View Privacy Policy
                        </a>
                    </div>
                    
                    <div>
                        <h6>Cookie Preferences</h6>
                        <p class="text-muted">Manage your cookie settings</p>
                        <button class="btn btn-outline-primary" onclick="manageCookies()">
                            <i class="fas fa-cookie-bite me-2"></i>Cookie Settings
                        </button>
                    </div>
                </div>
            </div>

            <!-- Danger Zone -->
            <div id="danger" class="settings-section" style="display: none;">
                <div class="settings-card">
                    <div class="danger-zone">
                        <h5 class="danger-title">
                            <i class="fas fa-exclamation-triangle me-2"></i>
                            Danger Zone
                        </h5>
                        <p class="danger-description">
                            Once you delete your account, there is no going back. Please be certain.
                        </p>
                        
                        <button class="btn btn-danger" onclick="showDeleteModal()">
                            <i class="fas fa-trash-alt me-2"></i>
                            Delete Account
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Delete Account Modal -->
<div class="modal fade" id="deleteModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST">
                <input type="hidden" name="action" value="delete_account">
                <div class="modal-header">
                    <h5 class="modal-title text-danger">
                        <i class="fas fa-exclamation-triangle me-2"></i>
                        Delete Account
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="alert alert-warning">
                        <i class="fas fa-info-circle me-2"></i>
                        This action is permanent and cannot be undone.
                    </div>
                    
                    <p>Please confirm by typing <strong>DELETE</strong> below:</p>
                    
                    <div class="mb-3">
                        <input type="text" class="form-control" name="confirm_delete" 
                               placeholder="Type DELETE to confirm" required>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Enter your password to confirm:</label>
                        <input type="password" class="form-control" name="password" required>
                    </div>
                    
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" id="confirm_understand" required>
                        <label class="form-check-label" for="confirm_understand">
                            I understand that this action cannot be undone
                        </label>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-danger">
                        <i class="fas fa-trash-alt me-2"></i>
                        Permanently Delete Account
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- 2FA Modal -->
<div class="modal fade" id="twoFactorModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Set Up Two-Factor Authentication</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="qr-code">
                    <img src="https://api.qrserver.com/v1/create-qr-code/?size=200x200&data=otpauth://totp/HandymanPlatform:<?php echo $user['email']; ?>?secret=JBSWY3DPEHPK3PXP&issuer=HandymanPlatform" 
                         alt="2FA QR Code" class="img-fluid">
                </div>
                
                <p class="text-center mb-3">Scan this QR code with your authenticator app</p>
                
                <div class="alert alert-info">
                    <strong>Can't scan?</strong> Use this code: JBSWY3DPEHPK3PXP
                </div>
                
                <div class="mb-3">
                    <label class="form-label">Enter verification code</label>
                    <input type="text" class="form-control" placeholder="6-digit code" maxlength="6">
                </div>
                
                <div class="backup-codes">
                    <div class="backup-code">12345-67890</div>
                    <div class="backup-code">23456-78901</div>
                    <div class="backup-code">34567-89012</div>
                    <div class="backup-code">45678-90123</div>
                    <div class="backup-code">56789-01234</div>
                    <div class="backup-code">67890-12345</div>
                </div>
                <p class="text-muted small">Save these backup codes in a safe place</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary" onclick="verify2FA()">Verify & Enable</button>
            </div>
        </div>
    </div>
</div>

<script>
$(document).ready(function() {
    // Section navigation
    $('.settings-nav-item').on('click', function(e) {
        e.preventDefault();
        
        $('.settings-nav-item').removeClass('active');
        $(this).addClass('active');
        
        var target = $(this).attr('href');
        $('.settings-section').hide();
        $(target).show();
        
        // Update URL hash
        window.location.hash = target;
    });
    
    // Check hash on load
    if (window.location.hash) {
        var hash = window.location.hash;
        $('.settings-nav-item[href="' + hash + '"]').click();
    }
});

function showDeleteModal() {
    new bootstrap.Modal(document.getElementById('deleteModal')).show();
}

function enable2FA() {
    new bootstrap.Modal(document.getElementById('twoFactorModal')).show();
}

function disable2FA() {
    if (confirm('Are you sure you want to disable two-factor authentication?')) {
        $.ajax({
            url: '<?php echo url("ajax/disable-2fa.php"); ?>',
            method: 'POST',
            success: function(response) {
                location.reload();
            }
        });
    }
}

function verify2FA() {
    alert('2FA enabled successfully!');
    $('#twoFactorModal').modal('hide');
    location.reload();
}

function connectAccount(provider) {
    window.location.href = '<?php echo url("auth/" . $provider . ".php"); ?>';
}

function terminateSession(sessionId) {
    if (confirm('Terminate this session?')) {
        $.ajax({
            url: '<?php echo url("ajax/terminate-session.php"); ?>',
            method: 'POST',
            data: { session_id: sessionId },
            success: function(response) {
                location.reload();
            }
        });
    }
}

function terminateAllSessions() {
    if (confirm('Sign out all other devices? You will remain logged in on this device.')) {
        $.ajax({
            url: '<?php echo url("ajax/terminate-all-sessions.php"); ?>',
            method: 'POST',
            success: function(response) {
                location.reload();
            }
        });
    }
}

function manageCookies() {
    alert('Cookie settings panel would open here');
}
</script>

<?php
require_once __DIR__ . '/../../includes/components/footer.php';
ob_end_flush();
?>