<?php
/**
 * ACTIVITY FUNCTIONS
 * Core functions for logging and retrieving user activities
 */

// Prevent multiple inclusions
if (!defined('ACTIVITY_FUNCTIONS_LOADED')) {
    define('ACTIVITY_FUNCTIONS_LOADED', true);

    /**
     * Log user activity
     * 
     * @param int $user_id User ID performing the action
     * @param string $user_type User type (homeowner, handyman, admin)
     * @param string $action Action performed (e.g., 'post_job', 'create_booking', 'accept_booking')
     * @param string $description Human-readable description of the activity
     * @param int|null $reference_id ID of related entity (job_id, booking_id, etc.)
     * @param string|null $reference_type Type of related entity (job, booking, user, etc.)
     * @param string|null $details JSON encoded additional details
     * @return bool Success status
     */
    function logActivity($user_id, $user_type, $action, $description, $reference_id = null, $reference_type = null, $details = null) {
        global $pdo;
        
        try {
            // Check if activity_logs table exists
            $table_check = $pdo->query("SHOW TABLES LIKE 'activity_logs'");
            if ($table_check->rowCount() == 0) {
                createActivityLogsTable();
            }
            
            $stmt = $pdo->prepare("
                INSERT INTO activity_logs 
                (user_id, user_type, action, description, reference_id, reference_type, details, ip_address, user_agent, created_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
            ");
            
            $ip_address = $_SERVER['REMOTE_ADDR'] ?? null;
            $user_agent = $_SERVER['HTTP_USER_AGENT'] ?? null;
            
            return $stmt->execute([
                $user_id,
                $user_type,
                $action,
                $description,
                $reference_id,
                $reference_type,
                $details,
                $ip_address,
                $user_agent
            ]);
            
        } catch (PDOException $e) {
            error_log("Error logging activity: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Get recent activities with pagination
     * 
     * @param int $limit Number of activities to return
     * @param int $offset Offset for pagination
     * @param array $filters Optional filters (user_type, action, date_from, date_to)
     * @return array Activities with total count
     */
    function getRecentActivities($limit = 50, $offset = 0, $filters = []) {
        global $pdo;
        
        $result = [
            'activities' => [],
            'total' => 0
        ];
        
        try {
            // Check if table exists
            $table_check = $pdo->query("SHOW TABLES LIKE 'activity_logs'");
            if ($table_check->rowCount() == 0) {
                return $result;
            }
            
            // Build query
            $sql = "SELECT al.*, 
                           u.first_name, 
                           u.last_name, 
                           u.avatar,
                           u.email,
                           u.user_type as user_type_from_users
                    FROM activity_logs al
                    LEFT JOIN users u ON al.user_id = u.id";
            
            $count_sql = "SELECT COUNT(*) FROM activity_logs al";
            $where_clause = [];
            $params = [];
            
            // Apply filters
            if (!empty($filters['user_type'])) {
                $where_clause[] = "al.user_type = ?";
                $params[] = $filters['user_type'];
            }
            
            if (!empty($filters['action'])) {
                $where_clause[] = "al.action = ?";
                $params[] = $filters['action'];
            }
            
            if (!empty($filters['date_from'])) {
                $where_clause[] = "DATE(al.created_at) >= ?";
                $params[] = $filters['date_from'];
            }
            
            if (!empty($filters['date_to'])) {
                $where_clause[] = "DATE(al.created_at) <= ?";
                $params[] = $filters['date_to'];
            }
            
            if (!empty($filters['search'])) {
                $where_clause[] = "(al.description LIKE ? OR u.first_name LIKE ? OR u.last_name LIKE ?)";
                $search_term = '%' . $filters['search'] . '%';
                $params[] = $search_term;
                $params[] = $search_term;
                $params[] = $search_term;
            }
            
            if (!empty($where_clause)) {
                $sql .= " WHERE " . implode(" AND ", $where_clause);
                $count_sql .= " WHERE " . implode(" AND ", $where_clause);
            }
            
            // Get total count
            $stmt = $pdo->prepare($count_sql);
            $stmt->execute($params);
            $result['total'] = $stmt->fetchColumn();
            
            // Add ordering and pagination
            $sql .= " ORDER BY al.created_at DESC LIMIT ? OFFSET ?";
            $params[] = $limit;
            $params[] = $offset;
            
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            $activities = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            // Parse JSON details
            foreach ($activities as &$activity) {
                if (!empty($activity['details'])) {
                    $activity['details'] = json_decode($activity['details'], true);
                }
                
                // Add time ago - use function from notification_functions.php if available
                if (function_exists('timeAgo')) {
                    $activity['time_ago'] = timeAgo($activity['created_at']);
                } else {
                    $activity['time_ago'] = date('M d, Y', strtotime($activity['created_at']));
                }
            }
            
            $result['activities'] = $activities;
            
        } catch (PDOException $e) {
            error_log("Error getting activities: " . $e->getMessage());
        }
        
        return $result;
    }

    /**
     * Get activities for a specific user
     * 
     * @param int $user_id User ID
     * @param int $limit Number of activities to return
     * @param int $offset Offset for pagination
     * @return array User activities
     */
    function getUserActivities($user_id, $limit = 20, $offset = 0) {
        global $pdo;
        
        try {
            $stmt = $pdo->prepare("
                SELECT * FROM activity_logs
                WHERE user_id = ?
                ORDER BY created_at DESC
                LIMIT ? OFFSET ?
            ");
            $stmt->execute([$user_id, $limit, $offset]);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
            
        } catch (PDOException $e) {
            error_log("Error getting user activities: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Get activity statistics for admin dashboard
     * 
     * @param string $period Period (day, week, month)
     * @return array Statistics
     */
    function getActivityStats($period = 'day') {
        global $pdo;
        
        $stats = [
            'total' => 0,
            'by_user_type' => [],
            'by_action' => [],
            'hourly_breakdown' => [],
            'recent_users' => []
        ];
        
        try {
            // Set interval based on period
            switch ($period) {
                case 'day':
                    $interval = '1 DAY';
                    break;
                case 'week':
                    $interval = '7 DAY';
                    break;
                case 'month':
                    $interval = '30 DAY';
                    break;
                default:
                    $interval = '1 DAY';
            }
            
            // Get total activities
            $stmt = $pdo->prepare("
                SELECT COUNT(*) FROM activity_logs
                WHERE created_at > DATE_SUB(NOW(), INTERVAL $interval)
            ");
            $stmt->execute();
            $stats['total'] = $stmt->fetchColumn();
            
            // Get breakdown by user type
            $stmt = $pdo->prepare("
                SELECT user_type, COUNT(*) as count
                FROM activity_logs
                WHERE created_at > DATE_SUB(NOW(), INTERVAL $interval)
                GROUP BY user_type
                ORDER BY count DESC
            ");
            $stmt->execute();
            $stats['by_user_type'] = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
            
            // Get breakdown by action
            $stmt = $pdo->prepare("
                SELECT action, COUNT(*) as count
                FROM activity_logs
                WHERE created_at > DATE_SUB(NOW(), INTERVAL $interval)
                GROUP BY action
                ORDER BY count DESC
                LIMIT 10
            ");
            $stmt->execute();
            $stats['by_action'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            // Get hourly breakdown for today
            $stmt = $pdo->prepare("
                SELECT HOUR(created_at) as hour, COUNT(*) as count
                FROM activity_logs
                WHERE DATE(created_at) = CURDATE()
                GROUP BY HOUR(created_at)
                ORDER BY hour
            ");
            $stmt->execute();
            $stats['hourly_breakdown'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            // Get most active users
            $stmt = $pdo->prepare("
                SELECT al.user_id, u.first_name, u.last_name, u.avatar, u.user_type, COUNT(*) as activity_count
                FROM activity_logs al
                JOIN users u ON al.user_id = u.id
                WHERE al.created_at > DATE_SUB(NOW(), INTERVAL $interval)
                GROUP BY al.user_id
                ORDER BY activity_count DESC
                LIMIT 10
            ");
            $stmt->execute();
            $stats['recent_users'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
        } catch (PDOException $e) {
            error_log("Error getting activity stats: " . $e->getMessage());
        }
        
        return $stats;
    }

    /**
     * Clean old activity logs
     * 
     * @param int $days_old Days to keep (default: 90)
     * @return int Number of deleted records
     */
    function cleanOldActivities($days_old = 90) {
        global $pdo;
        
        try {
            $stmt = $pdo->prepare("
                DELETE FROM activity_logs
                WHERE created_at < DATE_SUB(NOW(), INTERVAL ? DAY)
            ");
            $stmt->execute([$days_old]);
            return $stmt->rowCount();
            
        } catch (PDOException $e) {
            error_log("Error cleaning activities: " . $e->getMessage());
            return 0;
        }
    }

    /**
     * Get activity feed for dashboard
     * 
     * @param int $limit Number of activities
     * @return array Formatted activities for display
     */
    function getActivityFeed($limit = 20) {
        global $pdo;
        
        $feed = [];
        
        try {
            $stmt = $pdo->prepare("
                SELECT al.*, 
                       u.first_name, 
                       u.last_name, 
                       u.avatar,
                       u.user_type as user_type_from_users
                FROM activity_logs al
                LEFT JOIN users u ON al.user_id = u.id
                ORDER BY al.created_at DESC
                LIMIT ?
            ");
            $stmt->execute([$limit]);
            $activities = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            foreach ($activities as $activity) {
                $feed[] = [
                    'id' => $activity['id'],
                    'user_id' => $activity['user_id'],
                    'user_name' => ($activity['first_name'] ?? '') . ' ' . ($activity['last_name'] ?? ''),
                    'user_type' => $activity['user_type'] ?? $activity['user_type_from_users'],
                    'avatar' => $activity['avatar'],
                    'action' => $activity['action'],
                    'description' => $activity['description'],
                    'time_ago' => function_exists('timeAgo') ? timeAgo($activity['created_at']) : date('M d, Y', strtotime($activity['created_at'])),
                    'created_at' => $activity['created_at'],
                    'icon' => getActivityIcon($activity['action']),
                    'color' => getActivityColor($activity['action'])
                ];
            }
            
        } catch (PDOException $e) {
            error_log("Error getting activity feed: " . $e->getMessage());
        }
        
        return $feed;
    }

    /**
     * Get icon for activity type
     * 
     * @param string $action Activity action
     * @return string Font Awesome icon class
     */
    function getActivityIcon($action) {
        $icons = [
            'post_job' => 'fas fa-briefcase',
            'create_booking' => 'fas fa-calendar-plus',
            'accept_booking' => 'fas fa-check-circle',
            'reject_booking' => 'fas fa-times-circle',
            'start_booking' => 'fas fa-play',
            'complete_booking' => 'fas fa-check-double',
            'cancel_booking' => 'fas fa-ban',
            'upload_avatar' => 'fas fa-camera',
            'update_profile' => 'fas fa-user-edit',
            'change_password' => 'fas fa-key',
            'add_favorite' => 'fas fa-heart',
            'remove_favorite' => 'fas fa-heart-broken',
            'post_review' => 'fas fa-star',
            'login' => 'fas fa-sign-in-alt',
            'logout' => 'fas fa-sign-out-alt',
            'targeted_job' => 'fas fa-bullseye',
            'public_job' => 'fas fa-globe',
            'job_offer' => 'fas fa-envelope',
            'payment' => 'fas fa-credit-card',
            'apply_job' => 'fas fa-paper-plane',
            'job_application' => 'fas fa-file-alt',
            'job_assigned' => 'fas fa-user-check',
            'job_started' => 'fas fa-play',
            'job_completed' => 'fas fa-check-double',
            'job_cancelled' => 'fas fa-times-circle'
        ];
        
        return $icons[$action] ?? 'fas fa-circle';
    }

    /**
     * Get color for activity type
     * 
     * @param string $action Activity action
     * @return string Color class or hex code
     */
    function getActivityColor($action) {
        $colors = [
            'post_job' => '#4299e1',
            'create_booking' => '#48bb78',
            'accept_booking' => '#48bb78',
            'reject_booking' => '#f56565',
            'start_booking' => '#ed8936',
            'complete_booking' => '#48bb78',
            'cancel_booking' => '#f56565',
            'upload_avatar' => '#9f7aea',
            'update_profile' => '#667eea',
            'change_password' => '#f56565',
            'add_favorite' => '#f687b3',
            'remove_favorite' => '#718096',
            'post_review' => '#f6ad55',
            'login' => '#48bb78',
            'logout' => '#718096',
            'targeted_job' => '#ed8936',
            'public_job' => '#4299e1',
            'job_offer' => '#9f7aea',
            'payment' => '#48bb78',
            'apply_job' => '#9f7aea',
            'job_application' => '#9f7aea',
            'job_assigned' => '#48bb78',
            'job_started' => '#4299e1',
            'job_completed' => '#48bb78',
            'job_cancelled' => '#f56565'
        ];
        
        return $colors[$action] ?? '#718096';
    }

    /**
     * Create activity_logs table if it doesn't exist
     */
    function createActivityLogsTable() {
        global $pdo;
        
        $sql = "
            CREATE TABLE IF NOT EXISTS `activity_logs` (
                `id` int(11) NOT NULL AUTO_INCREMENT,
                `user_id` int(11) NOT NULL,
                `user_type` enum('homeowner','handyman','admin') NOT NULL,
                `action` varchar(100) NOT NULL,
                `description` text,
                `reference_id` int(11) DEFAULT NULL,
                `reference_type` varchar(50) DEFAULT NULL,
                `details` text,
                `ip_address` varchar(45) DEFAULT NULL,
                `user_agent` text,
                `created_at` datetime NOT NULL,
                PRIMARY KEY (`id`),
                KEY `user_id` (`user_id`),
                KEY `action` (`action`),
                KEY `created_at` (`created_at`),
                KEY `user_type` (`user_type`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
        ";
        
        try {
            $pdo->exec($sql);
            return true;
        } catch (PDOException $e) {
            error_log("Error creating activity_logs table: " . $e->getMessage());
            return false;
        }
    }
}
?>