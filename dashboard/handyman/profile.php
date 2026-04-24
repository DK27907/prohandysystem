<?php
// dashboard/handyman/profile.php
ob_start();

// Define helper functions
if (!function_exists('getTimeBasedGreeting')) {
    function getTimeBasedGreeting() {
        $hour = date('H');
        if ($hour < 12) return 'Good Morning';
        elseif ($hour < 17) return 'Good Afternoon';
        else return 'Good Evening';
    }
}

// FIXED: Get initials avatar function that matches the homeowner pattern
if (!function_exists('getInitialsAvatar')) {
    function getInitialsAvatar($first_name = '', $last_name = '', $size = 120) {
        $initials = '';
        
        if (!empty($first_name)) {
            $initials .= strtoupper(substr($first_name, 0, 1));
        }
        if (!empty($last_name)) {
            $initials .= strtoupper(substr($last_name, 0, 1));
        }
        
        if (empty($initials)) {
            $initials = '?';
        }
        
        // Generate a consistent color based on the name
        $colors = [
            '#4299e1', '#48bb78', '#ed8936', '#9f7aea', '#f56565', 
            '#667eea', '#38b2ac', '#d53f8c', '#718096', '#ecc94b'
        ];
        $index = abs(crc32($first_name . $last_name)) % count($colors);
        $bg_color = str_replace('#', '', $colors[$index]);
        
        return "https://ui-avatars.com/api/?name=" . urlencode($initials) . 
               "&size=" . $size . 
               "&background=" . $bg_color . 
               "&color=ffffff" . 
               "&length=2" . 
               "&font-size=0.5" . 
               "&bold=true";
    }
}

// FIXED: Get profile image URL function that matches the working pattern
if (!function_exists('getProfileImageUrl')) {
    function getProfileImageUrl($user) {
        if (!empty($user['avatar']) && $user['avatar'] !== 'default-avatar.png' && $user['avatar'] !== null) {
            // Check if file exists
            $file_path = dirname(dirname(__DIR__)) . '/uploads/profiles/' . $user['avatar'];
            if (file_exists($file_path)) {
                // Use absolute URL with timestamp
                return 'http://localhost/handyman_platform/uploads/profiles/' . $user['avatar'] . '?t=' . time();
            }
        }
        // Return initials avatar
        return getInitialsAvatar($user['first_name'] ?? '', $user['last_name'] ?? '', 120);
    }
}

// FIXED: Upload profile image function
if (!function_exists('uploadProfileImage')) {
    function uploadProfileImage($file, $user_id) {
        $target_dir = dirname(dirname(__DIR__)) . "/uploads/profiles/";
        if (!file_exists($target_dir)) {
            mkdir($target_dir, 0777, true);
        }
        
        $file_extension = strtolower(pathinfo($file["name"], PATHINFO_EXTENSION));
        $allowed_extensions = ['jpg', 'jpeg', 'png', 'gif'];
        
        if (!in_array($file_extension, $allowed_extensions)) {
            return ['success' => false, 'message' => 'Only JPG, JPEG, PNG & GIF files are allowed.'];
        }
        
        if ($file["size"] > 5000000) {
            return ['success' => false, 'message' => 'File is too large. Maximum size is 5MB.'];
        }
        
        $new_filename = "profile_" . $user_id . "_" . time() . "." . $file_extension;
        $target_file = $target_dir . $new_filename;
        
        if (move_uploaded_file($file["tmp_name"], $target_file)) {
            global $pdo;
            try {
                $stmt = $pdo->prepare("SELECT avatar FROM users WHERE id = ?");
                $stmt->execute([$user_id]);
                $old_avatar = $stmt->fetchColumn();
                
                $stmt = $pdo->prepare("UPDATE users SET avatar = ? WHERE id = ?");
                $stmt->execute([$new_filename, $user_id]);
                
                if ($old_avatar && $old_avatar != 'default-avatar.png' && file_exists($target_dir . $old_avatar)) {
                    unlink($target_dir . $old_avatar);
                }
                
                return ['success' => true, 'message' => 'Profile image uploaded successfully.', 'filename' => $new_filename];
            } catch (PDOException $e) {
                return ['success' => false, 'message' => 'Database error: ' . $e->getMessage()];
            }
        } else {
            return ['success' => false, 'message' => 'Error uploading file.'];
        }
    }
}

// FIXED: Remove profile image function
if (!function_exists('removeProfileImage')) {
    function removeProfileImage($user_id) {
        global $pdo;
        $target_dir = dirname(dirname(__DIR__)) . "/uploads/profiles/";
        
        try {
            $stmt = $pdo->prepare("SELECT avatar FROM users WHERE id = ?");
            $stmt->execute([$user_id]);
            $current_avatar = $stmt->fetchColumn();
            
            $stmt = $pdo->prepare("UPDATE users SET avatar = NULL WHERE id = ?");
            $stmt->execute([$user_id]);
            
            if ($current_avatar && $current_avatar != 'default-avatar.png' && file_exists($target_dir . $current_avatar)) {
                unlink($target_dir . $current_avatar);
            }
            
            return ['success' => true, 'message' => 'Profile image removed successfully.'];
        } catch (PDOException $e) {
            return ['success' => false, 'message' => 'Database error: ' . $e->getMessage()];
        }
    }
}

define('PAGE_TITLE', 'My Profile');
require_once '../../includes/config/constants.php';
require_once '../../includes/config/session.php';
require_once '../../includes/config/database.php';
require_once '../../includes/functions/profile_functions.php';
require_once '../../includes/functions/mpesa_functions.php';

requireLogin();
if (!isHandyman()) {
    header('Location: ' . SITE_URL . 'index.php');
    exit();
}

$user_id = $_SESSION['user_id'];
$greeting = getTimeBasedGreeting();

