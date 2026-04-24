<?php
/**
 * Message Functions
 * Handles all messaging operations
 */

if (!function_exists('sendMessage')) {
    function sendMessage($conversation_id, $sender_id, $content, $attachment = null) {
        global $pdo;
        
        try {
            $pdo->beginTransaction();
            
            // Insert message
            $stmt = $pdo->prepare("
                INSERT INTO messages (conversation_id, sender_id, content, attachment, created_at)
                VALUES (?, ?, ?, ?, NOW())
            ");
            $stmt->execute([$conversation_id, $sender_id, $content, $attachment]);
            $message_id = $pdo->lastInsertId();
            
            // Update conversation last message
            $stmt = $pdo->prepare("
                UPDATE conversations 
                SET last_message_id = ?, last_message_at = NOW(), updated_at = NOW()
                WHERE id = ?
            ");
            $stmt->execute([$message_id, $conversation_id]);
            
            $pdo->commit();
            return $message_id;
            
        } catch (Exception $e) {
            $pdo->rollBack();
            error_log("Send message error: " . $e->getMessage());
            return false;
        }
    }
}

if (!function_exists('getMessages')) {
    function getMessages($conversation_id, $user_id, $last_message_id = 0, $limit = 50) {
        global $pdo;
        
        try {
            // Verify user has access
            $stmt = $pdo->prepare("
                SELECT COUNT(*) FROM conversations 
                WHERE id = ? AND (user1_id = ? OR user2_id = ?)
            ");
            $stmt->execute([$conversation_id, $user_id, $user_id]);
            if (!$stmt->fetchColumn()) {
                return [];
            }
            
            // Get messages
            $sql = "
                SELECT m.*, u.first_name, u.last_name, u.avatar
                FROM messages m
                JOIN users u ON m.sender_id = u.id
                WHERE m.conversation_id = ?
            ";
            $params = [$conversation_id];
            
            if ($last_message_id > 0) {
                $sql .= " AND m.id > ?";
                $params[] = $last_message_id;
            }
            
            $sql .= " ORDER BY m.created_at ASC LIMIT ?";
            $params[] = $limit;
            
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
            
        } catch (Exception $e) {
            error_log("Get messages error: " . $e->getMessage());
            return [];
        }
    }
}

if (!function_exists('markMessagesAsRead')) {
    function markMessagesAsRead($conversation_id, $user_id) {
        global $pdo;
        
        try {
            $stmt = $pdo->prepare("
                UPDATE messages 
                SET is_read = 1, read_at = NOW() 
                WHERE conversation_id = ? AND sender_id != ? AND is_read = 0
            ");
            return $stmt->execute([$conversation_id, $user_id]);
            
        } catch (Exception $e) {
            error_log("Mark messages read error: " . $e->getMessage());
            return false;
        }
    }
}

if (!function_exists('getConversations')) {
    function getConversations($user_id) {
        global $pdo;
        
        try {
            $stmt = $pdo->prepare("
                SELECT 
                    c.*,
                    u.id as other_user_id,
                    u.first_name,
                    u.last_name,
                    u.avatar,
                    u.user_type,
                    hp.business_name,
                    hp.hourly_rate,
                    m.content as last_message,
                    m.created_at as last_message_time,
                    m.sender_id as last_sender_id,
                    (SELECT COUNT(*) FROM messages 
                     WHERE conversation_id = c.id AND sender_id != ? AND is_read = 0) as unread_count
                FROM conversations c
                JOIN users u ON (c.user1_id = u.id OR c.user2_id = u.id) AND u.id != ?
                LEFT JOIN handyman_profiles hp ON u.id = hp.user_id AND u.user_type = 'handyman'
                LEFT JOIN messages m ON c.last_message_id = m.id
                WHERE c.user1_id = ? OR c.user2_id = ?
                ORDER BY COALESCE(c.last_message_at, c.updated_at) DESC
            ");
            $stmt->execute([$user_id, $user_id, $user_id, $user_id]);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
            
        } catch (Exception $e) {
            error_log("Get conversations error: " . $e->getMessage());
            return [];
        }
    }
}

if (!function_exists('getConversation')) {
    function getConversation($conversation_id, $user_id) {
        global $pdo;
        
        try {
            $stmt = $pdo->prepare("
                SELECT 
                    c.*,
                    u.id as other_user_id,
                    u.first_name,
                    u.last_name,
                    u.avatar,
                    u.user_type,
                    u.phone,
                    u.email,
                    hp.business_name,
                    hp.hourly_rate,
                    hp.rating_avg
                FROM conversations c
                JOIN users u ON (c.user1_id = u.id OR c.user2_id = u.id) AND u.id != ?
                LEFT JOIN handyman_profiles hp ON u.id = hp.user_id
                WHERE c.id = ? AND (c.user1_id = ? OR c.user2_id = ?)
            ");
            $stmt->execute([$user_id, $conversation_id, $user_id, $user_id]);
            return $stmt->fetch(PDO::FETCH_ASSOC);
            
        } catch (Exception $e) {
            error_log("Get conversation error: " . $e->getMessage());
            return null;
        }
    }
}

if (!function_exists('getOrCreateConversation')) {
    function getOrCreateConversation($user1_id, $user2_id) {
        global $pdo;
        
        try {
            // Check if conversation exists
            $stmt = $pdo->prepare("
                SELECT id FROM conversations 
                WHERE (user1_id = ? AND user2_id = ?) OR (user1_id = ? AND user2_id = ?)
            ");
            $stmt->execute([$user1_id, $user2_id, $user2_id, $user1_id]);
            $conv = $stmt->fetch();
            
            if ($conv) {
                return $conv['id'];
            }
            
            // Create new conversation
            $stmt = $pdo->prepare("
                INSERT INTO conversations (user1_id, user2_id, created_at, updated_at) 
                VALUES (?, ?, NOW(), NOW())
            ");
            $stmt->execute([$user1_id, $user2_id]);
            return $pdo->lastInsertId();
            
        } catch (Exception $e) {
            error_log("Get/create conversation error: " . $e->getMessage());
            return false;
        }
    }
}

if (!function_exists('updateTypingStatus')) {
    function updateTypingStatus($conversation_id, $user_id, $is_typing) {
        global $pdo;
        
        try {
            $stmt = $pdo->prepare("
                INSERT INTO typing_indicators (conversation_id, user_id, is_typing, updated_at)
                VALUES (?, ?, ?, NOW())
                ON DUPLICATE KEY UPDATE is_typing = ?, updated_at = NOW()
            ");
            return $stmt->execute([$conversation_id, $user_id, $is_typing, $is_typing]);
            
        } catch (Exception $e) {
            error_log("Update typing status error: " . $e->getMessage());
            return false;
        }
    }
}

if (!function_exists('getTypingStatus')) {
    function getTypingStatus($conversation_id, $user_id) {
        global $pdo;
        
        try {
            $stmt = $pdo->prepare("
                SELECT user_id, is_typing, updated_at
                FROM typing_indicators
                WHERE conversation_id = ? AND user_id != ? AND is_typing = 1
                AND updated_at > DATE_SUB(NOW(), INTERVAL 5 SECOND)
            ");
            $stmt->execute([$conversation_id, $user_id]);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
            
        } catch (Exception $e) {
            error_log("Get typing status error: " . $e->getMessage());
            return [];
        }
    }
}

if (!function_exists('getUnreadCount')) {
    function getUnreadCount($user_id) {
        global $pdo;
        
        try {
            $stmt = $pdo->prepare("
                SELECT COUNT(*) 
                FROM messages m
                JOIN conversations c ON m.conversation_id = c.id
                WHERE (c.user1_id = ? OR c.user2_id = ?)
                AND m.sender_id != ?
                AND m.is_read = 0
            ");
            $stmt->execute([$user_id, $user_id, $user_id]);
            return $stmt->fetchColumn();
            
        } catch (Exception $e) {
            error_log("Get unread count error: " . $e->getMessage());
            return 0;
        }
    }
}

if (!function_exists('uploadMessageAttachment')) {
    function uploadMessageAttachment($file) {
        $target_dir = "../../uploads/messages/";
        if (!file_exists($target_dir)) {
            mkdir($target_dir, 0777, true);
        }
        
        $file_extension = strtolower(pathinfo($file["name"], PATHINFO_EXTENSION));
        $allowed_extensions = ['jpg', 'jpeg', 'png', 'gif', 'pdf', 'doc', 'docx', 'txt'];
        
        if (!in_array($file_extension, $allowed_extensions)) {
            return ['success' => false, 'message' => 'File type not allowed'];
        }
        
        if ($file["size"] > 10000000) { // 10MB max
            return ['success' => false, 'message' => 'File too large (max 10MB)'];
        }
        
        $new_filename = "msg_" . time() . "_" . uniqid() . "." . $file_extension;
        $target_file = $target_dir . $new_filename;
        
        if (move_uploaded_file($file["tmp_name"], $target_file)) {
            return [
                'success' => true,
                'filename' => $new_filename,
                'original_name' => $file['name'],
                'size' => $file['size']
            ];
        }
        
        return ['success' => false, 'message' => 'Failed to upload file'];
    }
}
?>