<?php
/**
 * Centralized Avatar Helper Functions
 */

if (!function_exists('getUserAvatar')) {
    function getUserAvatar($user_id) {
        global $pdo;
        
        try {
            $stmt = $pdo->prepare("SELECT first_name, last_name, avatar FROM users WHERE id = ?");
            $stmt->execute([$user_id]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if (!$user) {
                return [
                    'url' => null,
                    'initials' => '?',
                    'has_custom' => false
                ];
            }
            
            $first_name = $user['first_name'] ?? '';
            $last_name = $user['last_name'] ?? '';
            $avatar = $user['avatar'] ?? null;
            
            $initials = strtoupper(substr($first_name, 0, 1) . substr($last_name, 0, 1));
            if (empty(trim($initials))) {
                $initials = '?';
            }
            
            $has_custom = !empty($avatar) && $avatar !== 'default-avatar.png' && $avatar !== null;
            
            if ($has_custom) {
                // Check if file exists
                $avatar_path = dirname(__DIR__, 2) . '/uploads/profiles/' . $avatar;
                if (file_exists($avatar_path)) {
                    return [
                        'url' => '/handyman_platform/uploads/profiles/' . $avatar . '?t=' . time(),
                        'initials' => $initials,
                        'has_custom' => true
                    ];
                }
            }
            
            // Return UI Avatars URL
            $hash = md5($first_name . $last_name . $user_id);
            $color = substr($hash, 0, 6);
            $initials_url = "https://ui-avatars.com/api/?name=" . urlencode($initials) . 
                           "&size=100&background=" . $color . "&color=fff&length=2&font-size=0.5&bold=true";
            
            return [
                'url' => $initials_url,
                'initials' => $initials,
                'has_custom' => false
            ];
            
        } catch (Exception $e) {
            error_log("Error getting user avatar: " . $e->getMessage());
            return [
                'url' => null,
                'initials' => '?',
                'has_custom' => false
            ];
        }
    }
}

if (!function_exists('getAvatarUrl')) {
    function getAvatarUrl($avatar, $first_name, $last_name, $size = 100) {
        if (!empty($avatar) && $avatar !== 'default-avatar.png' && $avatar !== 'null') {
            $file_path = dirname(__DIR__, 2) . '/uploads/profiles/' . $avatar;
            if (file_exists($file_path)) {
                return '/handyman_platform/uploads/profiles/' . $avatar . '?t=' . time();
            }
        }
        
        $name = urlencode($first_name . ' ' . $last_name);
        return "https://ui-avatars.com/api/?name={$name}&size={$size}&background=667eea&color=fff&bold=true&length=2";
    }
}

if (!function_exists('getInitials')) {
    function getInitials($first_name, $last_name) {
        $initials = '';
        if (!empty($first_name)) $initials .= strtoupper(substr($first_name, 0, 1));
        if (!empty($last_name)) $initials .= strtoupper(substr($last_name, 0, 1));
        return empty($initials) ? '?' : $initials;
    }
}
?>