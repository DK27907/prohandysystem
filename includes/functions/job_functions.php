<?php
/**
 * JOB FUNCTIONS
 * Core functions for job posting and management with real-time support
 */

// Prevent multiple inclusions
if (!defined('JOB_FUNCTIONS_LOADED')) {
    define('JOB_FUNCTIONS_LOADED', true);

    /**
     * Create a new job posting
     * 
     * @param int $user_id Homeowner ID
     * @param array $job_data Job data
     * @return int|false Job ID or false on failure
     */
    function createJob($user_id, $job_data) {
        global $pdo;
        
        try {
            $pdo->beginTransaction();
            
            // Insert job
            $stmt = $pdo->prepare("
                INSERT INTO jobs 
                (homeowner_id, handyman_id, title, description, category, location, budget, budget_type, 
                 urgency, scheduled_date, scheduled_time, duration, status, created_at, updated_at)
                VALUES 
                (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())
            ");
            
            $stmt->execute([
                $user_id,
                $job_data['handyman_id'] ?? null,
                $job_data['title'],
                $job_data['description'],
                $job_data['category'],
                $job_data['location'],
                $job_data['budget'],
                $job_data['budget_type'],
                $job_data['urgency'],
                $job_data['scheduled_date'] ?? null,
                $job_data['scheduled_time'] ?? null,
                $job_data['duration'] ?? null,
                $job_data['status'] ?? 'open'
            ]);
            
            $job_id = $pdo->lastInsertId();
            
            // Insert job skills
            if (!empty($job_data['skills'])) {
                $skill_stmt = $pdo->prepare("
                    INSERT INTO job_skills (job_id, skill_id) VALUES (?, ?)
                ");
                
                foreach ($job_data['skills'] as $skill_id) {
                    $skill_stmt->execute([$job_id, $skill_id]);
                }
            }
            
            // Insert job photos
            if (!empty($job_data['photos'])) {
                $photo_stmt = $pdo->prepare("
                    INSERT INTO job_photos (job_id, photo_path, created_at) VALUES (?, ?, NOW())
                ");
                
                foreach ($job_data['photos'] as $photo) {
                    $photo_stmt->execute([$job_id, $photo]);
                }
            }
            
            $pdo->commit();
            
            // Log activity
            if (function_exists('logActivity')) {
                logActivity(
                    $user_id,
                    'homeowner',
                    'post_job',
                    "Posted new job: {$job_data['title']}",
                    $job_id,
                    'job'
                );
            }
            
            return $job_id;
            
        } catch (PDOException $e) {
            $pdo->rollBack();
            error_log("Error creating job: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Get job details by ID with enhanced information
     * 
     * @param int $job_id Job ID
     * @return array|false Job details or false if not found
     */
    function getJobDetails($job_id) {
        global $pdo;
        
        try {
            $stmt = $pdo->prepare("
                SELECT j.*, 
                       u.first_name as homeowner_first_name,
                       u.last_name as homeowner_last_name,
                       u.avatar as homeowner_avatar,
                       u.phone as homeowner_phone,
                       u.email as homeowner_email,
                       u.location as homeowner_location,
                       h.first_name as handyman_first_name,
                       h.last_name as handyman_last_name,
                       h.avatar as handyman_avatar,
                       hp.rating_avg,
                       hp.verification_status,
                       (SELECT GROUP_CONCAT(s.name SEPARATOR ', ') 
                        FROM job_skills js 
                        JOIN skills s ON js.skill_id = s.id 
                        WHERE js.job_id = j.id) as skills_list,
                       (SELECT COUNT(*) FROM job_applications WHERE job_id = j.id) as application_count,
                       (SELECT COUNT(*) FROM job_views WHERE job_id = j.id) as view_count
                FROM jobs j
                JOIN users u ON j.homeowner_id = u.id
                LEFT JOIN users h ON j.handyman_id = h.id
                LEFT JOIN handyman_profiles hp ON j.handyman_id = hp.user_id
                WHERE j.id = ?
            ");
            $stmt->execute([$job_id]);
            return $stmt->fetch(PDO::FETCH_ASSOC);
            
        } catch (PDOException $e) {
            error_log("Error getting job details: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Get job photos
     * 
     * @param int $job_id Job ID
     * @return array Job photos
     */
    function getJobPhotos($job_id) {
        global $pdo;
        
        try {
            $stmt = $pdo->prepare("
                SELECT * FROM job_photos
                WHERE job_id = ?
                ORDER BY created_at DESC
            ");
            $stmt->execute([$job_id]);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
            
        } catch (PDOException $e) {
            error_log("Error getting job photos: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Update job status with notifications
     * 
     * @param int $job_id Job ID
     * @param string $status New status
     * @param int $user_id User ID making the change
     * @param string $user_type User type
     * @return bool Success status
     */
    function updateJobStatus($job_id, $status, $user_id, $user_type = 'homeowner') {
        global $pdo;
        
        try {
            $pdo->beginTransaction();
            
            // Get current job details
            $stmt = $pdo->prepare("SELECT * FROM jobs WHERE id = ?");
            $stmt->execute([$job_id]);
            $job = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if (!$job) {
                $pdo->rollBack();
                return false;
            }
            
            // Update job status
            $stmt = $pdo->prepare("
                UPDATE jobs 
                SET status = ?, updated_at = NOW() 
                WHERE id = ?
            ");
            $stmt->execute([$status, $job_id]);
            
            // Create notifications based on status change
            if (function_exists('createNotification')) {
                $notification_type = 'job_' . $status;
                $notification_title = 'Job ' . ucfirst($status);
                
                switch ($status) {
                    case 'assigned':
                        // Notify handyman
                        if ($job['handyman_id']) {
                            createNotification(
                                $job['handyman_id'],
                                'job_assigned',
                                'Job Assigned',
                                "You have been assigned to the job: {$job['title']}",
                                $user_type,
                                $user_id,
                                $job_id,
                                '/handyman_platform/dashboard/handyman/job-details.php?id=' . $job_id
                            );
                        }
                        break;
                        
                    case 'in_progress':
                        // Notify homeowner
                        createNotification(
                            $job['homeowner_id'],
                            'job_started',
                            'Job Started',
                            "The job {$job['title']} has been started",
                            $user_type,
                            $user_id,
                            $job_id,
                            '/handyman_platform/dashboard/homeowner/job-details.php?id=' . $job_id
                        );
                        break;
                        
                    case 'completed':
                        // Notify both parties
                        createNotification(
                            $job['homeowner_id'],
                            'job_completed',
                            'Job Completed',
                            "The job {$job['title']} has been marked as completed",
                            $user_type,
                            $user_id,
                            $job_id,
                            '/handyman_platform/dashboard/homeowner/job-details.php?id=' . $job_id
                        );
                        
                        if ($job['handyman_id']) {
                            createNotification(
                                $job['handyman_id'],
                                'job_completed',
                                'Job Completed',
                                "You have completed the job: {$job['title']}",
                                $user_type,
                                $user_id,
                                $job_id,
                                '/handyman_platform/dashboard/handyman/job-details.php?id=' . $job_id
                            );
                        }
                        break;
                        
                    case 'cancelled':
                        // Notify the other party
                        $notify_id = ($user_id == $job['homeowner_id']) ? $job['handyman_id'] : $job['homeowner_id'];
                        if ($notify_id) {
                            createNotification(
                                $notify_id,
                                'job_cancelled',
                                'Job Cancelled',
                                "The job {$job['title']} has been cancelled",
                                $user_type,
                                $user_id,
                                $job_id,
                                '/handyman_platform/dashboard/jobs.php'
                            );
                        }
                        break;
                }
            }
            
            // Log activity
            if (function_exists('logActivity')) {
                logActivity(
                    $user_id,
                    $user_type,
                    'update_job_status',
                    "Updated job #{$job_id} status to {$status}",
                    $job_id,
                    'job'
                );
            }
            
            $pdo->commit();
            return true;
            
        } catch (PDOException $e) {
            $pdo->rollBack();
            error_log("Error updating job status: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Assign job to handyman with enhanced processing
     * 
     * @param int $job_id Job ID
     * @param int $handyman_id Handyman ID
     * @param int $application_id Application ID
     * @param int $homeowner_id Homeowner ID
     * @return bool Success status
     */
    function assignJob($job_id, $handyman_id, $application_id, $homeowner_id) {
        global $pdo;
        
        try {
            $pdo->beginTransaction();
            
            // Get job details
            $stmt = $pdo->prepare("SELECT * FROM jobs WHERE id = ? AND homeowner_id = ?");
            $stmt->execute([$job_id, $homeowner_id]);
            $job = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if (!$job) {
                $pdo->rollBack();
                return false;
            }
            
            // Update job with assigned handyman
            $stmt = $pdo->prepare("
                UPDATE jobs 
                SET handyman_id = ?, status = 'assigned', updated_at = NOW() 
                WHERE id = ? AND homeowner_id = ?
            ");
            $stmt->execute([$handyman_id, $job_id, $homeowner_id]);
            
            // Update selected application to accepted
            $stmt = $pdo->prepare("
                UPDATE job_applications 
                SET status = 'accepted' 
                WHERE id = ? AND job_id = ?
            ");
            $stmt->execute([$application_id, $job_id]);
            
            // Reject all other applications
            $stmt = $pdo->prepare("
                UPDATE job_applications 
                SET status = 'rejected' 
                WHERE job_id = ? AND id != ?
            ");
            $stmt->execute([$job_id, $application_id]);
            
            // Create notification for assigned handyman
            if (function_exists('createNotification')) {
                createNotification(
                    $handyman_id,
                    'job_assigned',
                    'You have been selected!',
                    "Congratulations! You have been selected for the job: {$job['title']}",
                    'homeowner',
                    $homeowner_id,
                    $job_id,
                    '/handyman_platform/dashboard/handyman/job-details.php?id=' . $job_id
                );
                
                // Create notifications for rejected applicants
                $stmt = $pdo->prepare("
                    SELECT handyman_id FROM job_applications 
                    WHERE job_id = ? AND id != ?
                ");
                $stmt->execute([$job_id, $application_id]);
                $rejected = $stmt->fetchAll(PDO::FETCH_COLUMN);
                
                foreach ($rejected as $rejected_id) {
                    createNotification(
                        $rejected_id,
                        'job_rejected',
                        'Application Update',
                        "Thank you for applying. Another handyman was selected for the job: {$job['title']}",
                        'system',
                        null,
                        $job_id,
                        '/handyman_platform/dashboard/handyman/jobs.php?view=available'
                    );
                }
            }
            
            // Log activity
            if (function_exists('logActivity')) {
                logActivity(
                    $homeowner_id,
                    'homeowner',
                    'assign_job',
                    "Assigned job #{$job_id} to handyman #{$handyman_id}",
                    $job_id,
                    'job'
                );
            }
            
            $pdo->commit();
            return true;
            
        } catch (PDOException $e) {
            $pdo->rollBack();
            error_log("Error assigning job: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Apply for a job (handyman applies) with enhanced features
     * 
     * @param int $job_id Job ID
     * @param int $handyman_id Handyman ID
     * @param string $proposal Proposal message
     * @param float $proposed_rate Proposed rate
     * @return bool Success status
     */
    function applyForJob($job_id, $handyman_id, $proposal, $proposed_rate) {
        global $pdo;
        
        try {
            $pdo->beginTransaction();
            
            // Check if already applied
            $stmt = $pdo->prepare("
                SELECT COUNT(*) FROM job_applications 
                WHERE job_id = ? AND handyman_id = ?
            ");
            $stmt->execute([$job_id, $handyman_id]);
            if ($stmt->fetchColumn() > 0) {
                $pdo->rollBack();
                return false;
            }
            
            // Get job details for notification
            $stmt = $pdo->prepare("SELECT * FROM jobs WHERE id = ?");
            $stmt->execute([$job_id]);
            $job = $stmt->fetch(PDO::FETCH_ASSOC);
            
            // Insert application
            $stmt = $pdo->prepare("
                INSERT INTO job_applications 
                (job_id, handyman_id, proposal, proposed_rate, status, created_at)
                VALUES (?, ?, ?, ?, 'pending', NOW())
            ");
            $stmt->execute([$job_id, $handyman_id, $proposal, $proposed_rate]);
            
            $application_id = $pdo->lastInsertId();
            
            // Create notification for homeowner
            if (function_exists('createNotification')) {
                // Get handyman name
                $stmt = $pdo->prepare("SELECT first_name, last_name FROM users WHERE id = ?");
                $stmt->execute([$handyman_id]);
                $handyman = $stmt->fetch(PDO::FETCH_ASSOC);
                $handyman_name = $handyman['first_name'] . ' ' . $handyman['last_name'];
                
                createNotification(
                    $job['homeowner_id'],
                    'job_application',
                    'New Job Application',
                    "{$handyman_name} has applied for your job: {$job['title']}",
                    'handyman',
                    $handyman_id,
                    $job_id,
                    '/handyman_platform/dashboard/homeowner/job-details.php?id=' . $job_id . '#applications'
                );
            }
            
            // Log activity
            if (function_exists('logActivity')) {
                logActivity(
                    $handyman_id,
                    'handyman',
                    'apply_job',
                    "Applied for job: {$job['title']}",
                    $job_id,
                    'job'
                );
            }
            
            $pdo->commit();
            return true;
            
        } catch (PDOException $e) {
            $pdo->rollBack();
            error_log("Error applying for job: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Get job applications with applicant details
     * 
     * @param int $job_id Job ID
     * @return array Applications
     */
    function getJobApplications($job_id) {
        global $pdo;
        
        try {
            $stmt = $pdo->prepare("
                SELECT ja.*, 
                       u.first_name, u.last_name, u.avatar,
                       hp.hourly_rate, hp.rating_avg, hp.jobs_completed,
                       hp.verification_status
                FROM job_applications ja
                JOIN users u ON ja.handyman_id = u.id
                LEFT JOIN handyman_profiles hp ON ja.handyman_id = hp.user_id
                WHERE ja.job_id = ?
                ORDER BY ja.created_at DESC
            ");
            $stmt->execute([$job_id]);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
            
        } catch (PDOException $e) {
            error_log("Error getting job applications: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Get jobs for handyman (available and assigned) with enhanced filtering
     * 
     * @param int $handyman_id Handyman ID
     * @param string $status Filter by status
     * @return array Jobs
     */
    function getHandymanJobs($handyman_id, $status = null) {
        global $pdo;
        
        try {
            $sql = "
                SELECT j.*, 
                       u.first_name, u.last_name, u.avatar,
                       u.location as homeowner_location,
                       (SELECT COUNT(*) FROM job_applications WHERE job_id = j.id) as total_applications,
                       (SELECT COUNT(*) FROM job_applications WHERE job_id = j.id AND handyman_id = ?) as has_applied,
                       (SELECT status FROM job_applications WHERE job_id = j.id AND handyman_id = ?) as application_status
                FROM jobs j
                JOIN users u ON j.homeowner_id = u.id
                WHERE (j.handyman_id = ? OR (j.handyman_id IS NULL AND j.status = 'open'))
            ";
            
            $params = [$handyman_id, $handyman_id, $handyman_id];
            
            if ($status && $status !== 'all') {
                if ($status === 'available') {
                    $sql .= " AND j.status = 'open' AND j.handyman_id IS NULL";
                } else {
                    $sql .= " AND j.status = ?";
                    $params[] = $status;
                }
            }
            
            $sql .= " ORDER BY 
                CASE 
                    WHEN j.status = 'open' THEN 1
                    WHEN j.status = 'assigned' THEN 2
                    WHEN j.status = 'in_progress' THEN 3
                    ELSE 4
                END,
                j.created_at DESC";
            
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
            
        } catch (PDOException $e) {
            error_log("Error getting handyman jobs: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Get jobs for homeowner with enhanced details
     * 
     * @param int $homeowner_id Homeowner ID
     * @param string $status Filter by status
     * @return array Jobs
     */
    function getHomeownerJobs($homeowner_id, $status = null) {
        global $pdo;
        
        try {
            $sql = "
                SELECT j.*, 
                       h.first_name as handyman_first_name,
                       h.last_name as handyman_last_name,
                       h.avatar as handyman_avatar,
                       hp.rating_avg,
                       hp.verification_status,
                       (SELECT COUNT(*) FROM job_applications WHERE job_id = j.id) as application_count,
                       (SELECT COUNT(*) FROM job_applications WHERE job_id = j.id AND status = 'pending') as pending_applications
                FROM jobs j
                LEFT JOIN users h ON j.handyman_id = h.id
                LEFT JOIN handyman_profiles hp ON j.handyman_id = hp.user_id
                WHERE j.homeowner_id = ?
            ";
            
            $params = [$homeowner_id];
            
            if ($status && $status !== 'all') {
                $sql .= " AND j.status = ?";
                $params[] = $status;
            }
            
            $sql .= " ORDER BY 
                CASE 
                    WHEN j.status = 'open' THEN 1
                    WHEN j.status = 'pending' THEN 2
                    WHEN j.status = 'assigned' THEN 3
                    WHEN j.status = 'in_progress' THEN 4
                    ELSE 5
                END,
                j.created_at DESC";
            
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
            
        } catch (PDOException $e) {
            error_log("Error getting homeowner jobs: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Search available jobs for handymen
     * 
     * @param array $filters Search filters
     * @return array Jobs
     */
    function searchJobs($filters = []) {
        global $pdo;
        
        try {
            $sql = "
                SELECT j.*, 
                       u.first_name, u.last_name, u.location,
                       DATEDIFF(NOW(), j.created_at) as days_ago,
                       (SELECT GROUP_CONCAT(s.name SEPARATOR ', ') 
                        FROM job_skills js 
                        JOIN skills s ON js.skill_id = s.id 
                        WHERE js.job_id = j.id) as skills_list,
                       (SELECT COUNT(*) FROM job_applications WHERE job_id = j.id) as application_count
                FROM jobs j
                JOIN users u ON j.homeowner_id = u.id
                WHERE j.status = 'open' AND j.handyman_id IS NULL
            ";
            
            $params = [];
            
            if (!empty($filters['category'])) {
                $sql .= " AND j.category = ?";
                $params[] = $filters['category'];
            }
            
            if (!empty($filters['location'])) {
                $sql .= " AND j.location LIKE ?";
                $params[] = '%' . $filters['location'] . '%';
            }
            
            if (!empty($filters['min_budget'])) {
                $sql .= " AND j.budget >= ?";
                $params[] = $filters['min_budget'];
            }
            
            if (!empty($filters['max_budget'])) {
                $sql .= " AND j.budget <= ?";
                $params[] = $filters['max_budget'];
            }
            
            if (!empty($filters['skill_ids'])) {
                $placeholders = implode(',', array_fill(0, count($filters['skill_ids']), '?'));
                $sql .= " AND j.id IN (SELECT job_id FROM job_skills WHERE skill_id IN ($placeholders))";
                $params = array_merge($params, $filters['skill_ids']);
            }
            
            $sql .= " ORDER BY j.created_at DESC";
            
            if (!empty($filters['limit'])) {
                $sql .= " LIMIT ?";
                $params[] = $filters['limit'];
            }
            
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
            
        } catch (PDOException $e) {
            error_log("Error searching jobs: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Upload job photos
     * 
     * @param array $files $_FILES array for photos
     * @param int $user_id User ID uploading
     * @return array Result with success and file names
     */
    function uploadJobPhotos($files, $user_id) {
        $uploaded_files = [];
        $errors = [];
        
        $upload_dir = dirname(dirname(__DIR__)) . '/uploads/jobs/';
        
        // Create directory if it doesn't exist
        if (!is_dir($upload_dir)) {
            mkdir($upload_dir, 0755, true);
        }
        
        $allowed_types = ['image/jpeg', 'image/png', 'image/gif'];
        $max_size = 5 * 1024 * 1024; // 5MB
        $max_files = 5;
        
        // Count files
        $file_count = count($files['name']);
        
        if ($file_count > $max_files) {
            return ['success' => false, 'message' => "Maximum $max_files photos allowed"];
        }
        
        for ($i = 0; $i < $file_count; $i++) {
            if ($files['error'][$i] === UPLOAD_ERR_OK) {
                // Check file size
                if ($files['size'][$i] > $max_size) {
                    $errors[] = "File {$files['name'][$i]} exceeds 5MB limit";
                    continue;
                }
                
                // Check file type
                $finfo = finfo_open(FILEINFO_MIME_TYPE);
                $mime_type = finfo_file($finfo, $files['tmp_name'][$i]);
                finfo_close($finfo);
                
                if (!in_array($mime_type, $allowed_types)) {
                    $errors[] = "File {$files['name'][$i]} is not an allowed image type";
                    continue;
                }
                
                // Generate unique filename
                $extension = pathinfo($files['name'][$i], PATHINFO_EXTENSION);
                $filename = 'job_' . $user_id . '_' . time() . '_' . uniqid() . '.' . $extension;
                $destination = $upload_dir . $filename;
                
                if (move_uploaded_file($files['tmp_name'][$i], $destination)) {
                    $uploaded_files[] = $filename;
                } else {
                    $errors[] = "Failed to upload {$files['name'][$i]}";
                }
            }
        }
        
        if (!empty($errors)) {
            return ['success' => false, 'message' => implode(', ', $errors)];
        }
        
        return ['success' => true, 'files' => $uploaded_files];
    }

    /**
     * Create necessary job tables if they don't exist
     */
    function createJobTables() {
        global $pdo;
        
        $sql = "
            -- Job skills table
            CREATE TABLE IF NOT EXISTS `job_skills` (
                `id` int(11) NOT NULL AUTO_INCREMENT,
                `job_id` int(11) NOT NULL,
                `skill_id` int(11) NOT NULL,
                `created_at` datetime NOT NULL,
                PRIMARY KEY (`id`),
                KEY `job_id` (`job_id`),
                KEY `skill_id` (`skill_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
            
            -- Job photos table
            CREATE TABLE IF NOT EXISTS `job_photos` (
                `id` int(11) NOT NULL AUTO_INCREMENT,
                `job_id` int(11) NOT NULL,
                `photo_path` varchar(255) NOT NULL,
                `created_at` datetime NOT NULL,
                PRIMARY KEY (`id`),
                KEY `job_id` (`job_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
            
            -- Job applications table
            CREATE TABLE IF NOT EXISTS `job_applications` (
                `id` int(11) NOT NULL AUTO_INCREMENT,
                `job_id` int(11) NOT NULL,
                `handyman_id` int(11) NOT NULL,
                `proposal` text,
                `proposed_rate` decimal(10,2) DEFAULT NULL,
                `status` enum('pending','accepted','rejected') DEFAULT 'pending',
                `created_at` datetime NOT NULL,
                `updated_at` datetime DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                KEY `job_id` (`job_id`),
                KEY `handyman_id` (`handyman_id`),
                KEY `status` (`status`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
            
            -- Job views table for analytics
            CREATE TABLE IF NOT EXISTS `job_views` (
                `id` int(11) NOT NULL AUTO_INCREMENT,
                `job_id` int(11) NOT NULL,
                `viewer_id` int(11) DEFAULT NULL,
                `viewed_at` datetime NOT NULL,
                PRIMARY KEY (`id`),
                KEY `job_id` (`job_id`),
                KEY `viewer_id` (`viewer_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
        ";
        
        try {
            $pdo->exec($sql);
            return true;
        } catch (PDOException $e) {
            error_log("Error creating job tables: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Get application status for a job
     * 
     * @param int $job_id Job ID
     * @param int $handyman_id Handyman ID
     * @return string|false Application status or false if not found
     */
    function getApplicationStatus($job_id, $handyman_id) {
        global $pdo;
        
        try {
            $stmt = $pdo->prepare("
                SELECT status FROM job_applications 
                WHERE job_id = ? AND handyman_id = ?
            ");
            $stmt->execute([$job_id, $handyman_id]);
            return $stmt->fetchColumn();
        } catch (PDOException $e) {
            error_log("Error getting application status: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Update application status with notifications
     * 
     * @param int $application_id Application ID
     * @param string $status New status
     * @param int $user_id User ID making the change
     * @return bool Success status
     */
    function updateApplicationStatus($application_id, $status, $user_id) {
        global $pdo;
        
        try {
            $pdo->beginTransaction();
            
            // Get application details
            $stmt = $pdo->prepare("
                SELECT ja.*, j.title, j.homeowner_id 
                FROM job_applications ja
                JOIN jobs j ON ja.job_id = j.id
                WHERE ja.id = ?
            ");
            $stmt->execute([$application_id]);
            $application = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if (!$application) {
                $pdo->rollBack();
                return false;
            }
            
            // Update status
            $stmt = $pdo->prepare("
                UPDATE job_applications 
                SET status = ?, updated_at = NOW() 
                WHERE id = ?
            ");
            $stmt->execute([$status, $application_id]);
            
            // Create notification based on status
            if (function_exists('createNotification')) {
                $notification_type = 'application_' . $status;
                
                switch ($status) {
                    case 'accepted':
                        createNotification(
                            $application['handyman_id'],
                            'application_accepted',
                            'Application Accepted!',
                            "Your application for {$application['title']} has been accepted!",
                            'homeowner',
                            $application['homeowner_id'],
                            $application['job_id'],
                            '/handyman_platform/dashboard/handyman/job-details.php?id=' . $application['job_id']
                        );
                        break;
                        
                    case 'rejected':
                        createNotification(
                            $application['handyman_id'],
                            'application_rejected',
                            'Application Update',
                            "Thank you for applying. Another candidate was selected for {$application['title']}.",
                            'system',
                            null,
                            $application['job_id'],
                            '/handyman_platform/dashboard/handyman/jobs.php?view=available'
                        );
                        break;
                }
            }
            
            // Log activity
            if (function_exists('logActivity')) {
                logActivity(
                    $user_id,
                    'homeowner',
                    'update_application',
                    "Updated application #{$application_id} status to {$status}",
                    $application['job_id'],
                    'job'
                );
            }
            
            $pdo->commit();
            return true;
            
        } catch (PDOException $e) {
            $pdo->rollBack();
            error_log("Error updating application status: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Get applications by handyman
     * 
     * @param int $handyman_id Handyman ID
     * @param string $status Filter by status
     * @return array Applications
     */
    function getHandymanApplications($handyman_id, $status = null) {
        global $pdo;
        
        try {
            $sql = "
                SELECT ja.*, j.title as job_title, j.status as job_status,
                       u.first_name, u.last_name, u.avatar as homeowner_avatar
                FROM job_applications ja
                JOIN jobs j ON ja.job_id = j.id
                JOIN users u ON j.homeowner_id = u.id
                WHERE ja.handyman_id = ?
            ";
            
            $params = [$handyman_id];
            
            if ($status && $status !== 'all') {
                $sql .= " AND ja.status = ?";
                $params[] = $status;
            }
            
            $sql .= " ORDER BY ja.created_at DESC";
            
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
            
        } catch (PDOException $e) {
            error_log("Error getting handyman applications: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Check if handyman has applied for job
     * 
     * @param int $job_id Job ID
     * @param int $handyman_id Handyman ID
     * @return bool True if applied
     */
    function hasApplied($job_id, $handyman_id) {
        global $pdo;
        
        try {
            $stmt = $pdo->prepare("
                SELECT COUNT(*) FROM job_applications 
                WHERE job_id = ? AND handyman_id = ?
            ");
            $stmt->execute([$job_id, $handyman_id]);
            return $stmt->fetchColumn() > 0;
            
        } catch (PDOException $e) {
            error_log("Error checking application: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Get application by ID
     * 
     * @param int $application_id Application ID
     * @return array|false Application data
     */
    function getApplicationById($application_id) {
        global $pdo;
        
        try {
            $stmt = $pdo->prepare("
                SELECT ja.*, j.title, j.homeowner_id
                FROM job_applications ja
                JOIN jobs j ON ja.job_id = j.id
                WHERE ja.id = ?
            ");
            $stmt->execute([$application_id]);
            return $stmt->fetch(PDO::FETCH_ASSOC);
            
        } catch (PDOException $e) {
            error_log("Error getting application: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Increment job view count
     * 
     * @param int $job_id Job ID
     * @param int $viewer_id Viewer ID (optional)
     * @return bool Success
     */
    function incrementJobViews($job_id, $viewer_id = null) {
        global $pdo;
        
        try {
            $stmt = $pdo->prepare("
                INSERT INTO job_views (job_id, viewer_id, viewed_at) 
                VALUES (?, ?, NOW())
            ");
            return $stmt->execute([$job_id, $viewer_id]);
            
        } catch (PDOException $e) {
            error_log("Error incrementing job views: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Get job statistics
     * 
     * @param int $job_id Job ID
     * @return array Statistics
     */
    function getJobStatistics($job_id) {
        global $pdo;
        
        $stats = [
            'views' => 0,
            'applications' => 0,
            'pending_applications' => 0,
            'accepted_applications' => 0,
            'rejected_applications' => 0
        ];
        
        try {
            // Get views
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM job_views WHERE job_id = ?");
            $stmt->execute([$job_id]);
            $stats['views'] = $stmt->fetchColumn();
            
            // Get applications stats
            $stmt = $pdo->prepare("
                SELECT 
                    COUNT(*) as total,
                    SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending,
                    SUM(CASE WHEN status = 'accepted' THEN 1 ELSE 0 END) as accepted,
                    SUM(CASE WHEN status = 'rejected' THEN 1 ELSE 0 END) as rejected
                FROM job_applications 
                WHERE job_id = ?
            ");
            $stmt->execute([$job_id]);
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($result) {
                $stats['applications'] = $result['total'];
                $stats['pending_applications'] = $result['pending'];
                $stats['accepted_applications'] = $result['accepted'];
                $stats['rejected_applications'] = $result['rejected'];
            }
            
        } catch (PDOException $e) {
            error_log("Error getting job statistics: " . $e->getMessage());
        }
        
        return $stats;
    }
}
?>