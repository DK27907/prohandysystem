<?php
/**
 * Avatar Functions
 * Generates avatar from user initials when no image exists
 */

if (!function_exists('getFileUrl')) {
    function getFileUrl($filename) {
        $base_url = '/handyman_platform';
        if (empty($filename) || $filename == 'default-avatar.png' || $filename == null) {
            return $base_url . '/assets/images/default-avatar.png';
        }
        return $base_url . '/uploads/profiles/' . $filename;
    }
}

if (!function_exists('getAvatarUrl')) {
    /**
     * Get avatar URL - returns uploaded image or generates initials avatar
     * 
     * @param string $avatar Filename from database
     * @param string $first_name User's first name
     * @param string $last_name User's last name
     * @param int $size Size of avatar (default 150)
     * @return string URL to avatar
     */
    function getAvatarUrl($avatar, $first_name = '', $last_name = '', $size = 150) {
        // If avatar exists and is not default, return the uploaded image
        if (!empty($avatar) && $avatar !== 'default-avatar.png' && $avatar !== null) {
            return getFileUrl($avatar);
        }
        
        // Generate initials from name
        $initials = '';
        if (!empty($first_name)) {
            $initials .= strtoupper(substr($first_name, 0, 1));
        }
        if (!empty($last_name)) {
            $initials .= strtoupper(substr($last_name, 0, 1));
        }
        
        // If no initials, use fallback
        if (empty($initials)) {
            $initials = 'U';
        }
        
        // Generate consistent color based on name
        $colors = [
            '667eea', '764ba2', 'f39c12', 'e74c3c', '3498db', 
            '27ae60', '9b59b6', '1abc9c', '34495e', 'e67e22'
        ];
        
        // Simple hash to pick color
        $hash = crc32($first_name . $last_name);
        $color = $colors[abs($hash) % count($colors)];
        
        // Return UI Avatars URL
        return "https://ui-avatars.com/api/?name=" . urlencode($initials) . 
               "&size=" . $size . 
               "&background=" . $color . 
               "&color=fff" . 
               "&length=2" . 
               "&font-size=0.5" . 
               "&bold=true";
    }
}

if (!function_exists('getInitials')) {
    /**
     * Get initials from name
     * 
     * @param string $first_name
     * @param string $last_name
     * @return string
     */
    function getInitials($first_name, $last_name) {
        $initials = '';
        if (!empty($first_name)) {
            $initials .= strtoupper(substr($first_name, 0, 1));
        }
        if (!empty($last_name)) {
            $initials .= strtoupper(substr($last_name, 0, 1));
        }
        return !empty($initials) ? $initials : 'U';
    }
}