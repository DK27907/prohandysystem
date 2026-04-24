<?php
/**
 * NOTIFICATION FUNCTIONS
 * Core functions for notification system with real-time support
 */

if (!function_exists('createNotification')) {
    /**
     * Create a new notification with enhanced features
     * 
     * @param int $user_id User ID to notify
     * @param string $type Notification type (booking_accepted, new_message, job_application, job_assigned, etc.)
     * @param string $title Notification title
     * @param string $message Notification message
     * @param string $actor_type Type of user who triggered the notification (homeowner, handyman, system)
     * @param int $actor_id ID of the user who triggered the notification
     * @param int $reference_id Related entity ID (booking_id, message_id, job_id, etc.)
     * @param string $action_url URL to redirect when notification is clicked
     * @param array $metadata Additional data for the notification
     * @return int|false Notification ID or false on failure
     */
    function createNotification($user_id, $type, $title, $message, $actor_type = null, $actor_id = null, $reference_id = null, $action_url = null, $metadata = []) {
        global $pdo;
        
        try {
            // Begin transaction
            $pdo->beginTransaction();
            
            // Insert notification
            $stmt = $pdo->prepare("
                INSERT INTO notifications 
                (user_id, type, title, message, actor_type, actor_id, reference_id, action_url, metadata, created_at, is_read)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), 0)
            ");
            
            $metadata_json = !empty($metadata) ? json_encode($metadata) : null;
            
            $stmt->execute([
                $user_id, 
                $type, 
                $title, 
                $message, 
                $actor_type, 
                $actor_id, 
                $reference_id, 
                $action_url,
                $metadata_json
            ]);
            
            $notification_id = $pdo->lastInsertId();
            
            // Update user's unread count in session (if needed)
            updateUserUnreadCount($user_id);
            
            // Check if user has email notifications enabled
            $stmt = $pdo->prepare("
                SELECT us.email_notifications, us.notification_preferences, u.email, u.first_name 
                FROM user_settings us
                JOIN users u ON us.user_id = u.id
                WHERE us.user_id = ?
            ");
            $stmt->execute([$user_id]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);
            
            // Send email if enabled and this notification type is allowed
            if ($user && $user['email_notifications']) {
                $preferences = json_decode($user['notification_preferences'] ?? '{}', true);
                $should_send_email = true;
                
                // Check if user has disabled email for this notification type
                if (isset($preferences['email_' . $type]) && $preferences['email_' . $type] === false) {
                    $should_send_email = false;
                }
                
                if ($should_send_email) {
                    sendNotificationEmail(
                        $user['email'], 
                        $user['first_name'],
                        $title, 
                        $message, 
                        $type, 
                        $action_url
                    );
                }
            }
            
            // Log notification for analytics
            $stmt = $pdo->prepare("
                INSERT INTO notification_logs (notification_id, user_id, type, created_at)
                VALUES (?, ?, ?, NOW())
            ");
            $stmt->execute([$notification_id, $user_id, $type]);
            
            $pdo->commit();
            
            // Trigger real-time update if WebSocket server is available
            triggerRealtimeNotification($user_id, [
                'id' => $notification_id,
                'type' => $type,
                'title' => $title,
                'message' => $message,
                'actor_type' => $actor_type,
                'actor_id' => $actor_id,
                'reference_id' => $reference_id,
                'action_url' => $action_url,
                'metadata' => $metadata,
                'created_at' => date('Y-m-d H:i:s'),
                'is_read' => 0
            ]);
            
            return $notification_id;
            
        } catch (PDOException $e) {
            $pdo->rollBack();
            error_log("Error creating notification: " . $e->getMessage());
            return false;
        }
    }
}

if (!function_exists('triggerRealtimeNotification')) {
    /**
     * Trigger real-time notification via WebSocket
     * 
     * @param int $user_id User ID to notify
     * @param array $notification Notification data
     */
    function triggerRealtimeNotification($user_id, $notification) {
        // Check if WebSocket server is available
        $websocket_url = 'http://localhost:8080/notify';
        
        // For production, you might want to use Redis Pub/Sub or similar
        $data = [
            'user_id' => $user_id,
            'notification' => $notification,
            'timestamp' => time()
        ];
        
        // Try to send via WebSocket (non-blocking)
        $ch = curl_init($websocket_url);
        curl_setopt($ch, CURLOPT_POST, 1);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT_MS, 500); // Don't wait for response
        curl_setopt($ch, CURLOPT_FORBID_REUSE, true);
        curl_setopt($ch, CURLOPT_FRESH_CONNECT, true);
        
        curl_exec($ch);
        curl_close($ch);
    }
}

