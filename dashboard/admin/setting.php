<?php
// dashboard/admin/settings.php
ob_start();
define('PAGE_TITLE', 'System Settings');

require_once __DIR__ . '/../../includes/config/constants.php';
require_once __DIR__ . '/../../includes/config/database.php';
require_once __DIR__ . '/../../includes/config/session.php';
require_once __DIR__ . '/../../includes/functions/admin_functions.php';

requireLogin();
if (!isAdmin()) {
    header('Location: ' . SITE_URL . 'index.php');
    exit();
}

global $pdo;

$success_message = '';
$error_message = '';

// Handle settings update
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action'])) {
        switch ($_POST['action']) {
            case 'general':
                $settings = [
                    'site_name' => $_POST['site_name'] ?? 'Handyman Platform',
                    'site_description' => $_POST['site_description'] ?? '',
                    'admin_email' => $_POST['admin_email'] ?? '',
                    'contact_email' => $_POST['contact_email'] ?? '',
                    'contact_phone' => $_POST['contact_phone'] ?? '',
                    'address' => $_POST['address'] ?? ''
                ];
                
                $success = true;
                foreach ($settings as $key => $value) {
                    if (!updatePlatformSetting($key, $value)) {
                        $success = false;
                    }
                }
                
                if ($success) {
                    logAdminAction('update', 'settings', 0, 'Updated general settings');
                    $success_message = 'General settings updated successfully';
                } else {
                    $error_message = 'Failed to update some settings';
                }
                break;
                
            case 'verification':
                $settings = [
                    'verification_required' => isset($_POST['verification_required']) ? '1' : '0',
                    'auto_verify_trusted' => isset($_POST['auto_verify_trusted']) ? '1' : '0',
                    'max_document_size' => $_POST['max_document_size'] ?? '10',
                    'allowed_document_types' => implode(',', $_POST['allowed_document_types'] ?? ['jpg','png','pdf']),
                    'require_id' => isset($_POST['require_id']) ? '1' : '0',
                    'require_license' => isset($_POST['require_license']) ? '1' : '0',
                    'require_insurance' => isset($_POST['require_insurance']) ? '1' : '0'
                ];
                
                $success = true;
                foreach ($settings as $key => $value) {
                    if (!updatePlatformSetting($key, $value)) {
                        $success = false;
                    }
                }
                
                if ($success) {
                    logAdminAction('update', 'settings', 0, 'Updated verification settings');
                    $success_message = 'Verification settings updated successfully';
                } else {
                    $error_message = 'Failed to update verification settings';
                }
                break;
                
            case 'security':
                $settings = [
                    'min_password_length' => $_POST['min_password_length'] ?? '8',
                    'require_special_chars' => isset($_POST['require_special_chars']) ? '1' : '0',
                    'session_timeout' => $_POST['session_timeout'] ?? '30',
                    'max_login_attempts' => $_POST['max_login_attempts'] ?? '5',
                    'lockout_duration' => $_POST['lockout_duration'] ?? '15',
                    'two_factor_auth' => isset($_POST['two_factor_auth']) ? '1' : '0',
                    'recaptcha_enabled' => isset($_POST['recaptcha_enabled']) ? '1' : '0',
                    'recaptcha_site_key' => $_POST['recaptcha_site_key'] ?? '',
                    'recaptcha_secret_key' => $_POST['recaptcha_secret_key'] ?? ''
                ];
                
                $success = true;
                foreach ($settings as $key => $value) {
                    if (!updatePlatformSetting($key, $value)) {
                        $success = false;
                    }
                }
                
                if ($success) {
                    logAdminAction('update', 'settings', 0, 'Updated security settings');
                    $success_message = 'Security settings updated successfully';
                } else {
                    $error_message = 'Failed to update security settings';
                }
                break;
                
            case 'email':
                $settings = [
                    'mail_driver' => $_POST['mail_driver'] ?? 'mail',
                    'smtp_host' => $_POST['smtp_host'] ?? '',
                    'smtp_port' => $_POST['smtp_port'] ?? '587',
                    'smtp_encryption' => $_POST['smtp_encryption'] ?? 'tls',
                    'smtp_username' => $_POST['smtp_username'] ?? '',
                    'smtp_password' => $_POST['smtp_password'] ?? '',
                    'mail_from_name' => $_POST['mail_from_name'] ?? 'Handyman Platform',
                    'mail_from_address' => $_POST['mail_from_address'] ?? ''
                ];
                
                $success = true;
                foreach ($settings as $key => $value) {
                    if (!updatePlatformSetting($key, $value)) {
                        $success = false;
                    }
                }
                
                if ($success) {
                    logAdminAction('update', 'settings', 0, 'Updated email settings');
                    $success_message = 'Email settings updated successfully';
                } else {
                    $error_message = 'Failed to update email settings';
                }
                break;
                
            case 'maintenance':
                $maintenance_mode = isset($_POST['maintenance_mode']) ? '1' : '0';
                $maintenance_message = $_POST['maintenance_message'] ?? 'Site is under maintenance';
                $maintenance_until = $_POST['maintenance_until'] ?? '';
                
                updatePlatformSetting('maintenance_mode', $maintenance_mode);
                updatePlatformSetting('maintenance_message', $maintenance_message);
                updatePlatformSetting('maintenance_until', $maintenance_until);
                
                logAdminAction('update', 'settings', 0, 'Updated maintenance settings');
                $success_message = 'Maintenance settings updated successfully';
                break;
        }
    }
}

