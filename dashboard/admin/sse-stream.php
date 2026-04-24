<?php
// dashboard/admin/sse-stream.php
require_once __DIR__ . '/../../includes/config/database.php';
require_once __DIR__ . '/../../includes/config/session.php';

header('Content-Type: text/event-stream');
header('Cache-Control: no-cache');
header('Connection: keep-alive');
header('X-Accel-Buffering: no'); // Disable buffering for nginx

// Check if user is logged in and is admin
if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] !== 'admin') {
    echo "event: error\n";
    echo "data: Unauthorized\n\n";
    ob_flush();
    flush();
    exit();
}

global $pdo;

// Set time limit to unlimited
set_time_limit(0);

// Initial last check time
$lastCheck = time();

while (true) {
    // Check for new documents in the last second
    $newDocuments = $pdo->prepare("
        SELECT COUNT(*) as new_count 
        FROM handyman_documents 
        WHERE submitted_at > DATE_SUB(NOW(), INTERVAL 1 SECOND)
    ");
    $newDocuments->execute();
    $newCount = $newDocuments->fetchColumn();
    
    if ($newCount > 0) {
        // Get the latest document details
        $latestDoc = $pdo->prepare("
            SELECT 
                hd.*,
                u.first_name,
                u.last_name,
                u.email
            FROM handyman_documents hd
            JOIN users u ON hd.handyman_id = u.id
            WHERE hd.submitted_at > DATE_SUB(NOW(), INTERVAL 1 SECOND)
            ORDER BY hd.submitted_at DESC
            LIMIT 1
        ");
        $latestDoc->execute();
        $doc = $latestDoc->fetch(PDO::FETCH_ASSOC);
        
        // Send event to client
        echo "event: new-document\n";
        echo "data: " . json_encode([
            'message' => "New document uploaded by {$doc['first_name']} {$doc['last_name']}",
            'document_type' => $doc['document_type'],
            'time' => date('H:i:s')
        ]) . "\n\n";
        
        ob_flush();
        flush();
    }
    
    // Check for new users
    $newUsers = $pdo->prepare("
        SELECT COUNT(*) as new_count 
        FROM users 
        WHERE created_at > DATE_SUB(NOW(), INTERVAL 1 SECOND)
    ");
    $newUsers->execute();
    $newUsersCount = $newUsers->fetchColumn();
    
    if ($newUsersCount > 0) {
        echo "event: new-user\n";
        echo "data: " . json_encode([
            'message' => "{$newUsersCount} new user(s) registered"
        ]) . "\n\n";
        
        ob_flush();
        flush();
    }
    
    // Send heartbeat every 15 seconds
    if (time() - $lastCheck >= 15) {
        echo "event: ping\n";
        echo "data: " . time() . "\n\n";
        $lastCheck = time();
        ob_flush();
        flush();
    }
    
    // Sleep for 1 second before next check
    sleep(1);
}