// Get user data (REFRESH after any POST to ensure latest data)
$user = getUserProfile($user_id);
$profile = getHandymanProfile($user_id);

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action'])) {
        switch ($_POST['action']) {
            case 'update_profile':
                $phone = trim($_POST['phone'] ?? '');
                $business_name = trim($_POST['business_name'] ?? '');
                $bio = trim($_POST['bio'] ?? '');
                $years_experience = (int)($_POST['years_experience'] ?? 0);
                $hourly_rate = (float)($_POST['hourly_rate'] ?? 0);
                $specialties = trim($_POST['specialties'] ?? '');
                $service_area = trim($_POST['service_area'] ?? '');
                $emergency_available = isset($_POST['emergency_available']) ? 1 : 0;
                $emergency_rate = (float)($_POST['emergency_rate'] ?? 0);
                $emergency_notes = trim($_POST['emergency_notes'] ?? '');
                
                // M-PESA payment details
                $mpesa_number = trim($_POST['mpesa_number'] ?? '');
                $accept_mpesa = isset($_POST['accept_mpesa']) ? 1 : 0;
                $bank_name = trim($_POST['bank_name'] ?? '');
                $account_number = trim($_POST['account_number'] ?? '');
                $account_name = trim($_POST['account_name'] ?? '');
                $paypal_email = trim($_POST['paypal_email'] ?? '');
                
                // Validate M-PESA number if provided
                if (!empty($mpesa_number) && function_exists('validateMpesaPhone') && !validateMpesaPhone($mpesa_number)) {
                    if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && 
                        strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') {
                        header('Content-Type: application/json');
                        echo json_encode(['success' => false, 'message' => 'Invalid M-PESA phone number. Please use a valid Safaricom number.']);
                        exit();
                    }
                    $_SESSION['error_message'] = 'Invalid M-PESA phone number. Please use a valid Safaricom number.';
                    break;
                }
                
                // Format M-PESA number for storage
                if (!empty($mpesa_number) && function_exists('formatMpesaPhone')) {
                    $mpesa_number = formatMpesaPhone($mpesa_number);
                }
                
                try {
                    global $pdo;
                    
                    $pdo->beginTransaction();
                    
                    // Update users table
                    $stmt = $pdo->prepare("UPDATE users SET phone = ? WHERE id = ?");
                    $stmt->execute([$phone, $user_id]);
                    
                    // Check if handyman profile exists
                    $check = $pdo->prepare("SELECT id FROM handyman_profiles WHERE user_id = ?");
                    $check->execute([$user_id]);
                    
                    if ($check->rowCount() > 0) {
                        // Update existing profile
                        $stmt = $pdo->prepare("
                            UPDATE handyman_profiles SET 
                                business_name = ?,
                                bio = ?,
                                years_experience = ?,
                                hourly_rate = ?,
                                specialties = ?,
                                service_area = ?,
                                emergency_available = ?,
                                emergency_rate = ?,
                                emergency_notes = ?,
                                mpesa_number = ?,
                                accept_mpesa = ?,
                                bank_name = ?,
                                account_number = ?,
                                account_name = ?,
                                paypal_email = ?,
                                updated_at = NOW()
                            WHERE user_id = ?
                        ");
                        $stmt->execute([
                            $business_name, $bio, $years_experience, $hourly_rate,
                            $specialties, $service_area, $emergency_available,
                            $emergency_rate, $emergency_notes, $mpesa_number,
                            $accept_mpesa, $bank_name, $account_number,
                            $account_name, $paypal_email, $user_id
                        ]);
                    } else {
                        // Insert new profile
                        $stmt = $pdo->prepare("
                            INSERT INTO handyman_profiles 
                            (user_id, business_name, bio, years_experience, hourly_rate, 
                             specialties, service_area, emergency_available, emergency_rate, 
                             emergency_notes, mpesa_number, accept_mpesa, bank_name,
                             account_number, account_name, paypal_email, created_at, updated_at)
                            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())
                        ");
                        $stmt->execute([
                            $user_id, $business_name, $bio, $years_experience, $hourly_rate,
                            $specialties, $service_area, $emergency_available,
                            $emergency_rate, $emergency_notes, $mpesa_number,
                            $accept_mpesa, $bank_name, $account_number,
                            $account_name, $paypal_email
                        ]);
                    }
                    
                    $pdo->commit();
                    
                    // Refresh user data after update
                    $user = getUserProfile($user_id);
                    $profile = getHandymanProfile($user_id);
                    
                    if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && 
                        strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') {
                        header('Content-Type: application/json');
                        echo json_encode([
                            'success' => true, 
                            'message' => 'Profile updated successfully',
                            'mpesa_status' => !empty($mpesa_number) ? 'verified' : 'pending',
                            'data' => [
                                'phone' => $phone,
                                'business_name' => $business_name,
                                'bio' => $bio,
                                'years_experience' => $years_experience,
                                'hourly_rate' => $hourly_rate,
                                'specialties' => $specialties,
                                'service_area' => $service_area,
                                'emergency_available' => $emergency_available,
                                'emergency_rate' => $emergency_rate,
                                'emergency_notes' => $emergency_notes,
                                'mpesa_number' => $mpesa_number,
                                'accept_mpesa' => $accept_mpesa,
                                'bank_name' => $bank_name,
                                'account_number' => $account_number,
                                'account_name' => $account_name,
                                'paypal_email' => $paypal_email
                            ]
                        ]);
                        exit();
                    }
                    
                    $_SESSION['success_message'] = 'Profile updated successfully';
                } catch (PDOException $e) {
                    $pdo->rollBack();
                    if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && 
                        strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') {
                        header('Content-Type: application/json');
                        echo json_encode(['success' => false, 'message' => 'Failed to update profile: ' . $e->getMessage()]);
                        exit();
                    }
                    $_SESSION['error_message'] = 'Failed to update profile: ' . $e->getMessage();
                }
                break;
                
            case 'upload_avatar':
                if (isset($_FILES['avatar'])) {
                    $result = uploadProfileImage($_FILES['avatar'], $user_id);
                    if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && 
                        strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') {
                        header('Content-Type: application/json');
                        echo json_encode($result);
                        exit();
                    }
                    if ($result['success']) {
                        $_SESSION['success_message'] = 'Profile image uploaded successfully';
                    } else {
                        $_SESSION['error_message'] = $result['message'];
                    }
                }
                break;
                
            case 'remove_avatar':
                $result = removeProfileImage($user_id);
                if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && 
                    strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') {
                    header('Content-Type: application/json');
                    echo json_encode($result);
                    exit();
                }
                if ($result['success']) {
                    $_SESSION['success_message'] = 'Profile image removed successfully';
                } else {
                    $_SESSION['error_message'] = $result['message'];
                }
                break;
                
            case 'test_mpesa':
                if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && 
                    strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') {
                    
                    $mpesa_number = trim($_POST['mpesa_number'] ?? '');
                    
                    if (empty($mpesa_number)) {
                        echo json_encode(['success' => false, 'message' => 'Please enter your M-PESA number first']);
                        exit();
                    }
                    
                    if (!function_exists('validateMpesaPhone') || !validateMpesaPhone($mpesa_number)) {
                        echo json_encode(['success' => false, 'message' => 'Invalid M-PESA phone number']);
                        exit();
                    }
                    
                    $formatted = function_exists('formatMpesaPhone') ? formatMpesaPhone($mpesa_number) : $mpesa_number;
                    
                    echo json_encode([
                        'success' => true,
                        'message' => 'M-PESA number is valid! You can receive payments to: ' . 
                                     substr($formatted, 0, 4) . '****' . substr($formatted, -4)
                    ]);
                    exit();
                }
                break;
        }
        
        if (empty($_SERVER['HTTP_X_REQUESTED_WITH']) || 
            strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) != 'xmlhttprequest') {
            header('Location: ' . $_SERVER['PHP_SELF']);
            exit();
        }
    }
}

// Refresh user data one more time to ensure we have latest
$user = getUserProfile($user_id);
$profile = getHandymanProfile($user_id);

// Determine if user has custom avatar
$has_custom_avatar = !empty($user['avatar']) && $user['avatar'] !== 'default-avatar.png' && $user['avatar'] !== null;

// Check if M-PESA is set up
$has_mpesa = !empty($profile['mpesa_number']) && $profile['accept_mpesa'] == 1;

// FIXED: Generate avatar URL with absolute path and timestamp
$avatar_filename = $user['avatar'] ?? null;
if (!empty($avatar_filename) && $avatar_filename !== 'default-avatar.png' && $avatar_filename !== 'null') {
    $file_path = dirname(dirname(__DIR__)) . '/uploads/profiles/' . $avatar_filename;
    if (file_exists($file_path)) {
        $avatar_url = 'http://localhost/handyman_platform/uploads/profiles/' . $avatar_filename . '?t=' . time();
    } else {
        $avatar_url = getInitialsAvatar($user['first_name'] ?? '', $user['last_name'] ?? '', 120);
    }
} else {
    $avatar_url = getInitialsAvatar($user['first_name'] ?? '', $user['last_name'] ?? '', 120);
}

require_once '../../includes/components/header.php';
?>

