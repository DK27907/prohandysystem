<?php
/**
 * BOOKING FUNCTIONS
 * Core functions for booking management with real-time notification support
 */

if (!function_exists('createBooking')) {
    /**
     * Create a new booking request with real-time notifications
     * 
     * @param array $data Booking data
     * @return array Result with success/error message and booking ID
     */
    function createBooking($data) {
        global $pdo;
        
        try {
            $pdo->beginTransaction();
            
            // Check if handyman is available at that time (basic check)
            $stmt = $pdo->prepare("
                SELECT id FROM bookings 
                WHERE handyman_id = ? 
                AND scheduled_date = ? 
                AND scheduled_time = ? 
                AND status IN ('pending', 'accepted', 'in_progress')
            ");
            $stmt->execute([$data['handyman_id'], $data['scheduled_date'], $data['scheduled_time']]);
            
            if ($stmt->fetch()) {
                $pdo->rollBack();
                return ['success' => false, 'message' => 'Handyman is already booked at that time'];
            }
            
            // If job_id is provided, update job status
            if (!empty($data['job_id'])) {
                $stmt = $pdo->prepare("
                    UPDATE jobs 
                    SET status = 'pending' 
                    WHERE id = ? AND homeowner_id = ? AND status = 'open'
                ");
                $stmt->execute([$data['job_id'], $data['homeowner_id']]);
            }
            
            // Insert booking - MATCHING YOUR TABLE STRUCTURE
            $stmt = $pdo->prepare("
                INSERT INTO bookings 
                (handyman_id, homeowner_id, job_id, description, scheduled_date, scheduled_time, 
                 duration_hours, proposed_rate, location, notes, status, payment_status, created_at)
                VALUES 
                (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending', 'pending', NOW())
            ");
            
            $stmt->execute([
                $data['handyman_id'],
                $data['homeowner_id'],
                $data['job_id'] ?? null,
                $data['description'],
                $data['scheduled_date'],
                $data['scheduled_time'],
                $data['duration_hours'],
                $data['proposed_rate'] ?? null,
                $data['location'] ?? '',
                $data['notes'] ?? ''
            ]);
            
            $booking_id = $pdo->lastInsertId();
            
            // Get homeowner name for notification
            $stmt = $pdo->prepare("SELECT first_name, last_name FROM users WHERE id = ?");
            $stmt->execute([$data['homeowner_id']]);
            $homeowner = $stmt->fetch(PDO::FETCH_ASSOC);
            $homeowner_name = $homeowner['first_name'] . ' ' . $homeowner['last_name'];
            
            // Create detailed notification for handyman if notifications table exists
            $table_check = $pdo->query("SHOW TABLES LIKE 'notifications'");
            if ($table_check->rowCount() > 0 && function_exists('createNotification')) {
                createNotification(
                    $data['handyman_id'],
                    'new_booking',
                    'New Booking Request',
                    $homeowner_name . ' has sent you a booking request for ' . date('M d, Y', strtotime($data['scheduled_date'])) . ' at ' . date('h:i A', strtotime($data['scheduled_time'])),
                    'homeowner',
                    $data['homeowner_id'],
                    $booking_id,
                    '/handyman_platform/dashboard/handyman/bookings.php'
                );
            }
            
            // Log the activity for real-time tracking if activity_logs table exists
            $table_check = $pdo->query("SHOW TABLES LIKE 'activity_logs'");
            if ($table_check->rowCount() > 0 && function_exists('logActivity')) {
                logActivity($data['homeowner_id'], 'create_booking', json_encode(['booking_id' => $booking_id, 'handyman_id' => $data['handyman_id']]));
            }
            
            $pdo->commit();
            
            return [
                'success' => true, 
                'message' => 'Booking request sent successfully',
                'booking_id' => $booking_id
            ];
            
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log("Error creating booking: " . $e->getMessage() . " - Data: " . json_encode($data));
            return ['success' => false, 'message' => 'Database error occurred: ' . $e->getMessage()];
        }
    }
}

if (!function_exists('getBookingById')) {
    /**
     * Get booking by ID
     * 
     * @param int $booking_id Booking ID
     * @return array|false Booking data or false if not found
     */
    function getBookingById($booking_id) {
        global $pdo;
        
        try {
            $stmt = $pdo->prepare("SELECT * FROM bookings WHERE id = ?");
            $stmt->execute([$booking_id]);
            return $stmt->fetch(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log("Error getting booking by ID: " . $e->getMessage());
            return false;
        }
    }
}

if (!function_exists('hasUserRatedBooking')) {
    /**
     * Check if user has already rated a booking
     * 
     * @param int $booking_id Booking ID
     * @param int $user_id User ID
     * @return bool True if already rated
     */
    function hasUserRatedBooking($booking_id, $user_id) {
        global $pdo;
        
        try {
            // Check if handyman_ratings table exists
            $table_check = $pdo->query("SHOW TABLES LIKE 'handyman_ratings'");
            if ($table_check->rowCount() == 0) {
                return false;
            }
            
            $stmt = $pdo->prepare("
                SELECT COUNT(*) FROM handyman_ratings 
                WHERE booking_id = ? AND homeowner_id = ?
            ");
            $stmt->execute([$booking_id, $user_id]);
            return $stmt->fetchColumn() > 0;
        } catch (PDOException $e) {
            error_log("Error checking if user rated booking: " . $e->getMessage());
            return false;
        }
    }
}

if (!function_exists('addHandymanRating')) {
    /**
     * Add rating for handyman
     * 
     * @param int $booking_id Booking ID
     * @param int $user_id User ID (homeowner)
     * @param int $rating Rating value (1-5)
     * @param string $review Review text
     * @return bool Success status
     */
    function addHandymanRating($booking_id, $user_id, $rating, $review) {
        global $pdo;
        
        try {
            // Validate rating
            if ($rating < 1 || $rating > 5) {
                return false;
            }
            
            // Check if handyman_ratings table exists
            $table_check = $pdo->query("SHOW TABLES LIKE 'handyman_ratings'");
            if ($table_check->rowCount() == 0) {
                error_log("handyman_ratings table does not exist");
                return false;
            }
            
            $pdo->beginTransaction();
            
            // Get booking details
            $stmt = $pdo->prepare("
                SELECT handyman_id, homeowner_id 
                FROM bookings 
                WHERE id = ? AND homeowner_id = ?
            ");
            $stmt->execute([$booking_id, $user_id]);
            $booking = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if (!$booking) {
                $pdo->rollBack();
                return false;
            }
            
            // Check if already rated
            if (hasUserRatedBooking($booking_id, $user_id)) {
                $pdo->rollBack();
                return false;
            }
            
            // Insert rating
            $stmt = $pdo->prepare("
                INSERT INTO handyman_ratings 
                (handyman_id, homeowner_id, booking_id, rating, review, created_at)
                VALUES (?, ?, ?, ?, ?, NOW())
            ");
            
            $result = $stmt->execute([
                $booking['handyman_id'],
                $user_id,
                $booking_id,
                $rating,
                $review
            ]);
            
            if ($result) {
                // Update handyman's average rating
                $stmt = $pdo->prepare("
                    UPDATE handyman_profiles 
                    SET rating_avg = (
                        SELECT AVG(rating) 
                        FROM handyman_ratings 
                        WHERE handyman_id = ?
                    ),
                    total_ratings = (
                        SELECT COUNT(*) 
                        FROM handyman_ratings 
                        WHERE handyman_id = ?
                    )
                    WHERE user_id = ?
                ");
                $stmt->execute([
                    $booking['handyman_id'],
                    $booking['handyman_id'],
                    $booking['handyman_id']
                ]);
                
                // Create notification for handyman
                if (function_exists('createNotification')) {
                    createNotification(
                        $booking['handyman_id'],
                        'new_review',
                        'New Review Received',
                        'You have received a ' . $rating . '-star review.',
                        'homeowner',
                        $user_id,
                        $booking_id,
                        '/handyman_platform/dashboard/handyman/reviews.php'
                    );
                }
            }
            
            $pdo->commit();
            return $result;
            
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log("Error adding handyman rating: " . $e->getMessage());
            return false;
        }
    }
}

if (!function_exists('cancelBooking')) {
    /**
     * Cancel a booking with proper notifications and refund handling
     * 
     * @param int $booking_id Booking ID
     * @param int $user_id User ID making the cancellation
     * @param string $reason Cancellation reason
     * @return bool Success status
     */
    function cancelBooking($booking_id, $user_id, $reason = '') {
        global $pdo;
        
        try {
            // First, check if the booking exists
            $stmt = $pdo->prepare("
                SELECT b.*, 
                       h.first_name as handyman_first, h.last_name as handyman_last,
                       ho.first_name as homeowner_first, ho.last_name as homeowner_last,
                       h.id as handyman_id,
                       ho.id as homeowner_id
                FROM bookings b
                JOIN users h ON b.handyman_id = h.id
                JOIN users ho ON b.homeowner_id = ho.id
                WHERE b.id = ?
            ");
            $stmt->execute([$booking_id]);
            $booking = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if (!$booking) {
                error_log("Booking not found: ID {$booking_id}");
                return false;
            }
            
            // Check if user is authorized to cancel
            if ($booking['handyman_id'] != $user_id && $booking['homeowner_id'] != $user_id) {
                error_log("User {$user_id} not authorized to cancel booking {$booking_id}");
                return false;
            }
            
            // Determine who is cancelling
            $canceller_type = ($booking['handyman_id'] == $user_id) ? 'handyman' : 'homeowner';
            
            // Check if booking can be cancelled
            $allowed_statuses = ['pending', 'accepted', 'in_progress'];
            if (!in_array($booking['status'], $allowed_statuses)) {
                error_log("Booking cannot be cancelled in status: {$booking['status']}");
                return false;
            }
            
            // Start transaction
            $pdo->beginTransaction();
            
            // Update booking status
            $stmt = $pdo->prepare("
                UPDATE bookings 
                SET status = 'cancelled', 
                    cancellation_reason = ?, 
                    cancelled_by = ?,
                    cancelled_at = NOW(),
                    updated_at = NOW()
                WHERE id = ?
            ");
            
            $result = $stmt->execute([$reason, $canceller_type, $booking_id]);
            
            if (!$result) {
                throw new Exception("Failed to update booking status");
            }
            
            // Update job status back to open if it was assigned
            if (!empty($booking['job_id'])) {
                $stmt = $pdo->prepare("
                    UPDATE jobs 
                    SET status = 'open', 
                        handyman_id = NULL, 
                        updated_at = NOW() 
                    WHERE id = ?
                ");
                $stmt->execute([$booking['job_id']]);
            }
            
            // If there's a payment in escrow, refund it
            if (!empty($booking['payment_id']) && isset($booking['payment_status']) && $booking['payment_status'] === 'held') {
                // Check if refundPayment function exists
                if (function_exists('refundPayment')) {
                    $refund_result = refundPayment($booking['payment_id'], 'Booking cancelled: ' . $reason);
                    if (!$refund_result['success']) {
                        // Log but don't throw - we still want to mark booking as cancelled
                        error_log("Refund failed for payment {$booking['payment_id']}: " . ($refund_result['message'] ?? 'Unknown error'));
                    }
                } else {
                    error_log("refundPayment function not found - payment not refunded automatically");
                }
            }
            
            // Determine who to notify
            $notify_user_id = ($canceller_type === 'handyman') ? $booking['homeowner_id'] : $booking['handyman_id'];
            
            // Create notification for the other party
            $table_check = $pdo->query("SHOW TABLES LIKE 'notifications'");
            if ($table_check->rowCount() > 0 && function_exists('createNotification')) {
                $canceller_name = ($canceller_type === 'handyman') ? 
                    $booking['handyman_first'] . ' ' . $booking['handyman_last'] : 
                    $booking['homeowner_first'] . ' ' . $booking['homeowner_last'];
                
                $message = ($canceller_type === 'handyman') ? 
                    "The handyman ({$canceller_name}) has cancelled the booking" : 
                    "The homeowner ({$canceller_name}) has cancelled the booking";
                
                if (!empty($reason)) {
                    $message .= " Reason: " . $reason;
                }
                
                createNotification(
                    $notify_user_id,
                    'booking_cancelled',
                    'Booking Cancelled',
                    $message,
                    $canceller_type,
                    $user_id,
                    $booking_id,
                    '/handyman_platform/dashboard/' . ($canceller_type === 'handyman' ? 'homeowner' : 'handyman') . '/bookings.php'
                );
            }
            
            // Log activity
            if (function_exists('logActivity')) {
                logActivity($user_id, 'cancel_booking', json_encode(['booking_id' => $booking_id, 'reason' => $reason]));
            }
            
            $pdo->commit();
            return true;
            
        } catch (Exception $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log("Error cancelling booking: " . $e->getMessage());
            return false;
        }
    }
}

if (!function_exists('updateBookingStatus')) {
    /**
     * Update booking status with real-time notifications
     * 
     * @param int $booking_id Booking ID
     * @param string $status New status
     * @param int $user_id User ID making the change (for verification)
     * @param string $user_type User type
     * @return bool Success status
     */
    function updateBookingStatus($booking_id, $status, $user_id, $user_type) {
        global $pdo;
        
        try {
            $pdo->beginTransaction();
            
            // Get booking details with user information
            $stmt = $pdo->prepare("
                SELECT b.*, 
                       h.first_name as handyman_first, h.last_name as handyman_last,
                       h.email as handyman_email,
                       ho.first_name as homeowner_first, ho.last_name as homeowner_last,
                       ho.email as homeowner_email,
                       hp.hourly_rate,
                       j.status as job_status,
                       j.title as job_title,
                       j.id as job_id
                FROM bookings b
                JOIN users h ON b.handyman_id = h.id
                JOIN users ho ON b.homeowner_id = ho.id
                LEFT JOIN handyman_profiles hp ON b.handyman_id = hp.user_id
                LEFT JOIN jobs j ON b.job_id = j.id
                WHERE b.id = ?
            ");
            $stmt->execute([$booking_id]);
            $booking = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if (!$booking) {
                $pdo->rollBack();
                return false;
            }
            
            // Verify permission
            if ($user_type === 'handyman' && $booking['handyman_id'] != $user_id) {
                $pdo->rollBack();
                return false;
            }
            if ($user_type === 'homeowner' && $booking['homeowner_id'] != $user_id) {
                $pdo->rollBack();
                return false;
            }
            
            // Don't allow updates to cancelled or completed bookings
            if (in_array($booking['status'], ['cancelled', 'completed']) && $status !== $booking['status']) {
                $pdo->rollBack();
                return false;
            }
            
            // Update booking status
            $stmt = $pdo->prepare("
                UPDATE bookings 
                SET status = ?, updated_at = NOW()
                WHERE id = ?
            ");
            $stmt->execute([$status, $booking_id]);
            
            // Handle special cases based on status
            if ($status === 'completed') {
                $stmt = $pdo->prepare("UPDATE bookings SET completed_at = NOW() WHERE id = ?");
                $stmt->execute([$booking_id]);
            }
            
            // Handle related updates and notifications based on status
            switch ($status) {
                case 'accepted':
                    // If booking is accepted, update job status if needed
                    if ($booking['job_id']) {
                        $stmt = $pdo->prepare("
                            UPDATE jobs 
                            SET status = 'assigned', 
                                handyman_id = ?, 
                                assigned_at = NOW(),
                                updated_at = NOW()
                            WHERE id = ? AND status = 'open'
                        ");
                        $stmt->execute([$booking['handyman_id'], $booking['job_id']]);
                    }
                    
                    // Notify homeowner
                    if (function_exists('createNotification')) {
                        createNotification(
                            $booking['homeowner_id'],
                            'booking_accepted',
                            'Booking Accepted',
                            $booking['handyman_first'] . ' ' . $booking['handyman_last'] . ' has accepted your booking request for ' . ($booking['job_title'] ?? 'the service'),
                            'handyman',
                            $booking['handyman_id'],
                            $booking_id,
                            '/handyman_platform/dashboard/homeowner/bookings.php'
                        );
                    }
                    break;
                    
                case 'rejected':
                    // Update job back to open
                    if ($booking['job_id']) {
                        $stmt = $pdo->prepare("
                            UPDATE jobs 
                            SET status = 'open', 
                                handyman_id = NULL,
                                updated_at = NOW()
                            WHERE id = ?
                        ");
                        $stmt->execute([$booking['job_id']]);
                    }
                    
                    // Notify homeowner
                    if (function_exists('createNotification')) {
                        createNotification(
                            $booking['homeowner_id'],
                            'booking_rejected',
                            'Booking Rejected',
                            $booking['handyman_first'] . ' ' . $booking['handyman_last'] . ' has declined your booking request',
                            'handyman',
                            $booking['handyman_id'],
                            $booking_id,
                            '/handyman_platform/dashboard/homeowner/bookings.php'
                        );
                    }
                    break;
                    
                case 'in_progress':
                    // Update job to in progress
                    if ($booking['job_id']) {
                        $stmt = $pdo->prepare("
                            UPDATE jobs 
                            SET status = 'in_progress', 
                                started_at = NOW(),
                                updated_at = NOW()
                            WHERE id = ?
                        ");
                        $stmt->execute([$booking['job_id']]);
                    }
                    
                    // Notify homeowner
                    if (function_exists('createNotification')) {
                        createNotification(
                            $booking['homeowner_id'],
                            'booking_started',
                            'Job Started',
                            $booking['handyman_first'] . ' ' . $booking['handyman_last'] . ' has started working on your job',
                            'handyman',
                            $booking['handyman_id'],
                            $booking_id,
                            '/handyman_platform/dashboard/homeowner/bookings.php'
                        );
                    }
                    break;
                    
                case 'completed':
                    // Update job to completed
                    if ($booking['job_id']) {
                        $stmt = $pdo->prepare("
                            UPDATE jobs 
                            SET status = 'completed', 
                                completed_at = NOW(),
                                updated_at = NOW()
                            WHERE id = ?
                        ");
                        $stmt->execute([$booking['job_id']]);
                        
                        // Update handyman's completed jobs count
                        if (function_exists('updateHandymanStats')) {
                            updateHandymanStats($booking['handyman_id'], $booking['duration_hours'] ?? 0);
                        }
                    }
                    
                    // Notify homeowner
                    if (function_exists('createNotification')) {
                        createNotification(
                            $booking['homeowner_id'],
                            'booking_completed',
                            'Job Completed',
                            $booking['handyman_first'] . ' ' . $booking['handyman_last'] . ' has marked the job as completed. Please rate your experience.',
                            'handyman',
                            $booking['handyman_id'],
                            $booking_id,
                            '/handyman_platform/dashboard/homeowner/bookings.php'
                        );
                    }
                    
                    // Notify handyman
                    if (function_exists('createNotification')) {
                        createNotification(
                            $booking['handyman_id'],
                            'booking_completed',
                            'Job Completed',
                            'You have successfully completed this job. The homeowner has been notified.',
                            'system',
                            null,
                            $booking_id,
                            '/handyman_platform/dashboard/handyman/bookings.php'
                        );
                    }
                    break;
            }
            
            // Log the activity
            if (function_exists('logActivity')) {
                logActivity(
                    $user_id,
                    'update_booking_status',
                    json_encode(['booking_id' => $booking_id, 'old_status' => $booking['status'], 'new_status' => $status])
                );
            }
            
            $pdo->commit();
            return true;
            
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log("Error updating booking status: " . $e->getMessage());
            return false;
        }
    }
}

if (!function_exists('logActivity')) {
    /**
     * Log user activity
     * 
     * @param int $user_id User ID
     * @param string $action Action performed
     * @param string $details Additional details
     * @return bool Success status
     */
    function logActivity($user_id, $action, $details = null) {
        global $pdo;
        
        try {
            // Check if activity_logs table exists
            $table_check = $pdo->query("SHOW TABLES LIKE 'activity_logs'");
            if ($table_check->rowCount() == 0) {
                return false;
            }
            
            $stmt = $pdo->prepare("
                INSERT INTO activity_logs 
                (user_id, action, details, ip_address, created_at)
                VALUES (?, ?, ?, ?, NOW())
            ");
            
            $ip_address = $_SERVER['REMOTE_ADDR'] ?? null;
            
            return $stmt->execute([$user_id, $action, $details, $ip_address]);
            
        } catch (PDOException $e) {
            error_log("Error logging activity: " . $e->getMessage());
            return false;
        }
    }
}

if (!function_exists('getBookingDetails')) {
    /**
     * Get detailed booking information with all related data
     * 
     * @param int $booking_id Booking ID
     * @return array|false Booking details or false if not found
     */
    function getBookingDetails($booking_id) {
        global $pdo;
        
        try {
            $stmt = $pdo->prepare("
                SELECT 
                    b.*,
                    h.id as handyman_id,
                    h.first_name as handyman_first_name,
                    h.last_name as handyman_last_name,
                    h.avatar as handyman_avatar,
                    h.phone as handyman_phone,
                    h.email as handyman_email,
                    hp.business_name,
                    hp.hourly_rate,
                    hp.rating_avg,
                    hp.total_ratings,
                    hp.jobs_completed,
                    ho.id as homeowner_id,
                    ho.first_name as homeowner_first_name,
                    ho.last_name as homeowner_last_name,
                    ho.avatar as homeowner_avatar,
                    ho.phone as homeowner_phone,
                    j.id as job_id,
                    j.title as job_title,
                    j.description as job_description,
                    j.budget as job_budget,
                    j.location as job_location,
                    j.category_id as job_category,
                    c.name as category_name
                FROM bookings b
                JOIN users h ON b.handyman_id = h.id
                LEFT JOIN handyman_profiles hp ON b.handyman_id = hp.user_id
                JOIN users ho ON b.homeowner_id = ho.id
                LEFT JOIN jobs j ON b.job_id = j.id
                LEFT JOIN categories c ON j.category_id = c.id
                WHERE b.id = ?
            ");
            $stmt->execute([$booking_id]);
            return $stmt->fetch(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log("Error getting booking details: " . $e->getMessage());
            return false;
        }
    }
}

if (!function_exists('getUserBookings')) {
    /**
     * Get bookings for a user with pagination and filters
     * 
     * @param int $user_id User ID
     * @param string $user_type User type ('homeowner' or 'handyman')
     * @param string $status Filter by status (optional)
     * @param int $limit Number of bookings to return (optional)
     * @param int $offset Offset for pagination (optional)
     * @return array Bookings with pagination info
     */
    function getUserBookings($user_id, $user_type, $status = null, $limit = null, $offset = 0) {
        global $pdo;
        
        try {
            // Get total count for pagination
            $count_sql = "
                SELECT COUNT(*) as total 
                FROM bookings b
                WHERE " . ($user_type === 'homeowner' ? 'b.homeowner_id = ?' : 'b.handyman_id = ?');
            
            $count_params = [$user_id];
            
            if ($status) {
                $count_sql .= " AND b.status = ?";
                $count_params[] = $status;
            }
            
            $stmt = $pdo->prepare($count_sql);
            $stmt->execute($count_params);
            $total = $stmt->fetch(PDO::FETCH_ASSOC)['total'];
            
            // Get bookings
            $sql = "
                SELECT 
                    b.*,
                    h.id as handyman_id,
                    h.first_name as handyman_first_name,
                    h.last_name as handyman_last_name,
                    h.avatar as handyman_avatar,
                    h.email as handyman_email,
                    h.phone as handyman_phone,
                    hp.business_name,
                    hp.rating_avg,
                    ho.id as homeowner_id,
                    ho.first_name as homeowner_first_name,
                    ho.last_name as homeowner_last_name,
                    ho.avatar as homeowner_avatar,
                    j.title as job_title,
                    j.budget as job_budget,
                    j.location as job_location
                FROM bookings b
                JOIN users h ON b.handyman_id = h.id
                LEFT JOIN handyman_profiles hp ON b.handyman_id = hp.user_id
                JOIN users ho ON b.homeowner_id = ho.id
                LEFT JOIN jobs j ON b.job_id = j.id
                WHERE " . ($user_type === 'homeowner' ? 'b.homeowner_id = ?' : 'b.handyman_id = ?');
            
            $params = [$user_id];
            
            if ($status) {
                $sql .= " AND b.status = ?";
                $params[] = $status;
            }
            
            $sql .= " ORDER BY b.created_at DESC";
            
            if ($limit) {
                $sql .= " LIMIT ? OFFSET ?";
                $params[] = $limit;
                $params[] = $offset;
            }
            
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            $bookings = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            // Add unread notifications count if table exists
            $table_check = $pdo->query("SHOW TABLES LIKE 'notifications'");
            if ($table_check->rowCount() > 0) {
                foreach ($bookings as &$booking) {
                    $stmt2 = $pdo->prepare("
                        SELECT COUNT(*) FROM notifications 
                        WHERE reference_id = ? AND user_id = ? AND is_read = 0
                    ");
                    $stmt2->execute([$booking['id'], $user_id]);
                    $booking['unread_notifications'] = $stmt2->fetchColumn();
                }
            }
            
            return [
                'bookings' => $bookings,
                'total' => $total,
                'limit' => $limit,
                'offset' => $offset,
                'pages' => $limit ? ceil($total / $limit) : 1
            ];
            
        } catch (PDOException $e) {
            error_log("Error getting user bookings: " . $e->getMessage());
            return ['bookings' => [], 'total' => 0, 'pages' => 1];
        }
    }
}

if (!function_exists('checkAvailability')) {
    /**
     * Check if handyman is available at given time
     * 
     * @param int $handyman_id Handyman ID
     * @param string $date Date (Y-m-d)
     * @param string $time Time (H:i:s)
     * @param int $duration Duration in hours
     * @return array Availability status with details
     */
    function checkAvailability($handyman_id, $date, $time, $duration = 1) {
        global $pdo;
        
        $result = [
            'available' => false,
            'conflicting_bookings' => [],
            'availability_slots' => [],
            'message' => ''
        ];
        
        try {
            // Check existing bookings that might conflict
            $stmt = $pdo->prepare("
                SELECT b.*, 
                       TIME_FORMAT(b.scheduled_time, '%H:%i') as start_time,
                       ADDTIME(b.scheduled_time, SEC_TO_TIME(b.duration_hours * 3600)) as end_time
                FROM bookings b
                WHERE b.handyman_id = ? 
                AND b.scheduled_date = ? 
                AND b.status IN ('pending', 'accepted', 'in_progress')
                ORDER BY b.scheduled_time
            ");
            $stmt->execute([$handyman_id, $date]);
            $existing_bookings = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            // Calculate requested time range
            $request_start = strtotime($time);
            $request_end = $request_start + ($duration * 3600);
            
            foreach ($existing_bookings as $booking) {
                $booking_start = strtotime($booking['scheduled_time']);
                $booking_end = $booking_start + ($booking['duration_hours'] * 3600);
                
                // Check for overlap
                if ($request_start < $booking_end && $request_end > $booking_start) {
                    $result['conflicting_bookings'][] = $booking;
                }
            }
            
            if (!empty($result['conflicting_bookings'])) {
                $result['message'] = 'Handyman has conflicting bookings at this time';
                return $result;
            }
            
            // Check availability settings
            $day_of_week = date('w', strtotime($date));
            $stmt = $pdo->prepare("
                SELECT * FROM handyman_availability 
                WHERE handyman_id = ? 
                AND day_of_week = ? 
                AND is_available = 1
                ORDER BY start_time
            ");
            $stmt->execute([$handyman_id, $day_of_week]);
            $availability_slots = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            if (empty($availability_slots)) {
                $result['message'] = 'Handyman is not available on this day';
                return $result;
            }
            
            // Check if requested time falls within any availability slot
            $time_in_slot = false;
            foreach ($availability_slots as $slot) {
                $slot_start = strtotime($slot['start_time']);
                $slot_end = strtotime($slot['end_time']);
                
                if ($request_start >= $slot_start && $request_end <= $slot_end) {
                    $time_in_slot = true;
                    break;
                }
            }
            
            if (!$time_in_slot) {
                $result['message'] = 'Requested time is outside handyman\'s working hours';
                return $result;
            }
            
            $result['available'] = true;
            $result['availability_slots'] = $availability_slots;
            $result['message'] = 'Handyman is available at this time';
            
        } catch (PDOException $e) {
            error_log("Error checking availability: " . $e->getMessage());
            $result['message'] = 'Error checking availability';
        }
        
        return $result;
    }
}

if (!function_exists('getBookingStats')) {
    /**
     * Get detailed booking statistics for a user
     * 
     * @param int $user_id User ID
     * @param string $user_type User type
     * @return array Comprehensive statistics
     */
    function getBookingStats($user_id, $user_type) {
        global $pdo;
        
        $stats = [
            'total' => 0,
            'pending' => 0,
            'accepted' => 0,
            'in_progress' => 0,
            'completed' => 0,
            'cancelled' => 0,
            'rejected' => 0,
            'completion_rate' => 0,
            'total_hours' => 0,
            'average_response_time' => 0,
            'monthly_breakdown' => [],
            'recent_activity' => []
        ];
        
        try {
            $field = $user_type === 'homeowner' ? 'homeowner_id' : 'handyman_id';
            
            // Main statistics
            $stmt = $pdo->prepare("
                SELECT 
                    COUNT(*) as total,
                    SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending,
                    SUM(CASE WHEN status = 'accepted' THEN 1 ELSE 0 END) as accepted,
                    SUM(CASE WHEN status = 'in_progress' THEN 1 ELSE 0 END) as in_progress,
                    SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed,
                    SUM(CASE WHEN status = 'cancelled' THEN 1 ELSE 0 END) as cancelled,
                    SUM(CASE WHEN status = 'rejected' THEN 1 ELSE 0 END) as rejected,
                    SUM(duration_hours) as total_hours,
                    AVG(TIMESTAMPDIFF(HOUR, created_at, 
                        CASE WHEN status IN ('accepted', 'rejected') THEN updated_at END)) as avg_response_time
                FROM bookings
                WHERE $field = ?
            ");
            $stmt->execute([$user_id]);
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($result) {
                $stats = array_merge($stats, $result);
                $total_completed = $stats['completed'] + $stats['cancelled'] + $stats['rejected'];
                $stats['completion_rate'] = $total_completed > 0 
                    ? round(($stats['completed'] / $total_completed) * 100, 1) 
                    : 0;
            }
            
            // Monthly breakdown for current year
            $stmt = $pdo->prepare("
                SELECT 
                    MONTH(created_at) as month,
                    COUNT(*) as total,
                    SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed
                FROM bookings
                WHERE $field = ? AND YEAR(created_at) = YEAR(CURDATE())
                GROUP BY MONTH(created_at)
                ORDER BY month
            ");
            $stmt->execute([$user_id]);
            $stats['monthly_breakdown'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            // Recent activity
            $stmt = $pdo->prepare("
                SELECT 
                    b.id,
                    b.status,
                    b.created_at,
                    b.updated_at,
                    CASE WHEN ? = 'homeowner' 
                        THEN CONCAT(h.first_name, ' ', h.last_name)
                        ELSE CONCAT(ho.first_name, ' ', ho.last_name)
                    END as other_party,
                    j.title as job_title
                FROM bookings b
                JOIN users h ON b.handyman_id = h.id
                JOIN users ho ON b.homeowner_id = ho.id
                LEFT JOIN jobs j ON b.job_id = j.id
                WHERE b.$field = ?
                ORDER BY b.updated_at DESC
                LIMIT 10
            ");
            $stmt->execute([$user_type, $user_id]);
            $stats['recent_activity'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
        } catch (PDOException $e) {
            error_log("Error getting booking stats: " . $e->getMessage());
        }
        
        return $stats;
    }
}

if (!function_exists('getBookingTimeline')) {
    /**
     * Get timeline of events for a booking
     * 
     * @param int $booking_id Booking ID
     * @return array Timeline events
     */
    function getBookingTimeline($booking_id) {
        global $pdo;
        
        $timeline = [];
        
        try {
            // Get booking creation
            $stmt = $pdo->prepare("
                SELECT 'created' as event, created_at as timestamp,
                       'Booking Created' as title,
                       'Booking request was sent' as description
                FROM bookings WHERE id = ?
            ");
            $stmt->execute([$booking_id]);
            $created = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($created) {
                $timeline[] = $created;
            }
            
            // Get status changes from notifications if table exists
            $table_check = $pdo->query("SHOW TABLES LIKE 'notifications'");
            if ($table_check->rowCount() > 0) {
                $stmt = $pdo->prepare("
                    SELECT 
                        CASE type
                            WHEN 'booking_accepted' THEN 'accepted'
                            WHEN 'booking_rejected' THEN 'rejected'
                            WHEN 'booking_started' THEN 'in_progress'
                            WHEN 'booking_completed' THEN 'completed'
                            WHEN 'booking_cancelled' THEN 'cancelled'
                            ELSE type
                        END as event,
                        created_at as timestamp,
                        title,
                        message as description
                    FROM notifications 
                    WHERE reference_id = ? AND type LIKE 'booking_%'
                    ORDER BY created_at
                ");
                $stmt->execute([$booking_id]);
                $events = $stmt->fetchAll(PDO::FETCH_ASSOC);
                
                $timeline = array_merge($timeline, $events);
            }
            
            // Sort by timestamp
            usort($timeline, function($a, $b) {
                return strtotime($a['timestamp']) - strtotime($b['timestamp']);
            });
            
        } catch (PDOException $e) {
            error_log("Error getting booking timeline: " . $e->getMessage());
        }
        
        return $timeline;
    }
}

if (!function_exists('sendBookingReminders')) {
    /**
     * Send reminders for upcoming bookings
     * Called by cron job
     * 
     * @return int Number of reminders sent
     */
    function sendBookingReminders() {
        global $pdo;
        
        try {
            // Get bookings scheduled for tomorrow
            $stmt = $pdo->prepare("
                SELECT b.*, 
                       h.id as handyman_id, h.email as handyman_email, h.first_name as handyman_first,
                       ho.id as homeowner_id, ho.email as homeowner_email, ho.first_name as homeowner_first,
                       j.title as job_title
                FROM bookings b
                JOIN users h ON b.handyman_id = h.id
                JOIN users ho ON b.homeowner_id = ho.id
                LEFT JOIN jobs j ON b.job_id = j.id
                WHERE b.scheduled_date = DATE_ADD(CURDATE(), INTERVAL 1 DAY)
                AND b.status IN ('accepted', 'in_progress')
            ");
            $stmt->execute();
            $bookings = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            $count = 0;
            
            // Check if notifications table exists
            $table_check = $pdo->query("SHOW TABLES LIKE 'notifications'");
            if ($table_check->rowCount() == 0) {
                return 0;
            }
            
            foreach ($bookings as $booking) {
                // Create notification for handyman
                if (function_exists('createNotification')) {
                    $handyman_result = createNotification(
                        $booking['handyman_id'],
                        'reminder',
                        'Booking Reminder',
                        'You have a booking tomorrow at ' . date('h:i A', strtotime($booking['scheduled_time'])) . ' for ' . ($booking['job_title'] ?? 'the service'),
                        'system',
                        null,
                        $booking['id'],
                        '/handyman_platform/dashboard/handyman/bookings.php'
                    );
                    
                    // Create notification for homeowner
                    $homeowner_result = createNotification(
                        $booking['homeowner_id'],
                        'reminder',
                        'Booking Reminder',
                        'You have a booking tomorrow at ' . date('h:i A', strtotime($booking['scheduled_time'])) . ' with ' . $booking['handyman_first'] . ' ' . $booking['handyman_last'],
                        'system',
                        null,
                        $booking['id'],
                        '/handyman_platform/dashboard/homeowner/bookings.php'
                    );
                    
                    if ($handyman_result && $homeowner_result) {
                        $count += 2;
                    }
                }
            }
            
            return $count;
            
        } catch (PDOException $e) {
            error_log("Error sending booking reminders: " . $e->getMessage());
            return 0;
        }
    }
}

/**
 * Helper function to update handyman statistics
 * 
 * @param int $handyman_id Handyman ID
 * @param float $hours Hours worked
 * @return bool Success status
 */
if (!function_exists('updateHandymanStats')) {
    function updateHandymanStats($handyman_id, $hours = 0) {
        global $pdo;
        
        try {
            // Check if handyman_profiles table exists
            $table_check = $pdo->query("SHOW TABLES LIKE 'handyman_profiles'");
            if ($table_check->rowCount() == 0) {
                return false;
            }
            
            $stmt = $pdo->prepare("
                UPDATE handyman_profiles 
                SET jobs_completed = jobs_completed + 1,
                    total_earnings = total_earnings + ?
                WHERE user_id = ?
            ");
            
            return $stmt->execute([$hours * 50, $handyman_id]); // Assuming $50/hour rate
        } catch (PDOException $e) {
            error_log("Error updating handyman stats: " . $e->getMessage());
            return false;
        }
    }
}
?>