<?php
/**
 * Profile Functions
 * Handles all profile CRUD operations
 * Version: 1.0.0
 */

require_once __DIR__ . '/../config/database.php';
// REMOVE this line: require_once __DIR__ . '/upload_functions.php';

/**
 * Get user profile by ID
 */
function getUserProfile($user_id) {
    global $pdo;
    
    try {
        $stmt = $pdo->prepare("
            SELECT id, email, user_type, first_name, last_name, phone, 
                   profile_image, avatar, bio, location, latitude, longitude,
                   email_notifications, sms_notifications, account_status,
                   email_verified_at, phone_verified_at, created_at
            FROM users 
            WHERE id = ? AND account_status != 'deleted'
        ");
        $stmt->execute([$user_id]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log("Error in getUserProfile: " . $e->getMessage());
        return false;
    }
}

/**
 * Update basic profile information
 */
function updateUserProfile($user_id, $data) {
    global $pdo;
    
    $allowed_fields = ['first_name', 'last_name', 'phone', 'bio', 'location', 
                       'latitude', 'longitude', 'email_notifications', 'sms_notifications'];
    
    $updates = [];
    $params = [];
    
    foreach ($data as $field => $value) {
        if (in_array($field, $allowed_fields)) {
            $updates[] = "`$field` = ?";
            $params[] = trim($value);
        }
    }
    
    if (empty($updates)) {
        return false;
    }
    
    $params[] = $user_id;
    $sql = "UPDATE users SET " . implode(', ', $updates) . " WHERE id = ?";
    
    try {
        $stmt = $pdo->prepare($sql);
        $result = $stmt->execute($params);
        
        if ($result && function_exists('logAudit')) {
            logAudit($user_id, 'profile_update', 'users', $user_id, null, $data);
        }
        
        return $result;
    } catch (PDOException $e) {
        error_log("Error in updateUserProfile: " . $e->getMessage());
        return false;
    }
}

/**
 * Get handyman professional profile
 */
function getHandymanProfile($user_id) {
    global $pdo;
    
    try {
        $stmt = $pdo->prepare("
            SELECT hp.*, u.first_name, u.last_name, u.email, u.avatar, u.location,
                   u.latitude, u.longitude, u.bio as user_bio
            FROM handyman_profiles hp
            JOIN users u ON hp.user_id = u.id
            WHERE hp.user_id = ?
        ");
        $stmt->execute([$user_id]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log("Error in getHandymanProfile: " . $e->getMessage());
        return false;
    }
}

/**
 * Create or update handyman professional profile
 */
function updateHandymanProfile($user_id, $data) {
    global $pdo;
    
    try {
        // Check if profile exists
        $stmt = $pdo->prepare("SELECT id FROM handyman_profiles WHERE user_id = ?");
        $stmt->execute([$user_id]);
        $exists = $stmt->fetch();
        
        if ($exists) {
            // Update existing
            $sql = "UPDATE handyman_profiles SET 
                    business_name = ?, business_description = ?, years_experience = ?,
                    hourly_rate = ?, service_radius = ?, insurance_proof = ?,
                    insurance_expiry = ?, insurance_verified = ?, updated_at = NOW()
                    WHERE user_id = ?";
            
            $stmt = $pdo->prepare($sql);
            return $stmt->execute([
                $data['business_name'] ?? null,
                $data['business_description'] ?? null,
                $data['years_experience'] ?? 0,
                $data['hourly_rate'] ?? 0,
                $data['service_radius'] ?? 25,
                $data['insurance_proof'] ?? null,
                $data['insurance_expiry'] ?? null,
                $data['insurance_verified'] ?? false,
                $user_id
            ]);
        } else {
            // Insert new
            $sql = "INSERT INTO handyman_profiles (
                    user_id, business_name, business_description, years_experience,
                    hourly_rate, service_radius, insurance_proof, insurance_expiry,
                    insurance_verified, created_at, updated_at
                    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())";
            
            $stmt = $pdo->prepare($sql);
            return $stmt->execute([
                $user_id,
                $data['business_name'] ?? null,
                $data['business_description'] ?? null,
                $data['years_experience'] ?? 0,
                $data['hourly_rate'] ?? 0,
                $data['service_radius'] ?? 25,
                $data['insurance_proof'] ?? null,
                $data['insurance_expiry'] ?? null,
                $data['insurance_verified'] ?? false
            ]);
        }
    } catch (PDOException $e) {
        error_log("Error in updateHandymanProfile: " . $e->getMessage());
        return false;
    }
}

/**
 * Get homeowner preferences
 */
function getHomeownerPreferences($user_id) {
    global $pdo;
    
    try {
        $stmt = $pdo->prepare("SELECT * FROM homeowner_preferences WHERE user_id = ?");
        $stmt->execute([$user_id]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log("Error in getHomeownerPreferences: " . $e->getMessage());
        return false;
    }
}

/**
 * Update homeowner preferences
 */
function updateHomeownerPreferences($user_id, $data) {
    global $pdo;
    
    try {
        // Check if preferences exist
        $stmt = $pdo->prepare("SELECT id FROM homeowner_preferences WHERE user_id = ?");
        $stmt->execute([$user_id]);
        $exists = $stmt->fetch();
        
        if ($exists) {
            $sql = "UPDATE homeowner_preferences SET 
                    property_type = ?, property_size = ?, preferred_contact = ?,
                    contact_time = ?, pet_owned = ?, pet_details = ?,
                    parking_available = ?, parking_details = ?,
                    preferred_handyman_gender = ?, emergency_contact_name = ?,
                    emergency_contact_phone = ?, special_instructions = ?,
                    updated_at = NOW()
                    WHERE user_id = ?";
        } else {
            $sql = "INSERT INTO homeowner_preferences (
                    user_id, property_type, property_size, preferred_contact,
                    contact_time, pet_owned, pet_details, parking_available,
                    parking_details, preferred_handyman_gender, emergency_contact_name,
                    emergency_contact_phone, special_instructions, created_at, updated_at
                    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())";
        }
        
        $stmt = $pdo->prepare($sql);
        $params = [
            $data['property_type'] ?? 'house',
            $data['property_size'] ?? null,
            $data['preferred_contact'] ?? 'email',
            $data['contact_time'] ?? 'any',
            $data['pet_owned'] ?? false,
            $data['pet_details'] ?? null,
            $data['parking_available'] ?? false,
            $data['parking_details'] ?? null,
            $data['preferred_handyman_gender'] ?? 'any',
            $data['emergency_contact_name'] ?? null,
            $data['emergency_contact_phone'] ?? null,
            $data['special_instructions'] ?? null
        ];
        
        if ($exists) {
            $params[] = $user_id;
        } else {
            array_unshift($params, $user_id);
        }
        
        return $stmt->execute($params);
    } catch (PDOException $e) {
        error_log("Error in updateHomeownerPreferences: " . $e->getMessage());
        return false;
    }
}

/**
 * Change user password
 */
function changePassword($user_id, $current_password, $new_password) {
    global $pdo;
    
    try {
        // Verify current password
        $stmt = $pdo->prepare("SELECT password FROM users WHERE id = ?");
        $stmt->execute([$user_id]);
        $user = $stmt->fetch();
        
        if (!$user || !password_verify($current_password, $user['password'])) {
            return ['success' => false, 'message' => 'Current password is incorrect'];
        }
        
        // Update password
        $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
        $stmt = $pdo->prepare("UPDATE users SET password = ? WHERE id = ?");
        $result = $stmt->execute([$hashed_password, $user_id]);
        
        if ($result && function_exists('logAudit')) {
            logAudit($user_id, 'password_change', 'users', $user_id);
        }
        
        return ['success' => true, 'message' => 'Password changed successfully'];
    } catch (PDOException $e) {
        error_log("Error in changePassword: " . $e->getMessage());
        return ['success' => false, 'message' => 'Database error occurred'];
    }
}

/**
 * Update notification settings
 */
function updateNotificationSettings($user_id, $email_notifications, $sms_notifications) {
    global $pdo;
    
    try {
        $stmt = $pdo->prepare("
            UPDATE users 
            SET email_notifications = ?, sms_notifications = ? 
            WHERE id = ?
        ");
        return $stmt->execute([$email_notifications, $sms_notifications, $user_id]);
    } catch (PDOException $e) {
        error_log("Error in updateNotificationSettings: " . $e->getMessage());
        return false;
    }
}

/**
 * Get handyman skills
 */
function getHandymanSkills($handyman_id) {
    global $pdo;
    
    try {
        $stmt = $pdo->prepare("
            SELECT s.*, hs.years_experience, hs.hourly_rate_modifier, 
                   hs.is_certified, hs.certification_file
            FROM skills s
            JOIN handyman_skills hs ON s.id = hs.skill_id
            WHERE hs.handyman_id = ? AND s.is_active = 1
            ORDER BY s.category, s.sort_order
        ");
        $stmt->execute([$handyman_id]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log("Error in getHandymanSkills: " . $e->getMessage());
        return [];
    }
}

/**
 * Update handyman skills
 */
function updateHandymanSkills($handyman_id, $skills) {
    global $pdo;
    
    try {
        $pdo->beginTransaction();
        
        // Delete existing skills
        $stmt = $pdo->prepare("DELETE FROM handyman_skills WHERE handyman_id = ?");
        $stmt->execute([$handyman_id]);
        
        // Insert new skills
        if (!empty($skills)) {
            $sql = "INSERT INTO handyman_skills (handyman_id, skill_id, years_experience, 
                    hourly_rate_modifier, is_certified, certification_file) 
                    VALUES (?, ?, ?, ?, ?, ?)";
            $stmt = $pdo->prepare($sql);
            
            foreach ($skills as $skill) {
                $stmt->execute([
                    $handyman_id,
                    $skill['skill_id'],
                    $skill['years_experience'] ?? 0,
                    $skill['hourly_rate_modifier'] ?? 1.00,
                    $skill['is_certified'] ?? false,
                    $skill['certification_file'] ?? null
                ]);
            }
        }
        
        $pdo->commit();
        return true;
    } catch (Exception $e) {
        $pdo->rollBack();
        error_log("Error in updateHandymanSkills: " . $e->getMessage());
        return false;
    }
}

/**
 * Get available skills for selection
 */
function getAllSkills() {
    global $pdo;
    
    try {
        $stmt = $pdo->query("
            SELECT * FROM skills 
            WHERE is_active = 1 
            ORDER BY category, sort_order, skill_name
        ");
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log("Error in getAllSkills: " . $e->getMessage());
        return [];
    }
}

/**
 * Log audit trail - WITH FUNCTION EXISTS CHECK
 */
if (!function_exists('logAudit')) {
    function logAudit($user_id, $action, $entity_type, $entity_id = null, $old_values = null, $new_values = null) {
        global $pdo;
        
        try {
            $stmt = $pdo->prepare("
                INSERT INTO audit_log (user_id, action, entity_type, entity_id, 
                                      old_values, new_values, ip_address, user_agent)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)
            ");
            
            return $stmt->execute([
                $user_id,
                $action,
                $entity_type,
                $entity_id,
                $old_values ? json_encode($old_values) : null,
                $new_values ? json_encode($new_values) : null,
                $_SERVER['REMOTE_ADDR'] ?? null,
                $_SERVER['HTTP_USER_AGENT'] ?? null
            ]);
        } catch (PDOException $e) {
            error_log("Error in logAudit: " . $e->getMessage());
            return false;
        }
    }
}

/**
 * Delete user account (soft delete)
 */
function deleteUserAccount($user_id) {
    global $pdo;
    
    try {
        $stmt = $pdo->prepare("
            UPDATE users 
            SET account_status = 'deleted', deleted_at = NOW() 
            WHERE id = ?
        ");
        return $stmt->execute([$user_id]);
    } catch (PDOException $e) {
        error_log("Error in deleteUserAccount: " . $e->getMessage());
        return false;
    }
}

/**
 * Get user statistics
 */
function getUserStats($user_id) {
    global $pdo;
    
    $stats = [
        'member_since' => null,
        'profile_views' => 0,
        'verification_status' => 'not_verified',
        'documents_uploaded' => 0
    ];
    
    try {
        // Get member since
        $stmt = $pdo->prepare("SELECT created_at FROM users WHERE id = ?");
        $stmt->execute([$user_id]);
        $user = $stmt->fetch();
        $stats['member_since'] = $user ? $user['created_at'] : null;
        
        // Get verification documents count
        $stmt = $pdo->prepare("
            SELECT COUNT(*) as count FROM verification_documents 
            WHERE user_id = ?
        ");
        $stmt->execute([$user_id]);
        $result = $stmt->fetch();
        $stats['documents_uploaded'] = $result['count'] ?? 0;
        
        // Get verification status
        $stmt = $pdo->prepare("
            SELECT status FROM verification_documents 
            WHERE user_id = ? ORDER BY uploaded_at DESC LIMIT 1
        ");
        $stmt->execute([$user_id]);
        $result = $stmt->fetch();
        $stats['verification_status'] = $result['status'] ?? 'not_started';
        
        return $stats;
    } catch (PDOException $e) {
        error_log("Error in getUserStats: " . $e->getMessage());
        return $stats;
    }
}

/**
 * Validate profile data
 */
function validateProfileData($data) {
    $errors = [];
    
    if (isset($data['first_name']) && strlen($data['first_name']) < 2) {
        $errors['first_name'] = 'First name must be at least 2 characters';
    }
    
    if (isset($data['last_name']) && strlen($data['last_name']) < 2) {
        $errors['last_name'] = 'Last name must be at least 2 characters';
    }
    
    if (isset($data['phone']) && !empty($data['phone'])) {
        $phone = preg_replace('/[^0-9]/', '', $data['phone']);
        if (strlen($phone) < 10) {
            $errors['phone'] = 'Please enter a valid phone number';
        }
    }
    
    if (isset($data['bio']) && strlen($data['bio']) > 1000) {
        $errors['bio'] = 'Bio must not exceed 1000 characters';
    }
    
    if (isset($data['hourly_rate']) && $data['hourly_rate'] < 0) {
        $errors['hourly_rate'] = 'Hourly rate cannot be negative';
    }
    
    if (isset($data['years_experience']) && $data['years_experience'] < 0) {
        $errors['years_experience'] = 'Years of experience cannot be negative';
    }
    
    return $errors;
}

/**
 * Search handymen by criteria
 */
function searchHandymen($criteria = []) {
    global $pdo;
    
    $sql = "
        SELECT u.*, hp.*,
               (SELECT COUNT(*) FROM handyman_skills hs WHERE hs.handyman_id = u.id) as skill_count,
               (SELECT COUNT(*) FROM handyman_portfolio hpj WHERE hpj.user_id = u.id AND hpj.status = 'active') as portfolio_count
        FROM users u
        JOIN handyman_profiles hp ON u.id = hp.user_id
        WHERE u.user_type = 'handyman' 
          AND u.account_status = 'active'
    ";
    
    $params = [];
    
    if (!empty($criteria['skill_id'])) {
        $sql .= " AND u.id IN (SELECT handyman_id FROM handyman_skills WHERE skill_id = ?)";
        $params[] = $criteria['skill_id'];
    }
    
    if (!empty($criteria['verified'])) {
        $sql .= " AND hp.is_verified = 1";
    }
    
    if (!empty($criteria['min_rating'])) {
        $sql .= " AND hp.rating_avg >= ?";
        $params[] = $criteria['min_rating'];
    }
    
    if (!empty($criteria['max_hourly_rate'])) {
        $sql .= " AND hp.hourly_rate <= ?";
        $params[] = $criteria['max_hourly_rate'];
    }
    
    if (!empty($criteria['location']) && !empty($criteria['radius'])) {
        // Simple location search - would need proper geolocation in production
        $sql .= " AND u.location LIKE ?";
        $params[] = '%' . $criteria['location'] . '%';
    }
    
    $sql .= " ORDER BY hp.rating_avg DESC, hp.jobs_completed DESC";
    
    if (!empty($criteria['limit'])) {
        $sql .= " LIMIT ?";
        $params[] = $criteria['limit'];
    }
    
    try {
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log("Error in searchHandymen: " . $e->getMessage());
        return [];
    }
}

/**
 * Get favorite handymen for homeowner
 */
function getFavoriteHandymen($homeowner_id) {
    global $pdo;
    
    try {
        $stmt = $pdo->prepare("
            SELECT u.id, u.first_name, u.last_name, u.avatar, u.location,
                   hp.business_name, hp.hourly_rate, hp.rating_avg, hp.rating_count,
                   hp.is_verified, hp.verification_badge, hp.years_experience,
                   fh.created_at as favorited_at, fh.notes
            FROM favorite_handymen fh
            JOIN users u ON fh.handyman_id = u.id
            JOIN handyman_profiles hp ON u.id = hp.user_id
            WHERE fh.homeowner_id = ?
            ORDER BY fh.created_at DESC
        ");
        $stmt->execute([$homeowner_id]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log("Error in getFavoriteHandymen: " . $e->getMessage());
        return [];
    }
}

/**
 * Add handyman to favorites
 */
function addFavoriteHandyman($homeowner_id, $handyman_id, $notes = null) {
    global $pdo;
    
    try {
        $stmt = $pdo->prepare("
            INSERT INTO favorite_handymen (homeowner_id, handyman_id, notes, created_at)
            VALUES (?, ?, ?, NOW())
            ON DUPLICATE KEY UPDATE notes = VALUES(notes)
        ");
        return $stmt->execute([$homeowner_id, $handyman_id, $notes]);
    } catch (PDOException $e) {
        error_log("Error in addFavoriteHandyman: " . $e->getMessage());
        return false;
    }
}

/**
 * Remove handyman from favorites
 */
function removeFavoriteHandyman($homeowner_id, $handyman_id) {
    global $pdo;
    
    try {
        $stmt = $pdo->prepare("
            DELETE FROM favorite_handymen 
            WHERE homeowner_id = ? AND handyman_id = ?
        ");
        return $stmt->execute([$homeowner_id, $handyman_id]);
    } catch (PDOException $e) {
        error_log("Error in removeFavoriteHandyman: " . $e->getMessage());
        return false;
    }
}

/**
 * Check if handyman is favorited by homeowner
 */
function isFavoriteHandyman($homeowner_id, $handyman_id) {
    global $pdo;
    
    try {
        $stmt = $pdo->prepare("
            SELECT COUNT(*) FROM favorite_handymen 
            WHERE homeowner_id = ? AND handyman_id = ?
        ");
        $stmt->execute([$homeowner_id, $handyman_id]);
        return $stmt->fetchColumn() > 0;
    } catch (PDOException $e) {
        error_log("Error in isFavoriteHandyman: " . $e->getMessage());
        return false;
    }
}

/**
 * Update last login timestamp
 */
function updateLastLogin($user_id) {
    global $pdo;
    
    try {
        $stmt = $pdo->prepare("UPDATE users SET last_login = NOW() WHERE id = ?");
        return $stmt->execute([$user_id]);
    } catch (PDOException $e) {
        error_log("Error in updateLastLogin: " . $e->getMessage());
        return false;
    }
}

?>