<style>
/* ===== PREMIUM MODERN DESIGN ===== */
:root {
    --primary: #667eea;
    --primary-dark: #5a67d8;
    --primary-light: #818cf8;
    --secondary: #764ba2;
    --gradient: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    --gradient-hover: linear-gradient(135deg, #5a67d8 0%, #6b46a1 100%);
    --success: #10b981;
    --success-dark: #059669;
    --success-light: #d1fae5;
    --warning: #f59e0b;
    --warning-dark: #d97706;
    --warning-light: #fef3c7;
    --danger: #ef4444;
    --danger-dark: #dc2626;
    --danger-light: #fee2e2;
    --info: #3b82f6;
    --info-light: #dbeafe;
    --dark: #1e293b;
    --darker: #0f172a;
    --light: #f8fafc;
    --lighter: #ffffff;
    --gray: #64748b;
    --gray-light: #94a3b8;
    --gray-lighter: #cbd5e1;
    --gray-soft: #e2e8f0;
    --mpesa: #4ade80;
    --mpesa-dark: #22c55e;
    
    --shadow-sm: 0 1px 2px 0 rgb(0 0 0 / 0.05);
    --shadow-md: 0 4px 6px -1px rgb(0 0 0 / 0.1);
    --shadow-lg: 0 10px 15px -3px rgb(0 0 0 / 0.1);
    --shadow-xl: 0 20px 25px -5px rgb(0 0 0 / 0.1);
    --shadow-2xl: 0 25px 50px -12px rgb(0 0 0 / 0.25);
    --shadow-inner: inset 0 2px 4px 0 rgb(0 0 0 / 0.05);
    
    --radius-sm: 0.375rem;
    --radius-md: 0.5rem;
    --radius-lg: 0.75rem;
    --radius-xl: 1rem;
    --radius-2xl: 1.5rem;
    --radius-3xl: 2rem;
    --radius-full: 9999px;
}

* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

body {
    background: var(--gradient);
    min-height: 100vh;
    font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
}

/* Premium Dashboard Wrapper */
.dashboard-wrapper {
    max-width: 1400px;
    margin: 2rem auto;
    padding: 0 2rem;
}

/* Premium Glass Container */
.profile-glass {
    background: rgba(255, 255, 255, 0.98);
    backdrop-filter: blur(10px);
    border-radius: var(--radius-3xl);
    padding: 2rem;
    box-shadow: var(--shadow-2xl);
    animation: fadeIn 0.5s ease;
}

@keyframes fadeIn {
    from {
        opacity: 0;
        transform: translateY(20px);
    }
    to {
        opacity: 1;
        transform: translateY(0);
    }
}

/* Premium Back Button */
.back-button {
    display: inline-flex;
    align-items: center;
    gap: 0.75rem;
    padding: 0.75rem 1.5rem;
    background: white;
    border-radius: var(--radius-full);
    color: var(--dark);
    text-decoration: none;
    font-weight: 500;
    font-size: 0.95rem;
    margin-bottom: 2rem;
    box-shadow: var(--shadow-md);
    transition: all 0.3s ease;
    border: 1px solid var(--gray-soft);
}

.back-button:hover {
    transform: translateX(-5px);
    box-shadow: var(--shadow-xl);
    border-color: var(--primary);
    color: var(--primary);
}

.back-button i {
    transition: transform 0.3s ease;
}

.back-button:hover i {
    transform: translateX(-3px);
}

/* Premium Welcome Header */
.welcome-header {
    background: var(--gradient);
    border-radius: var(--radius-2xl);
    padding: 2rem;
    color: white;
    margin-bottom: 2rem;
    position: relative;
    overflow: hidden;
    box-shadow: var(--shadow-xl);
}

.welcome-header::before {
    content: '';
    position: absolute;
    top: -50%;
    right: -50%;
    width: 200%;
    height: 200%;
    background: radial-gradient(circle, rgba(255,255,255,0.2) 0%, transparent 70%);
    animation: rotate 20s linear infinite;
}

@keyframes rotate {
    from { transform: rotate(0deg); }
    to { transform: rotate(360deg); }
}

@keyframes wave {
    0% { transform: rotate(0deg); }
    10% { transform: rotate(14deg); }
    20% { transform: rotate(-8deg); }
    30% { transform: rotate(14deg); }
    40% { transform: rotate(-4deg); }
    50% { transform: rotate(10deg); }
    60% { transform: rotate(0deg); }
}

.waving-hand {
    display: inline-block;
    animation: wave 2.5s infinite;
    transform-origin: 70% 70%;
    font-size: 2.5rem;
}

.welcome-text {
    font-size: 2rem;
    font-weight: 700;
    margin-bottom: 0.5rem;
}

.welcome-subtext {
    font-size: 1rem;
    opacity: 0.9;
}

/* Premium Profile Header */
.profile-header {
    background: white;
    border-radius: var(--radius-2xl);
    padding: 2rem;
    margin-bottom: 2rem;
    box-shadow: var(--shadow-lg);
    border: 1px solid var(--gray-soft);
    display: flex;
    align-items: center;
    gap: 2rem;
    flex-wrap: wrap;
}

.profile-avatar-section {
    position: relative;
    display: inline-block;
}

.profile-avatar {
    width: 140px;
    height: 140px;
    border-radius: 50%;
    border: 4px solid var(--primary);
    object-fit: cover;
    box-shadow: var(--shadow-xl);
    background: var(--gradient);
    transition: all 0.3s ease;
}

.profile-avatar:hover {
    transform: scale(1.05);
    border-color: var(--secondary);
}

.profile-avatar.loading {
    opacity: 0.5;
    animation: pulse 1.5s infinite;
}

@keyframes pulse {
    0%, 100% { opacity: 0.5; }
    50% { opacity: 0.8; }
}

.avatar-upload-btn {
    position: absolute;
    bottom: 10px;
    right: 10px;
    background: var(--primary);
    color: white;
    width: 40px;
    height: 40px;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
    border: 3px solid white;
    transition: all 0.3s ease;
    z-index: 10;
    box-shadow: var(--shadow-lg);
}

.avatar-upload-btn:hover {
    background: var(--secondary);
    transform: scale(1.1) rotate(90deg);
}

.avatar-type-badge {
    position: absolute;
    bottom: -10px;
    left: 50%;
    transform: translateX(-50%);
    background: white;
    color: var(--dark);
    font-size: 0.75rem;
    padding: 0.25rem 1rem;
    border-radius: var(--radius-full);
    box-shadow: var(--shadow-md);
    white-space: nowrap;
    border: 1px solid var(--gray-soft);
    font-weight: 500;
    z-index: 10;
}

.avatar-type-badge i {
    margin-right: 0.25rem;
    font-size: 0.7rem;
}

.avatar-type-badge.initials i {
    color: var(--primary);
}

.avatar-type-badge.uploaded i {
    color: var(--success);
}

.profile-info {
    flex: 1;
}

.profile-name {
    font-size: 2.2rem;
    font-weight: 700;
    color: var(--dark);
    margin-bottom: 0.5rem;
    line-height: 1.2;
}

.profile-email {
    color: var(--gray);
    margin-bottom: 1rem;
    display: flex;
    align-items: center;
    gap: 0.5rem;
    font-size: 1rem;
}

.profile-email i {
    color: var(--primary);
}

.profile-badges {
    display: flex;
    flex-wrap: wrap;
    gap: 0.75rem;
}

.profile-badge {
    display: inline-flex;
    align-items: center;
    padding: 0.5rem 1rem;
    border-radius: var(--radius-full);
    font-size: 0.85rem;
    font-weight: 500;
    gap: 0.5rem;
}

.profile-badge.verified {
    background: var(--success-light);
    color: var(--success-dark);
    border: 1px solid var(--success);
}

.profile-badge.mpesa {
    background: var(--mpesa);
    color: var(--dark);
    border: 1px solid var(--mpesa-dark);
}

.profile-badge.mpesa-warning {
    background: var(--warning-light);
    color: var(--warning-dark);
    border: 1px solid var(--warning);
}

/* Premium Form Sections */
.form-section {
    background: white;
    border-radius: var(--radius-2xl);
    padding: 2rem;
    margin-bottom: 2rem;
    box-shadow: var(--shadow-lg);
    border: 1px solid var(--gray-soft);
    transition: all 0.3s ease;
}

.form-section:hover {
    box-shadow: var(--shadow-xl);
    border-color: var(--primary-light);
}

.form-section-header {
    display: flex;
    align-items: center;
    gap: 1rem;
    margin-bottom: 2rem;
    padding-bottom: 1rem;
    border-bottom: 2px solid var(--gray-soft);
}

.section-icon {
    width: 50px;
    height: 50px;
    border-radius: var(--radius-lg);
    background: var(--gradient);
    color: white;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1.5rem;
    box-shadow: var(--shadow-md);
}

.section-title {
    font-size: 1.3rem;
    font-weight: 700;
    color: var(--dark);
}

.section-subtitle {
    color: var(--gray);
    font-size: 0.9rem;
    margin-top: 0.25rem;
}

.section-title.mpesa {
    color: var(--mpesa-dark);
}

/* Premium Form Grid */
.form-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
    gap: 1.5rem;
}

