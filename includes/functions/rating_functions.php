<?php
/**
 * RATING FUNCTIONS
 * Functions for handling handyman ratings and reviews
 */

if (!function_exists('hasUserRatedBooking')) {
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
    function addHandymanRating($booking_id, $user_id, $rating, $review) {
        global $pdo;
        
        try {
            // Validate rating
            if ($rating < 1 || $rating > 5) {
                error_log("Invalid rating value: $rating");
                return false;
            }
            
            // Start transaction
            $pdo->beginTransaction();
            
            // Check if handyman_ratings table exists, if not create it
            $table_check = $pdo->query("SHOW TABLES LIKE 'handyman_ratings'");
            if ($table_check->rowCount() == 0) {
                // Create the table
                $create_table = "
                    CREATE TABLE IF NOT EXISTS `handyman_ratings` (
                        `id` int(11) NOT NULL AUTO_INCREMENT,
                        `handyman_id` int(11) NOT NULL,
                        `homeowner_id` int(11) NOT NULL,
                        `booking_id` int(11) NOT NULL,
                        `rating` tinyint(1) NOT NULL,
                        `review` text,
                        `created_at` datetime NOT NULL,
                        PRIMARY KEY (`id`),
                        UNIQUE KEY `booking_id` (`booking_id`),
                        KEY `handyman_id` (`handyman_id`),
                        KEY `homeowner_id` (`homeowner_id`)
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
                ";
                $pdo->exec($create_table);
            }
            
            // Check if already rated
            if (hasUserRatedBooking($booking_id, $user_id)) {
                $pdo->rollBack();
                return false;
            }
            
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
                error_log("Booking $booking_id not found or doesn't belong to user $user_id");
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
            
            if (!$result) {
                $pdo->rollBack();
                error_log("Failed to insert rating for booking $booking_id");
                return false;
            }
            
            // Check if handyman_profiles has the required columns
            $columns = $pdo->query("SHOW COLUMNS FROM handyman_profiles")->fetchAll(PDO::FETCH_COLUMN);
            
            if (!in_array('rating_avg', $columns)) {
                $pdo->exec("ALTER TABLE handyman_profiles ADD COLUMN rating_avg DECIMAL(3,2) DEFAULT 0");
            }
            if (!in_array('total_ratings', $columns)) {
                $pdo->exec("ALTER TABLE handyman_profiles ADD COLUMN total_ratings INT DEFAULT 0");
            }
            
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
            
            // Create notification for handyman if function exists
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
            
            $pdo->commit();
            return true;
            
        } catch (PDOException $e) {
            $pdo->rollBack();
            error_log("Error adding handyman rating: " . $e->getMessage());
            return false;
        }
    }
}

if (!function_exists('getHandymanRatings')) {
    function getHandymanRatings($handyman_id, $limit = 10) {
        global $pdo;
        
        try {
            // Check if table exists
            $table_check = $pdo->query("SHOW TABLES LIKE 'handyman_ratings'");
            if ($table_check->rowCount() == 0) {
                return [];
            }
            
            $stmt = $pdo->prepare("
                SELECT r.*, 
                       u.first_name, u.last_name, u.avatar,
                       j.title as job_title
                FROM handyman_ratings r
                JOIN users u ON r.homeowner_id = u.id
                LEFT JOIN bookings b ON r.booking_id = b.id
                LEFT JOIN jobs j ON b.job_id = j.id
                WHERE r.handyman_id = ?
                ORDER BY r.created_at DESC
                LIMIT ?
            ");
            $stmt->execute([$handyman_id, $limit]);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log("Error getting handyman ratings: " . $e->getMessage());
            return [];
        }
    }
}

if (!function_exists('getHandymanRatingStats')) {
    function getHandymanRatingStats($handyman_id) {
        global $pdo;
        
        $stats = [
            'average' => 0,
            'total' => 0,
            'distribution' => [1 => 0, 2 => 0, 3 => 0, 4 => 0, 5 => 0]
        ];
        
        try {
            // Check if table exists
            $table_check = $pdo->query("SHOW TABLES LIKE 'handyman_ratings'");
            if ($table_check->rowCount() == 0) {
                return $stats;
            }
            
            // Get average and total
            $stmt = $pdo->prepare("
                SELECT AVG(rating) as avg_rating, COUNT(*) as total
                FROM handyman_ratings
                WHERE handyman_id = ?
            ");
            $stmt->execute([$handyman_id]);
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($result) {
                $stats['average'] = round($result['avg_rating'], 1);
                $stats['total'] = $result['total'];
            }
            
            // Get distribution
            $stmt = $pdo->prepare("
                SELECT rating, COUNT(*) as count
                FROM handyman_ratings
                WHERE handyman_id = ?
                GROUP BY rating
            ");
            $stmt->execute([$handyman_id]);
            
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $stats['distribution'][$row['rating']] = $row['count'];
            }
            
        } catch (PDOException $e) {
            error_log("Error getting rating stats: " . $e->getMessage());
        }
        
        return $stats;
    }
}
?>