<?php
/**
 * Verification Functions
 * COMPLETE WORKING VERSION WITH PROPER TABLE HANDLING AND STATUS MANAGEMENT
 * UPDATED: Now properly sets users.is_verified when verification is complete
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/mail_functions.php';
require_once __DIR__ . '/notification_functions.php';

/**
 * Create verification tables if they don't exist
 */
function createVerificationTables() {
    global $pdo;
    
    try {
        // Check if handyman_documents table exists
        $check_table = $pdo->query("SHOW TABLES LIKE 'handyman_documents'");
        if ($check_table->rowCount() == 0) {
            // Create handyman_documents table
            $sql = "
                CREATE TABLE IF NOT EXISTS `handyman_documents` (
                    `id` int(11) NOT NULL AUTO_INCREMENT,
                    `handyman_id` int(11) NOT NULL,
                    `document_type` enum('identity','documents','insurance','id_card','license','certificate','business_license') NOT NULL,
                    `document_path` varchar(255) NOT NULL,
                    `status` enum('pending','approved','rejected') DEFAULT 'pending',
                    `admin_notes` text DEFAULT NULL,
                    `rejection_reason` text DEFAULT NULL,
                    `submitted_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    `reviewed_at` timestamp NULL DEFAULT NULL,
                    `reviewed_by` int(11) DEFAULT NULL,
                    `metadata` longtext DEFAULT NULL,
                    PRIMARY KEY (`id`),
                    KEY `handyman_id` (`handyman_id`),
                    KEY `status` (`status`),
                    KEY `document_type` (`document_type`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
            ";
            $pdo->exec($sql);
        } else {
            // Check if rejection_reason column exists
            $check = $pdo->query("SHOW COLUMNS FROM handyman_documents LIKE 'rejection_reason'");
            if ($check->rowCount() == 0) {
                $pdo->exec("ALTER TABLE handyman_documents ADD COLUMN rejection_reason text DEFAULT NULL AFTER admin_notes");
            }
        }
        
        // Check if verification_status table exists
        $check_table = $pdo->query("SHOW TABLES LIKE 'verification_status'");
        if ($check_table->rowCount() == 0) {
            // Create verification_status table
            $sql = "
                CREATE TABLE IF NOT EXISTS `verification_status` (
                    `id` int(11) NOT NULL AUTO_INCREMENT,
                    `user_id` int(11) NOT NULL,
                    `verification_type` varchar(50) NOT NULL,
                    `status` enum('not_started','pending','approved','rejected') DEFAULT 'not_started',
                    `submitted_at` timestamp NULL DEFAULT NULL,
                    `reviewed_at` timestamp NULL DEFAULT NULL,
                    `completed_at` timestamp NULL DEFAULT NULL,
                    `attempts` int(11) DEFAULT 0,
                    `last_attempt_at` timestamp NULL DEFAULT NULL,
                    `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                    PRIMARY KEY (`id`),
                    KEY `user_id` (`user_id`),
                    KEY `verification_type` (`verification_type`),
                    UNIQUE KEY `unique_user_type` (`user_id`, `verification_type`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
            ";
            $pdo->exec($sql);
        }
        
        // Check if verification_documents table exists (for legacy)
        $check_table = $pdo->query("SHOW TABLES LIKE 'verification_documents'");
        if ($check_table->rowCount() == 0) {
            // Create verification_documents table
            $sql = "
                CREATE TABLE IF NOT EXISTS `verification_documents` (
                    `id` int(11) NOT NULL AUTO_INCREMENT,
                    `user_id` int(11) NOT NULL,
                    `document_type` enum('id_card','license','certificate','insurance','business_license','background_check','tax_id','bank_verification') NOT NULL,
                    `document_file` varchar(255) NOT NULL,
                    `document_number` varchar(100) DEFAULT NULL,
                    `issuing_authority` varchar(100) DEFAULT NULL,
                    `issue_date` date DEFAULT NULL,
                    `expiry_date` date DEFAULT NULL,
                    `status` enum('pending','approved','rejected') DEFAULT 'pending',
                    `rejection_reason` text DEFAULT NULL,
                    `admin_notes` text DEFAULT NULL,
                    `reviewed_by` int(11) DEFAULT NULL,
                    `reviewed_at` datetime DEFAULT NULL,
                    `uploaded_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                    `ip_address` varchar(45) DEFAULT NULL,
                    `user_agent` text DEFAULT NULL,
                    PRIMARY KEY (`id`),
                    KEY `user_id` (`user_id`),
                    KEY `status` (`status`),
                    KEY `document_type` (`document_type`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
            ";
            $pdo->exec($sql);
        }
        
        return true;
    } catch (PDOException $e) {
        error_log("Error creating verification tables: " . $e->getMessage());
        return false;
    }
}

/**
 * Initialize verification status for a user
 */
function initializeVerificationStatus($user_id) {
    global $pdo;
    
    $required_types = ['identity', 'documents', 'insurance'];
    
    foreach ($required_types as $type) {
        // Check if record exists
        $stmt = $pdo->prepare("SELECT id FROM verification_status WHERE user_id = ? AND verification_type = ?");
        $stmt->execute([$user_id, $type]);
        
        if (!$stmt->fetch()) {
            $stmt = $pdo->prepare("
                INSERT INTO verification_status (user_id, verification_type, status) 
                VALUES (?, ?, 'not_started')
            ");
            $stmt->execute([$user_id, $type]);
        }
    }
}

/**
 * Map document type to verification type
 */
function mapToVerificationType($document_type) {
    $map = [
        'id_card' => 'identity',
        'identity' => 'identity',
        'documents' => 'documents',
        'insurance' => 'insurance',
        'license' => 'documents',
        'certificate' => 'documents',
        'business_license' => 'documents',
        'background_check' => 'documents',
        'tax_id' => 'documents',
        'bank_verification' => 'documents'
    ];
    
    return $map[$document_type] ?? 'documents';
}

/**
 * Map verification type to database document type
 */
function mapToDocumentType($verification_type, $subtype = null) {
    if ($verification_type === 'identity') {
        return 'id_card';
    } elseif ($verification_type === 'insurance') {
        return 'insurance';
    } else {
        // Documents
        $map = [
            'business_license' => 'business_license',
            'certification' => 'certificate',
            'qualification' => 'certificate',
            'diploma' => 'certificate',
            'other' => 'license'
        ];
        return $map[$subtype] ?? 'license';
    }
}

/**
 * Submit verification document
 */
function submitVerificationDocument($user_id, $type, $file, $additional_data = []) {
    global $pdo;
    
    if (empty($user_id) || empty($type) || empty($file)) {
        return ['success' => false, 'message' => 'Invalid input data.'];
    }
    
    try {
        createVerificationTables();
        initializeVerificationStatus($user_id);
        
        // Create upload directory
        $base_upload_dir = __DIR__ . "/../../uploads/verifications/";
        $user_upload_dir = $base_upload_dir . $user_id . '/';
        
        if (!file_exists($user_upload_dir)) {
            mkdir($user_upload_dir, 0777, true);
        }
        
        // Validate file
        $allowed_types = ['jpg', 'jpeg', 'png', 'pdf'];
        $file_extension = strtolower(pathinfo($file["name"], PATHINFO_EXTENSION));
        
        if (!in_array($file_extension, $allowed_types)) {
            return ['success' => false, 'message' => 'Invalid file type. Allowed: JPG, PNG, PDF'];
        }
        
        if ($file["size"] > 10000000) {
            return ['success' => false, 'message' => 'File too large. Maximum size is 10MB.'];
        }
        
        // Generate filename
        $filename = $type . '_' . time() . '_' . uniqid() . '.' . $file_extension;
        $filename = preg_replace("/[^a-zA-Z0-9._-]/", "", $filename);
        
        $document_path = $user_id . '/' . $filename;
        $target_path = $user_upload_dir . $filename;
        
        // Upload file
        if (!move_uploaded_file($file["tmp_name"], $target_path)) {
            return ['success' => false, 'message' => 'Failed to upload file.'];
        }
        
        // Map to database document type
        $db_type = mapToDocumentType($type, $additional_data['document_subtype'] ?? null);
        
        // Prepare metadata
        $metadata = json_encode([
            'original_name' => $file["name"],
            'file_size' => $file["size"],
            'uploaded_at' => date('Y-m-d H:i:s'),
            'document_details' => $additional_data
        ]);
        
        // Check for existing pending or rejected document
        $check_stmt = $pdo->prepare("
            SELECT id, document_path FROM handyman_documents 
            WHERE handyman_id = ? AND document_type = ? AND status IN ('pending', 'rejected')
            ORDER BY submitted_at DESC LIMIT 1
        ");
        $check_stmt->execute([$user_id, $db_type]);
        $existing = $check_stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($existing) {
            // Delete old file
            $old_file_path = $base_upload_dir . $existing['document_path'];
            if (file_exists($old_file_path)) {
                unlink($old_file_path);
            }
            
            // Update existing
            $stmt = $pdo->prepare("
                UPDATE handyman_documents 
                SET document_path = ?, status = 'pending', submitted_at = NOW(), 
                    reviewed_at = NULL, reviewed_by = NULL, admin_notes = NULL, 
                    rejection_reason = NULL, metadata = ?
                WHERE id = ?
            ");
            $stmt->execute([$document_path, $metadata, $existing['id']]);
            $doc_id = $existing['id'];
        } else {
            // Insert new
            $stmt = $pdo->prepare("
                INSERT INTO handyman_documents 
                (handyman_id, document_type, document_path, status, metadata)
                VALUES (?, ?, ?, 'pending', ?)
            ");
            $stmt->execute([$user_id, $db_type, $document_path, $metadata]);
            $doc_id = $pdo->lastInsertId();
        }
        
        // Update verification status
        updateVerificationStatus($user_id, $type, 'pending');
        
        // Create notification for admin
        createAdminNotification($user_id, $type);
        
        return [
            'success' => true,
            'message' => 'Document uploaded successfully! It will be reviewed within 1-2 business days.',
            'id' => $doc_id
        ];
        
    } catch (PDOException $e) {
        error_log("Error in submitVerificationDocument: " . $e->getMessage());
        return ['success' => false, 'message' => 'Database error occurred.'];
    }
}

/**
 * Update verification status in verification_status table
 */
function updateVerificationStatus($user_id, $verification_type, $new_status) {
    global $pdo;
    
    try {
        // Map to proper verification type if needed
        $type = mapToVerificationType($verification_type);
        
        // Get current record
        $stmt = $pdo->prepare("SELECT * FROM verification_status WHERE user_id = ? AND verification_type = ?");
        $stmt->execute([$user_id, $type]);
        $record = $stmt->fetch(PDO::FETCH_ASSOC);
        
        $now = date('Y-m-d H:i:s');
        
        if ($record) {
            // Update existing
            $attempts = $record['attempts'];
            if ($new_status === 'pending') {
                $attempts++;
            }
            
            $stmt = $pdo->prepare("
                UPDATE verification_status 
                SET status = ?,
                    submitted_at = CASE WHEN ? = 'pending' AND status != 'pending' THEN ? ELSE submitted_at END,
                    reviewed_at = CASE WHEN ? IN ('approved', 'rejected') THEN ? ELSE reviewed_at END,
                    completed_at = CASE WHEN ? = 'approved' THEN ? ELSE completed_at END,
                    last_attempt_at = CASE WHEN ? = 'pending' THEN ? ELSE last_attempt_at END,
                    attempts = ?
                WHERE user_id = ? AND verification_type = ?
            ");
            $stmt->execute([
                $new_status,
                $new_status, $now,
                $new_status, $now,
                $new_status, $now,
                $new_status, $now,
                $attempts,
                $user_id, $type
            ]);
        } else {
            // Insert new
            $stmt = $pdo->prepare("
                INSERT INTO verification_status 
                (user_id, verification_type, status, submitted_at, attempts, last_attempt_at)
                VALUES (?, ?, ?, ?, 1, ?)
            ");
            $stmt->execute([$user_id, $type, $new_status, $now, $now]);
        }
        
        // Update user verification status based on all documents
        updateUserVerificationStatus($user_id);
        
        return true;
    } catch (PDOException $e) {
        error_log("Error updating verification status: " . $e->getMessage());
        return false;
    }
}

/**
 * Update user verification status based on all documents
 * UPDATED: Now properly sets users.is_verified when all documents are approved
 */
function updateUserVerificationStatus($user_id) {
    global $pdo;
    
    try {
        // Get all verification statuses
        $stmt = $pdo->prepare("
            SELECT verification_type, status 
            FROM verification_status 
            WHERE user_id = ? AND verification_type IN ('identity', 'documents', 'insurance')
        ");
        $stmt->execute([$user_id]);
        $statuses = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        $required_types = ['identity', 'documents', 'insurance'];
        $status_map = [];
        
        foreach ($statuses as $s) {
            $status_map[$s['verification_type']] = $s['status'];
        }
        
        $all_approved = true;
        $has_pending = false;
        $has_rejected = false;
        
        foreach ($required_types as $type) {
            $status = $status_map[$type] ?? 'not_started';
            if ($status !== 'approved') {
                $all_approved = false;
            }
            if ($status === 'pending') {
                $has_pending = true;
            }
            if ($status === 'rejected') {
                $has_rejected = true;
            }
        }
        
        if ($all_approved) {
            $overall_status = 'verified';
            $is_verified = 1;
        } elseif ($has_rejected) {
            $overall_status = 'rejected';
            $is_verified = 0;
        } elseif ($has_pending) {
            $overall_status = 'pending';
            $is_verified = 0;
        } else {
            $overall_status = 'not_verified';
            $is_verified = 0;
        }
        
        // Update users table - update both verification_status and is_verified
        $stmt = $pdo->prepare("UPDATE users SET verification_status = ?, is_verified = ? WHERE id = ?");
        $stmt->execute([$overall_status, $is_verified, $user_id]);
        
        // Update handyman_profiles if exists
        $check = $pdo->prepare("SELECT id FROM handyman_profiles WHERE user_id = ?");
        $check->execute([$user_id]);
        
        if ($check->fetch()) {
            $stmt = $pdo->prepare("UPDATE handyman_profiles SET verification_status = ? WHERE user_id = ?");
            $stmt->execute([$overall_status, $user_id]);
        }
        
        return $overall_status;
    } catch (PDOException $e) {
        error_log("Error updating user verification status: " . $e->getMessage());
        return 'not_verified';
    }
}

/**
 * UPDATE verification document (for editing pending documents)
 */
function updateVerificationDocument($doc_id, $user_id, $type, $file, $additional_data = []) {
    global $pdo;
    
    if (empty($doc_id) || empty($user_id) || empty($type)) {
        return ['success' => false, 'message' => 'Invalid input data.'];
    }
    
    try {
        createVerificationTables();
        
        // Verify document belongs to user and is pending
        $check_stmt = $pdo->prepare("
            SELECT id, document_path, status FROM handyman_documents 
            WHERE id = ? AND handyman_id = ?
        ");
        $check_stmt->execute([$doc_id, $user_id]);
        $document = $check_stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$document) {
            return ['success' => false, 'message' => 'Document not found.'];
        }
        
        // Only allow editing if status is pending or rejected
        if (!in_array($document['status'], ['pending', 'rejected'])) {
            return ['success' => false, 'message' => 'This document cannot be edited in its current state.'];
        }
        
        $base_upload_dir = __DIR__ . "/../../uploads/verifications/";
        
        // If new file uploaded
        if (!empty($file) && $file['error'] === UPLOAD_ERR_OK) {
            // Validate file
            $allowed_types = ['jpg', 'jpeg', 'png', 'pdf'];
            $file_extension = strtolower(pathinfo($file["name"], PATHINFO_EXTENSION));
            
            if (!in_array($file_extension, $allowed_types)) {
                return ['success' => false, 'message' => 'Invalid file type. Allowed: JPG, PNG, PDF'];
            }
            
            if ($file["size"] > 10000000) {
                return ['success' => false, 'message' => 'File too large. Maximum size is 10MB.'];
            }
            
            $user_upload_dir = $base_upload_dir . $user_id . '/';
            
            // Generate filename
            $filename = $type . '_' . time() . '_' . uniqid() . '.' . $file_extension;
            $filename = preg_replace("/[^a-zA-Z0-9._-]/", "", $filename);
            
            $document_path = $user_id . '/' . $filename;
            $target_path = $user_upload_dir . $filename;
            
            // Upload new file
            if (!move_uploaded_file($file["tmp_name"], $target_path)) {
                return ['success' => false, 'message' => 'Failed to upload file.'];
            }
            
            // Delete old file if exists
            if (!empty($document['document_path'])) {
                $old_file_path = $base_upload_dir . $document['document_path'];
                if (file_exists($old_file_path)) {
                    unlink($old_file_path);
                }
            }
        } else {
            // Keep existing path
            $document_path = $document['document_path'];
        }
        
        // Get existing metadata
        $stmt = $pdo->prepare("SELECT metadata FROM handyman_documents WHERE id = ?");
        $stmt->execute([$doc_id]);
        $existing_metadata = $stmt->fetchColumn();
        $metadata_array = json_decode($existing_metadata, true) ?: [];
        
        // Merge new data
        $metadata_array['document_details'] = array_merge(
            $metadata_array['document_details'] ?? [],
            $additional_data
        );
        $metadata_array['updated_at'] = date('Y-m-d H:i:s');
        if (isset($filename)) {
            $metadata_array['updated_file'] = [
                'original_name' => $file['name'] ?? $metadata_array['original_name'] ?? null,
                'file_size' => $file['size'] ?? $metadata_array['file_size'] ?? null,
                'updated_at' => date('Y-m-d H:i:s')
            ];
        }
        
        $metadata = json_encode($metadata_array);
        
        // Update document
        $stmt = $pdo->prepare("
            UPDATE handyman_documents 
            SET document_path = ?, metadata = ?, submitted_at = NOW(), status = 'pending',
                reviewed_at = NULL, reviewed_by = NULL, admin_notes = NULL, rejection_reason = NULL
            WHERE id = ?
        ");
        $stmt->execute([$document_path, $metadata, $doc_id]);
        
        // Update verification status
        updateVerificationStatus($user_id, $type, 'pending');
        
        return [
            'success' => true,
            'message' => 'Document updated successfully and is pending review.',
            'id' => $doc_id
        ];
        
    } catch (PDOException $e) {
        error_log("Error in updateVerificationDocument: " . $e->getMessage());
        return ['success' => false, 'message' => 'Database error occurred.'];
    }
}

/**
 * Delete verification document (only if pending or rejected)
 */
function deleteVerificationDocument($doc_id, $user_id) {
    global $pdo;
    
    try {
        // Verify document belongs to user and is pending or rejected
        $stmt = $pdo->prepare("
            SELECT document_path, status, document_type FROM handyman_documents 
            WHERE id = ? AND handyman_id = ?
        ");
        $stmt->execute([$doc_id, $user_id]);
        $document = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$document) {
            return ['success' => false, 'message' => 'Document not found.'];
        }
        
        // Only allow deletion if status is pending or rejected
        if (!in_array($document['status'], ['pending', 'rejected'])) {
            return ['success' => false, 'message' => 'This document cannot be deleted in its current state.'];
        }
        
        // Delete file
        $file_path = __DIR__ . '/../../uploads/verifications/' . $document['document_path'];
        if (file_exists($file_path)) {
            unlink($file_path);
        }
        
        // Delete database record
        $stmt = $pdo->prepare("DELETE FROM handyman_documents WHERE id = ?");
        $stmt->execute([$doc_id]);
        
        // Update verification status to not_started
        $verification_type = mapToVerificationType($document['document_type']);
        updateVerificationStatus($user_id, $verification_type, 'not_started');
        
        return ['success' => true, 'message' => 'Document deleted successfully.'];
        
    } catch (PDOException $e) {
        error_log("Error in deleteVerificationDocument: " . $e->getMessage());
        return ['success' => false, 'message' => 'Database error occurred.'];
    }
}

/**
 * Get verification progress for a user
 */
function getVerificationProgress($user_id) {
    global $pdo;
    
    $result = [];
    
    try {
        createVerificationTables();
        initializeVerificationStatus($user_id);
        
        // Get from handyman_documents
        $stmt = $pdo->prepare("
            SELECT * FROM handyman_documents 
            WHERE handyman_id = ? 
            ORDER BY 
                CASE status
                    WHEN 'pending' THEN 1
                    WHEN 'approved' THEN 2
                    WHEN 'rejected' THEN 3
                END,
                submitted_at DESC
        ");
        $stmt->execute([$user_id]);
        $documents = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Get verification status
        $stmt = $pdo->prepare("SELECT * FROM verification_status WHERE user_id = ?");
        $stmt->execute([$user_id]);
        $status_records = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        $status_map = [];
        foreach ($status_records as $status) {
            $status_map[$status['verification_type']] = $status;
        }
        
        // Process documents
        foreach ($documents as $doc) {
            $type = mapToVerificationType($doc['document_type']);
            if (!isset($result[$type]) || strtotime($doc['submitted_at']) > strtotime($result[$type]['submitted_at'] ?? '1970-01-01')) {
                $metadata = json_decode($doc['metadata'] ?? '{}', true);
                $document_details = $metadata['document_details'] ?? [];
                
                $result[$type] = [
                    'id' => $doc['id'],
                    'status' => $doc['status'],
                    'document_path' => $doc['document_path'],
                    'submitted_at' => $doc['submitted_at'],
                    'reviewed_at' => $doc['reviewed_at'],
                    'admin_notes' => $doc['admin_notes'],
                    'rejection_reason' => $doc['rejection_reason'] ?? null,
                    'metadata' => $metadata,
                    'document_details' => $document_details,
                    'source_table' => 'handyman_documents'
                ];
            }
        }
        
        // Ensure all required types have entries
        $required_types = ['identity', 'documents', 'insurance'];
        foreach ($required_types as $type) {
            if (!isset($result[$type])) {
                $status = $status_map[$type]['status'] ?? 'not_started';
                $result[$type] = [
                    'id' => null,
                    'status' => $status,
                    'document_path' => null,
                    'submitted_at' => $status_map[$type]['submitted_at'] ?? null,
                    'reviewed_at' => $status_map[$type]['reviewed_at'] ?? null,
                    'admin_notes' => null,
                    'rejection_reason' => null,
                    'metadata' => [],
                    'document_details' => [],
                    'source_table' => null
                ];
            }
        }
        
        return $result;
        
    } catch (PDOException $e) {
        error_log("Error in getVerificationProgress: " . $e->getMessage());
        return [];
    }
}

/**
 * Calculate verification status
 */
function calculateVerificationStatus($verifications) {
    $required_types = ['identity', 'documents', 'insurance'];
    
    $results = [
        'completed' => 0,
        'pending' => 0,
        'rejected' => 0,
        'not_started' => 0,
        'total' => count($required_types),
        'progress' => 0,
        'overall_status' => 'not_verified'
    ];
    
    foreach ($required_types as $type) {
        if (isset($verifications[$type])) {
            $status = $verifications[$type]['status'];
            if ($status === 'approved') {
                $results['completed']++;
            } elseif ($status === 'pending') {
                $results['pending']++;
            } elseif ($status === 'rejected') {
                $results['rejected']++;
            } elseif ($status === 'not_started') {
                $results['not_started']++;
            }
        } else {
            $results['not_started']++;
        }
    }
    
    $results['progress'] = $results['total'] > 0 ? round(($results['completed'] / $results['total']) * 100) : 0;
    
    if ($results['completed'] === $results['total']) {
        $results['overall_status'] = 'verified';
    } elseif ($results['rejected'] > 0) {
        $results['overall_status'] = 'rejected';
    } elseif ($results['pending'] > 0) {
        $results['overall_status'] = 'pending';
    }
    
    return $results;
}

/**
 * Create admin notification
 */
function createAdminNotification($handyman_id, $document_type) {
    global $pdo;
    
    try {
        $stmt = $pdo->prepare("SELECT first_name, last_name FROM users WHERE id = ?");
        $stmt->execute([$handyman_id]);
        $handyman = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$handyman) return false;
        
        $name = $handyman['first_name'] . ' ' . $handyman['last_name'];
        $type_display = ucwords(str_replace('_', ' ', $document_type));
        
        // Get admins
        $admins = $pdo->query("SELECT id FROM users WHERE role = 'admin' OR user_type = 'admin'");
        
        while ($admin = $admins->fetch(PDO::FETCH_ASSOC)) {
            if (function_exists('createNotification')) {
                createNotification(
                    $admin['id'],
                    'verification',
                    'New Verification Document',
                    "$name submitted a $type_display document for review",
                    'system',
                    null,
                    null,
                    '/dashboard/admin/verifications.php'
                );
            }
        }
        
        return true;
    } catch (Exception $e) {
        error_log("Error creating admin notification: " . $e->getMessage());
        return false;
    }
}

/**
 * Review document (for admin) - UPDATED: Now properly sets users.is_verified
 */
function reviewDocument($document_id, $admin_id, $status, $notes = null, $rejection_reason = null) {
    global $pdo;
    
    if (empty($document_id) || empty($admin_id) || empty($status)) {
        return ['success' => false, 'message' => 'Missing required parameters'];
    }
    
    try {
        createVerificationTables();
        
        // Get document info
        $stmt = $pdo->prepare("
            SELECT hd.*, u.first_name, u.last_name, u.email 
            FROM handyman_documents hd
            JOIN users u ON hd.handyman_id = u.id
            WHERE hd.id = ?
        ");
        $stmt->execute([$document_id]);
        $document = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$document) {
            return ['success' => false, 'message' => 'Document not found'];
        }
        
        $handyman_id = $document['handyman_id'];
        
        // Update document
        if ($status === 'approved') {
            $stmt = $pdo->prepare("
                UPDATE handyman_documents 
                SET status = 'approved', admin_notes = ?, reviewed_by = ?, reviewed_at = NOW() 
                WHERE id = ?
            ");
            $result = $stmt->execute([$notes, $admin_id, $document_id]);
        } else {
            $stmt = $pdo->prepare("
                UPDATE handyman_documents 
                SET status = 'rejected', admin_notes = ?, rejection_reason = ?, reviewed_by = ?, reviewed_at = NOW() 
                WHERE id = ?
            ");
            $result = $stmt->execute([$notes, $rejection_reason, $admin_id, $document_id]);
        }
        
        if ($result) {
            // Map to verification type
            $verification_type = mapToVerificationType($document['document_type']);
            
            // Update verification status
            updateVerificationStatus($handyman_id, $verification_type, $status);
            
            // Check how many approved documents this handyman has
            $doc_count = $pdo->prepare("
                SELECT COUNT(*) as approved_count 
                FROM handyman_documents 
                WHERE handyman_id = ? AND status = 'approved'
            ");
            $doc_count->execute([$handyman_id]);
            $approved_count = $doc_count->fetch(PDO::FETCH_ASSOC)['approved_count'];
            
            // Check if all required types are approved (identity, documents, insurance)
            $type_check = $pdo->prepare("
                SELECT COUNT(DISTINCT document_type) as approved_types
                FROM handyman_documents 
                WHERE handyman_id = ? AND status = 'approved'
                AND document_type IN ('identity', 'id_card', 'documents', 'insurance')
            ");
            $type_check->execute([$handyman_id]);
            $approved_types = $type_check->fetch(PDO::FETCH_ASSOC)['approved_types'];
            
            // If they have all required types approved, mark as fully verified
            if ($approved_types >= 3 || $approved_count >= 3) {
                $pdo->prepare("UPDATE users SET is_verified = 1, verification_status = 'verified' WHERE id = ?")
                    ->execute([$handyman_id]);
                $pdo->prepare("UPDATE handyman_profiles SET verification_status = 'verified' WHERE user_id = ?")
                    ->execute([$handyman_id]);
                    
                // Send completion email
                sendVerificationCompleteEmail($handyman_id);
                
                createNotification(
                    $handyman_id,
                    'verification_complete',
                    'Congratulations!',
                    'You are now fully verified! You have received a verified badge on your profile.',
                    'admin',
                    $admin_id,
                    $document_id,
                    '/dashboard/handyman/dashboard.php'
                );
            } else {
                // Update overall status
                $overall_status = updateUserVerificationStatus($handyman_id);
            }
            
            // Create notification for handyman
            if (function_exists('createNotification')) {
                $notification_type = $status === 'approved' ? 'verification_approved' : 'verification_rejected';
                $notification_message = $status === 'approved' 
                    ? "Your " . ucwords(str_replace('_', ' ', $verification_type)) . " document has been approved!" 
                    : "Your " . ucwords(str_replace('_', ' ', $verification_type)) . " document was rejected. Reason: " . ($rejection_reason ?: 'Please resubmit with correct information.');
                
                createNotification(
                    $handyman_id,
                    $notification_type,
                    'Verification ' . ucfirst($status),
                    $notification_message,
                    'admin',
                    $admin_id,
                    $document_id,
                    '/dashboard/handyman/verification.php'
                );
            }
            
            // Send email
            if ($status === 'approved') {
                sendVerificationApprovedEmail($handyman_id, $verification_type);
            } else {
                sendVerificationRejectedEmail($handyman_id, $verification_type, $rejection_reason ?: 'Document does not meet requirements');
            }
            
            return [
                'success' => true,
                'message' => 'Document ' . ($status === 'approved' ? 'approved' : 'rejected') . ' successfully',
                'is_fully_verified' => ($approved_types >= 3 || $approved_count >= 3)
            ];
        }
        
        return ['success' => false, 'message' => 'Failed to update document'];
        
    } catch (Exception $e) {
        error_log("Error in reviewDocument: " . $e->getMessage());
        return ['success' => false, 'message' => 'Error: ' . $e->getMessage()];
    }
}

/**
 * Get verification stats for admin dashboard
 */
function getVerificationStats() {
    global $pdo;
    
    $stats = [
        'total_pending' => 0,
        'total_approved_today' => 0,
        'total_rejected_today' => 0,
        'avg_review_time' => 0,
        'by_type' => [],
        'recent_activity' => []
    ];
    
    try {
        createVerificationTables();
        
        // Total pending
        $stmt = $pdo->query("SELECT COUNT(*) FROM handyman_documents WHERE status = 'pending'");
        $stats['total_pending'] = (int)$stmt->fetchColumn();
        
        // Approved today
        $stmt = $pdo->query("SELECT COUNT(*) FROM handyman_documents WHERE status = 'approved' AND DATE(reviewed_at) = CURDATE()");
        $stats['total_approved_today'] = (int)$stmt->fetchColumn();
        
        // Rejected today
        $stmt = $pdo->query("SELECT COUNT(*) FROM handyman_documents WHERE status = 'rejected' AND DATE(reviewed_at) = CURDATE()");
        $stats['total_rejected_today'] = (int)$stmt->fetchColumn();
        
        // Average review time (in hours)
        $stmt = $pdo->query("
            SELECT AVG(TIMESTAMPDIFF(HOUR, submitted_at, reviewed_at)) 
            FROM handyman_documents 
            WHERE reviewed_at IS NOT NULL AND status != 'pending'
        ");
        $avg = $stmt->fetchColumn();
        $stats['avg_review_time'] = $avg ? round($avg, 1) : 0;
        
        // By type
        $types = ['identity', 'documents', 'insurance'];
        
        foreach ($types as $type) {
            $stats['by_type'][$type] = [
                'pending' => 0,
                'approved' => 0,
                'rejected' => 0
            ];
        }
        
        // Get stats for each document type
        $stmt = $pdo->query("
            SELECT document_type, status, COUNT(*) as count 
            FROM handyman_documents 
            GROUP BY document_type, status
        ");
        
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $type = mapToVerificationType($row['document_type']);
            if (isset($stats['by_type'][$type])) {
                $stats['by_type'][$type][$row['status']] = (int)$row['count'];
            }
        }
        
        // Recent activity
        $stmt = $pdo->query("
            SELECT 
                hd.*,
                u.first_name,
                u.last_name,
                u.email,
                u.avatar,
                a.first_name as admin_first_name,
                a.last_name as admin_last_name
            FROM handyman_documents hd
            JOIN users u ON hd.handyman_id = u.id
            LEFT JOIN users a ON hd.reviewed_by = a.id
            ORDER BY hd.submitted_at DESC
            LIMIT 10
        ");
        $stats['recent_activity'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        return $stats;
    } catch (Exception $e) {
        error_log("Error in getVerificationStats: " . $e->getMessage());
        return $stats;
    }
}

/**
 * Get verifications with filters (for admin)
 */
function getVerifications($filters = []) {
    global $pdo;
    
    try {
        createVerificationTables();
        
        $sql = "SELECT 
                    hd.*, 
                    u.id as user_id,
                    u.first_name, 
                    u.last_name, 
                    u.email,
                    u.avatar,
                    u.phone,
                    u.is_verified,
                    hp.business_name,
                    hp.verification_status,
                    (SELECT COUNT(*) FROM handyman_documents WHERE handyman_id = hd.handyman_id AND status = 'approved') as approved_count,
                    (SELECT COUNT(*) FROM handyman_documents WHERE handyman_id = hd.handyman_id AND status = 'pending') as pending_count,
                    (SELECT COUNT(*) FROM handyman_documents WHERE handyman_id = hd.handyman_id AND status = 'rejected') as rejected_count
                FROM handyman_documents hd
                JOIN users u ON hd.handyman_id = u.id
                LEFT JOIN handyman_profiles hp ON u.id = hp.user_id
                WHERE 1=1";
        
        $params = [];
        
        if (!empty($filters['status'])) {
            if ($filters['status'] !== 'all') {
                $sql .= " AND hd.status = ?";
                $params[] = $filters['status'];
            }
        }
        
        if (!empty($filters['document_type'])) {
            $sql .= " AND hd.document_type = ?";
            $params[] = $filters['document_type'];
        }
        
        if (!empty($filters['handyman_id'])) {
            $sql .= " AND hd.handyman_id = ?";
            $params[] = $filters['handyman_id'];
        }
        
        if (!empty($filters['search'])) {
            $sql .= " AND (u.first_name LIKE ? OR u.last_name LIKE ? OR u.email LIKE ? OR hp.business_name LIKE ?)";
            $search = "%{$filters['search']}%";
            $params[] = $search;
            $params[] = $search;
            $params[] = $search;
            $params[] = $search;
        }
        
        $sql .= " ORDER BY 
                    CASE hd.status 
                        WHEN 'pending' THEN 1 
                        WHEN 'approved' THEN 2 
                        ELSE 3 
                    END,
                    hd.submitted_at DESC";
        
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
        
    } catch (Exception $e) {
        error_log("Error in getVerifications: " . $e->getMessage());
        return [];
    }
}

/**
 * Send verification complete email
 */
function sendVerificationCompleteEmail($handyman_id) {
    global $pdo;
    
    try {
        $stmt = $pdo->prepare("
            SELECT u.first_name, u.last_name, u.email, u.is_verified 
            FROM users u
            WHERE u.id = ?
        ");
        $stmt->execute([$handyman_id]);
        $handyman = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$handyman || empty($handyman['email'])) return false;
        
        $name = $handyman['first_name'] . ' ' . $handyman['last_name'];
        
        $subject = "🎉 Congratulations! Your Account is Now Fully Verified";
        
        $body = "
        <html>
        <head>
            <style>
                body { font-family: Arial, sans-serif; line-height: 1.6; color: #333; }
                .container { max-width: 600px; margin: 0 auto; padding: 20px; }
                .header { background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; padding: 30px; text-align: center; border-radius: 10px 10px 0 0; }
                .content { background: #f9f9f9; padding: 30px; border-radius: 0 0 10px 10px; }
                .badge { background: #ffd700; color: #333; padding: 10px 20px; border-radius: 50px; display: inline-block; font-weight: bold; }
                .button { background: #667eea; color: white; padding: 12px 30px; text-decoration: none; border-radius: 50px; display: inline-block; margin-top: 20px; }
                .button:hover { background: #764ba2; }
            </style>
        </head>
        <body>
            <div class='container'>
                <div class='header'>
                    <h1>🎉 Congratulations $name!</h1>
                </div>
                <div class='content'>
                    <h2>Your Account is Now Fully Verified</h2>
                    <p>Great news! You have successfully completed all verification steps and now have a verified badge on your profile.</p>
                    
                    <div style='text-align: center; margin: 30px 0;'>
                        <span class='badge'>⭐ Verified Handyman ⭐</span>
                    </div>
                    
                    <h3>What's next?</h3>
                    <ul>
                        <li>✅ Receive job requests from homeowners</li>
                        <li>✅ Access premium job listings</li>
                        <li>✅ Build trust with clients through your verified badge</li>
                        <li>✅ Appear higher in search results</li>
                    </ul>
                    
                    <p style='text-align: center;'>
                        <a href='http://localhost/handyman_platform/dashboard/handyman/dashboard.php' class='button'>Go to Dashboard</a>
                    </p>
                    
                    <p style='margin-top: 30px; font-size: 12px; color: #999; text-align: center;'>
                        Thank you for being part of our community!
                    </p>
                </div>
            </div>
        </body>
        </html>
        ";
        
        if (function_exists('sendMailPHPMailer')) {
            return sendMailPHPMailer($handyman['email'], $subject, $body);
        } else {
            $headers = "MIME-Version: 1.0\r\n";
            $headers .= "Content-type:text/html;charset=UTF-8\r\n";
            $headers .= "From: Handyman Platform <noreply@handymanplatform.com>\r\n";
            return mail($handyman['email'], $subject, $body, $headers);
        }
    } catch (Exception $e) {
        error_log("Error sending verification complete email: " . $e->getMessage());
        return false;
    }
}

/**
 * Send verification approved email
 */
function sendVerificationApprovedEmail($handyman_id, $document_type) {
    global $pdo;
    
    try {
        $stmt = $pdo->prepare("SELECT first_name, last_name, email FROM users WHERE id = ?");
        $stmt->execute([$handyman_id]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$user) return false;
        
        $name = $user['first_name'] . ' ' . $user['last_name'];
        $type = ucwords(str_replace('_', ' ', $document_type));
        
        $subject = "✅ Your $type Document Has Been Approved";
        $body = "
        <html>
        <body>
            <h2>Hello $name,</h2>
            <p>Good news! Your <strong>$type</strong> document has been approved.</p>
            <p>You're one step closer to becoming fully verified!</p>
            <p><a href='http://localhost/handyman_platform/dashboard/handyman/verification.php'>Check your verification progress</a></p>
        </body>
        </html>
        ";
        
        if (function_exists('sendMailPHPMailer')) {
            return sendMailPHPMailer($user['email'], $subject, $body);
        }
        return true;
    } catch (Exception $e) {
        error_log("Error sending approval email: " . $e->getMessage());
        return false;
    }
}

/**
 * Send verification rejected email
 */
function sendVerificationRejectedEmail($handyman_id, $document_type, $reason) {
    global $pdo;
    
    try {
        $stmt = $pdo->prepare("SELECT first_name, last_name, email FROM users WHERE id = ?");
        $stmt->execute([$handyman_id]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$user) return false;
        
        $name = $user['first_name'] . ' ' . $user['last_name'];
        $type = ucwords(str_replace('_', ' ', $document_type));
        
        $subject = "⚠️ Your $type Document Needs Attention";
        $body = "
        <html>
        <body>
            <h2>Hello $name,</h2>
            <p>Your <strong>$type</strong> document was not approved.</p>
            <p><strong>Reason:</strong> $reason</p>
            <p>Please upload a new document with the correct information.</p>
            <p><a href='http://localhost/handyman_platform/dashboard/handyman/verification.php'>Resubmit Document</a></p>
        </body>
        </html>
        ";
        
        if (function_exists('sendMailPHPMailer')) {
            return sendMailPHPMailer($user['email'], $subject, $body);
        }
        return true;
    } catch (Exception $e) {
        error_log("Error sending rejection email: " . $e->getMessage());
        return false;
    }
}

// Create tables on load
createVerificationTables();
?>