.form-group {
    margin-bottom: 1.5rem;
}

.form-label {
    font-weight: 600;
    color: var(--dark);
    margin-bottom: 0.5rem;
    display: flex;
    align-items: center;
    gap: 0.5rem;
    font-size: 0.95rem;
}

.form-label i {
    color: var(--primary);
    width: 18px;
}

.form-label.mpesa i {
    color: var(--mpesa-dark);
}

.form-control {
    width: 100%;
    padding: 0.875rem 1rem;
    border: 2px solid var(--gray-soft);
    border-radius: var(--radius-lg);
    font-size: 0.95rem;
    transition: all 0.3s ease;
    background: white;
}

.form-control:hover {
    border-color: var(--gray-lighter);
}

.form-control:focus {
    border-color: var(--primary);
    outline: none;
    box-shadow: 0 0 0 4px rgba(102, 126, 234, 0.1);
}

.form-control[readonly] {
    background: var(--light);
    cursor: not-allowed;
    border-color: var(--gray-soft);
}

.form-control::placeholder {
    color: var(--gray-lighter);
}

textarea.form-control {
    min-height: 100px;
    resize: vertical;
}

/* Premium Input Groups */
.input-group {
    display: flex;
    align-items: center;
    border: 2px solid var(--gray-soft);
    border-radius: var(--radius-lg);
    transition: all 0.3s ease;
}

.input-group:hover,
.input-group:focus-within {
    border-color: var(--primary);
    box-shadow: 0 0 0 4px rgba(102, 126, 234, 0.1);
}

.input-group-text {
    padding: 0.875rem 1rem;
    background: var(--light);
    color: var(--gray);
    font-weight: 500;
    border-right: 2px solid var(--gray-soft);
    border-radius: var(--radius-lg) 0 0 var(--radius-lg);
    white-space: nowrap;
}

.input-group .form-control {
    border: none;
    border-radius: 0 var(--radius-lg) var(--radius-lg) 0;
}

.input-group .form-control:focus {
    box-shadow: none;
}

/* Premium Buttons */
.btn-mpesa-test {
    background: var(--mpesa);
    color: white;
    border: none;
    padding: 0.875rem 1.5rem;
    border-radius: var(--radius-lg);
    font-weight: 600;
    cursor: pointer;
    transition: all 0.3s ease;
    display: inline-flex;
    align-items: center;
    gap: 0.75rem;
    white-space: nowrap;
}

.btn-mpesa-test:hover {
    background: var(--mpesa-dark);
    transform: translateY(-2px);
    box-shadow: 0 10px 20px -5px rgba(76, 175, 80, 0.4);
}

.btn-mpesa-test i {
    font-size: 1.1rem;
}

.btn-save {
    background: var(--gradient);
    color: white;
    border: none;
    padding: 1rem 2rem;
    border-radius: var(--radius-lg);
    font-weight: 600;
    font-size: 1rem;
    cursor: pointer;
    transition: all 0.3s ease;
    width: 100%;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 0.75rem;
    box-shadow: var(--shadow-lg);
}

.btn-save:hover {
    background: var(--gradient-hover);
    transform: translateY(-2px);
    box-shadow: var(--shadow-2xl);
}

.btn-save:active {
    transform: translateY(0);
}

.btn-upload {
    background: var(--gradient);
    color: white;
    padding: 0.75rem 1.5rem;
    border-radius: var(--radius-lg);
    border: none;
    font-weight: 600;
    transition: all 0.3s ease;
    cursor: pointer;
}

.btn-upload:hover {
    background: var(--gradient-hover);
    transform: translateY(-2px);
    box-shadow: var(--shadow-lg);
}

/* Premium Payment Cards */
.payment-cards-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(350px, 1fr));
    gap: 1.5rem;
    margin-bottom: 2rem;
}

.payment-card {
    background: white;
    border: 2px solid var(--gray-soft);
    border-radius: var(--radius-xl);
    padding: 1.5rem;
    transition: all 0.3s ease;
    position: relative;
    overflow: hidden;
}

.payment-card:hover {
    transform: translateY(-4px);
    box-shadow: var(--shadow-xl);
}

.payment-card.active {
    border-color: var(--mpesa);
    background: linear-gradient(135deg, white, var(--success-light));
}

.payment-card::before {
    content: '';
    position: absolute;
    top: -50%;
    right: -50%;
    width: 100%;
    height: 100%;
    background: radial-gradient(circle, rgba(76, 175, 80, 0.05) 0%, transparent 70%);
    opacity: 0;
    transition: opacity 0.3s ease;
}

.payment-card:hover::before {
    opacity: 1;
}

.payment-card-header {
    display: flex;
    align-items: center;
    gap: 1rem;
    margin-bottom: 1.5rem;
}

.payment-card-icon {
    width: 60px;
    height: 60px;
    border-radius: 50%;
    background: var(--mpesa);
    color: white;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 2rem;
    box-shadow: var(--shadow-md);
}

.payment-card-title {
    flex: 1;
}

.payment-card-title h4 {
    font-size: 1.2rem;
    font-weight: 700;
    color: var(--dark);
    margin-bottom: 0.25rem;
}

.payment-card-title p {
    color: var(--gray);
    font-size: 0.85rem;
}

.payment-card-status {
    position: absolute;
    top: 1.5rem;
    right: 1.5rem;
}

.status-badge {
    padding: 0.35rem 1rem;
    border-radius: var(--radius-full);
    font-size: 0.8rem;
    font-weight: 600;
}

.status-badge.active {
    background: var(--success);
    color: white;
}

.status-badge.pending {
    background: var(--warning);
    color: white;
}

/* Premium Toggle Switch */
.toggle-switch {
    position: relative;
    display: inline-block;
    width: 60px;
    height: 34px;
}

.toggle-switch input {
    opacity: 0;
    width: 0;
    height: 0;
}

.toggle-slider {
    position: absolute;
    cursor: pointer;
    top: 0;
    left: 0;
    right: 0;
    bottom: 0;
    background-color: var(--gray-soft);
    transition: 0.3s;
    border-radius: 34px;
}

.toggle-slider:before {
    position: absolute;
    content: "";
    height: 26px;
    width: 26px;
    left: 4px;
    bottom: 4px;
    background-color: white;
    transition: 0.3s;
    border-radius: 50%;
}

input:checked + .toggle-slider {
    background-color: var(--mpesa);
}

input:checked + .toggle-slider:before {
    transform: translateX(26px);
}

/* Premium Info Box */
.info-box {
    background: var(--info-light);
    border-radius: var(--radius-lg);
    padding: 1rem;
    margin: 1.5rem 0;
    display: flex;
    align-items: flex-start;
    gap: 1rem;
    border: 1px solid var(--info);
}

.info-box i {
    color: var(--info);
    font-size: 1.2rem;
    margin-top: 0.1rem;
}

.info-box-content {
    flex: 1;
}

.info-box-content strong {
    display: block;
    color: var(--info);
    margin-bottom: 0.25rem;
}

.info-box-content p {
    color: var(--dark);
    font-size: 0.9rem;
    line-height: 1.5;
}

/* Premium Alerts */
.alert {
    border-radius: var(--radius-lg);
    padding: 1rem 1.5rem;
    margin-bottom: 1.5rem;
    display: flex;
    align-items: center;
    gap: 1rem;
    animation: slideIn 0.3s ease;
    border: 1px solid transparent;
}

.alert-success {
    background: var(--success-light);
    color: var(--success-dark);
    border-color: var(--success);
}

.alert-danger {
    background: var(--danger-light);
    color: var(--danger-dark);
    border-color: var(--danger);
}

.alert-warning {
    background: var(--warning-light);
    color: var(--warning-dark);
    border-color: var(--warning);
}

