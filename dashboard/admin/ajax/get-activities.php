<?php
// dashboard/admin/ajax/get-activities.php
header('Content-Type: application/json');

// Enable error reporting for debugging (remove in production)
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Define base path - go up 3 levels to reach root
define('BASE_PATH', dirname(dirname(dirname(__DIR__))) . '/');

// Include required files
require_once BASE_PATH . 'includes/config/constants.php';
require_once BASE_PATH . 'includes/config/database.php';
require_once BASE_PATH . 'includes/config/session.php';

// Check if user is logged in and is admin
if (!isset($_SESSION['user_id']) || !isset($_SESSION['user_type']) || $_SESSION['user_type'] !== 'admin') {
    echo json_encode([
        'success' => false,
        'error' => 'Unauthorized access'
    ]);
    exit();
}

global $pdo;

try {
    // Get parameters
    $last_id = isset($_POST['last_id']) ? (int)$_POST['last_id'] : 0;
    $user_id = isset($_POST['user_id']) ? (int)$_POST['user_id'] : 0;
    $action_filter = isset($_POST['action']) ? trim($_POST['action']) : '';
    $date_from = isset($_POST['date_from']) ? trim($_POST['date_from']) : '';
    $date_to = isset($_POST['date_to']) ? trim($_POST['date_to']) : '';
    
    // Get activities from multiple sources with filters
    $sql = "
        SELECT * FROM (
            (SELECT 
                'user' as source,
                u.id as item_id,
                u.id as user_id,
                CONCAT(u.first_name, ' ', u.last_name) as title,
                CONCAT('New ', u.user_type, ' registered') as description,
                u.created_at as activity_date,
                u.user_type,
                NULL as document_type,
                NULL as status,
                u.first_name,
                u.last_name,
                u.email,
                u.avatar,
                UNIX_TIMESTAMP(u.created_at) as sort_time
            FROM users u
            WHERE 1=1
            " . ($user_id > 0 ? " AND u.id = " . (int)$user_id : "") . "
            " . (!empty($date_from) ? " AND DATE(u.created_at) >= '" . $date_from . "'" : "") . "
            " . (!empty($date_to) ? " AND DATE(u.created_at) <= '" . $date_to . "'" : "") . ")
            
            UNION ALL
            
            (SELECT 
                'document' as source,
                hd.id as item_id,
                hd.handyman_id as user_id,
                CONCAT(u.first_name, ' ', u.last_name) as title,
                CONCAT('Uploaded ', REPLACE(hd.document_type, '_', ' ')) as description,
                hd.submitted_at as activity_date,
                u.user_type,
                hd.document_type,
                hd.status,
                u.first_name,
                u.last_name,
                u.email,
                u.avatar,
                UNIX_TIMESTAMP(hd.submitted_at) as sort_time
            FROM handyman_documents hd
            JOIN users u ON hd.handyman_id = u.id
            WHERE 1=1
            " . ($user_id > 0 ? " AND u.id = " . (int)$user_id : "") . "
            " . (!empty($date_from) ? " AND DATE(hd.submitted_at) >= '" . $date_from . "'" : "") . "
            " . (!empty($date_to) ? " AND DATE(hd.submitted_at) <= '" . $date_to . "'" : "") . ")
            
            UNION ALL
            
            (SELECT 
                'job' as source,
                j.id as item_id,
                j.homeowner_id as user_id,
                j.title as title,
                CONCAT('Job ', j.status, ': ', j.title) as description,
                j.updated_at as activity_date,
                'homeowner' as user_type,
                NULL as document_type,
                j.status,
                NULL as first_name,
                NULL as last_name,
                NULL as email,
                NULL as avatar,
                UNIX_TIMESTAMP(j.updated_at) as sort_time
            FROM jobs j
            WHERE 1=1
            " . ($user_id > 0 ? " AND j.homeowner_id = " . (int)$user_id : "") . "
            " . (!empty($date_from) ? " AND DATE(j.updated_at) >= '" . $date_from . "'" : "") . "
            " . (!empty($date_to) ? " AND DATE(j.updated_at) <= '" . $date_to . "'" : "") . ")
        ) as all_activities
        ORDER BY activity_date DESC
    ";
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute();
    $all_activities = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Format activities for display and filter by action
    $activities = [];
    foreach ($all_activities as $activity) {
        // Determine action type
        $status = $activity['status'] ?? 'unknown';
        $action_type = $activity['source'] == 'user' ? 'user_registered' : 
                      ($activity['source'] == 'document' ? 'document_uploaded' : 'job_' . $status);
        
        // Filter by action if specified
        if (!empty($action_filter) && $action_filter != $action_type) {
            continue;
        }
        
        // Create a unique ID for each activity
        $date_string = $activity['activity_date'] ?? date('Y-m-d H:i:s');
        $activity_id = abs(crc32($activity['source'] . '_' . $activity['item_id'] . '_' . $date_string));
        
        // Only return activities newer than last_id
        if ($activity_id > $last_id) {
            $activities[] = [
                'id' => $activity_id,
                'source' => $activity['source'],
                'action' => $action_type,
                'description' => $activity['description'] ?? '',
                'details' => $activity['description'] ?? '',
                'created_at' => $activity['activity_date'] ?? null,
                'first_name' => $activity['first_name'] ?? 'System',
                'last_name' => $activity['last_name'] ?? '',
                'email' => $activity['email'] ?? 'system@handyman.com',
                'avatar' => $activity['avatar'] ?? null,
                'user_agent' => null,
                'ip_address' => null
            ];
        }
    }
    
    // Get stats with filters applied - FIXED: Changed 'user_id' to 'id' in unique_users query
    $stats_sql = "
        SELECT 
            (SELECT COUNT(*) FROM users " . ($user_id > 0 ? " WHERE id = " . (int)$user_id : "") . ") as total_users,
            (SELECT COUNT(*) FROM handyman_documents " . ($user_id > 0 ? " WHERE handyman_id = " . (int)$user_id : "") . ") as total_docs,
            (SELECT COUNT(*) FROM jobs " . ($user_id > 0 ? " WHERE homeowner_id = " . (int)$user_id : "") . ") as total_jobs,
            
            (SELECT COUNT(*) FROM users WHERE DATE(created_at) = CURDATE() " . ($user_id > 0 ? " AND id = " . (int)$user_id : "") . ") as today_users,
            (SELECT COUNT(*) FROM handyman_documents WHERE DATE(submitted_at) = CURDATE() " . ($user_id > 0 ? " AND handyman_id = " . (int)$user_id : "") . ") as today_docs,
            (SELECT COUNT(*) FROM jobs WHERE DATE(updated_at) = CURDATE() " . ($user_id > 0 ? " AND homeowner_id = " . (int)$user_id : "") . ") as today_jobs,
            
            (SELECT COUNT(DISTINCT id) FROM users WHERE DATE(last_login) = CURDATE()) as unique_users
    ";
    
    $stats_result = $pdo->query($stats_sql)->fetch(PDO::FETCH_ASSOC);
    
    $stats = [
        'total' => (int)($stats_result['total_users'] + $stats_result['total_docs'] + $stats_result['total_jobs']),
        'today' => (int)($stats_result['today_users'] + $stats_result['today_docs'] + $stats_result['today_jobs']),
        'unique_users' => (int)$stats_result['unique_users']
    ];
    
    echo json_encode([
        'success' => true,
        'activities' => $activities,
        'stats' => $stats,
        'timestamp' => time(),
        'debug' => [
            'last_id' => $last_id,
            'activities_found' => count($activities),
            'total_activities' => count($all_activities),
            'user_id' => $user_id,
            'action_filter' => $action_filter
        ]
    ]);
    
} catch (PDOException $e) {
    error_log("Database error in get-activities.php: " . $e->getMessage());
    echo json_encode([
        'success' => false,
        'error' => 'Database error occurred'
    ]);
} catch (Exception $e) {
    error_log("General error in get-activities.php: " . $e->getMessage());
    echo json_encode([
        'success' => false,
        'error' => 'Failed to fetch activities'
    ]);
}