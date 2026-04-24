<?php
/**
 * AJAX endpoint for real-time job updates
 */

require_once __DIR__ . '/../includes/config/constants.php';
require_once __DIR__ . '/../includes/config/database.php';
require_once __DIR__ . '/../includes/config/session.php';

requireLogin();

$user_id = $_SESSION['user_id'];
$last_update = $_GET['last_update'] ?? date('Y-m-d H:i:s', strtotime('-1 minute'));
$job_id = isset($_GET['job_id']) ? intval($_GET['job_id']) : 0;

try {
    global $pdo;
    
    $response = [
        'success' => true,
        'updated' => false,
        'current_time' => date('Y-m-d H:i:s')
    ];
    
    // Check for job updates
    if ($job_id > 0) {
        // Check job status changes
        $stmt = $pdo->prepare("
            SELECT status, updated_at FROM jobs 
            WHERE id = ? AND updated_at > ?
        ");
        $stmt->execute([$job_id, $last_update]);
        if ($stmt->fetch()) {
            $response['updated'] = true;
            $response['job_status'] = 'updated';
        }
        
        // Check for new applications
        $stmt = $pdo->prepare("
            SELECT ja.*, u.first_name, u.last_name 
            FROM job_applications ja
            JOIN users u ON ja.handyman_id = u.id
            WHERE ja.job_id = ? AND ja.created_at > ?
        ");
        $stmt->execute([$job_id, $last_update]);
        $new_apps = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        if (!empty($new_apps)) {
            $response['updated'] = true;
            $response['new_applications'] = $new_apps;
        }
        
        // Check for application status updates
        $stmt = $pdo->prepare("
            SELECT * FROM job_applications 
            WHERE job_id = ? AND updated_at > ?
        ");
        $stmt->execute([$job_id, $last_update]);
        $app_updates = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        if (!empty($app_updates)) {
            $response['updated'] = true;
            $response['applications'] = $app_updates;
        }
    }
    
    // Check for notifications
    $stmt = $pdo->prepare("
        SELECT COUNT(*) as count FROM notifications 
        WHERE user_id = ? AND created_at > ? AND is_read = 0
    ");
    $stmt->execute([$user_id, $last_update]);
    $notif_count = $stmt->fetchColumn();
    
    if ($notif_count > 0) {
        $response['updated'] = true;
        $response['notifications'] = $notif_count;
    }
    
    echo json_encode($response);
    
} catch (PDOException $e) {
    error_log("Error in job updates: " . $e->getMessage());
    echo json_encode(['success' => false, 'error' => 'Database error']);
}