.alert-info {
    background: var(--info-light);
    color: var(--info);
    border-color: var(--info);
}

@keyframes slideIn {
    from {
        transform: translateY(-20px);
        opacity: 0;
    }
    to {
        transform: translateY(0);
        opacity: 1;
    }
}

/* Premium Loading Spinner */
.spinner-overlay {
    position: fixed;
    top: 0;
    left: 0;
    right: 0;
    bottom: 0;
    background: rgba(255,255,255,0.9);
    backdrop-filter: blur(5px);
    display: none;
    justify-content: center;
    align-items: center;
    z-index: 9999;
}

.spinner {
    width: 60px;
    height: 60px;
    border: 4px solid var(--gray-soft);
    border-top: 4px solid var(--primary);
    border-radius: 50%;
    animation: spin 1s linear infinite;
}

@keyframes spin {
    0% { transform: rotate(0deg); }
    100% { transform: rotate(360deg); }
}

/* Premium Image Preview */
.image-preview-container {
    text-align: center;
    margin-top: 1rem;
    padding: 1rem;
    background: var(--light);
    border-radius: var(--radius-lg);
}

.preview-image {
    width: 100px;
    height: 100px;
    border-radius: 50%;
    object-fit: cover;
    border: 3px solid var(--success);
    box-shadow: var(--shadow-lg);
    animation: scaleIn 0.3s ease;
}

@keyframes scaleIn {
    from {
        transform: scale(0.8);
        opacity: 0;
    }
    to {
        transform: scale(1);
        opacity: 1;
    }
}

/* Premium Modal */
.modal-content {
    border-radius: var(--radius-2xl);
    border: none;
    overflow: hidden;
    box-shadow: var(--shadow-2xl);
}

.modal-header {
    background: var(--gradient);
    color: white;
    padding: 1.5rem;
    border: none;
}

.modal-header .btn-close {
    filter: brightness(0) invert(1);
    opacity: 0.8;
}

.modal-header .btn-close:hover {
    opacity: 1;
}

.modal-body {
    padding: 2rem;
}

.modal-footer {
    padding: 1.5rem;
    border-top: 1px solid var(--gray-soft);
}

/* Premium Responsive Design */
@media (max-width: 1400px) {
    .dashboard-wrapper {
        max-width: 1200px;
    }
}

@media (max-width: 1200px) {
    .dashboard-wrapper {
        max-width: 100%;
        padding: 0 1.5rem;
    }
}

@media (max-width: 992px) {
    .form-grid {
        grid-template-columns: 1fr;
    }
    
    .payment-cards-grid {
        grid-template-columns: 1fr;
    }
    
    .profile-header {
        flex-direction: column;
        text-align: center;
    }
    
    .profile-info {
        text-align: center;
    }
    
    .profile-email {
        justify-content: center;
    }
    
    .profile-badges {
        justify-content: center;
    }
}

@media (max-width: 768px) {
    .dashboard-wrapper {
        padding: 0 1rem;
    }
    
    .profile-glass {
        padding: 1.5rem;
    }
    
    .profile-avatar {
        width: 120px;
        height: 120px;
    }
    
    .profile-name {
        font-size: 1.8rem;
    }
    
    .form-section {
        padding: 1.5rem;
    }
    
    .section-icon {
        width: 40px;
        height: 40px;
        font-size: 1.2rem;
    }
    
    .section-title {
        font-size: 1.1rem;
    }
    
    .input-group {
        flex-direction: column;
        border: none;
    }
    
    .input-group-text {
        width: 100%;
        border-radius: var(--radius-lg) var(--radius-lg) 0 0;
        border-right: none;
        border-bottom: 2px solid var(--gray-soft);
        text-align: center;
    }
    
    .input-group .form-control {
        width: 100%;
        border-radius: 0 0 var(--radius-lg) var(--radius-lg);
    }
    
    .btn-mpesa-test {
        width: 100%;
        justify-content: center;
    }
}

@media (max-width: 576px) {
    .dashboard-wrapper {
        padding: 0 0.75rem;
    }
    
    .profile-glass {
        padding: 1rem;
    }
    
    .profile-avatar {
        width: 100px;
        height: 100px;
    }
    
    .avatar-type-badge {
        font-size: 0.7rem;
        padding: 0.2rem 0.75rem;
    }
    
    .form-section {
        padding: 1rem;
    }
    
    .form-label {
        font-size: 0.9rem;
    }
    
    .form-control {
        padding: 0.75rem;
        font-size: 0.9rem;
    }
    
    .btn-save {
        padding: 0.875rem 1.5rem;
        font-size: 0.95rem;
    }
    
    .payment-card {
        padding: 1rem;
    }
    
    .payment-card-icon {
        width: 50px;
        height: 50px;
        font-size: 1.5rem;
    }
    
    .modal-body {
        padding: 1rem;
    }
    
    .modal-footer {
        padding: 1rem;
    }
}

/* Touch-friendly improvements */
@media (hover: none) {
    .back-button:hover,
    .avatar-upload-btn:hover,
    .btn-mpesa-test:hover,
    .btn-save:hover,
    .btn-upload:hover,
    .payment-card:hover {
        transform: none;
    }
    
    .profile-avatar:hover {
        transform: none;
    }
}

/* Animation for form sections */
.form-section {
    animation: slideUp 0.5s ease;
    animation-fill-mode: both;
}

.form-section:nth-child(1) { animation-delay: 0.1s; }
.form-section:nth-child(2) { animation-delay: 0.2s; }
.form-section:nth-child(3) { animation-delay: 0.3s; }
.form-section:nth-child(4) { animation-delay: 0.4s; }
.form-section:nth-child(5) { animation-delay: 0.5s; }

@keyframes slideUp {
    from {
        opacity: 0;
        transform: translateY(30px);
    }
    to {
        opacity: 1;
        transform: translateY(0);
    }
}
</style>

