<?php
/**
 * AJAX: Get job details for booking form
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
$job_id = isset($_GET['job_id']) ? (int)$_GET['job_id'] : 0;

if (!$job_id) {
    echo json_encode(['success' => false, 'error' => 'Job ID required']);
    exit();
}

try {
    global $pdo;
    
    // Get job details (verify it belongs to the homeowner)
    $stmt = $pdo->prepare("
        SELECT id, title, description, location, category, budget, budget_type
        FROM jobs 
        WHERE id = ? AND homeowner_id = ?
    ");
    $stmt->execute([$job_id, $user_id]);
    $job = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($job) {
        echo json_encode([
            'success' => true,
            'job' => $job
        ]);
    } else {
        echo json_encode(['success' => false, 'error' => 'Job not found']);
    }
    
} catch (PDOException $e) {
    error_log("AJAX get job details error: " . $e->getMessage());
    echo json_encode(['success' => false, 'error' => 'Database error']);
}