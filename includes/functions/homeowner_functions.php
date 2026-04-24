<?php
/**
 * HOMEOWNER FUNCTIONS
 * Core functions for homeowner operations
 * Version: 2.1.0 - Fully integrated with homeowner dashboard
 */

if (!function_exists('updateHomeownerPreferences')) {
    /**
     * Update or create homeowner preferences
     * 
     * @param int $user_id User ID
     * @param array $data Preference data
     * @return bool Success status
     */
    function updateHomeownerPreferences($user_id, $data) {
        global $pdo;
        
        try {
            // Check if preferences exist
            $stmt = $pdo->prepare("SELECT id FROM homeowner_preferences WHERE user_id = ?");
            $stmt->execute([$user_id]);
            $exists = $stmt->fetch();
            
            if ($exists) {
                // Update existing
                $sql = "UPDATE homeowner_preferences SET 
                        property_type = :property_type,
                        preferred_contact = :preferred_contact,
                        pet_owned = :pet_owned,
                        service_radius = :service_radius,
                        notify_email = :notify_email,
                        notify_sms = :notify_sms,
                        notify_push = :notify_push,
                        emergency_contact = :emergency_contact,
                        preferred_time = :preferred_time,
                        updated_at = NOW()
                        WHERE user_id = :user_id";
            } else {
                // Insert new
                $sql = "INSERT INTO homeowner_preferences 
                        (user_id, property_type, preferred_contact, pet_owned, service_radius, 
                         notify_email, notify_sms, notify_push, emergency_contact, preferred_time, created_at, updated_at)
                        VALUES 
                        (:user_id, :property_type, :preferred_contact, :pet_owned, :service_radius,
                         :notify_email, :notify_sms, :notify_push, :emergency_contact, :preferred_time, NOW(), NOW())";
            }
            
            $stmt = $pdo->prepare($sql);
            
            // Set default values
            $data = array_merge([
                'property_type' => 'house',
                'preferred_contact' => 'email',
                'pet_owned' => 0,
                'service_radius' => 25,
                'notify_email' => 1,
                'notify_sms' => 0,
                'notify_push' => 0,
                'emergency_contact' => '',
                'preferred_time' => 'anytime'
            ], $data);
            
            // Add user_id to data
            $data['user_id'] = $user_id;
            
            return $stmt->execute($data);
            
        } catch (PDOException $e) {
            error_log("Error updating homeowner preferences: " . $e->getMessage());
            return false;
        }
    }
}

if (!function_exists('getHomeownerPreferences')) {
    /**
     * Get homeowner preferences
     * 
     * @param int $user_id User ID
     * @return array|false Preferences array or false if not found
     */
    function getHomeownerPreferences($user_id) {
        global $pdo;
        
        try {
            $stmt = $pdo->prepare("SELECT * FROM homeowner_preferences WHERE user_id = ?");
            $stmt->execute([$user_id]);
            $preferences = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if (!$preferences) {
                // Return default preferences
                return [
                    'property_type' => 'house',
                    'preferred_contact' => 'email',
                    'pet_owned' => 0,
                    'service_radius' => 25,
                    'notify_email' => 1,
                    'notify_sms' => 0,
                    'notify_push' => 1,
                    'emergency_contact' => '',
                    'preferred_time' => 'anytime'
                ];
            }
            
            return $preferences;
            
        } catch (PDOException $e) {
            error_log("Error getting homeowner preferences: " . $e->getMessage());
            return false;
        }
    }
}

