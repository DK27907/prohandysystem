<?php
// dashboard/admin/ajax/get-realtime-stats.php
require_once __DIR__ . '/../../../includes/config/database.php';
require_once __DIR__ . '/../../../includes/config/session.php';
require_once __DIR__ . '/../../../includes/functions/verification_functions.php';

header('Content-Type: application/json');

// Check if user is logged in and is admin
if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] !== 'admin') {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit();
}

global $pdo;

try {
    // Get user stats
    $userStats = $pdo->query("
        SELECT 
            COUNT(*) as total_users,
            SUM(CASE WHEN user_type = 'homeowner' THEN 1 ELSE 0 END) as total_homeowners,
            SUM(CASE WHEN user_type = 'handyman' THEN 1 ELSE 0 END) as total_handymen,
            SUM(CASE WHEN user_type = 'admin' THEN 1 ELSE 0 END) as total_admins,
            SUM(CASE WHEN account_status = 'active' THEN 1 ELSE 0 END) as active_users,
            SUM(CASE WHEN account_status = 'suspended' THEN 1 ELSE 0 END) as suspended_users,
            SUM(CASE WHEN DATE(created_at) = CURDATE() THEN 1 ELSE 0 END) as new_today
        FROM users 
        WHERE deleted_at IS NULL
    ")->fetch(PDO::FETCH_ASSOC);

    // Get verification stats from handyman_documents (correct table name)
    $verificationStats = $pdo->query("
        SELECT 
            COUNT(*) as pending_documents,
            COUNT(DISTINCT handyman_id) as pending_handymen,
            SUM(CASE WHEN document_type = 'id_card' THEN 1 ELSE 0 END) as pending_ids,
            SUM(CASE WHEN document_type = 'license' THEN 1 ELSE 0 END) as pending_licenses,
            SUM(CASE WHEN document_type = 'insurance' THEN 1 ELSE 0 END) as pending_insurance
        FROM handyman_documents 
        WHERE status = 'pending'
    ")->fetch(PDO::FETCH_ASSOC);

    // Get platform stats
    $platformStats = [
        'available_handymen' => (int)$pdo->query("SELECT COUNT(*) FROM handyman_availability WHERE is_available = 1")->fetchColumn(),
        'pending_jobs' => (int)$pdo->query("SELECT COUNT(*) FROM jobs WHERE status = 'pending'")->fetchColumn(),
        'active_jobs' => (int)$pdo->query("SELECT COUNT(*) FROM jobs WHERE status = 'in_progress'")->fetchColumn(),
        'completed_jobs' => (int)$pdo->query("SELECT COUNT(*) FROM jobs WHERE status = 'completed'")->fetchColumn(),
    ];

    // Get document type counts for pie chart
    $docTypes = $pdo->query("
        SELECT 
            document_type,
            COUNT(*) as count
        FROM handyman_documents
        WHERE status = 'pending'
        GROUP BY document_type
    ")->fetchAll(PDO::FETCH_ASSOC);

    $docLabels = [];
    $docCounts = [];
    $docColors = [];
    
    $labels = [
        'id_card' => 'ID Cards',
        'license' => 'Licenses',
        'insurance' => 'Insurance',
        'certificate' => 'Certificates',
        'business_license' => 'Business License'
    ];
    $colors = [
        'id_card' => '#667eea',
        'license' => '#764ba2',
        'insurance' => '#f39c12',
        'certificate' => '#27ae60',
        'business_license' => '#e74c3c'
    ];
    
    foreach ($docTypes as $row) {
        $type = $row['document_type'];
        $docLabels[] = $labels[$type] ?? ucfirst(str_replace('_', ' ', $type));
        $docCounts[] = (int)$row['count'];
        $docColors[] = $colors[$type] ?? '#3498db';
    }

    // Get recent activities
    $recentActivities = $pdo->query("
        (SELECT 
            'user' as type,
            id as item_id,
            CONCAT(first_name, ' ', last_name) as title,
            CONCAT('New ', user_type, ' registered') as description,
            created_at as activity_date
        FROM users 
        WHERE created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)
        ORDER BY created_at DESC
        LIMIT 5)
        UNION ALL
        (SELECT 
            'document' as type,
            hd.id as item_id,
            CONCAT(u.first_name, ' ', u.last_name) as title,
            CONCAT('Uploaded ', REPLACE(hd.document_type, '_', ' ')) as description,
            hd.submitted_at as activity_date
        FROM handyman_documents hd
        JOIN users u ON hd.handyman_id = u.id
        WHERE hd.submitted_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)
        ORDER BY hd.submitted_at DESC
        LIMIT 5)
        ORDER BY activity_date DESC
        LIMIT 10
    ")->fetchAll(PDO::FETCH_ASSOC);

    // Format activities for display
    foreach ($recentActivities as &$activity) {
        $activity['time_ago'] = timeAgo($activity['activity_date']);
        $activity['formatted_date'] = date('M d, H:i', strtotime($activity['activity_date']));
    }

    echo json_encode([
        'success' => true,
        'timestamp' => time(),
        'userStats' => $userStats,
        'verificationStats' => $verificationStats,
        'platformStats' => $platformStats,
        'docLabels' => $docLabels,
        'docCounts' => $docCounts,
        'docColors' => $docColors,
        'recentActivities' => $recentActivities
    ]);

} catch (PDOException $e) {
    error_log("Error in get-realtime-stats: " . $e->getMessage());
    echo json_encode([
        'success' => false,
        'message' => 'Database error: ' . $e->getMessage()
    ]);
}

/**
 * Helper function to format time ago
 */
function timeAgo($datetime) {
    $time = strtotime($datetime);
    $now = time();
    $diff = $now - $time;
    
    if ($diff < 60) {
        return 'just now';
    } elseif ($diff < 3600) {
        $mins = floor($diff / 60);
        return $mins . ' minute' . ($mins > 1 ? 's' : '') . ' ago';
    } elseif ($diff < 86400) {
        $hours = floor($diff / 3600);
        return $hours . ' hour' . ($hours > 1 ? 's' : '') . ' ago';
    } else {
        $days = floor($diff / 86400);
        return $days . ' day' . ($days > 1 ? 's' : '') . ' ago';
    }
}
?>