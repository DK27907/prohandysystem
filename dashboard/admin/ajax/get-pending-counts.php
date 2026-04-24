<?php
require_once '../../../includes/config/session.php';
require_once '../../../includes/config/database.php';

header('Content-Type: application/json');

if (!isLoggedIn() || !isAdmin()) {
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}

try {
    global $pdo;
    
    // Get pending documents count
    $stmt = $pdo->query("SELECT COUNT(*) as pending FROM verification_documents WHERE status = 'pending'");
    $pending = $stmt->fetch(PDO::FETCH_ASSOC);
    
    // Get pending handymen count
    $stmt = $pdo->query("
        SELECT COUNT(DISTINCT user_id) as handymen 
        FROM verification_documents 
        WHERE status = 'pending'
    ");
    $handymen = $stmt->fetch(PDO::FETCH_ASSOC);
    
    echo json_encode([
        'pending' => $pending['pending'],
        'handymen' => $handymen['handymen'],
        'timestamp' => time()
    ]);
    
} catch (PDOException $e) {
    echo json_encode(['error' => $e->getMessage()]);
}