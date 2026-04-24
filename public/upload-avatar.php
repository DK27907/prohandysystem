<?php
/**
 * AJAX Avatar Upload Handler
 * Version: 1.0.0
 * Path: /public/upload-avatar.php
 */

// Initialize
require_once dirname(__DIR__) . '/includes/config/session.php';
require_once dirname(__DIR__) . '/includes/config/database.php';
require_once dirname(__DIR__) . '/includes/config/constants.php';
require_once dirname(__DIR__) . '/includes/functions/auth_functions.php';

// Set JSON header
header('Content-Type: application/json');

// Require authentication
if (!isset($_SESSION['user_id'])) {
    echo json_encode([
        'success' => false,
        'message' => 'Authentication required'
    ]);
    exit;
}

// Check request method
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode([
        'success' => false,
        'message' => 'Invalid request method'
    ]);
    exit;
}

// Verify CSRF token
if (!isset($_POST['csrf_token']) || !isset($_SESSION['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
    echo json_encode([
        'success' => false,
        'message' => 'Invalid security token'
    ]);
    exit;
}

// Check if file was uploaded
if (!isset($_FILES['file']) || $_FILES['file']['error'] !== UPLOAD_ERR_OK) {
    $error_message = 'No file uploaded';
    
    if (isset($_FILES['file']['error'])) {
        switch ($_FILES['file']['error']) {
            case UPLOAD_ERR_INI_SIZE:
            case UPLOAD_ERR_FORM_SIZE:
                $error_message = 'File size exceeds maximum limit (5MB)';
                break;
            case UPLOAD_ERR_PARTIAL:
                $error_message = 'File was only partially uploaded';
                break;
            case UPLOAD_ERR_NO_FILE:
                $error_message = 'No file was selected';
                break;
            case UPLOAD_ERR_NO_TMP_DIR:
                $error_message = 'Temporary folder missing';
                break;
            case UPLOAD_ERR_CANT_WRITE:
                $error_message = 'Failed to write file to disk';
                break;
            case UPLOAD_ERR_EXTENSION:
                $error_message = 'File upload stopped by extension';
                break;
        }
    }
    
    echo json_encode([
        'success' => false,
        'message' => $error_message
    ]);
    exit;
}

$user_id = (int)$_SESSION['user_id'];
$file = $_FILES['file'];

// Validate file type
$allowed_types = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
$max_size = 5 * 1024 * 1024; // 5MB

if (!in_array($file['type'], $allowed_types)) {
    echo json_encode([
        'success' => false,
        'message' => 'Invalid file type. Please upload JPG, PNG, GIF, or WEBP.'
    ]);
    exit;
}

if ($file['size'] > $max_size) {
    echo json_encode([
        'success' => false,
        'message' => 'File size exceeds 5MB limit.'
    ]);
    exit;
}

try {
    // Create upload directory if not exists
    $upload_dir = dirname(__DIR__) . '/uploads/profiles/';
    if (!file_exists($upload_dir)) {
        if (!mkdir($upload_dir, 0755, true)) {
            throw new Exception('Failed to create upload directory');
        }
    }
    
    // Create .htaccess for security
    if (!file_exists($upload_dir . '.htaccess')) {
        $htaccess_content = "Options -Indexes\n";
        $htaccess_content .= "<FilesMatch \"\.(php|php3|php4|php5|phtml|phps|py|jsp|asp|aspx|cgi|pl|sh)$\">\n";
        $htaccess_content .= "Order Deny,Allow\n";
        $htaccess_content .= "Deny from all\n";
        $htaccess_content .= "</FilesMatch>";
        file_put_contents($upload_dir . '.htaccess', $htaccess_content);
    }
    
    // Get file extension
    $extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    
    // Generate unique filename
    $filename = 'avatar_' . $user_id . '_' . time() . '_' . bin2hex(random_bytes(8)) . '.' . $extension;
    $upload_path = $upload_dir . $filename;
    
    // Move uploaded file
    if (!move_uploaded_file($file['tmp_name'], $upload_path)) {
        throw new Exception('Failed to move uploaded file');
    }
    
    // Set permissions
    chmod($upload_path, 0644);
    
    // Get old avatar to delete
    $old_sql = "SELECT avatar FROM users WHERE id = :user_id";
    $old_stmt = $pdo->prepare($old_sql);
    $old_stmt->execute([':user_id' => $user_id]);
    $old_avatar = $old_stmt->fetchColumn();
    
    // Update database
    $update_sql = "UPDATE users SET avatar = :avatar, updated_at = NOW() WHERE id = :user_id";
    $update_stmt = $pdo->prepare($update_sql);
    $update_result = $update_stmt->execute([
        ':avatar' => $filename,
        ':user_id' => $user_id
    ]);
    
    if (!$update_result) {
        // Delete uploaded file if database update fails
        unlink($upload_path);
        throw new Exception('Failed to update database');
    }
    
    // Delete old avatar if exists and not default
    if ($old_avatar && $old_avatar !== 'default-avatar.png' && $old_avatar !== '') {
        $old_path = $upload_dir . $old_avatar;
        if (file_exists($old_path)) {
            unlink($old_path);
        }
    }
    
    // Return success response
    echo json_encode([
        'success' => true,
        'message' => 'Avatar uploaded successfully',
        'file_name' => $filename,
        'file_path' => '/uploads/profiles/' . $filename
    ]);
    
} catch (Exception $e) {
    error_log("Avatar upload error: " . $e->getMessage());
    
    echo json_encode([
        'success' => false,
        'message' => 'Upload failed: ' . $e->getMessage()
    ]);
}
?>