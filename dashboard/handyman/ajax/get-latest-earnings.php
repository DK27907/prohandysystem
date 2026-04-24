<?php
// ajax/get-latest-earnings.php
require_once '../includes/config/constants.php';
require_once '../includes/config/database.php';
require_once '../includes/config/session.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit();
}

$user_id = $_SESSION['user_id'];
$timeframe = $_GET['timeframe'] ?? 'month';

try {
    global $pdo;
    
    // Get latest stats (similar queries as main page)
    // Return formatted data for chart updates
    
    echo json_encode([
        'success' => true,
        'stats' => $stats,
        'chart' => $chart_data
    ]);
    
} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
?>