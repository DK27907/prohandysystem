<?php
/**
 * UPLOAD FUNCTIONS
 * Handles all file upload operations and avatar management
 * Phase 2 - Handyman Platform
 */

// Prevent multiple inclusions
if (!defined('UPLOAD_FUNCTIONS_LOADED')) {
    define('UPLOAD_FUNCTIONS_LOADED', true);

    require_once __DIR__ . '/../config/database.php';
    
    // Check if profile_functions.php exists before requiring
    $profile_functions_path = __DIR__ . '/profile_functions.php';
    if (file_exists($profile_functions_path)) {
        require_once $profile_functions_path;
    }

    /**
     * Upload configuration
     */
    if (!defined('UPLOAD_PATH')) {
        define('UPLOAD_PATH', dirname(dirname(__DIR__)) . '/uploads/');
    }
    if (!defined('MAX_FILE_SIZE')) {
        define('MAX_FILE_SIZE', 10 * 1024 * 1024); // 10MB
    }
    if (!defined('MAX_AVATAR_SIZE')) {
        define('MAX_AVATAR_SIZE', 2 * 1024 * 1024); // 2MB
    }
    if (!defined('ALLOWED_IMAGES')) {
        define('ALLOWED_IMAGES', ['jpg', 'jpeg', 'png', 'gif']);
    }
    if (!defined('ALLOWED_DOCUMENTS')) {
        define('ALLOWED_DOCUMENTS', ['jpg', 'jpeg', 'png', 'pdf', 'doc', 'docx']);
    }

    /**
     * Get avatar URL with fallback to initials
     * 
     * @param string|null $avatar Avatar filename from database
     * @param string $first_name User's first name
     * @param string $last_name User's last name
     * @param int $size Size in pixels
     * @return string URL to avatar image or data URI for initials
     */
    function getAvatarUrl($avatar, $first_name = '', $last_name = '', $size = 100) {
        // If avatar exists and is not empty/null, return the file URL
        if (!empty($avatar) && $avatar !== 'default-avatar.png' && $avatar !== 'null') {
            $file_path = UPLOAD_PATH . 'profiles/' . $avatar;
            if (file_exists($file_path)) {
                return '/uploads/profiles/' . $avatar;
            }
        }
        
        // Otherwise generate initials avatar
        return getInitialsAvatar($first_name, $last_name, $size);
    }

    /**
     * Generate a data URI for initials-based avatar
     * 
     * @param string $first_name First name
     * @param string $last_name Last name
     * @param int $size Size in pixels
     * @return string Data URI for SVG avatar
     */
    function getInitialsAvatar($first_name = '', $last_name = '', $size = 100) {
        // Get initials
        $initials = getInitials($first_name, $last_name);
        
        // Generate a consistent color based on the name
        $colors = generateAvatarColors($first_name . $last_name);
        
        // Create SVG
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="' . $size . '" height="' . $size . '" viewBox="0 0 ' . $size . ' ' . $size . '">';
        $svg .= '<rect width="' . $size . '" height="' . $size . '" fill="' . $colors['background'] . '"/>';
        $svg .= '<text x="50%" y="50%" dy=".1em" fill="' . $colors['text'] . '" font-size="' . ($size * 0.4) . '" ';
        $svg .= 'font-family="Arial, Helvetica, sans-serif" text-anchor="middle" dominant-baseline="middle" font-weight="bold">';
        $svg .= $initials;
        $svg .= '</text>';
        $svg .= '</svg>';
        
        return 'data:image/svg+xml,' . rawurlencode($svg);
    }

    /**
     * Get initials from first and last name
     * 
     * @param string $first_name First name
     * @param string $last_name Last name
     * @return string Initials (max 2 characters)
     */
    function getInitials($first_name = '', $last_name = '') {
        $initials = '';
        
        if (!empty($first_name)) {
            $initials .= strtoupper(substr($first_name, 0, 1));
        }
        
        if (!empty($last_name)) {
            $initials .= strtoupper(substr($last_name, 0, 1));
        }
        
        // If no initials, return default
        if (empty($initials)) {
            return '?';
        }
        
        return $initials;
    }

    /**
     * Generate consistent colors for avatar based on string
     * 
     * @param string $string Input string (usually name)
     * @return array Array with 'background' and 'text' colors
     */
    function generateAvatarColors($string) {
        // Predefined color pairs that look good together
        $color_pairs = [
            ['background' => '#4299e1', 'text' => '#ffffff'], // Blue
            ['background' => '#48bb78', 'text' => '#ffffff'], // Green
            ['background' => '#ed8936', 'text' => '#ffffff'], // Orange
            ['background' => '#9f7aea', 'text' => '#ffffff'], // Purple
            ['background' => '#f56565', 'text' => '#ffffff'], // Red
            ['background' => '#667eea', 'text' => '#ffffff'], // Indigo
            ['background' => '#38b2ac', 'text' => '#ffffff'], // Teal
            ['background' => '#d53f8c', 'text' => '#ffffff'], // Pink
            ['background' => '#718096', 'text' => '#ffffff'], // Gray
            ['background' => '#ecc94b', 'text' => '#000000'], // Yellow
            ['background' => '#4a5568', 'text' => '#ffffff'], // Dark Gray
            ['background' => '#3182ce', 'text' => '#ffffff'], // Royal Blue
            ['background' => '#805ad5', 'text' => '#ffffff'], // Purple
            ['background' => '#dd6b20', 'text' => '#ffffff'], // Orange Dark
            ['background' => '#c53030', 'text' => '#ffffff'], // Red Dark
        ];
        
        // Generate a consistent index based on the string
        $index = abs(crc32($string)) % count($color_pairs);
        
        return $color_pairs[$index];
    }

    /**
     * Upload profile image (alias for uploadAvatar for backward compatibility)
     * 
     * @param array $file The uploaded file from $_FILES
     * @param int $user_id User ID
     * @return array Result array with success status and message
     */
    function uploadProfileImage($file, $user_id) {
        return uploadAvatar($user_id, $file);
    }

    /**
     * Remove profile image (alias for deleteAvatar for backward compatibility)
     * 
     * @param int $user_id User ID
     * @return array Result array with success status and message
     */
    function removeProfileImage($user_id) {
        $result = deleteAvatar($user_id);
        if ($result) {
            return ['success' => true, 'message' => 'Profile picture removed successfully'];
        } else {
            return ['success' => false, 'message' => 'Failed to remove profile picture'];
        }
    }

    /**
     * Upload profile avatar
     * 
     * @param int $user_id User ID
     * @param array $file The uploaded file from $_FILES
     * @return array Result array with success status and message
     */
    function uploadAvatar($user_id, $file) {
        // Validate input
        if (empty($user_id) || !is_numeric($user_id)) {
            return ['success' => false, 'message' => 'Invalid user ID'];
        }
        
        // Validate file
        $validation = validateUpload($file, 'avatar');
        if (!$validation['success']) {
            return $validation;
        }
        
        try {
            // Create profiles directory if it doesn't exist
            $profile_dir = UPLOAD_PATH . 'profiles/';
            if (!is_dir($profile_dir)) {
                if (!mkdir($profile_dir, 0755, true)) {
                    error_log("Failed to create directory: " . $profile_dir);
                    return ['success' => false, 'message' => 'Failed to create upload directory'];
                }
            }
            
            // Check if directory is writable
            if (!is_writable($profile_dir)) {
                error_log("Directory not writable: " . $profile_dir);
                return ['success' => false, 'message' => 'Upload directory is not writable'];
            }
            
            // Generate filename with user ID and timestamp
            $extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
            $filename = 'avatar_' . $user_id . '_' . time() . '.' . $extension;
            $upload_path = $profile_dir . $filename;
            
            // Move uploaded file
            if (!move_uploaded_file($file['tmp_name'], $upload_path)) {
                error_log("Failed to move uploaded file from " . $file['tmp_name'] . " to " . $upload_path);
                return ['success' => false, 'message' => 'Failed to save file'];
            }
            
            // Set permissions
            chmod($upload_path, 0644);
            
            // Get current avatar from database before updating
            $current_avatar = null;
            global $pdo;
            
            if (isset($pdo)) {
                $stmt = $pdo->prepare("SELECT avatar FROM users WHERE id = ?");
                $stmt->execute([$user_id]);
                $current_avatar = $stmt->fetchColumn();
                
                // Update database with new avatar
                $stmt = $pdo->prepare("UPDATE users SET avatar = ? WHERE id = ?");
                $result = $stmt->execute([$filename, $user_id]);
                
                if (!$result) {
                    // If database update fails, delete the uploaded file
                    if (file_exists($upload_path)) {
                        unlink($upload_path);
                    }
                    error_log("Database update failed for user: " . $user_id);
                    return ['success' => false, 'message' => 'Failed to update database'];
                }
            }
            
            // Delete old avatar if it exists and is not default
            if ($current_avatar && $current_avatar != 'default-avatar.png' && $current_avatar != $filename) {
                $old_path = $profile_dir . $current_avatar;
                if (file_exists($old_path)) {
                    unlink($old_path);
                }
            }
            
            // Record in uploads table if function exists
            if (function_exists('recordUpload')) {
                recordUpload($user_id, $filename, $upload_path, $extension, $file['size'], 'avatar');
            }
            
            // Log activity if function exists
            if (function_exists('logAudit')) {
                logAudit($user_id, 'avatar_upload', 'users', $user_id, null, ['avatar' => $filename]);
            }
            
            return [
                'success' => true,
                'message' => 'Avatar uploaded successfully',
                'filename' => $filename,
                'path' => '/uploads/profiles/' . $filename
            ];
            
        } catch (Exception $e) {
            error_log("Avatar upload error: " . $e->getMessage());
            return ['success' => false, 'message' => 'Upload failed: ' . $e->getMessage()];
        }
    }

    /**
     * Upload portfolio image - FIXED to use image_path column
     */
    function uploadPortfolioImage($user_id, $file, $title, $description = null, $category = null) {
        // Validate input
        if (empty($user_id) || !is_numeric($user_id)) {
            return ['success' => false, 'message' => 'Invalid user ID'];
        }
        
        if (empty($title)) {
            return ['success' => false, 'message' => 'Title is required'];
        }
        
        // Validate file
        $validation = validateUpload($file, 'portfolio');
        if (!$validation['success']) {
            return $validation;
        }
        
        try {
            // Create portfolio directory if it doesn't exist
            $portfolio_dir = UPLOAD_PATH . 'portfolio/';
            if (!is_dir($portfolio_dir)) {
                if (!mkdir($portfolio_dir, 0755, true)) {
                    error_log("Failed to create directory: " . $portfolio_dir);
                    return ['success' => false, 'message' => 'Failed to create upload directory'];
                }
            }
            
            // Check if directory is writable
            if (!is_writable($portfolio_dir)) {
                error_log("Directory not writable: " . $portfolio_dir);
                return ['success' => false, 'message' => 'Upload directory is not writable'];
            }
            
            // Generate filename
            $extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
            $filename = 'portfolio_' . $user_id . '_' . time() . '_' . uniqid() . '.' . $extension;
            $upload_path = $portfolio_dir . $filename;
            
            // Move uploaded file
            if (!move_uploaded_file($file['tmp_name'], $upload_path)) {
                error_log("Failed to move uploaded file from " . $file['tmp_name'] . " to " . $upload_path);
                return ['success' => false, 'message' => 'Failed to save image'];
            }
            
            // Set permissions
            chmod($upload_path, 0644);
            
            // Create thumbnail
            $thumbnail = createThumbnail($upload_path, $extension);
            
            // Save to database
            global $pdo;
            $portfolio_id = null;
            
            if (isset($pdo)) {
                // Check if handyman_portfolio table exists
                $table_check = $pdo->query("SHOW TABLES LIKE 'handyman_portfolio'");
                if ($table_check->rowCount() > 0) {
                    // Check which column name to use (image_path or image_url)
                    $columns = $pdo->query("SHOW COLUMNS FROM handyman_portfolio")->fetchAll(PDO::FETCH_COLUMN);
                    $image_column = in_array('image_path', $columns) ? 'image_path' : 'image_url';
                    
                    $stmt = $pdo->prepare("
                        INSERT INTO handyman_portfolio 
                        (user_id, title, description, $image_column, thumbnail_url, category, status, created_at)
                        VALUES (?, ?, ?, ?, ?, ?, 'active', NOW())
                    ");
                    
                    $result = $stmt->execute([
                        $user_id,
                        $title,
                        $description,
                        $filename,
                        $thumbnail,
                        $category
                    ]);
                    
                    if ($result) {
                        $portfolio_id = $pdo->lastInsertId();
                    } else {
                        // If database insert fails, delete the uploaded file
                        if (file_exists($upload_path)) {
                            unlink($upload_path);
                        }
                        if ($thumbnail && file_exists($portfolio_dir . $thumbnail)) {
                            unlink($portfolio_dir . $thumbnail);
                        }
                        return ['success' => false, 'message' => 'Failed to save to database'];
                    }
                } else {
                    // Table doesn't exist, just return success without database entry
                    error_log("handyman_portfolio table does not exist");
                }
            }
            
            // Record in uploads table if function exists
            if (function_exists('recordUpload')) {
                recordUpload($user_id, $filename, $upload_path, $extension, $file['size'], 'portfolio');
            }
            
            // Log activity if function exists
            if (function_exists('logAudit') && $portfolio_id) {
                logAudit($user_id, 'portfolio_upload', 'handyman_portfolio', $portfolio_id);
            }
            
            return [
                'success' => true,
                'message' => 'Portfolio image uploaded successfully',
                'portfolio_id' => $portfolio_id,
                'filename' => $filename,
                'thumbnail' => $thumbnail,
                'image_url' => '/uploads/portfolio/' . $filename,
                'thumbnail_url' => $thumbnail ? '/uploads/portfolio/' . $thumbnail : null
            ];
            
        } catch (Exception $e) {
            error_log("Portfolio upload error: " . $e->getMessage());
            return ['success' => false, 'message' => 'Upload failed: ' . $e->getMessage()];
        }
    }

    /**
     * Delete portfolio image - FIXED to use image_path column
     */
    function deletePortfolioImage($portfolio_id, $user_id) {
        if (empty($portfolio_id) || !is_numeric($portfolio_id)) {
            return false;
        }
        
        try {
            global $pdo;
            
            if (!isset($pdo)) {
                return false;
            }
            
            // Check which column name to use (image_path or image_url)
            $columns = $pdo->query("SHOW COLUMNS FROM handyman_portfolio")->fetchAll(PDO::FETCH_COLUMN);
            $image_column = in_array('image_path', $columns) ? 'image_path' : 'image_url';
            
            // Get portfolio image info
            $stmt = $pdo->prepare("SELECT $image_column as image_path, thumbnail_url FROM handyman_portfolio WHERE id = ? AND user_id = ?");
            $stmt->execute([$portfolio_id, $user_id]);
            $portfolio = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if (!$portfolio) {
                return false;
            }
            
            // Delete image file
            if (!empty($portfolio['image_path'])) {
                $image_path = UPLOAD_PATH . 'portfolio/' . $portfolio['image_path'];
                if (file_exists($image_path)) {
                    unlink($image_path);
                }
            }
            
            // Delete thumbnail file
            if (!empty($portfolio['thumbnail_url'])) {
                $thumb_path = UPLOAD_PATH . 'portfolio/' . $portfolio['thumbnail_url'];
                if (file_exists($thumb_path)) {
                    unlink($thumb_path);
                }
            }
            
            // Delete from database
            $stmt = $pdo->prepare("DELETE FROM handyman_portfolio WHERE id = ? AND user_id = ?");
            $result = $stmt->execute([$portfolio_id, $user_id]);
            
            if ($result && function_exists('logAudit')) {
                logAudit($user_id, 'portfolio_delete', 'handyman_portfolio', $portfolio_id);
            }
            
            return $result;
            
        } catch (Exception $e) {
            error_log("Delete portfolio error: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Upload verification document
     */
    function uploadDocument($user_id, $file, $document_type) {
        // Validate input
        if (empty($user_id) || !is_numeric($user_id)) {
            return ['success' => false, 'message' => 'Invalid user ID'];
        }
        
        $valid_types = ['id_card', 'license', 'certificate', 'insurance', 'business_license'];
        if (!in_array($document_type, $valid_types)) {
            return ['success' => false, 'message' => 'Invalid document type'];
        }
        
        // Validate file
        $validation = validateUpload($file, 'document');
        if (!$validation['success']) {
            return $validation;
        }
        
        try {
            // Create documents directory if it doesn't exist
            $documents_dir = UPLOAD_PATH . 'documents/';
            if (!is_dir($documents_dir)) {
                if (!mkdir($documents_dir, 0755, true)) {
                    error_log("Failed to create directory: " . $documents_dir);
                    return ['success' => false, 'message' => 'Failed to create upload directory'];
                }
            }
            
            // Check if directory is writable
            if (!is_writable($documents_dir)) {
                error_log("Directory not writable: " . $documents_dir);
                return ['success' => false, 'message' => 'Upload directory is not writable'];
            }
            
            // Generate filename
            $extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
            $filename = 'doc_' . $user_id . '_' . $document_type . '_' . time() . '.' . $extension;
            $upload_path = $documents_dir . $filename;
            
            // Move uploaded file
            if (!move_uploaded_file($file['tmp_name'], $upload_path)) {
                error_log("Failed to move uploaded file from " . $file['tmp_name'] . " to " . $upload_path);
                return ['success' => false, 'message' => 'Failed to save document'];
            }
            
            // Set permissions
            chmod($upload_path, 0644);
            
            // Save to database
            global $pdo;
            
            if (isset($pdo)) {
                // Check if verification_documents table exists
                $table_check = $pdo->query("SHOW TABLES LIKE 'verification_documents'");
                if ($table_check->rowCount() > 0) {
                    // Check if document already exists
                    $check = $pdo->prepare("
                        SELECT id FROM verification_documents 
                        WHERE user_id = ? AND document_type = ? AND status = 'pending'
                    ");
                    $check->execute([$user_id, $document_type]);
                    
                    if ($check->rowCount() > 0) {
                        // Update existing pending document
                        $stmt = $pdo->prepare("
                            UPDATE verification_documents 
                            SET document_file = ?, status = 'pending', uploaded_at = NOW(),
                                rejection_reason = NULL, reviewed_by = NULL, reviewed_at = NULL
                            WHERE user_id = ? AND document_type = ? AND status = 'pending'
                        ");
                        $stmt->execute([$filename, $user_id, $document_type]);
                    } else {
                        // Insert new document
                        $stmt = $pdo->prepare("
                            INSERT INTO verification_documents 
                            (user_id, document_type, document_file, status, ip_address, user_agent, uploaded_at)
                            VALUES (?, ?, ?, 'pending', ?, ?, NOW())
                        ");
                        $stmt->execute([
                            $user_id,
                            $document_type,
                            $filename,
                            $_SERVER['REMOTE_ADDR'] ?? null,
                            $_SERVER['HTTP_USER_AGENT'] ?? null
                        ]);
                    }
                }
            }
            
            // Record in uploads table if function exists
            if (function_exists('recordUpload')) {
                recordUpload($user_id, $filename, $upload_path, $extension, $file['size'], 'document');
            }
            
            // Update verification status if function exists
            if (function_exists('updateVerificationStatus')) {
                updateVerificationStatus($user_id, $document_type, 'pending');
            }
            
            // Log activity if function exists
            if (function_exists('logAudit')) {
                logAudit($user_id, 'document_upload', 'verification_documents', null, null, [
                    'document_type' => $document_type,
                    'filename' => $filename
                ]);
            }
            
            return [
                'success' => true,
                'message' => 'Document uploaded successfully',
                'filename' => $filename,
                'path' => '/uploads/documents/' . $filename
            ];
            
        } catch (Exception $e) {
            error_log("Document upload error: " . $e->getMessage());
            return ['success' => false, 'message' => 'Upload failed: ' . $e->getMessage()];
        }
    }

    /**
     * Delete profile avatar
     * 
     * @param int $user_id User ID
     * @return bool True if successful, false otherwise
     */
    function deleteAvatar($user_id) {
        if (empty($user_id) || !is_numeric($user_id)) {
            return false;
        }
        
        try {
            // Get current avatar
            $current_avatar = getCurrentAvatar($user_id);
            
            // Don't delete default avatar
            if ($current_avatar && $current_avatar != 'default-avatar.png') {
                $avatar_path = UPLOAD_PATH . 'profiles/' . $current_avatar;
                
                // Delete file if it exists
                if (file_exists($avatar_path)) {
                    if (!unlink($avatar_path)) {
                        error_log("Failed to delete avatar file: " . $avatar_path);
                        return false;
                    }
                }
                
                // Update database to remove avatar reference
                global $pdo;
                if (isset($pdo)) {
                    $stmt = $pdo->prepare("UPDATE users SET avatar = NULL WHERE id = ?");
                    $result = $stmt->execute([$user_id]);
                    
                    if ($result) {
                        // Log activity if function exists
                        if (function_exists('logAudit')) {
                            logAudit($user_id, 'avatar_delete', 'users', $user_id, null, ['avatar' => 'removed']);
                        }
                        return true;
                    }
                } else {
                    return true; // Database not available, but file was deleted
                }
            }
            return false;
        } catch (Exception $e) {
            error_log("Delete avatar error: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Delete document
     */
    function deleteDocument($document_id, $user_id) {
        if (empty($document_id) || !is_numeric($document_id)) {
            return false;
        }
        
        try {
            global $pdo;
            
            if (!isset($pdo)) {
                return false;
            }
            
            // Get document info
            $stmt = $pdo->prepare("SELECT document_file FROM verification_documents WHERE id = ? AND user_id = ?");
            $stmt->execute([$document_id, $user_id]);
            $document = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if (!$document) {
                return false;
            }
            
            // Delete file
            if (!empty($document['document_file'])) {
                $file_path = UPLOAD_PATH . 'documents/' . $document['document_file'];
                if (file_exists($file_path)) {
                    unlink($file_path);
                }
            }
            
            // Delete from database
            $stmt = $pdo->prepare("DELETE FROM verification_documents WHERE id = ? AND user_id = ?");
            $result = $stmt->execute([$document_id, $user_id]);
            
            return $result;
            
        } catch (Exception $e) {
            error_log("Delete document error: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Get current avatar filename
     */
    function getCurrentAvatar($user_id) {
        if (empty($user_id) || !is_numeric($user_id)) {
            return null;
        }
        
        global $pdo;
        
        try {
            if (!isset($pdo)) {
                return null;
            }
            
            $stmt = $pdo->prepare("SELECT avatar FROM users WHERE id = ?");
            $stmt->execute([$user_id]);
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            return $result ? $result['avatar'] : null;
        } catch (PDOException $e) {
            error_log("Get current avatar error: " . $e->getMessage());
            return null;
        }
    }

    /**
     * Get file URL with fallback
     */
    function getFileUrl($filename, $type = 'profiles') {
        if (empty($filename) || $filename === 'default-avatar.png' || $filename === 'null') {
            return '/assets/images/default-avatar.png';
        }
        
        // Check if file actually exists
        $file_path = UPLOAD_PATH . $type . '/' . $filename;
        if (!file_exists($file_path)) {
            return '/assets/images/default-avatar.png';
        }
        
        return '/uploads/' . $type . '/' . $filename;
    }

    /**
     * Validate uploaded file
     */
    function validateUpload($file, $type) {
        // Check if file is array
        if (!is_array($file)) {
            return ['success' => false, 'message' => 'Invalid file upload'];
        }
        
        // Check for upload errors
        if ($file['error'] !== UPLOAD_ERR_OK) {
            $errors = [
                UPLOAD_ERR_INI_SIZE => 'File exceeds upload_max_filesize',
                UPLOAD_ERR_FORM_SIZE => 'File exceeds MAX_FILE_SIZE',
                UPLOAD_ERR_PARTIAL => 'File was only partially uploaded',
                UPLOAD_ERR_NO_FILE => 'No file was uploaded',
                UPLOAD_ERR_NO_TMP_DIR => 'Missing temporary folder',
                UPLOAD_ERR_CANT_WRITE => 'Failed to write file to disk',
                UPLOAD_ERR_EXTENSION => 'File upload stopped by extension'
            ];
            $message = $errors[$file['error']] ?? 'Unknown upload error';
            return ['success' => false, 'message' => $message];
        }
        
        // Check file size
        $max_size = ($type === 'avatar') ? MAX_AVATAR_SIZE : MAX_FILE_SIZE;
        if ($file['size'] > $max_size) {
            $size_mb = $max_size / (1024 * 1024);
            return ['success' => false, 'message' => "File exceeds {$size_mb}MB limit"];
        }
        
        // Check file extension
        $extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        $allowed = ($type === 'avatar' || $type === 'portfolio') ? ALLOWED_IMAGES : ALLOWED_DOCUMENTS;
        
        if (!in_array($extension, $allowed)) {
            $allowed_str = implode(', ', $allowed);
            return ['success' => false, 'message' => "Only $allowed_str files are allowed"];
        }
        
        // Check MIME type for images
        if (in_array($extension, ALLOWED_IMAGES) && function_exists('finfo_open')) {
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            $mime = finfo_file($finfo, $file['tmp_name']);
            finfo_close($finfo);
            
            $valid_mimes = ['image/jpeg', 'image/png', 'image/gif', 'image/jpg'];
            if (!in_array($mime, $valid_mimes)) {
                return ['success' => false, 'message' => 'Invalid image file'];
            }
        }
        
        return ['success' => true];
    }

    /**
     * Create thumbnail from image
     */
    function createThumbnail($source_path, $extension, $max_width = 300, $max_height = 300) {
        // Check if GD library is installed
        if (!extension_loaded('gd')) {
            return null;
        }
        
        if (!file_exists($source_path)) {
            return null;
        }
        
        try {
            // Create destination filename
            $pathinfo = pathinfo($source_path);
            $thumbnail_name = $pathinfo['filename'] . '_thumb.' . $pathinfo['extension'];
            $thumbnail_path = $pathinfo['dirname'] . '/' . $thumbnail_name;
            
            // Load image based on type
            $source = null;
            switch (strtolower($extension)) {
                case 'jpg':
                case 'jpeg':
                    $source = imagecreatefromjpeg($source_path);
                    break;
                case 'png':
                    $source = imagecreatefrompng($source_path);
                    break;
                case 'gif':
                    $source = imagecreatefromgif($source_path);
                    break;
                default:
                    return null;
            }
            
            if (!$source) {
                return null;
            }
            
            // Get dimensions
            list($width, $height) = getimagesize($source_path);
            
            // Calculate new dimensions
            $ratio = min($max_width / $width, $max_height / $height);
            $new_width = round($width * $ratio);
            $new_height = round($height * $ratio);
            
            // Create thumbnail
            $thumbnail = imagecreatetruecolor($new_width, $new_height);
            
            // Preserve transparency for PNG
            if ($extension === 'png') {
                imagealphablending($thumbnail, false);
                imagesavealpha($thumbnail, true);
                $transparent = imagecolorallocatealpha($thumbnail, 255, 255, 255, 127);
                imagefilledrectangle($thumbnail, 0, 0, $new_width, $new_height, $transparent);
            }
            
            // Resize
            imagecopyresampled($thumbnail, $source, 0, 0, 0, 0, $new_width, $new_height, $width, $height);
            
            // Save thumbnail
            switch (strtolower($extension)) {
                case 'jpg':
                case 'jpeg':
                    imagejpeg($thumbnail, $thumbnail_path, 85);
                    break;
                case 'png':
                    imagepng($thumbnail, $thumbnail_path, 6);
                    break;
                case 'gif':
                    imagegif($thumbnail, $thumbnail_path);
                    break;
            }
            
            // Clean up
            imagedestroy($source);
            imagedestroy($thumbnail);
            
            return $thumbnail_name;
        } catch (Exception $e) {
            error_log("Thumbnail creation error: " . $e->getMessage());
            return null;
        }
    }

    /**
     * Record upload in database (optional)
     */
    function recordUpload($user_id, $filename, $filepath, $extension, $size, $type) {
        global $pdo;
        
        if (!isset($pdo)) {
            return false;
        }
        
        try {
            // Check if uploads table exists
            $check = $pdo->query("SHOW TABLES LIKE 'uploads'");
            if ($check->rowCount() == 0) {
                return true; // Skip if table doesn't exist
            }
            
            $stmt = $pdo->prepare("
                INSERT INTO uploads 
                (user_id, file_name, file_path, file_extension, file_size, mime_type, upload_type, ip_address, created_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())
            ");
            
            $mime_type = function_exists('mime_content_type') ? mime_content_type($filepath) : 'application/octet-stream';
            $relative_path = str_replace(UPLOAD_PATH, '', $filepath);
            
            return $stmt->execute([
                $user_id,
                $filename,
                $relative_path,
                $extension,
                $size,
                $mime_type,
                $type,
                $_SERVER['REMOTE_ADDR'] ?? null
            ]);
        } catch (PDOException $e) {
            error_log("Record upload error: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Ensure default avatar exists
     */
    function ensureDefaultAvatar() {
        $assets_dir = dirname(dirname(__DIR__)) . '/assets/';
        $images_dir = $assets_dir . 'images/';
        $default_avatar = $images_dir . 'default-avatar.png';
        
        // Create directories if they don't exist
        if (!file_exists($assets_dir)) {
            mkdir($assets_dir, 0755, true);
        }
        if (!file_exists($images_dir)) {
            mkdir($images_dir, 0755, true);
        }
        
        // Create a simple default avatar if it doesn't exist
        if (!file_exists($default_avatar)) {
            // Create a simple colored image as default avatar
            if (extension_loaded('gd')) {
                $im = imagecreatetruecolor(200, 200);
                $bg_color = imagecolorallocate($im, 102, 126, 234);
                $text_color = imagecolorallocate($im, 255, 255, 255);
                
                imagefill($im, 0, 0, $bg_color);
                
                // Draw a user icon
                $text = 'User';
                $font_size = 5;
                $text_width = imagefontwidth($font_size) * strlen($text);
                $text_height = imagefontheight($font_size);
                $x = (200 - $text_width) / 2;
                $y = (200 - $text_height) / 2;
                
                imagestring($im, $font_size, $x, $y, $text, $text_color);
                
                imagepng($im, $default_avatar);
                imagedestroy($im);
            } else {
                // Create an empty file as placeholder
                file_put_contents($default_avatar, '');
            }
        }
    }

    /**
     * Clean up old temporary files
     */
    function cleanupTempFiles($hours = 24) {
        $temp_dir = UPLOAD_PATH . 'temp/';
        if (!is_dir($temp_dir)) {
            mkdir($temp_dir, 0755, true);
            return;
        }
        
        $files = glob($temp_dir . '*');
        $now = time();
        $cutoff = $hours * 3600;
        
        foreach ($files as $file) {
            if (is_file($file) && ($now - filemtime($file)) > $cutoff) {
                unlink($file);
            }
        }
    }

    /**
     * Get uploads directory size
     */
    function getUploadsSize() {
        $total_size = 0;
        $directories = ['profiles', 'documents', 'portfolio', 'temp'];
        
        foreach ($directories as $dir) {
            $path = UPLOAD_PATH . $dir;
            if (is_dir($path)) {
                $files = glob($path . '/*');
                foreach ($files as $file) {
                    if (is_file($file)) {
                        $total_size += filesize($file);
                    }
                }
            }
        }
        
        // Convert to human readable
        if ($total_size < 1024) {
            return $total_size . ' B';
        } elseif ($total_size < 1048576) {
            return round($total_size / 1024, 2) . ' KB';
        } elseif ($total_size < 1073741824) {
            return round($total_size / 1048576, 2) . ' MB';
        } else {
            return round($total_size / 1073741824, 2) . ' GB';
        }
    }

    // Initialize default avatar
    ensureDefaultAvatar();
}
?>