// Get current settings
$settings = getPlatformSettings();

require_once __DIR__ . '/../../includes/components/header.php';
?>

<style>
.settings-container {
    padding: 30px;
}

.settings-nav {
    background: white;
    border-radius: 15px;
    padding: 20px;
    box-shadow: 0 5px 15px rgba(0,0,0,0.08);
    position: sticky;
    top: 30px;
}

.settings-nav-item {
    padding: 12px 15px;
    border-radius: 10px;
    margin-bottom: 5px;
    cursor: pointer;
    transition: all 0.3s;
    color: #495057;
}

.settings-nav-item:hover {
    background: #f8f9fa;
    color: #667eea;
}

.settings-nav-item.active {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    color: white;
}

.settings-nav-item i {
    width: 25px;
    margin-right: 10px;
}

.settings-card {
    background: white;
    border-radius: 15px;
    padding: 30px;
    margin-bottom: 30px;
    box-shadow: 0 5px 15px rgba(0,0,0,0.08);
}

.settings-card h4 {
    margin-bottom: 25px;
    padding-bottom: 15px;
    border-bottom: 2px solid #f0f0f0;
}

.form-group {
    margin-bottom: 20px;
}

.form-group label {
    font-weight: 600;
    margin-bottom: 8px;
    display: block;
    color: #495057;
}

.form-control, .form-select {
    border: 2px solid #e9ecef;
    border-radius: 10px;
    padding: 12px 15px;
    transition: all 0.3s;
}

.form-control:focus, .form-select:focus {
    border-color: #667eea;
    box-shadow: 0 0 0 4px rgba(102,126,234,0.1);
}

.form-check-input {
    width: 20px;
    height: 20px;
    margin-right: 10px;
    cursor: pointer;
}

.form-check-input:checked {
    background-color: #667eea;
    border-color: #667eea;
}

.form-check-label {
    cursor: pointer;
}

.btn-save {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    color: white;
    border: none;
    padding: 12px 30px;
    border-radius: 10px;
    font-weight: 600;
    transition: all 0.3s;
}

.btn-save:hover {
    transform: translateY(-2px);
    box-shadow: 0 5px 15px rgba(102,126,234,0.4);
}

.btn-test {
    background: #28a745;
    color: white;
    border: none;
    padding: 12px 20px;
    border-radius: 10px;
    font-weight: 600;
    transition: all 0.3s;
}

.btn-test:hover {
    background: #218838;
    transform: translateY(-2px);
}

.settings-section {
    display: none;
}

.settings-section.active {
    display: block;
    animation: fadeIn 0.5s ease;
}

@keyframes fadeIn {
    from { opacity: 0; transform: translateY(10px); }
    to { opacity: 1; transform: translateY(0); }
}