<div class="dashboard-wrapper">
    <!-- Premium Glass Container -->
    <div class="profile-glass">
        <!-- Premium Back Button -->
        <a href="<?php echo SITE_URL; ?>dashboard/handyman/dashboard.php" class="back-button">
            <i class="fas fa-arrow-left"></i>
            Back to Dashboard
        </a>

        <!-- Premium Welcome Header -->
        <div class="welcome-header">
            <div class="d-flex align-items-center">
                <span class="waving-hand me-3">👋</span>
                <div>
                    <h1 class="welcome-text">
                        <?php echo $greeting; ?>, <?php echo htmlspecialchars($user['first_name']); ?>!
                    </h1>
                    <p class="welcome-subtext">Manage your profile, business information, and payment settings</p>
                </div>
            </div>
        </div>

        <!-- Premium Display Messages -->
        <div id="messageContainer"></div>
        
        <?php if (isset($_SESSION['success_message'])): ?>
            <div class="alert alert-success alert-dismissible fade show" id="sessionSuccess">
                <i class="fas fa-check-circle"></i>
                <?php 
                    echo $_SESSION['success_message'];
                    unset($_SESSION['success_message']);
                ?>
                <button type="button" class="btn-close ms-auto" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>
        
        <?php if (isset($_SESSION['error_message'])): ?>
            <div class="alert alert-danger alert-dismissible fade show" id="sessionError">
                <i class="fas fa-exclamation-circle"></i>
                <?php 
                    echo $_SESSION['error_message'];
                    unset($_SESSION['error_message']);
                ?>
                <button type="button" class="btn-close ms-auto" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <!-- Premium Profile Header -->
        <div class="profile-header">
            <div class="profile-avatar-section">
                <img src="<?php echo $avatar_url; ?>" 
                     alt="Profile" 
                     class="profile-avatar" 
                     id="profileAvatar"
                     onerror="this.onerror=null; this.src='<?php echo getInitialsAvatar($user['first_name'] ?? '', $user['last_name'] ?? '', 120); ?>'"
                     data-avatar-updated="<?php echo $_SESSION['avatar_updated'] ?? 0; ?>">
                
                <!-- Premium Avatar Type Badge -->
                <div class="avatar-type-badge <?php echo $has_custom_avatar ? 'uploaded' : 'initials'; ?>">
                    <i class="fas fa-<?php echo $has_custom_avatar ? 'camera' : 'user'; ?>"></i>
                    <?php echo $has_custom_avatar ? 'Custom Photo' : 'Initials Avatar'; ?>
                </div>
                
                <!-- Premium Upload Button -->
                <div class="avatar-upload-btn" data-bs-toggle="modal" data-bs-target="#uploadAvatarModal">
                    <i class="fas fa-camera"></i>
                </div>
            </div>
            
            <div class="profile-info">
                <h2 class="profile-name" id="displayName">
                    <?php echo htmlspecialchars($user['first_name'] . ' ' . $user['last_name']); ?>
                </h2>
                <div class="profile-email">
                    <i class="fas fa-envelope"></i>
                    <?php echo htmlspecialchars($user['email']); ?>
                </div>
                
                <div class="profile-badges">
                    <!-- Premium M-PESA Status Badge -->
                    <?php if ($has_mpesa): ?>
                        <span class="profile-badge mpesa">
                            <i class="fas fa-check-circle"></i>
                            M-PESA Ready: <?php echo substr($profile['mpesa_number'], 0, 4) . '****' . substr($profile['mpesa_number'], -4); ?>
                        </span>
                    <?php else: ?>
                        <span class="profile-badge mpesa-warning">
                            <i class="fas fa-exclamation-triangle"></i>
                            M-PESA Not Set Up
                        </span>
                    <?php endif; ?>
                    
                    <!-- Premium Verification Badge -->
                    <?php if (!empty($profile['verification_status']) && $profile['verification_status'] === 'verified'): ?>
                        <span class="profile-badge verified">
                            <i class="fas fa-check-circle"></i>
                            Verified Handyman
                        </span>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Premium Profile Form -->
        <form id="profileForm" method="POST">
            <input type="hidden" name="action" value="update_profile">
            
            <!-- Premium Personal Information Section -->
            <div class="form-section">
                <div class="form-section-header">
                    <div class="section-icon">
                        <i class="fas fa-user"></i>
                    </div>
                    <div>
                        <h3 class="section-title">Personal Information</h3>
                        <p class="section-subtitle">Your basic contact details</p>
                    </div>
                </div>
                
                <div class="form-grid">
                    <div class="form-group">
                        <label class="form-label">
                            <i class="fas fa-user"></i>
                            First Name
                        </label>
                        <input type="text" class="form-control" value="<?php echo htmlspecialchars($user['first_name'] ?? ''); ?>" readonly>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">
                            <i class="fas fa-user"></i>
                            Last Name
                        </label>
                        <input type="text" class="form-control" value="<?php echo htmlspecialchars($user['last_name'] ?? ''); ?>" readonly>
                    </div>
                </div>
                
                <div class="form-grid">
                    <div class="form-group">
                        <label class="form-label">
                            <i class="fas fa-envelope"></i>
                            Email Address
                        </label>
                        <input type="email" class="form-control" value="<?php echo htmlspecialchars($user['email'] ?? ''); ?>" readonly>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">
                            <i class="fas fa-phone"></i>
                            Phone Number
                        </label>
                        <input type="tel" name="phone" class="form-control" id="phone" value="<?php echo htmlspecialchars($user['phone'] ?? ''); ?>" placeholder="Enter your phone number">
                    </div>
                </div>
            </div>
            
            <!-- Premium Business Information Section -->
            <div class="form-section">
                <div class="form-section-header">
                    <div class="section-icon">
                        <i class="fas fa-briefcase"></i>
                    </div>
                    <div>
                        <h3 class="section-title">Business Information</h3>
                        <p class="section-subtitle">Tell clients about your business</p>
                    </div>
                </div>
                
                <div class="form-grid">
                    <div class="form-group">
                        <label class="form-label">
                            <i class="fas fa-store"></i>
                            Business Name
                        </label>
                        <input type="text" name="business_name" class="form-control" id="business_name" value="<?php echo htmlspecialchars($profile['business_name'] ?? ''); ?>" placeholder="Your business name">
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">
                            <i class="fas fa-clock"></i>
                            Years of Experience
                        </label>
                        <input type="number" name="years_experience" class="form-control" id="years_experience" value="<?php echo (int)($profile['years_experience'] ?? 0); ?>" min="0" placeholder="Years of experience">
                    </div>
                </div>
                
                <div class="form-group">
                    <label class="form-label">
                        <i class="fas fa-align-left"></i>
                        Bio / Business Description
                    </label>
                    <textarea name="bio" class="form-control" id="bio" placeholder="Describe your business and services"><?php echo htmlspecialchars($profile['bio'] ?? ''); ?></textarea>
                </div>
                
                <div class="form-grid">
                    <div class="form-group">
                        <label class="form-label">
                            <i class="fas fa-dollar-sign"></i>
                            Hourly Rate (KES)
                        </label>
                        <input type="number" name="hourly_rate" class="form-control" id="hourly_rate" value="<?php echo (float)($profile['hourly_rate'] ?? 0); ?>" step="0.01" min="0" placeholder="Your hourly rate">
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">
                            <i class="fas fa-tags"></i>
                            Specialties
                        </label>
                        <input type="text" name="specialties" class="form-control" id="specialties" value="<?php echo htmlspecialchars($profile['specialties'] ?? ''); ?>" placeholder="e.g., Plumbing, Electrical, Carpentry">
                    </div>
                </div>
                
                <div class="form-group">
                    <label class="form-label">
                        <i class="fas fa-map-marker-alt"></i>
                        Service Area
                    </label>
                    <input type="text" name="service_area" class="form-control" id="service_area" value="<?php echo htmlspecialchars($profile['service_area'] ?? ''); ?>" placeholder="e.g., Downtown, Suburbs, Within 20 miles">
                </div>
            </div>
            
            <!-- Premium Emergency Services Section -->
            <div class="form-section">
                <div class="form-section-header">
                    <div class="section-icon">
                        <i class="fas fa-ambulance"></i>
                    </div>
                    <div>
                        <h3 class="section-title">Emergency Services</h3>
                        <p class="section-subtitle">Set your availability for emergency calls</p>
                    </div>
                </div>
                
                <div class="form-grid">
                    <div class="form-group">
                        <label class="form-label">
                            <i class="fas fa-toggle-on"></i>
                            Available for Emergencies
                        </label>
                        <div class="d-flex align-items-center">
                            <label class="toggle-switch me-3">
                                <input type="checkbox" name="emergency_available" id="emergency_available" value="1" <?php echo (!empty($profile['emergency_available']) && $profile['emergency_available'] == 1) ? 'checked' : ''; ?>>
                                <span class="toggle-slider"></span>
                            </label>
                            <span id="emergencyStatus"><?php echo (!empty($profile['emergency_available']) && $profile['emergency_available'] == 1) ? 'Enabled' : 'Disabled'; ?></span>
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">
                            <i class="fas fa-dollar-sign"></i>
                            Emergency Rate (KES)
                        </label>
                        <input type="number" name="emergency_rate" class="form-control" id="emergency_rate" value="<?php echo (float)($profile['emergency_rate'] ?? 0); ?>" step="0.01" min="0" placeholder="Emergency rate">
                    </div>
                </div>
                
                <div class="form-group">
                    <label class="form-label">
                        <i class="fas fa-sticky-note"></i>
                        Emergency Service Notes
                    </label>
                    <textarea name="emergency_notes" class="form-control" id="emergency_notes" placeholder="Additional information about your emergency services"><?php echo htmlspecialchars($profile['emergency_notes'] ?? ''); ?></textarea>
                </div>
            </div>
            
            <!-- Premium M-PESA Payment Section -->
            <div class="form-section">
                <div class="form-section-header">
                    <div class="section-icon" style="background: var(--mpesa);">
                        <i class="fas fa-mobile-alt"></i>
                    </div>
                    <div>
                        <h3 class="section-title mpesa">M-PESA Payment Details</h3>
                        <p class="section-subtitle">Receive payments directly to your M-PESA</p>
                    </div>
                </div>
                
                <!-- Premium Info Box -->
                <div class="info-box">
                    <i class="fas fa-info-circle"></i>
                    <div class="info-box-content">
                        <strong>Why set up M-PESA?</strong>
                        <p>When homeowners complete jobs and release payments, the money will be sent directly to your M-PESA number. This is the fastest and most secure way to get paid.</p>
                    </div>
                </div>
                
                <!-- Premium Payment Cards -->
                <div class="payment-cards-grid">
                    <div class="payment-card <?php echo (!empty($profile['mpesa_number']) && $profile['accept_mpesa'] == 1) ? 'active' : ''; ?>">
                        <div class="payment-card-header">
                            <div class="payment-card-icon">
                                <i class="fas fa-mobile-alt"></i>
                            </div>
                            <div class="payment-card-title">
                                <h4>M-PESA</h4>
                                <p>Receive payments directly to your mobile money</p>
                            </div>
                        </div>
                        
                        <div class="payment-card-status">
                            <?php if (!empty($profile['mpesa_number']) && $profile['accept_mpesa'] == 1): ?>
                                <span class="status-badge active">Active</span>
                            <?php else: ?>
                                <span class="status-badge pending">Not Set</span>
                            <?php endif; ?>
                        </div>
                        
                        <div class="form-group">
                            <label class="form-label mpesa">
                                <i class="fas fa-phone"></i>
                                M-PESA Phone Number
                            </label>
                            <div class="input-group">
                                <span class="input-group-text">+254</span>
                                <input type="tel" name="mpesa_number" class="form-control" id="mpesa_number" 
                                       value="<?php echo htmlspecialchars($profile['mpesa_number'] ?? ''); ?>" 
                                       placeholder="712345678"
                                       pattern="[0-9]{9,10}">
                            </div>
                            <small class="text-muted">Enter your Safaricom number (e.g., 712345678)</small>
                        </div>
                        
                        <div class="d-flex align-items-center justify-content-between mb-3">
                            <label class="form-label mpesa mb-0">
                                <i class="fas fa-check-circle"></i>
                                Accept M-PESA Payments
                            </label>
                            <label class="toggle-switch">
                                <input type="checkbox" name="accept_mpesa" id="accept_mpesa" value="1" <?php echo (!empty($profile['accept_mpesa']) && $profile['accept_mpesa'] == 1) ? 'checked' : ''; ?>>
                                <span class="toggle-slider"></span>
                            </label>
                        </div>
                        
                        <button type="button" class="btn-mpesa-test w-100" id="testMpesaBtn">
                            <i class="fas fa-check-circle"></i>
                            Test M-PESA Number
                        </button>
                    </div>
                    
                    <!-- Additional Payment Methods Card (Optional) -->
                    <div class="payment-card">
                        <div class="payment-card-header">
                            <div class="payment-card-icon" style="background: var(--gray);">
                                <i class="fas fa-university"></i>
                            </div>
                            <div class="payment-card-title">
                                <h4>Bank Transfer</h4>
                                <p>Alternative payment method</p>
                            </div>
                        </div>
                        
                        <div class="form-group">
                            <label class="form-label">Bank Name</label>
                            <input type="text" name="bank_name" class="form-control" value="<?php echo htmlspecialchars($profile['bank_name'] ?? ''); ?>" placeholder="e.g., Equity, KCB">
                        </div>
                        
                        <div class="form-group">
                            <label class="form-label">Account Number</label>
                            <input type="text" name="account_number" class="form-control" value="<?php echo htmlspecialchars($profile['account_number'] ?? ''); ?>" placeholder="Your account number">
                        </div>
                        
                        <div class="form-group">
                            <label class="form-label">Account Name</label>
                            <input type="text" name="account_name" class="form-control" value="<?php echo htmlspecialchars($profile['account_name'] ?? ''); ?>" placeholder="Name on account">
                        </div>
                        
                        <div class="form-group">
                            <label class="form-label">PayPal Email</label>
                            <input type="email" name="paypal_email" class="form-control" value="<?php echo htmlspecialchars($profile['paypal_email'] ?? ''); ?>" placeholder="your@email.com">
                            <small class="text-muted">For international payments</small>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Premium Save Button -->
            <div class="form-section">
                <button type="submit" class="btn-save" id="saveBtn">
                    <i class="fas fa-save"></i>
                    Save All Changes
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Premium Upload Avatar Modal -->
<div class="modal fade" id="uploadAvatarModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form id="uploadAvatarForm" method="POST" enctype="multipart/form-data">
                <input type="hidden" name="action" value="upload_avatar">
                <div class="modal-header">
                    <h5 class="modal-title">
                        <i class="fas fa-camera me-2"></i>
                        Upload Profile Picture
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="text-center mb-4">
                        <img src="<?php echo $avatar_url; ?>" 
                             alt="Current Profile" 
                             class="rounded-circle mb-3" 
                             id="currentAvatarPreview"
                             style="width: 120px; height: 120px; object-fit: cover; border: 4px solid var(--primary); box-shadow: var(--shadow-xl);">
                        
                        <p class="small text-muted">
                            <i class="fas fa-<?php echo $has_custom_avatar ? 'camera' : 'user'; ?> me-1"></i>
                            Currently: <?php echo $has_custom_avatar ? 'Custom photo' : 'Initials avatar'; ?>
                        </p>
                    </div>
                    
                    <div class="mb-3">
                        <label for="avatar" class="form-label fw-bold">Choose Image</label>
                        <input type="file" class="form-control" id="avatar" name="avatar" accept="image/*" required>
                        <div class="form-text">Supported: JPG, PNG, GIF. Max: 5MB</div>
                    </div>
                    
                    <div id="imagePreview" class="image-preview-container d-none">
                        <p class="small text-muted mb-2">Preview:</p>
                        <img src="" alt="Preview" class="preview-image" id="previewImage">
                    </div>
                    
                    <div class="alert alert-info mt-3">
                        <i class="fas fa-info-circle me-2"></i>
                        Uploading a photo will replace your current avatar
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn-upload" id="uploadBtn">
                        <i class="fas fa-upload me-2"></i>Upload
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Premium Loading Spinner -->
<div class="spinner-overlay" id="loadingSpinner">
    <div class="spinner"></div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>