if (!function_exists('updateUserUnreadCount')) {
    /**
     * Update user's unread notification count in session/database
     * 
     * @param int $user_id User ID
     */
    function updateUserUnreadCount($user_id) {
        global $pdo;
        
        try {
            $count = getUnreadNotificationCount($user_id);
            
            // Store in user meta for quick access
            $stmt = $pdo->prepare("
                INSERT INTO user_meta (user_id, meta_key, meta_value, updated_at)
                VALUES (?, 'unread_notifications', ?, NOW())
                ON DUPLICATE KEY UPDATE meta_value = ?, updated_at = NOW()
            ");
            $stmt->execute([$user_id, $count, $count]);
            
            // Also update session if user is logged in
            if (isset($_SESSION['user_id']) && $_SESSION['user_id'] == $user_id) {
                $_SESSION['unread_notifications'] = $count;
            }
            
        } catch (PDOException $e) {
            error_log("Error updating unread count: " . $e->getMessage());
        }
    }
}

if (!function_exists('getUserNotifications')) {
    /**
     * Get notifications for a user with advanced filtering and pagination
     * 
     * @param int $user_id User ID
     * @param array $filters Filter options (type, is_read, date_range, etc.)
     * @param int $limit Number of notifications to fetch
     * @param int $offset Offset for pagination
     * @return array Notifications with pagination info
     */
    function getUserNotifications($user_id, $filters = [], $limit = 20, $offset = 0) {
        global $pdo;
        
        $result = [
            'notifications' => [],
            'total' => 0,
            'unread_count' => 0,
            'has_more' => false
        ];
        
        try {
            // Build query
            $sql = "SELECT * FROM notifications WHERE user_id = ?";
            $count_sql = "SELECT COUNT(*) FROM notifications WHERE user_id = ?";
            $params = [$user_id];
            $count_params = [$user_id];
            
            // Apply filters
            if (!empty($filters['type'])) {
                $sql .= " AND type = ?";
                $count_sql .= " AND type = ?";
                $params[] = $filters['type'];
                $count_params[] = $filters['type'];
            }
            
            if (isset($filters['is_read'])) {
                $sql .= " AND is_read = ?";
                $count_sql .= " AND is_read = ?";
                $params[] = $filters['is_read'] ? 1 : 0;
                $count_params[] = $filters['is_read'] ? 1 : 0;
            }
            
            if (!empty($filters['date_from'])) {
                $sql .= " AND created_at >= ?";
                $count_sql .= " AND created_at >= ?";
                $params[] = $filters['date_from'];
                $count_params[] = $filters['date_from'];
            }
            
            if (!empty($filters['date_to'])) {
                $sql .= " AND created_at <= ?";
                $count_sql .= " AND created_at <= ?";
                $params[] = $filters['date_to'];
                $count_params[] = $filters['date_to'];
            }
            
            if (!empty($filters['search'])) {
                $sql .= " AND (title LIKE ? OR message LIKE ?)";
                $count_sql .= " AND (title LIKE ? OR message LIKE ?)";
                $search_term = '%' . $filters['search'] . '%';
                $params[] = $search_term;
                $params[] = $search_term;
                $count_params[] = $search_term;
                $count_params[] = $search_term;
            }
            
            // Get total count
            $stmt = $pdo->prepare($count_sql);
            $stmt->execute($count_params);
            $result['total'] = $stmt->fetchColumn();
            
            // Get unread count
            $result['unread_count'] = getUnreadNotificationCount($user_id);
            
            // Get notifications with pagination
            $sql .= " ORDER BY created_at DESC LIMIT ? OFFSET ?";
            $params[] = $limit;
            $params[] = $offset;
            
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            
            $notifications = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            // Parse metadata JSON
            foreach ($notifications as &$notification) {
                if (!empty($notification['metadata'])) {
                    $notification['metadata'] = json_decode($notification['metadata'], true);
                }
                // Format time ago
                $notification['time_ago'] = timeAgo($notification['created_at']);
            }
            
            $result['notifications'] = $notifications;
            $result['has_more'] = ($offset + $limit) < $result['total'];
            
        } catch (PDOException $e) {
            error_log("Error getting notifications: " . $e->getMessage());
        }
        
        return $result;
    }
}

if (!function_exists('timeAgo')) {
    /**
     * Convert timestamp to time ago string
     * 
     * @param string $datetime MySQL datetime
     * @return string Time ago string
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
        } elseif ($diff < 604800) {
            $days = floor($diff / 86400);
            return $days . ' day' . ($days > 1 ? 's' : '') . ' ago';
        } elseif ($diff < 2592000) {
            $weeks = floor($diff / 604800);
            return $weeks . ' week' . ($weeks > 1 ? 's' : '') . ' ago';
        } elseif ($diff < 31536000) {
            $months = floor($diff / 2592000);
            return $months . ' month' . ($months > 1 ? 's' : '') . ' ago';
        } else {
            $years = floor($diff / 31536000);
            return $years . ' year' . ($years > 1 ? 's' : '') . ' ago';
        }
    }
}

if (!function_exists('markNotificationAsRead')) {
    /**
     * Mark a notification as read
     * 
     * @param int $notification_id Notification ID
     * @param int $user_id User ID (for verification)
     * @return bool Success status
     */
    function markNotificationAsRead($notification_id, $user_id) {
        global $pdo;
        
        try {
            $stmt = $pdo->prepare("
                UPDATE notifications 
                SET is_read = 1, read_at = NOW() 
                WHERE id = ? AND user_id = ?
            ");
            $stmt->execute([$notification_id, $user_id]);
            
            if ($stmt->rowCount() > 0) {
                updateUserUnreadCount($user_id);
                
                // Trigger real-time update
                triggerRealtimeNotification($user_id, [
                    'action' => 'mark_read',
                    'notification_id' => $notification_id
                ]);
                
                return true;
            }
            
            return false;
            
        } catch (PDOException $e) {
            error_log("Error marking notification as read: " . $e->getMessage());
            return false;
        }
    }
}

if (!function_exists('markMultipleNotificationsAsRead')) {
    /**
     * Mark multiple notifications as read
     * 
     * @param array $notification_ids Array of notification IDs
     * @param int $user_id User ID
     * @return int Number of notifications marked as read
     */
    function markMultipleNotificationsAsRead($notification_ids, $user_id) {
        global $pdo;
        
        try {
            if (empty($notification_ids)) {
                return 0;
            }
            
            $placeholders = implode(',', array_fill(0, count($notification_ids), '?'));
            $params = $notification_ids;
            $params[] = $user_id;
            
            $stmt = $pdo->prepare("
                UPDATE notifications 
                SET is_read = 1, read_at = NOW() 
                WHERE id IN ($placeholders) AND user_id = ? AND is_read = 0
            ");
            $stmt->execute($params);
            
            $affected = $stmt->rowCount();
            
            if ($affected > 0) {
                updateUserUnreadCount($user_id);
            }
            
            return $affected;
            
        } catch (PDOException $e) {
            error_log("Error marking multiple notifications as read: " . $e->getMessage());
            return 0;
        }
    }
}

if (!function_exists('markAllNotificationsAsRead')) {
    /**
     * Mark all notifications as read for a user
     * 
     * @param int $user_id User ID
     * @return int Number of notifications marked as read
     */
    function markAllNotificationsAsRead($user_id) {
        global $pdo;
        
        try {
            $stmt = $pdo->prepare("
                UPDATE notifications 
                SET is_read = 1, read_at = NOW() 
                WHERE user_id = ? AND is_read = 0
            ");
            $stmt->execute([$user_id]);
            
            $affected = $stmt->rowCount();
            
            if ($affected > 0) {
                updateUserUnreadCount($user_id);
                
                // Trigger real-time update
                triggerRealtimeNotification($user_id, [
                    'action' => 'mark_all_read',
                    'count' => $affected
                ]);
            }
            
            return $affected;
            
        } catch (PDOException $e) {
            error_log("Error marking all notifications as read: " . $e->getMessage());
            return 0;
        }
    }
}

if (!function_exists('deleteNotification')) {
    /**
     * Delete a notification
     * 
     * @param int $notification_id Notification ID
     * @param int $user_id User ID (for verification)
     * @return bool Success status
     */
    function deleteNotification($notification_id, $user_id) {
        global $pdo;
        
        try {
            $stmt = $pdo->prepare("DELETE FROM notifications WHERE id = ? AND user_id = ?");
            $stmt->execute([$notification_id, $user_id]);
            
            if ($stmt->rowCount() > 0) {
                updateUserUnreadCount($user_id);
                return true;
            }
            
            return false;
            
        } catch (PDOException $e) {
            error_log("Error deleting notification: " . $e->getMessage());
            return false;
        }
    }
}

if (!function_exists('deleteAllNotifications')) {
    /**
     * Delete all notifications for a user
     * 
     * @param int $user_id User ID
     * @param bool $keep_unread Keep unread notifications
     * @return int Number of deleted notifications
     */
    function deleteAllNotifications($user_id, $keep_unread = true) {
        global $pdo;
        
        try {
            $sql = "DELETE FROM notifications WHERE user_id = ?";
            $params = [$user_id];
            
            if ($keep_unread) {
                $sql .= " AND is_read = 1";
            }
            
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            
            $deleted = $stmt->rowCount();
            
            if (!$keep_unread) {
                updateUserUnreadCount($user_id);
            }
            
            return $deleted;
            
        } catch (PDOException $e) {
            error_log("Error deleting all notifications: " . $e->getMessage());
            return 0;
        }
    }
}

if (!function_exists('getUnreadNotificationCount')) {
    /**
     * Get unread notification count for a user
     * 
     * @param int $user_id User ID
     * @return int Unread count
     */
    function getUnreadNotificationCount($user_id) {
        global $pdo;
        
        try {
            // Check if we have cached value in user_meta
            $stmt = $pdo->prepare("
                SELECT meta_value FROM user_meta 
                WHERE user_id = ? AND meta_key = 'unread_notifications'
            ");
            $stmt->execute([$user_id]);
            $cached = $stmt->fetchColumn();
            
            if ($cached !== false) {
                return (int)$cached;
            }
            
            // Otherwise count directly
            $stmt = $pdo->prepare("
                SELECT COUNT(*) FROM notifications 
                WHERE user_id = ? AND is_read = 0
            ");
            $stmt->execute([$user_id]);
            
            return (int)$stmt->fetchColumn();
            
        } catch (PDOException $e) {
            error_log("Error getting unread count: " . $e->getMessage());
            return 0;
        }
    }
}

if (!function_exists('getNotificationById')) {
    /**
     * Get a single notification by ID
     * 
     * @param int $notification_id Notification ID
     * @param int $user_id User ID (optional)
     * @return array|false Notification data
     */
    function getNotificationById($notification_id, $user_id = null) {
        global $pdo;
        
        try {
            $sql = "SELECT * FROM notifications WHERE id = ?";
            $params = [$notification_id];
            
            if ($user_id) {
                $sql .= " AND user_id = ?";
                $params[] = $user_id;
            }
            
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            
            $notification = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($notification && !empty($notification['metadata'])) {
                $notification['metadata'] = json_decode($notification['metadata'], true);
            }
            
            return $notification ?: false;
            
        } catch (PDOException $e) {
            error_log("Error getting notification: " . $e->getMessage());
            return false;
        }
    }
}

if (!function_exists('sendNotificationEmail')) {
    /**
     * Send notification email with HTML template
     * 
     * @param string $email Recipient email
     * @param string $name Recipient name
     * @param string $subject Email subject
     * @param string $message Email message
     * @param string $type Notification type
     * @param string $action_url URL for call-to-action button
     * @return bool Success status
     */
    function sendNotificationEmail($email, $name, $subject, $message, $type = null, $action_url = null) {
        // In production, use PHPMailer or SwiftMailer
        // This is a simplified version with HTML template
        
        $headers = "MIME-Version: 1.0" . "\r\n";
        $headers .= "Content-type:text/html;charset=UTF-8" . "\r\n";
        $headers .= 'From: Handyman Platform <notifications@handymanplatform.com>' . "\r\n";
        $headers .= 'Reply-To: support@handymanplatform.com' . "\r\n";
        $headers .= 'X-Mailer: PHP/' . phpversion();
        
        // Get icon based on notification type
        $icon = 'bell';
        $color = '#667eea';
        
        switch ($type) {
            case 'booking_accepted':
                $icon = 'check-circle';
                $color = '#48bb78';
                break;
            case 'booking_rejected':
                $icon = 'times-circle';
                $color = '#f56565';
                break;
            case 'booking_completed':
                $icon = 'check-double';
                $color = '#48bb78';
                break;
            case 'booking_cancelled':
                $icon = 'ban';
                $color = '#f56565';
                break;
            case 'new_message':
                $icon = 'comment';
                $color = '#4299e1';
                break;
            case 'job_application':
                $icon = 'file-alt';
                $color = '#9f7aea';
                break;
            case 'job_assigned':
                $icon = 'user-check';
                $color = '#48bb78';
                break;
            case 'job_started':
                $icon = 'play';
                $color = '#4299e1';
                break;
            case 'job_completed':
                $icon = 'check-circle';
                $color = '#48bb78';
                break;
            case 'job_cancelled':
                $icon = 'times-circle';
                $color = '#f56565';
                break;
            case 'payment_received':
                $icon = 'wallet';
                $color = '#9f7aea';
                break;
            case 'reminder':
                $icon = 'clock';
                $color = '#ed8936';
                break;
            default:
                $icon = 'bell';
                $color = '#667eea';
        }
        
        $html_message = "
        <!DOCTYPE html>
        <html>
        <head>
            <meta charset='UTF-8'>
            <meta name='viewport' content='width=device-width, initial-scale=1.0'>
            <style>
                body { font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif; margin: 0; padding: 0; background-color: #f7fafc; }
                .container { max-width: 600px; margin: 20px auto; background: white; border-radius: 10px; overflow: hidden; box-shadow: 0 5px 15px rgba(0,0,0,0.1); }
                .header { background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; padding: 30px; text-align: center; }
                .header h1 { margin: 0; font-size: 24px; font-weight: 600; }
                .content { padding: 30px; }
                .icon-circle { width: 60px; height: 60px; background: $color; border-radius: 50%; display: flex; align-items: center; justify-content: center; margin: 0 auto 20px; }
                .icon-circle svg { width: 30px; height: 30px; fill: white; }
                .greeting { font-size: 18px; color: #2d3748; margin-bottom: 20px; }
                .message-box { background: #f7fafc; border-left: 4px solid $color; padding: 20px; margin: 20px 0; border-radius: 0 8px 8px 0; }
                .message-box p { margin: 0; color: #4a5568; line-height: 1.6; }
                .button { display: inline-block; background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; text-decoration: none; padding: 12px 30px; border-radius: 50px; font-weight: 600; margin-top: 20px; }
                .button:hover { opacity: 0.9; }
                .footer { text-align: center; padding: 20px; background: #f7fafc; color: #718096; font-size: 14px; border-top: 1px solid #e2e8f0; }
                .footer a { color: #667eea; text-decoration: none; }
                .unsubscribe { color: #a0aec0; font-size: 12px; margin-top: 10px; }
            </style>
        </head>
        <body>
            <div class='container'>
                <div class='header'>
                    <h1>Handyman Platform</h1>
                </div>
                <div class='content'>
                    <div class='icon-circle'>
                        <svg viewBox='0 0 24 24'>
                            <path d='M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm-2 15l-5-5 1.41-1.41L10 14.17l7.59-7.59L19 8l-9 9z'/>
                        </svg>
                    </div>
                    <div class='greeting'>Hello " . htmlspecialchars($name) . ",</div>
                    <div class='message-box'>
                        <p>" . nl2br(htmlspecialchars($message)) . "</p>
                    </div>";
        
        if ($action_url) {
            $html_message .= "
                    <div style='text-align: center;'>
                        <a href='" . htmlspecialchars($action_url) . "' class='button'>View Details</a>
                    </div>";
        }
        
        $html_message .= "
                </div>
                <div class='footer'>
                    <p>Handyman Platform - Your trusted service partner</p>
                    <p style='font-size: 12px;'>
                        <a href='#'>Notification Settings</a> | 
                        <a href='#'>Help Center</a>
                    </p>
                    <p class='unsubscribe'>
                        This email was sent to " . htmlspecialchars($email) . ".<br>
                        If you'd prefer not to receive these emails, you can 
                        <a href='#'>update your notification preferences</a>.
                    </p>
                </div>
            </div>
        </body>
        </html>
        ";
        
        return mail($email, $subject, $html_message, $headers);
    }
}

if (!function_exists('cleanOldNotifications')) {
    /**
     * Clean old notifications based on retention policy
     * 
     * @param int $days_old Days to keep (default: 30)
     * @param bool $delete_read_only Only delete read notifications
     * @return int Number of deleted notifications
     */
    function cleanOldNotifications($days_old = 30, $delete_read_only = true) {
        global $pdo;
        
        try {
            $sql = "DELETE FROM notifications WHERE created_at < DATE_SUB(NOW(), INTERVAL ? DAY)";
            $params = [$days_old];
            
            if ($delete_read_only) {
                $sql .= " AND is_read = 1";
            }
            
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            
            $deleted = $stmt->rowCount();
            
            // Clean up notification logs as well
            $stmt = $pdo->prepare("
                DELETE FROM notification_logs 
                WHERE created_at < DATE_SUB(NOW(), INTERVAL ? DAY)
            ");
            $stmt->execute([$days_old]);
            
            return $deleted;
            
        } catch (PDOException $e) {
            error_log("Error cleaning notifications: " . $e->getMessage());
            return 0;
        }
    }
}

if (!function_exists('getNotificationStats')) {
    /**
     * Get notification statistics for a user
     * 
     * @param int $user_id User ID
     * @param string $period Period (day, week, month)
     * @return array Statistics
     */
    function getNotificationStats($user_id, $period = 'week') {
        global $pdo;
        
        $stats = [
            'total' => 0,
            'unread' => 0,
            'by_type' => [],
            'daily_breakdown' => []
        ];
        
        try {
            // Get total and unread
            $stats['unread'] = getUnreadNotificationCount($user_id);
            
            // Set date range based on period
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
                    $interval = '7 DAY';
            }
            
            // Get total in period
            $stmt = $pdo->prepare("
                SELECT COUNT(*) FROM notifications 
                WHERE user_id = ? AND created_at > DATE_SUB(NOW(), INTERVAL $interval)
            ");
            $stmt->execute([$user_id]);
            $stats['total'] = $stmt->fetchColumn();
            
            // Get breakdown by type
            $stmt = $pdo->prepare("
                SELECT type, COUNT(*) as count 
                FROM notifications 
                WHERE user_id = ? AND created_at > DATE_SUB(NOW(), INTERVAL $interval)
                GROUP BY type
                ORDER BY count DESC
            ");
            $stmt->execute([$user_id]);
            $stats['by_type'] = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
            
            // Get daily breakdown
            $stmt = $pdo->prepare("
                SELECT DATE(created_at) as date, COUNT(*) as count 
                FROM notifications 
                WHERE user_id = ? AND created_at > DATE_SUB(NOW(), INTERVAL $interval)
                GROUP BY DATE(created_at)
                ORDER BY date DESC
            ");
            $stmt->execute([$user_id]);
            $stats['daily_breakdown'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
        } catch (PDOException $e) {
            error_log("Error getting notification stats: " . $e->getMessage());
        }
        
        return $stats;
    }
}

if (!function_exists('updateNotificationPreferences')) {
    /**
     * Update user's notification preferences
     * 
     * @param int $user_id User ID
     * @param array $preferences Notification preferences
     * @return bool Success status
     */
    function updateNotificationPreferences($user_id, $preferences) {
        global $pdo;
        
        try {
            $json_preferences = json_encode($preferences);
            
            $stmt = $pdo->prepare("
                INSERT INTO user_settings (user_id, notification_preferences, updated_at)
                VALUES (?, ?, NOW())
                ON DUPLICATE KEY UPDATE 
                notification_preferences = ?, updated_at = NOW()
            ");
            $stmt->execute([$user_id, $json_preferences, $json_preferences]);
            
            return true;
            
        } catch (PDOException $e) {
            error_log("Error updating notification preferences: " . $e->getMessage());
            return false;
        }
    }
}
?>