.checkbox-group {
    background: #f8f9fa;
    padding: 15px;
    border-radius: 10px;
    margin-bottom: 15px;
}

.checkbox-item {
    margin-bottom: 10px;
}

.info-box {
    background: #e7f3ff;
    border-left: 4px solid #667eea;
    padding: 15px;
    border-radius: 10px;
    margin-bottom: 20px;
}

.info-box.warning {
    background: #fff3cd;
    border-left-color: #ffc107;
}

.info-box.danger {
    background: #f8d7da;
    border-left-color: #dc3545;
}
</style>

<div class="settings-container">
    <h2 class="mb-4">
        <i class="fas fa-cog me-2"></i>
        System Settings
    </h2>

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
        <div class="col-md-3">
            <div class="settings-nav">
                <div class="settings-nav-item active" onclick="showSection('general')">
                    <i class="fas fa-globe"></i>
                    General
                </div>
                <div class="settings-nav-item" onclick="showSection('verification')">
                    <i class="fas fa-check-circle"></i>
                    Verification
                </div>
                <div class="settings-nav-item" onclick="showSection('security')">
                    <i class="fas fa-shield-alt"></i>
                    Security
                </div>
                <div class="settings-nav-item" onclick="showSection('email')">
                    <i class="fas fa-envelope"></i>
                    Email
                </div>
                <div class="settings-nav-item" onclick="showSection('maintenance')">
                    <i class="fas fa-tools"></i>
                    Maintenance
                </div>
                <div class="settings-nav-item" onclick="showSection('backup')">
                    <i class="fas fa-database"></i>
                    Backup
                </div>
                <div class="settings-nav-item" onclick="showSection('logs')">
                    <i class="fas fa-history"></i>
                    System Logs
                </div>
            </div>
        </div>

        <!-- Settings Content -->
        <div class="col-md-9">
            <!-- General Settings -->
            <div id="general-section" class="settings-section active">
                <div class="settings-card">
                    <h4>General Settings</h4>
                    <form method="POST">
                        <input type="hidden" name="action" value="general">
                        
                        <div class="form-group">
                            <label>Site Name</label>
                            <input type="text" name="site_name" class="form-control" 
                                   value="<?php echo htmlspecialchars($settings['site_name'] ?? 'Handyman Platform'); ?>">
                        </div>
                        
                        <div class="form-group">
                            <label>Site Description</label>
                            <textarea name="site_description" class="form-control" rows="3"><?php echo htmlspecialchars($settings['site_description'] ?? ''); ?></textarea>
                        </div>
                        
                        <div class="row">
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label>Admin Email</label>
                                    <input type="email" name="admin_email" class="form-control" 
                                           value="<?php echo htmlspecialchars($settings['admin_email'] ?? ''); ?>">
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label>Contact Email</label>
                                    <input type="email" name="contact_email" class="form-control" 
                                           value="<?php echo htmlspecialchars($settings['contact_email'] ?? ''); ?>">
                                </div>
                            </div>
                        </div>
                        
                        <div class="row">
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label>Contact Phone</label>
                                    <input type="text" name="contact_phone" class="form-control" 
                                           value="<?php echo htmlspecialchars($settings['contact_phone'] ?? ''); ?>">
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label>Address</label>
                                    <input type="text" name="address" class="form-control" 
                                           value="<?php echo htmlspecialchars($settings['address'] ?? ''); ?>">
                                </div>
                            </div>
                        </div>
                        
                        <button type="submit" class="btn-save">
                            <i class="fas fa-save me-2"></i>Save General Settings
                        </button>
                    </form>
                </div>
            </div>

            <!-- Verification Settings -->
            <div id="verification-section" class="settings-section">
                <div class="settings-card">
                    <h4>Verification Settings</h4>
                    <form method="POST">
                        <input type="hidden" name="action" value="verification">
                        
                        <div class="info-box">
                            <i class="fas fa-info-circle me-2"></i>
                            Configure how handymen are verified on the platform.
                        </div>
                        
                        <div class="checkbox-group">
                            <div class="checkbox-item">
                                <input type="checkbox" class="form-check-input" id="verification_required" 
                                       name="verification_required" <?php echo ($settings['verification_required'] ?? '1') == '1' ? 'checked' : ''; ?>>
                                <label class="form-check-label" for="verification_required">
                                    Require verification for all handymen
                                </label>
                            </div>
                            
                            <div class="checkbox-item">
                                <input type="checkbox" class="form-check-input" id="auto_verify_trusted" 
                                       name="auto_verify_trusted" <?php echo ($settings['auto_verify_trusted'] ?? '0') == '1' ? 'checked' : ''; ?>>
                                <label class="form-check-label" for="auto_verify_trusted">
                                    Auto-verify trusted handymen (based on history)
                                </label>
                            </div>
                        </div>
                        
                        <div class="row">
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label>Max Document Size (MB)</label>
                                    <input type="number" name="max_document_size" class="form-control" 
                                           value="<?php echo htmlspecialchars($settings['max_document_size'] ?? '10'); ?>">
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label>Allowed Document Types</label>
                                    <select name="allowed_document_types[]" class="form-select" multiple size="3">
                                        <?php
                                        $allowed = explode(',', $settings['allowed_document_types'] ?? 'jpg,png,pdf');
                                        $all_types = ['jpg', 'jpeg', 'png', 'gif', 'pdf', 'doc', 'docx'];
                                        foreach ($all_types as $type):
                                        ?>
                                            <option value="<?php echo $type; ?>" <?php echo in_array($type, $allowed) ? 'selected' : ''; ?>>
                                                .<?php echo $type; ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                        </div>
                        
                        <h5 class="mt-4 mb-3">Required Documents</h5>
                        
                        <div class="checkbox-group">
                            <div class="checkbox-item">
                                <input type="checkbox" class="form-check-input" id="require_id" 
                                       name="require_id" <?php echo ($settings['require_id'] ?? '1') == '1' ? 'checked' : ''; ?>>
                                <label class="form-check-label" for="require_id">Government ID</label>
                            </div>
                            
                            <div class="checkbox-item">
                                <input type="checkbox" class="form-check-input" id="require_license" 
                                       name="require_license" <?php echo ($settings['require_license'] ?? '1') == '1' ? 'checked' : ''; ?>>
                                <label class="form-check-label" for="require_license">Professional License</label>
                            </div>
                            
                            <div class="checkbox-item">
                                <input type="checkbox" class="form-check-input" id="require_insurance" 
                                       name="require_insurance" <?php echo ($settings['require_insurance'] ?? '1') == '1' ? 'checked' : ''; ?>>
                                <label class="form-check-label" for="require_insurance">Insurance Proof</label>
                            </div>
                        </div>
                        
                        <button type="submit" class="btn-save">
                            <i class="fas fa-save me-2"></i>Save Verification Settings
                        </button>
                    </form>
                </div>
            </div>

            <!-- Security Settings -->
            <div id="security-section" class="settings-section">
                <div class="settings-card">
                    <h4>Security Settings</h4>
                    <form method="POST">
                        <input type="hidden" name="action" value="security">
                        
                        <div class="row">
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label>Minimum Password Length</label>
                                    <input type="number" name="min_password_length" class="form-control" 
                                           value="<?php echo htmlspecialchars($settings['min_password_length'] ?? '8'); ?>">
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label>Session Timeout (minutes)</label>
                                    <input type="number" name="session_timeout" class="form-control" 
                                           value="<?php echo htmlspecialchars($settings['session_timeout'] ?? '30'); ?>">
                                </div>
                            </div>
                        </div>
                        
                        <div class="row">
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label>Max Login Attempts</label>
                                    <input type="number" name="max_login_attempts" class="form-control" 
                                           value="<?php echo htmlspecialchars($settings['max_login_attempts'] ?? '5'); ?>">
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label>Lockout Duration (minutes)</label>
                                    <input type="number" name="lockout_duration" class="form-control" 
                                           value="<?php echo htmlspecialchars($settings['lockout_duration'] ?? '15'); ?>">
                                </div>
                            </div>
                        </div>
                        
                        <div class="checkbox-group">
                            <div class="checkbox-item">
                                <input type="checkbox" class="form-check-input" id="require_special_chars" 
                                       name="require_special_chars" <?php echo ($settings['require_special_chars'] ?? '1') == '1' ? 'checked' : ''; ?>>
                                <label class="form-check-label" for="require_special_chars">
                                    Require special characters in passwords
                                </label>
                            </div>
                            
                            <div class="checkbox-item">
                                <input type="checkbox" class="form-check-input" id="two_factor_auth" 
                                       name="two_factor_auth" <?php echo ($settings['two_factor_auth'] ?? '0') == '1' ? 'checked' : ''; ?>>
                                <label class="form-check-label" for="two_factor_auth">
                                    Enable Two-Factor Authentication
                                </label>
                            </div>
                            
                            <div class="checkbox-item">
                                <input type="checkbox" class="form-check-input" id="recaptcha_enabled" 
                                       name="recaptcha_enabled" <?php echo ($settings['recaptcha_enabled'] ?? '0') == '1' ? 'checked' : ''; ?>>
                                <label class="form-check-label" for="recaptcha_enabled">
                                    Enable reCAPTCHA on forms
                                </label>
                            </div>
                        </div>
                        
                        <div class="row">
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label>reCAPTCHA Site Key</label>
                                    <input type="text" name="recaptcha_site_key" class="form-control" 
                                           value="<?php echo htmlspecialchars($settings['recaptcha_site_key'] ?? ''); ?>">
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label>reCAPTCHA Secret Key</label>
                                    <input type="text" name="recaptcha_secret_key" class="form-control" 
                                           value="<?php echo htmlspecialchars($settings['recaptcha_secret_key'] ?? ''); ?>">
                                </div>
                            </div>
                        </div>
                        
                        <button type="submit" class="btn-save">
                            <i class="fas fa-save me-2"></i>Save Security Settings
                        </button>
                    </form>
                </div>
            </div>

            <!-- Email Settings -->
            <div id="email-section" class="settings-section">
                <div class="settings-card">
                    <h4>Email Settings</h4>
                    <form method="POST">
                        <input type="hidden" name="action" value="email">
                        
                        <div class="form-group">
                            <label>Mail Driver</label>
                            <select name="mail_driver" class="form-select">
                                <option value="mail" <?php echo ($settings['mail_driver'] ?? 'mail') == 'mail' ? 'selected' : ''; ?>>PHP Mail</option>
                                <option value="smtp" <?php echo ($settings['mail_driver'] ?? '') == 'smtp' ? 'selected' : ''; ?>>SMTP</option>
                                <option value="sendmail" <?php echo ($settings['mail_driver'] ?? '') == 'sendmail' ? 'selected' : ''; ?>>Sendmail</option>
                            </select>
                        </div>
                        
                        <div class="smtp-settings" id="smtpSettings">
                            <h5 class="mt-4 mb-3">SMTP Configuration</h5>
                            
                            <div class="row">
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label>SMTP Host</label>
                                        <input type="text" name="smtp_host" class="form-control" 
                                               value="<?php echo htmlspecialchars($settings['smtp_host'] ?? ''); ?>">
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label>SMTP Port</label>
                                        <input type="number" name="smtp_port" class="form-control" 
                                               value="<?php echo htmlspecialchars($settings['smtp_port'] ?? '587'); ?>">
                                    </div>
                                </div>
                            </div>
                            
                            <div class="form-group">
                                <label>SMTP Encryption</label>
                                <select name="smtp_encryption" class="form-select">
                                    <option value="tls" <?php echo ($settings['smtp_encryption'] ?? 'tls') == 'tls' ? 'selected' : ''; ?>>TLS</option>
                                    <option value="ssl" <?php echo ($settings['smtp_encryption'] ?? '') == 'ssl' ? 'selected' : ''; ?>>SSL</option>
                                    <option value="none" <?php echo ($settings['smtp_encryption'] ?? '') == 'none' ? 'selected' : ''; ?>>None</option>
                                </select>
                            </div>
                            
                            <div class="row">
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label>SMTP Username</label>
                                        <input type="text" name="smtp_username" class="form-control" 
                                               value="<?php echo htmlspecialchars($settings['smtp_username'] ?? ''); ?>">
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label>SMTP Password</label>
                                        <input type="password" name="smtp_password" class="form-control" 
                                               value="<?php echo htmlspecialchars($settings['smtp_password'] ?? ''); ?>">
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <h5 class="mt-4 mb-3">Email From Address</h5>
                        
                        <div class="row">
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label>From Name</label>
                                    <input type="text" name="mail_from_name" class="form-control" 
                                           value="<?php echo htmlspecialchars($settings['mail_from_name'] ?? 'Handyman Platform'); ?>">
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label>From Address</label>
                                    <input type="email" name="mail_from_address" class="form-control" 
                                           value="<?php echo htmlspecialchars($settings['mail_from_address'] ?? ''); ?>">
                                </div>
                            </div>
                        </div>
                        
                        <div class="mt-4">
                            <button type="submit" class="btn-save me-2">
                                <i class="fas fa-save me-2"></i>Save Email Settings
                            </button>
                            <button type="button" class="btn-test" onclick="testEmail()">
                                <i class="fas fa-paper-plane me-2"></i>Test Email
                            </button>
                        </div>
                    </form>
                </div>
            </div>

            <!-- Maintenance Settings -->
            <div id="maintenance-section" class="settings-section">
                <div class="settings-card">
                    <h4>Maintenance Mode</h4>
                    
                    <div class="info-box warning">
                        <i class="fas fa-exclamation-triangle me-2"></i>
                        Enabling maintenance mode will make the site inaccessible to regular users.
                    </div>
                    
                    <form method="POST">
                        <input type="hidden" name="action" value="maintenance">
                        
                        <div class="checkbox-group">
                            <div class="checkbox-item">
                                <input type="checkbox" class="form-check-input" id="maintenance_mode" 
                                       name="maintenance_mode" <?php echo ($settings['maintenance_mode'] ?? '0') == '1' ? 'checked' : ''; ?>>
                                <label class="form-check-label" for="maintenance_mode">
                                    Enable Maintenance Mode
                                </label>
                            </div>
                        </div>
                        
                        <div class="form-group">
                            <label>Maintenance Message</label>
                            <textarea name="maintenance_message" class="form-control" rows="3"><?php echo htmlspecialchars($settings['maintenance_message'] ?? 'Site is under maintenance. Please check back later.'); ?></textarea>
                        </div>
                        
                        <div class="form-group">
                            <label>Expected Completion (Optional)</label>
                            <input type="datetime-local" name="maintenance_until" class="form-control" 
                                   value="<?php echo htmlspecialchars($settings['maintenance_until'] ?? ''); ?>">
                        </div>
                        
                        <button type="submit" class="btn-save">
                            <i class="fas fa-save me-2"></i>Update Maintenance Settings
                        </button>
                    </form>
                </div>
            </div>

            <!-- Backup Settings -->
            <div id="backup-section" class="settings-section">
                <div class="settings-card">
                    <h4>Database Backup</h4>
                    
                    <div class="info-box">
                        <i class="fas fa-info-circle me-2"></i>
                        Create and manage database backups. Backups are stored for 30 days.
                    </div>
                    
                    <div class="row">
                        <div class="col-md-6">
                            <div class="form-group">
                                <label>Auto Backup Frequency</label>
                                <select class="form-select">
                                    <option value="daily">Daily</option>
                                    <option value="weekly" selected>Weekly</option>
                                    <option value="monthly">Monthly</option>
                                    <option value="never">Never</option>
                                </select>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-group">
                                <label>Keep Backups For</label>
                                <select class="form-select">
                                    <option value="7">7 days</option>
                                    <option value="30" selected>30 days</option>
                                    <option value="90">90 days</option>
                                    <option value="365">1 year</option>
                                </select>
                            </div>
                        </div>
                    </div>
                    
                    <button type="button" class="btn-save mb-4" onclick="createBackup()">
                        <i class="fas fa-database me-2"></i>Create Backup Now
                    </button>
                    
                    <h5 class="mb-3">Recent Backups</h5>
                    
                    <div class="table-responsive">
                        <table class="table">
                            <thead>
                                <tr>
                                    <th>Date</th>
                                    <th>Size</th>
                                    <th>Type</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr>
                                    <td><?php echo date('Y-m-d H:i'); ?></td>
                                    <td>15.2 MB</td>
                                    <td><span class="badge bg-success">Auto</span></td>
                                    <td>
                                        <button class="btn btn-sm btn-primary"><i class="fas fa-download"></i></button>
                                        <button class="btn btn-sm btn-danger"><i class="fas fa-trash"></i></button>
                                    </td>
                                </tr>
                                <tr>
                                    <td><?php echo date('Y-m-d H:i', strtotime('-1 day')); ?></td>
                                    <td>14.8 MB</td>
                                    <td><span class="badge bg-success">Auto</span></td>
                                    <td>
                                        <button class="btn btn-sm btn-primary"><i class="fas fa-download"></i></button>
                                        <button class="btn btn-sm btn-danger"><i class="fas fa-trash"></i></button>
                                    </td>
                                </tr>
                                <tr>
                                    <td><?php echo date('Y-m-d H:i', strtotime('-2 days')); ?></td>
                                    <td>14.5 MB</td>
                                    <td><span class="badge bg-info">Manual</span></td>
                                    <td>
                                        <button class="btn btn-sm btn-primary"><i class="fas fa-download"></i></button>
                                        <button class="btn btn-sm btn-danger"><i class="fas fa-trash"></i></button>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- System Logs -->
            <div id="logs-section" class="settings-section">
                <div class="settings-card">
                    <h4>System Logs</h4>
                    
                    <?php
                    $logs = getSystemLogs(50);
                    ?>
                    
                    <div class="table-responsive">
                        <table class="table table-hover">
                            <thead>
                                <tr>
                                    <th>Time</th>
                                    <th>Admin</th>
                                    <th>Action</th>
                                    <th>Target</th>
                                    <th>Details</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($logs as $log): ?>
                                    <tr>
                                        <td><?php echo date('M d, H:i', strtotime($log['created_at'])); ?></td>
                                        <td><?php echo htmlspecialchars($log['first_name'] . ' ' . $log['last_name']); ?></td>
                                        <td>
                                            <span class="badge bg-<?php 
                                                echo $log['action'] == 'approve' ? 'success' : 
                                                    ($log['action'] == 'reject' ? 'danger' : 
                                                    ($log['action'] == 'delete' ? 'danger' : 'info')); 
                                            ?>">
                                                <?php echo ucfirst($log['action']); ?>
                                            </span>
                                        </td>
                                        <td><?php echo ucfirst($log['target_type']); ?> #<?php echo $log['target_id']; ?></td>
                                        <td><?php echo htmlspecialchars($log['details']); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
function showSection(section) {
    // Hide all sections
    document.querySelectorAll('.settings-section').forEach(el => {
        el.classList.remove('active');
    });
    
    // Show selected section
    document.getElementById(section + '-section').classList.add('active');
    
    // Update nav active state
    document.querySelectorAll('.settings-nav-item').forEach(el => {
        el.classList.remove('active');
    });
    event.currentTarget.classList.add('active');
}

// Show/hide SMTP settings based on driver selection
document.querySelector('select[name="mail_driver"]').addEventListener('change', function() {
    const smtpSettings = document.getElementById('smtpSettings');
    smtpSettings.style.display = this.value === 'smtp' ? 'block' : 'none';
});

// Initialize SMTP settings visibility
document.addEventListener('DOMContentLoaded', function() {
    const driverSelect = document.querySelector('select[name="mail_driver"]');
    if (driverSelect) {
        document.getElementById('smtpSettings').style.display = 
            driverSelect.value === 'smtp' ? 'block' : 'none';
    }
});

function testEmail() {
    alert('Test email functionality coming soon!');
}

function createBackup() {
    alert('Backup creation coming soon!');
}
</script>

<?php 
require_once __DIR__ . '/../../includes/components/footer.php'; 
ob_end_flush();
?>