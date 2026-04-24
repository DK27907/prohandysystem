<?php
/**
 * AJAX: Close a job
 */

require_once __DIR__ . '/../includes/config/constants.php';
require_once __DIR__ . '/../includes/config/database.php';
require_once __DIR__ . '/../includes/config/session.php';

// Require login
requireLogin();

// Set header for JSON response
header('Content-Type: application/json');

// Check if user is homeowner
if (!isHomeowner()) {
    echo json_encode(['success' => false, 'error' => 'Unauthorized']);
    exit();
}

$user_id = $_SESSION['user_id'];
$job_id = isset($_POST['job_id']) ? (int)$_POST['job_id'] : 0;

if (!$job_id) {
    echo json_encode(['success' => false, 'error' => 'Job ID required']);
    exit();
}

try {
    global $pdo;
    
    // Verify job belongs to homeowner and is open
    $stmt = $pdo->prepare("
        SELECT id, title FROM jobs 
        WHERE id = ? AND homeowner_id = ? AND status = 'open'
    ");
    $stmt->execute([$job_id, $user_id]);
    $job = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$job) {
        echo json_encode(['success' => false, 'error' => 'Job not found or cannot be closed']);
        exit();
    }
    
    // Close the job
    $stmt = $pdo->prepare("UPDATE jobs SET status = 'closed', updated_at = NOW() WHERE id = ?");
    $result = $stmt->execute([$job_id]);
    
    if ($result) {
        // Notify any handymen who applied
        $stmt = $pdo->prepare("
            SELECT DISTINCT handyman_id FROM bookings WHERE job_id = ? AND status = 'pending'
        ");
        $stmt->execute([$job_id]);
        $handymen = $stmt->fetchAll(PDO::FETCH_COLUMN);
        
        foreach ($handymen as $handyman_id) {
            createNotification(
                $handyman_id,
                'job_closed',
                'Job Closed',
                "The job '{$job['title']}' has been closed by the homeowner",
                $job_id
            );
        }
        
        echo json_encode(['success' => true]);
    } else {
        echo json_encode(['success' => false, 'error' => 'Failed to close job']);
    }
    
} catch (PDOException $e) {
    error_log("AJAX close job error: " . $e->getMessage());
    echo json_encode(['success' => false, 'error' => 'Database error']);
}