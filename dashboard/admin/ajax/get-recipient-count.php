<?php
// dashboard/admin/ajax/get-recipient-count.php
require_once __DIR__ . '/../../../includes/config/constants.php';
require_once __DIR__ . '/../../../includes/config/database.php';
require_once __DIR__ . '/../../../includes/config/session.php';

header('Content-Type: application/json');

// Check if user is logged in and is admin
if (!isset($_SESSION['user_id']) || !isset($_SESSION['user_type']) || $_SESSION['user_type'] !== 'admin') {
    echo json_encode(['success' => false, 'error' => 'Unauthorized']);
    exit();
}

$type = $_GET['type'] ?? 'all';
$count = 0;

try {
    global $pdo;
    
    switch ($type) {
        case 'all':
            $stmt = $pdo->query("SELECT COUNT(*) FROM users WHERE deleted_at IS NULL");
            $count = $stmt->fetchColumn();
            break;
        case 'homeowners':
            $stmt = $pdo->query("SELECT COUNT(*) FROM users WHERE user_type = 'homeowner' AND deleted_at IS NULL");
            $count = $stmt->fetchColumn();
            break;
        case 'handymen':
            $stmt = $pdo->query("SELECT COUNT(*) FROM users WHERE user_type = 'handyman' AND deleted_at IS NULL");
            $count = $stmt->fetchColumn();
            break;
        case 'admins':
            $stmt = $pdo->query("SELECT COUNT(*) FROM users WHERE user_type = 'admin' AND deleted_at IS NULL");
            $count = $stmt->fetchColumn();
            break;
        case 'active':
            $stmt = $pdo->query("SELECT COUNT(*) FROM users WHERE account_status = 'active' AND deleted_at IS NULL");
            $count = $stmt->fetchColumn();
            break;
        case 'pending':
            $stmt = $pdo->query("SELECT COUNT(*) FROM users WHERE account_status = 'pending' AND deleted_at IS NULL");
            $count = $stmt->fetchColumn();
            break;
        default:
            $stmt = $pdo->query("SELECT COUNT(*) FROM users WHERE deleted_at IS NULL");
            $count = $stmt->fetchColumn();
    }
    
    echo json_encode([
        'success' => true,
        'count' => (int)$count,
        'type' => $type
    ]);
    
} catch (PDOException $e) {
    error_log("Error getting recipient count: " . $e->getMessage());
    echo json_encode(['success' => false, 'error' => 'Database error']);
}