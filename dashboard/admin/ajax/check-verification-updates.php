<?php
require_once __DIR__ . '/../../../includes/config/session.php';
require_once __DIR__ . '/../../../includes/config/database.php';
require_once __DIR__ . '/../../../includes/functions/verification_functions.php';

// Set header for JSON response
header('Content-Type: application/json');

// Check if user is admin
if (!isset($_SESSION['user_id']) || !isAdmin()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit();
}

$since = isset($_GET['since']) ? (int)$_GET['since'] : 0;

try {
    global $pdo;
    
    // Check for recent changes in documents
    $stmt = $pdo->prepare("
        SELECT COUNT(*) as count 
        FROM handyman_documents 
        WHERE (reviewed_at IS NOT NULL AND UNIX_TIMESTAMP(reviewed_at) > ?)
        OR (submitted_at IS NOT NULL AND UNIX_TIMESTAMP(submitted_at) > ?)
    ");
    $stmt->execute([$since - 30, $since - 30]); // Check for changes in last 30 seconds
    $count = $stmt->fetchColumn();
    
    // Check session for manual triggers
    $session_updated = false;
    if (isset($_SESSION['verification_updated']) && $_SESSION['verification_updated'] > $since) {
        $session_updated = true;
    }
    
    // Check handyman_profiles for verification status changes
    $stmt2 = $pdo->prepare("
        SELECT COUNT(*) as count 
        FROM handyman_profiles 
        WHERE (verified_at IS NOT NULL AND UNIX_TIMESTAMP(verified_at) > ?)
        OR (updated_at IS NOT NULL AND UNIX_TIMESTAMP(updated_at) > ?)
    ");
    $stmt2->execute([$since - 30, $since - 30]);
    $profile_count = $stmt2->fetchColumn();
    
    echo json_encode([
        'success' => true,
        'updated' => ($count > 0 || $session_updated || $profile_count > 0),
        'timestamp' => time()
    ]);
    
} catch (Exception $e) {
    error_log("Error in check-verification-updates: " . $e->getMessage());
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