if (!function_exists('addToFavorites')) {
    /**
     * Add handyman to homeowner's favorites
     * 
     * @param int $homeowner_id Homeowner user ID
     * @param int $handyman_id Handyman user ID
     * @return array Result with success/error message
     */
    function addToFavorites($homeowner_id, $handyman_id) {
        global $pdo;
        
        try {
            // Check if already favorited
            $stmt = $pdo->prepare("SELECT id FROM favorite_handymen WHERE homeowner_id = ? AND handyman_id = ?");
            $stmt->execute([$homeowner_id, $handyman_id]);
            
            if ($stmt->fetch()) {
                return ['success' => false, 'message' => 'Handyman already in favorites'];
            }
            
            // Add to favorites
            $stmt = $pdo->prepare("INSERT INTO favorite_handymen (homeowner_id, handyman_id, created_at) VALUES (?, ?, NOW())");
            $stmt->execute([$homeowner_id, $handyman_id]);
            
            // Create notification for handyman
            $stmt = $pdo->prepare("
                INSERT INTO notifications (user_id, type, title, message, created_at) 
                SELECT ?, 'favorite', 'Added to Favorites', 
                       CONCAT('A homeowner added you to their favorites'), NOW()
            ");
            $stmt->execute([$handyman_id]);
            
            return ['success' => true, 'message' => 'Added to favorites'];
            
        } catch (PDOException $e) {
            error_log("Error adding to favorites: " . $e->getMessage());
            return ['success' => false, 'message' => 'Database error occurred'];
        }
    }
}

if (!function_exists('removeFromFavorites')) {
    /**
     * Remove handyman from homeowner's favorites
     * 
     * @param int $homeowner_id Homeowner user ID
     * @param int $handyman_id Handyman user ID
     * @return bool Success status
     */
    function removeFromFavorites($homeowner_id, $handyman_id) {
        global $pdo;
        
        try {
            $stmt = $pdo->prepare("DELETE FROM favorite_handymen WHERE homeowner_id = ? AND handyman_id = ?");
            return $stmt->execute([$homeowner_id, $handyman_id]);
        } catch (PDOException $e) {
            error_log("Error removing from favorites: " . $e->getMessage());
            return false;
        }
    }
}

if (!function_exists('getHomeownerFavorites')) {
    /**
     * Get homeowner's favorite handymen
     * 
     * @param int $user_id Homeowner user ID
     * @param int|null $limit Optional limit
     * @return array Favorite handymen
     */
    function getHomeownerFavorites($user_id, $limit = null) {
        global $pdo;
        
        try {
            $sql = "
                SELECT 
                    f.*, 
                    u.id as handyman_id,
                    u.first_name, 
                    u.last_name, 
                    u.avatar, 
                    u.location,
                    u.phone,
                    u.email,
                    hp.business_name,
                    hp.years_experience,
                    hp.hourly_rate,
                    hp.rating_avg,
                    hp.jobs_completed,
                    hp.verification_status,
                    (SELECT AVG(rating) FROM handyman_reviews WHERE handyman_id = f.handyman_id) as avg_rating,
                    (SELECT COUNT(*) FROM handyman_reviews WHERE handyman_id = f.handyman_id) as review_count,
                    (SELECT COUNT(*) FROM handyman_skills WHERE handyman_id = f.handyman_id) as skills_count,
                    (SELECT GROUP_CONCAT(s.name SEPARATOR ', ') 
                     FROM handyman_skills hs 
                     JOIN skills s ON hs.skill_id = s.id 
                     WHERE hs.handyman_id = f.handyman_id) as skills_list
                FROM favorite_handymen f
                JOIN users u ON f.handyman_id = u.id
                LEFT JOIN handyman_profiles hp ON f.handyman_id = hp.user_id
                WHERE f.homeowner_id = ?
                ORDER BY f.created_at DESC
            ";
            
            if ($limit) {
                $sql .= " LIMIT " . intval($limit);
            }
            
            $stmt = $pdo->prepare($sql);
            $stmt->execute([$user_id]);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
            
        } catch (PDOException $e) {
            error_log("Error getting homeowner favorites: " . $e->getMessage());
            return [];
        }
    }
}

if (!function_exists('getHomeownerStats')) {
    /**
     * Get comprehensive homeowner statistics
     * 
     * @param int $user_id Homeowner user ID
     * @return array Statistics
     */
    function getHomeownerStats($user_id) {
        global $pdo;
        
        $stats = [
            'total_jobs' => 0,
            'active_jobs' => 0,
            'completed_jobs' => 0,
            'cancelled_jobs' => 0,
            'total_spent' => 0,
            'avg_job_cost' => 0,
            'favorite_count' => 0,
            'total_bookings' => 0,
            'pending_bookings' => 0,
            'accepted_bookings' => 0,
            'reviews_given' => 0,
            'avg_rating_given' => 0
        ];
        
        try {
            // Job stats
            $stmt = $pdo->prepare("
                SELECT 
                    COUNT(*) as total_jobs,
                    SUM(CASE WHEN status IN ('pending', 'open', 'assigned') THEN 1 ELSE 0 END) as active_jobs,
                    SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed_jobs,
                    SUM(CASE WHEN status = 'cancelled' THEN 1 ELSE 0 END) as cancelled_jobs
                FROM jobs 
                WHERE homeowner_id = ?
            ");
            $stmt->execute([$user_id]);
            $job_stats = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($job_stats) {
                $stats['total_jobs'] = (int)$job_stats['total_jobs'];
                $stats['active_jobs'] = (int)$job_stats['active_jobs'];
                $stats['completed_jobs'] = (int)$job_stats['completed_jobs'];
                $stats['cancelled_jobs'] = (int)$job_stats['cancelled_jobs'];
            }
            
            // Payment stats
            $stmt = $pdo->prepare("
                SELECT 
                    COALESCE(SUM(amount), 0) as total_spent,
                    COALESCE(AVG(amount), 0) as avg_job_cost
                FROM payments 
                WHERE homeowner_id = ? AND status = 'completed'
            ");
            $stmt->execute([$user_id]);
            $payment_stats = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($payment_stats) {
                $stats['total_spent'] = (float)$payment_stats['total_spent'];
                $stats['avg_job_cost'] = (float)$payment_stats['avg_job_cost'];
            }
            
            // Favorite count
            $stmt = $pdo->prepare("SELECT COUNT(*) as count FROM favorite_handymen WHERE homeowner_id = ?");
            $stmt->execute([$user_id]);
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            $stats['favorite_count'] = (int)($result['count'] ?? 0);
            
            // Booking stats
            $stmt = $pdo->prepare("
                SELECT 
                    COUNT(*) as total_bookings,
                    SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending_bookings,
                    SUM(CASE WHEN status = 'accepted' THEN 1 ELSE 0 END) as accepted_bookings
                FROM bookings 
                WHERE homeowner_id = ?
            ");
            $stmt->execute([$user_id]);
            $booking_stats = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($booking_stats) {
                $stats['total_bookings'] = (int)$booking_stats['total_bookings'];
                $stats['pending_bookings'] = (int)$booking_stats['pending_bookings'];
                $stats['accepted_bookings'] = (int)$booking_stats['accepted_bookings'];
            }
            
            // Review stats
            $stmt = $pdo->prepare("
                SELECT 
                    COUNT(*) as reviews_given,
                    COALESCE(AVG(rating), 0) as avg_rating_given
                FROM handyman_reviews 
                WHERE homeowner_id = ?
            ");
            $stmt->execute([$user_id]);
            $review_stats = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($review_stats) {
                $stats['reviews_given'] = (int)$review_stats['reviews_given'];
                $stats['avg_rating_given'] = (float)$review_stats['avg_rating_given'];
            }
            
        } catch (PDOException $e) {
            error_log("Error getting homeowner stats: " . $e->getMessage());
        }
        
        return $stats;
    }
}

// REMOVED: getJobApplications function (now in job_functions.php)

if (!function_exists('acceptJobApplication')) {
    /**
     * Accept a job application/booking
     * 
     * @param int $booking_id Booking ID
     * @param int $homeowner_id Homeowner user ID (for verification)
     * @return bool Success status
     */
    function acceptJobApplication($booking_id, $homeowner_id) {
        global $pdo;
        
        try {
            $pdo->beginTransaction();
            
            // Verify booking belongs to homeowner and update status
            $stmt = $pdo->prepare("
                UPDATE bookings b
                JOIN jobs j ON b.job_id = j.id
                SET b.status = 'accepted',
                    b.updated_at = NOW()
                WHERE b.id = ? AND j.homeowner_id = ? AND b.status = 'pending'
            ");
            $stmt->execute([$booking_id, $homeowner_id]);
            
            if ($stmt->rowCount() === 0) {
                $pdo->rollBack();
                return false;
            }
            
            // Get job and handyman info for notification
            $stmt = $pdo->prepare("
                SELECT b.handyman_id, j.title, j.id as job_id
                FROM bookings b
                JOIN jobs j ON b.job_id = j.id
                WHERE b.id = ?
            ");
            $stmt->execute([$booking_id]);
            $info = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if (!$info) {
                $pdo->rollBack();
                return false;
            }
            
            // Reject other pending applications for this job
            $stmt = $pdo->prepare("
                UPDATE bookings 
                SET status = 'rejected',
                    updated_at = NOW()
                WHERE job_id = ? AND id != ? AND status = 'pending'
            ");
            $stmt->execute([$info['job_id'], $booking_id]);
            
            // Update job status
            $stmt = $pdo->prepare("
                UPDATE jobs 
                SET status = 'assigned',
                    handyman_id = ?,
                    updated_at = NOW()
                WHERE id = ?
            ");
            $stmt->execute([$info['handyman_id'], $info['job_id']]);
            
            // Create notification for handyman - FIXED VERSION
            $message = "Your booking for job \"" . $info['title'] . "\" has been accepted";
            $stmt = $pdo->prepare("
                INSERT INTO notifications (user_id, type, title, message, created_at)
                VALUES (?, 'booking_accepted', 'Booking Accepted', ?, NOW())
            ");
            $stmt->execute([$info['handyman_id'], $message]);
            
            $pdo->commit();
            return true;
            
        } catch (PDOException $e) {
            $pdo->rollBack();
            error_log("Error accepting job application: " . $e->getMessage());
            return false;
        }
    }
}

if (!function_exists('rejectJobApplication')) {
    /**
     * Reject a job application/booking
     * 
     * @param int $booking_id Booking ID
     * @param int $homeowner_id Homeowner user ID (for verification)
     * @return bool Success status
     */
    function rejectJobApplication($booking_id, $homeowner_id) {
        global $pdo;
        
        try {
            $stmt = $pdo->prepare("
                UPDATE bookings b
                JOIN jobs j ON b.job_id = j.id
                SET b.status = 'rejected',
                    b.updated_at = NOW()
                WHERE b.id = ? AND j.homeowner_id = ? AND b.status = 'pending'
            ");
            $stmt->execute([$booking_id, $homeowner_id]);
            
            return $stmt->rowCount() > 0;
            
        } catch (PDOException $e) {
            error_log("Error rejecting job application: " . $e->getMessage());
            return false;
        }
    }
}

if (!function_exists('cancelBooking')) {
    /**
     * Cancel a booking
     * 
     * @param int $booking_id Booking ID
     * @param int $homeowner_id Homeowner user ID (for verification)
     * @param string $reason Cancellation reason
     * @return bool Success status
     */
    function cancelBooking($booking_id, $homeowner_id, $reason = '') {
        global $pdo;
        
        try {
            $pdo->beginTransaction();
            
            // Update booking status
            $stmt = $pdo->prepare("
                UPDATE bookings 
                SET status = 'cancelled',
                    cancellation_reason = ?,
                    cancelled_by = 'homeowner',
                    cancelled_at = NOW(),
                    updated_at = NOW()
                WHERE id = ? AND homeowner_id = ? AND status IN ('pending', 'accepted')
            ");
            $stmt->execute([$reason, $booking_id, $homeowner_id]);
            
            if ($stmt->rowCount() === 0) {
                $pdo->rollBack();
                return false;
            }
            
            // Get job ID to potentially update job status
            $stmt = $pdo->prepare("SELECT job_id, handyman_id FROM bookings WHERE id = ?");
            $stmt->execute([$booking_id]);
            $booking = $stmt->fetch(PDO::FETCH_ASSOC);
            
            // If job was assigned to this handyman, update job status back to open
            if ($booking && !empty($booking['job_id'])) {
                $stmt = $pdo->prepare("
                    UPDATE jobs 
                    SET status = 'open',
                        handyman_id = NULL,
                        updated_at = NOW()
                    WHERE id = ? AND handyman_id = ?
                ");
                $stmt->execute([$booking['job_id'], $booking['handyman_id']]);
                
                // Notify handyman
                $stmt = $pdo->prepare("
                    INSERT INTO notifications (user_id, type, title, message, created_at)
                    VALUES (?, 'booking_cancelled', 'Booking Cancelled', 
                            'A homeowner has cancelled a booking', NOW())
                ");
                $stmt->execute([$booking['handyman_id']]);
            }
            
            $pdo->commit();
            return true;
            
        } catch (PDOException $e) {
            $pdo->rollBack();
            error_log("Error cancelling booking: " . $e->getMessage());
            return false;
        }
    }
}

if (!function_exists('markJobCompleted')) {
    /**
     * Mark a job as completed
     * 
     * @param int $job_id Job ID
     * @param int $homeowner_id Homeowner user ID (for verification)
     * @return bool Success status
     */
    function markJobCompleted($job_id, $homeowner_id) {
        global $pdo;
        
        try {
            $pdo->beginTransaction();
            
            // Update job status
            $stmt = $pdo->prepare("
                UPDATE jobs 
                SET status = 'completed',
                    completed_at = NOW(),
                    updated_at = NOW()
                WHERE id = ? AND homeowner_id = ? AND status = 'in_progress'
            ");
            $stmt->execute([$job_id, $homeowner_id]);
            
            if ($stmt->rowCount() === 0) {
                $pdo->rollBack();
                return false;
            }
            
            // Update related bookings
            $stmt = $pdo->prepare("
                UPDATE bookings 
                SET status = 'completed',
                    completed_at = NOW(),
                    updated_at = NOW()
                WHERE job_id = ? AND status = 'in_progress'
            ");
            $stmt->execute([$job_id]);
            
            // Get handyman ID for notification
            $stmt = $pdo->prepare("SELECT handyman_id FROM jobs WHERE id = ?");
            $stmt->execute([$job_id]);
            $handyman_id = $stmt->fetchColumn();
            
            if ($handyman_id) {
                // Notify handyman
                $stmt = $pdo->prepare("
                    INSERT INTO notifications (user_id, type, title, message, created_at)
                    VALUES (?, 'job_completed', 'Job Completed', 
                            'A job has been marked as completed', NOW())
                ");
                $stmt->execute([$handyman_id]);
            }
            
            $pdo->commit();
            return true;
            
        } catch (PDOException $e) {
            $pdo->rollBack();
            error_log("Error marking job completed: " . $e->getMessage());
            return false;
        }
    }
}

if (!function_exists('submitReview')) {
    /**
     * Submit a review for a handyman
     * FIXED: Required parameters ($rating, $comment) come before optional parameter ($job_id)
     * 
     * @param int $homeowner_id Homeowner user ID
     * @param int $handyman_id Handyman user ID
     * @param int $rating Rating (1-5) - REQUIRED
     * @param string $comment Review comment - REQUIRED
     * @param int|null $job_id Job ID (optional)
     * @return array Result with success/error message
     */
    function submitReview($homeowner_id, $handyman_id, $rating, $comment, $job_id = null) {
        global $pdo;
        
        try {
            // Validate rating
            if ($rating < 1 || $rating > 5) {
                return ['success' => false, 'message' => 'Rating must be between 1 and 5'];
            }
            
            // Validate comment
            if (empty(trim($comment))) {
                return ['success' => false, 'message' => 'Review comment cannot be empty'];
            }
            
            // Check if already reviewed for this job
            $sql = "SELECT id FROM handyman_reviews 
                    WHERE homeowner_id = ? AND handyman_id = ?";
            $params = [$homeowner_id, $handyman_id];
            
            if ($job_id) {
                $sql .= " AND job_id = ?";
                $params[] = $job_id;
            }
            
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            
            if ($stmt->fetch()) {
                return ['success' => false, 'message' => 'You have already reviewed this handyman'];
            }
            
            // Insert review
            $stmt = $pdo->prepare("
                INSERT INTO handyman_reviews 
                (handyman_id, homeowner_id, job_id, rating, review, created_at)
                VALUES (?, ?, ?, ?, ?, NOW())
            ");
            $stmt->execute([$handyman_id, $homeowner_id, $job_id, $rating, $comment]);
            
            // Update handyman's average rating
            $stmt = $pdo->prepare("
                UPDATE handyman_profiles hp
                SET rating_avg = (
                    SELECT AVG(rating) 
                    FROM handyman_reviews 
                    WHERE handyman_id = ?
                ),
                total_reviews = (
                    SELECT COUNT(*) 
                    FROM handyman_reviews 
                    WHERE handyman_id = ?
                ),
                updated_at = NOW()
                WHERE hp.user_id = ?
            ");
            $stmt->execute([$handyman_id, $handyman_id, $handyman_id]);
            
            // Notify handyman
            $stmt = $pdo->prepare("
                INSERT INTO notifications (user_id, type, title, message, created_at)
                VALUES (?, 'new_review', 'New Review', 
                        CONCAT('You received a ', ?, '-star review'), NOW())
            ");
            $stmt->execute([$handyman_id, $rating]);
            
            return ['success' => true, 'message' => 'Review submitted successfully'];
            
        } catch (PDOException $e) {
            error_log("Error submitting review: " . $e->getMessage());
            return ['success' => false, 'message' => 'Database error occurred'];
        }
    }
}

if (!function_exists('deleteReview')) {
    /**
     * Delete a review
     * 
     * @param int $review_id Review ID
     * @param int $homeowner_id Homeowner user ID (for verification)
     * @return bool Success status
     */
    function deleteReview($review_id, $homeowner_id) {
        global $pdo;
        
        try {
            // Get handyman_id before deleting
            $stmt = $pdo->prepare("SELECT handyman_id FROM handyman_reviews WHERE id = ? AND homeowner_id = ?");
            $stmt->execute([$review_id, $homeowner_id]);
            $handyman_id = $stmt->fetchColumn();
            
            if (!$handyman_id) {
                return false;
            }
            
            // Delete review
            $stmt = $pdo->prepare("DELETE FROM handyman_reviews WHERE id = ? AND homeowner_id = ?");
            $stmt->execute([$review_id, $homeowner_id]);
            
            // Update handyman's average rating
            $stmt = $pdo->prepare("
                UPDATE handyman_profiles 
                SET rating_avg = (
                    SELECT COALESCE(AVG(rating), 0) 
                    FROM handyman_reviews 
                    WHERE handyman_id = ?
                ),
                total_reviews = (
                    SELECT COUNT(*) 
                    FROM handyman_reviews 
                    WHERE handyman_id = ?
                ),
                updated_at = NOW()
                WHERE user_id = ?
            ");
            $stmt->execute([$handyman_id, $handyman_id, $handyman_id]);
            
            return true;
            
        } catch (PDOException $e) {
            error_log("Error deleting review: " . $e->getMessage());
            return false;
        }
    }
}

if (!function_exists('getRecommendedHandymen')) {
    /**
     * Get recommended handymen based on homeowner preferences and history
     * 
     * @param int $homeowner_id Homeowner user ID
     * @param int $limit Number of recommendations
     * @return array Recommended handymen
     */
    function getRecommendedHandymen($homeowner_id, $limit = 6) {
        global $pdo;
        
        try {
            // Get homeowner preferences and location
            $stmt = $pdo->prepare("
                SELECT u.location, hp.*
                FROM users u
                LEFT JOIN homeowner_preferences hp ON u.id = hp.user_id
                WHERE u.id = ?
            ");
            $stmt->execute([$homeowner_id]);
            $homeowner = $stmt->fetch(PDO::FETCH_ASSOC);
            
            // Build recommendation query
            $sql = "
                SELECT 
                    u.id,
                    u.first_name,
                    u.last_name,
                    u.avatar,
                    u.location,
                    hp.business_name,
                    hp.hourly_rate,
                    hp.rating_avg,
                    hp.jobs_completed,
                    hp.verification_status,
                    (SELECT AVG(rating) FROM handyman_reviews WHERE handyman_id = u.id) as avg_rating,
                    (SELECT COUNT(*) FROM handyman_reviews WHERE handyman_id = u.id) as review_count,
                    (SELECT COUNT(*) FROM handyman_skills WHERE handyman_id = u.id) as skills_count,
                    (SELECT GROUP_CONCAT(s.name SEPARATOR ', ') 
                     FROM handyman_skills hs 
                     JOIN skills s ON hs.skill_id = s.id 
                     WHERE hs.handyman_id = u.id) as skills_list
                FROM users u
                JOIN handyman_profiles hp ON u.id = hp.user_id
                WHERE u.user_type = 'handyman'
                AND u.account_status = 'active'
                AND u.id NOT IN (
                    SELECT handyman_id FROM favorite_handymen WHERE homeowner_id = ?
                )
            ";
            
            $params = [$homeowner_id];
            
            // Add location-based filtering if available
            if (!empty($homeowner['location'])) {
                $sql .= " AND u.location LIKE ?";
                $params[] = '%' . $homeowner['location'] . '%';
            }
            
            // Order by relevance
            $sql .= " ORDER BY hp.rating_avg DESC, hp.jobs_completed DESC LIMIT ?";
            $params[] = $limit;
            
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
            
        } catch (PDOException $e) {
            error_log("Error getting recommended handymen: " . $e->getMessage());
            return [];
        }
    }
}

if (!function_exists('getHomeownerDashboardData')) {
    /**
     * Get all data needed for homeowner dashboard
     * 
     * @param int $user_id Homeowner user ID
     * @return array Dashboard data
     */
    function getHomeownerDashboardData($user_id) {
        global $pdo;
        
        $data = [
            'user' => [],
            'preferences' => [],
            'favorites' => [],
            'recent_bookings' => [],
            'recent_jobs' => [],
            'recent_activity' => [],
            'stats' => [],
            'notifications' => [],
            'messages' => [],
            'unread_notifications' => 0,
            'unread_messages' => 0
        ];
        
        try {
            // Get user profile (assuming getUserProfile exists in profile_functions.php)
            if (function_exists('getUserProfile')) {
                $data['user'] = getUserProfile($user_id);
            }
            
            // Get preferences
            if (function_exists('getHomeownerPreferences')) {
                $data['preferences'] = getHomeownerPreferences($user_id);
            }
            
            // Get favorites
            $data['favorites'] = getHomeownerFavorites($user_id);
            
            // Get recent bookings
            $stmt = $pdo->prepare("
                SELECT b.*, 
                       u.id as handyman_id,
                       u.first_name as handyman_first_name, 
                       u.last_name as handyman_last_name,
                       u.avatar as handyman_avatar,
                       j.title as job_title
                FROM bookings b
                JOIN users u ON b.handyman_id = u.id
                LEFT JOIN jobs j ON b.job_id = j.id
                WHERE b.homeowner_id = ?
                ORDER BY b.created_at DESC
                LIMIT 5
            ");
            $stmt->execute([$user_id]);
            $data['recent_bookings'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            // Get recent jobs
            $stmt = $pdo->prepare("
                SELECT j.*,
                       COUNT(b.id) as booking_count,
                       (SELECT COUNT(*) FROM job_views WHERE job_id = j.id) as view_count
                FROM jobs j
                LEFT JOIN bookings b ON j.id = b.job_id
                WHERE j.homeowner_id = ?
                GROUP BY j.id
                ORDER BY j.created_at DESC
                LIMIT 5
            ");
            $stmt->execute([$user_id]);
            $data['recent_jobs'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            // Get stats
            $data['stats'] = getHomeownerStats($user_id);
            
            // Get recent activity
            $stmt = $pdo->prepare("
                (SELECT 'booking' as type, created_at, 
                        CONCAT('Booked ', u.first_name, ' ', u.last_name) as description,
                        b.id as reference_id,
                        b.status
                 FROM bookings b
                 JOIN users u ON b.handyman_id = u.id
                 WHERE b.homeowner_id = ?
                 LIMIT 3)
                UNION
                (SELECT 'favorite' as type, created_at,
                        CONCAT('Added to favorites') as description,
                        f.id as reference_id,
                        NULL as status
                 FROM favorite_handymen f
                 WHERE f.homeowner_id = ?
                 LIMIT 3)
                UNION
                (SELECT 'job' as type, created_at,
                        CONCAT('Posted job: ', title) as description,
                        j.id as reference_id,
                        j.status
                 FROM jobs j
                 WHERE j.homeowner_id = ?
                 LIMIT 3)
                UNION
                (SELECT 'payment' as type, created_at,
                        CONCAT('Payment of $', amount) as description,
                        p.id as reference_id,
                        p.status
                 FROM payments p
                 WHERE p.homeowner_id = ?
                 LIMIT 3)
                ORDER BY created_at DESC
                LIMIT 8
            ");
            $stmt->execute([$user_id, $user_id, $user_id, $user_id]);
            $data['recent_activity'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            // Get unread notifications
            $stmt = $pdo->prepare("
                SELECT * FROM notifications 
                WHERE user_id = ? AND is_read = 0
                ORDER BY created_at DESC
            ");
            $stmt->execute([$user_id]);
            $data['notifications'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
            $data['unread_notifications'] = count($data['notifications']);
            
            // Get unread messages
            $stmt = $pdo->prepare("
                SELECT m.*, 
                       CONCAT(u.first_name, ' ', u.last_name) as sender_name,
                       u.avatar as sender_avatar
                FROM messages m
                JOIN users u ON m.sender_id = u.id
                WHERE m.receiver_id = ? AND m.is_read = 0
                ORDER BY m.created_at DESC
            ");
            $stmt->execute([$user_id]);
            $data['messages'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
            $data['unread_messages'] = count($data['messages']);
            
        } catch (PDOException $e) {
            error_log("Error getting homeowner dashboard data: " . $e->getMessage());
        }
        
        return $data;
    }
}

if (!function_exists('getRecentActivity')) {
    /**
     * Get recent activity for homeowner
     * 
     * @param int $user_id Homeowner user ID
     * @param int $limit Number of activities
     * @return array Recent activities
     */
    function getRecentActivity($user_id, $limit = 8) {
        global $pdo;
        
        try {
            $stmt = $pdo->prepare("
                (SELECT 
                    'booking' as type, 
                    b.created_at, 
                    CONCAT('Booked ', u.first_name, ' ', u.last_name) as description,
                    b.id as reference_id,
                    b.status
                 FROM bookings b 
                 JOIN users u ON b.handyman_id = u.id 
                 WHERE b.homeowner_id = ? 
                 LIMIT 3)
                UNION
                (SELECT 
                    'favorite' as type, 
                    f.created_at, 
                    CONCAT('Added to favorites') as description,
                    f.id as reference_id,
                    NULL as status
                 FROM favorite_handymen f 
                 WHERE f.homeowner_id = ? 
                 LIMIT 3)
                UNION
                (SELECT 
                    'job' as type, 
                    j.created_at, 
                    CONCAT('Posted job: ', j.title) as description,
                    j.id as reference_id,
                    j.status
                 FROM jobs j 
                 WHERE j.homeowner_id = ? 
                 LIMIT 3)
                UNION
                (SELECT 
                    'payment' as type, 
                    p.created_at, 
                    CONCAT('Payment of $', p.amount) as description,
                    p.id as reference_id,
                    p.status
                 FROM payments p 
                 WHERE p.homeowner_id = ? 
                 LIMIT 3)
                ORDER BY created_at DESC 
                LIMIT ?
            ");
            $stmt->execute([$user_id, $user_id, $user_id, $user_id, $limit]);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log("Error getting recent activity: " . $e->getMessage());
            return [];
        }
    }
}

if (!function_exists('checkIfFavorite')) {
    /**
     * Check if a handyman is in homeowner's favorites
     * 
     * @param int $homeowner_id Homeowner user ID
     * @param int $handyman_id Handyman user ID
     * @return bool True if favorite
     */
    function checkIfFavorite($homeowner_id, $handyman_id) {
        global $pdo;
        
        try {
            $stmt = $pdo->prepare("SELECT id FROM favorite_handymen WHERE homeowner_id = ? AND handyman_id = ?");
            $stmt->execute([$homeowner_id, $handyman_id]);
            return $stmt->fetch() ? true : false;
        } catch (PDOException $e) {
            error_log("Error checking favorite: " . $e->getMessage());
            return false;
        }
    }
}

if (!function_exists('getFavoriteCount')) {
    /**
     * Get count of favorite handymen for a homeowner
     * 
     * @param int $user_id Homeowner user ID
     * @return int Favorite count
     */
    function getFavoriteCount($user_id) {
        global $pdo;
        
        try {
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM favorite_handymen WHERE homeowner_id = ?");
            $stmt->execute([$user_id]);
            return (int)$stmt->fetchColumn();
        } catch (PDOException $e) {
            error_log("Error getting favorite count: " . $e->getMessage());
            return 0;
        }
    }
}
?>