<script>
$(document).ready(function() {
    // ===== PREMIUM IMAGE PREVIEW =====
    $('#avatar').change(function() {
        const file = this.files[0];
        if (file) {
            const reader = new FileReader();
            reader.onload = function(e) {
                $('#previewImage').attr('src', e.target.result);
                $('#imagePreview').removeClass('d-none');
                $('#currentAvatarPreview').attr('src', e.target.result);
            }
            reader.readAsDataURL(file);
        }
    });
    
    // ===== PREMIUM LOADING SPINNER =====
    function showLoading() {
        $('#loadingSpinner').css('display', 'flex');
    }
    
    function hideLoading() {
        $('#loadingSpinner').hide();
    }
    
    // ===== PREMIUM TOAST MESSAGES =====
    function showMessage(message, type = 'success') {
        const alertClass = type === 'success' ? 'alert-success' : 'alert-danger';
        const icon = type === 'success' ? 'fa-check-circle' : 'fa-exclamation-circle';
        
        const messageHtml = `
            <div class="alert ${alertClass} alert-dismissible fade show" id="dynamicMessage" style="animation: slideIn 0.3s ease;">
                <i class="fas ${icon}"></i>
                <span class="flex-grow-1">${message}</span>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        `;
        
        $('#messageContainer').html(messageHtml);
        
        setTimeout(function() {
            $('#dynamicMessage').fadeOut('slow', function() {
                $(this).remove();
            });
        }, 5000);
    }
    
    // ===== PREMIUM M-PESA TEST =====
    $('#testMpesaBtn').click(function() {
        const mpesaNumber = $('#mpesa_number').val();
        
        if (!mpesaNumber) {
            showMessage('Please enter your M-PESA number first', 'danger');
            return;
        }
        
        showLoading();
        
        $.ajax({
            url: window.location.href,
            type: 'POST',
            data: {
                action: 'test_mpesa',
                mpesa_number: mpesaNumber
            },
            dataType: 'json',
            headers: {
                'X-Requested-With': 'XMLHttpRequest'
            },
            success: function(response) {
                hideLoading();
                if (response.success) {
                    showMessage(response.message, 'success');
                    
                    // Auto-enable M-PESA if valid
                    $('#accept_mpesa').prop('checked', true);
                    $('#mpesaStatus').text('Enabled');
                    
                    // Update payment card status
                    $('.payment-card').first().addClass('active');
                    $('.payment-card-status .status-badge').first().removeClass('pending').addClass('active').text('Active');
                } else {
                    showMessage(response.message, 'danger');
                }
            },
            error: function() {
                hideLoading();
                showMessage('Error testing M-PESA number', 'danger');
            }
        });
    });
    
    // ===== PREMIUM TOGGLE STATUS UPDATES =====
    $('#accept_mpesa').change(function() {
        if ($(this).is(':checked')) {
            $('#mpesaStatus').text('Enabled');
        } else {
            $('#mpesaStatus').text('Disabled');
        }
    });
    
    $('#emergency_available').change(function() {
        if ($(this).is(':checked')) {
            $('#emergencyStatus').text('Enabled');
            $('#emergency_rate, #emergency_notes').prop('disabled', false);
        } else {
            $('#emergencyStatus').text('Disabled');
            $('#emergency_rate, #emergency_notes').prop('disabled', true);
        }
    });
    
    // Initial emergency toggle state
    if (!$('#emergency_available').is(':checked')) {
        $('#emergency_rate, #emergency_notes').prop('disabled', true);
    }
    
    // ===== PREMIUM PROFILE FORM SUBMISSION =====
    $('#profileForm').submit(function(e) {
        e.preventDefault();
        
        // Validate M-PESA number if provided
        const mpesaNumber = $('#mpesa_number').val();
        if (mpesaNumber && !/^(?:254|0)?[17][0-9]{8}$/.test(mpesaNumber.replace(/\D/g, ''))) {
            showMessage('Please enter a valid M-PESA phone number (e.g., 712345678)', 'danger');
            return;
        }
        
        showLoading();
        
        $.ajax({
            url: window.location.href,
            type: 'POST',
            data: $(this).serialize(),
            dataType: 'json',
            headers: {
                'X-Requested-With': 'XMLHttpRequest'
            },
            success: function(response) {
                hideLoading();
                if (response.success) {
                    showMessage(response.message, 'success');
                    
                    // Update M-PESA status badge if needed
                    if (response.mpesa_status === 'verified') {
                        $('.profile-badge.mpesa-warning').removeClass('mpesa-warning').addClass('mpesa')
                            .html('<i class="fas fa-check-circle"></i> M-PESA Ready');
                    }
                    
                    // Update form fields with saved values (in case of any changes)
                    if (response.data) {
                        $('#phone').val(response.data.phone);
                        $('#business_name').val(response.data.business_name);
                        $('#bio').val(response.data.bio);
                        $('#years_experience').val(response.data.years_experience);
                        $('#hourly_rate').val(response.data.hourly_rate);
                        $('#specialties').val(response.data.specialties);
                        $('#service_area').val(response.data.service_area);
                        $('#emergency_rate').val(response.data.emergency_rate);
                        $('#emergency_notes').val(response.data.emergency_notes);
                        $('#mpesa_number').val(response.data.mpesa_number);
                        $('#bank_name').val(response.data.bank_name);
                        $('#account_number').val(response.data.account_number);
                        $('#account_name').val(response.data.account_name);
                        $('#paypal_email').val(response.data.paypal_email);
                    }
                } else {
                    showMessage(response.message, 'danger');
                }
            },
            error: function(xhr, status, error) {
                hideLoading();
                showMessage('An error occurred while saving. Please try again.', 'danger');
                console.error('Error:', error);
            }
        });
    });
    
    // ===== PREMIUM AVATAR UPLOAD =====
    $('#uploadAvatarForm').submit(function(e) {
        e.preventDefault();
        
        var formData = new FormData(this);
        
        showLoading();
        
        $.ajax({
            url: window.location.href,
            type: 'POST',
            data: formData,
            processData: false,
            contentType: false,
            dataType: 'json',
            headers: {
                'X-Requested-With': 'XMLHttpRequest'
            },
            success: function(response) {
                hideLoading();
                if (response.success) {
                    const timestamp = new Date().getTime();
                    const newAvatarUrl = 'http://localhost/handyman_platform/uploads/profiles/' + response.filename + '?t=' + timestamp;
                    $('#profileAvatar').attr('src', newAvatarUrl);
                    
                    $('#uploadAvatarModal').modal('hide');
                    showMessage(response.message, 'success');
                    
                    // Update session storage for cross-page sync
                    sessionStorage.setItem('avatar_updated', Date.now().toString());
                    sessionStorage.setItem('avatar_url', newAvatarUrl);
                    
                    // Update avatar type badge
                    $('.avatar-type-badge').removeClass('initials').addClass('uploaded')
                        .html('<i class="fas fa-camera"></i> Custom Photo');
                    
                    setTimeout(function() {
                        location.reload();
                    }, 1500);
                } else {
                    showMessage(response.message, 'danger');
                }
            },
            error: function(xhr, status, error) {
                hideLoading();
                showMessage('An error occurred while uploading. Please try again.', 'danger');
                console.error('Error:', error);
            }
        });
    });
    
    // ===== PREMIUM AUTO-HIDE SESSION MESSAGES =====
    setTimeout(function() {
        $('#sessionSuccess, #sessionError').fadeOut('slow', function() {
            $(this).remove();
        });
    }, 5000);
    
    // ===== PREMIUM INPUT VALIDATION =====
    $('#hourly_rate, #emergency_rate').on('input', function() {
        let value = $(this).val();
        if (value < 0) $(this).val(0);
    });
    
    $('#years_experience').on('input', function() {
        let value = $(this).val();
        if (value < 0) $(this).val(0);
    });
    
    // Format M-PESA number (remove non-digits)
    $('#mpesa_number').on('input', function() {
        let value = $(this).val().replace(/\D/g, '');
        if (value.length > 10) value = value.slice(0, 10);
        $(this).val(value);
    });
    
    // ===== PREMIUM STORAGE SYNC =====
    window.addEventListener('storage', function(e) {
        if (e.key === 'avatar_updated') {
            const avatarImg = $('#profileAvatar');
            const currentSrc = avatarImg.attr('src').split('?')[0];
            avatarImg.attr('src', currentSrc + '?t=' + new Date().getTime());
        }
    });
    
    // Check for avatar updates on page load
    const lastAvatarUpdate = sessionStorage.getItem('avatar_updated');
    if (lastAvatarUpdate) {
        const avatarUrl = sessionStorage.getItem('avatar_url');
        if (avatarUrl) {
            $('#profileAvatar').attr('src', avatarUrl + '&t=' + new Date().getTime());
        }
    }
    
    // ===== PREMIUM SCROLL ANIMATIONS =====
    $(window).scroll(function() {
        $('.form-section').each(function() {
            const elementTop = $(this).offset().top;
            const elementBottom = elementTop + $(this).outerHeight();
            const viewportTop = $(window).scrollTop();
            const viewportBottom = viewportTop + $(window).height();
            
            if (elementBottom > viewportTop && elementTop < viewportBottom) {
                $(this).css('opacity', '1');
                $(this).css('transform', 'translateY(0)');
            }
        });
    });
});
</script>

<?php
// Create directories if they don't exist
if (!file_exists('../../uploads/profiles/')) {
    mkdir('../../uploads/profiles/', 0777, true);
}

require_once '../../includes/components/footer.php'; 
ob_end_flush();
?>