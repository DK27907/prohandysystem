<?php
// includes/functions/public_functions.php

require_once dirname(__DIR__) . '/config/database.php';

class PublicView {
    private $db;
    
    public function __construct() {
        global $db;
        $this->db = $db;
    }
    
    /**
     * Get verified handymen for public preview
     * Shows limited information - requires login for full access
     */
    public function getVerifiedHandymenPreview($limit = 8) {
        try {
            $stmt = $this->db->prepare("
                SELECT 
                    u.id,
                    u.first_name,
                    u.last_name,
                    COALESCE(u.avatar, 'default-avatar.png') as avatar,
                    u.city,
                    u.state,
                    hp.years_experience,
                    hp.hourly_rate,
                    hp.completion_rate,
                    COALESCE(fhp.preview_image, 'https://images.unsplash.com/photo-1560259979-6c7d5e9c1e5e?w=400&h=400&fit=crop') as preview_image,
                    COALESCE(fhp.specialty, 'Professional Handyman') as specialty,
                    COALESCE(AVG(r.overall_rating), 0) as average_rating,
                    COUNT(DISTINCT r.id) as review_count
                FROM users u
                LEFT JOIN handyman_profiles hp ON u.id = hp.user_id
                LEFT JOIN reviews r ON u.id = r.handyman_id AND r.status = 'published'
                LEFT JOIN featured_handymen_preview fhp ON u.id = fhp.handyman_id
                WHERE u.user_type = 'handyman' 
                  AND u.is_verified = 1
                  AND u.account_status = 'active'
                GROUP BY u.id, fhp.display_order
                ORDER BY fhp.display_order ASC, average_rating DESC, review_count DESC
                LIMIT :limit
            ");
            
            $stmt->bindParam(':limit', $limit, PDO::PARAM_INT);
            $stmt->execute();
            
            return $stmt->fetchAll();
            
        } catch(PDOException $e) {
            error_log("Public handymen preview error: " . $e->getMessage());
            return [];
        }
    }
    
    /**
     * Get handyman by ID - Limited public info
     */
    public function getHandymanPreview($handyman_id) {
        try {
            $stmt = $this->db->prepare("
                SELECT 
                    u.id,
                    u.first_name,
                    u.last_name,
                    COALESCE(u.avatar, 'default-avatar.png') as avatar,
                    u.city,
                    u.state,
                    u.bio,
                    hp.years_experience,
                    hp.hourly_rate,
                    hp.completion_rate,
                    hp.response_time,
                    COALESCE(AVG(r.overall_rating), 0) as average_rating,
                    COUNT(DISTINCT r.id) as review_count,
                    COUNT(DISTINCT s.id) as service_count
                FROM users u
                LEFT JOIN handyman_profiles hp ON u.id = hp.user_id
                LEFT JOIN reviews r ON u.id = r.handyman_id AND r.status = 'published'
                LEFT JOIN services s ON u.id = s.handyman_id AND s.status = 'approved'
                WHERE u.id = :handyman_id
                  AND u.user_type = 'handyman'
                  AND u.is_verified = 1
                GROUP BY u.id
            ");
            
            $stmt->execute([':handyman_id' => $handyman_id]);
            return $stmt->fetch();
            
        } catch(PDOException $e) {
            error_log("Handyman preview error: " . $e->getMessage());
            return null;
        }
    }
    
    /**
     * Get handyman services - SHOW ONLY PREVIEW, require login for details
     */
    public function getHandymanServicesPreview($handyman_id) {
        try {
            $stmt = $this->db->prepare("
                SELECT 
                    id,
                    title,
                    short_description,
                    base_price,
                    price_type,
                    duration,
                    featured_image
                FROM services
                WHERE handyman_id = :handyman_id
                  AND status = 'approved'
                ORDER BY is_featured DESC, created_at DESC
                LIMIT 3
            ");
            
            $stmt->execute([':handyman_id' => $handyman_id]);
            return $stmt->fetchAll();
            
        } catch(PDOException $e) {
            error_log("Handyman services preview error: " . $e->getMessage());
            return [];
        }
    }
    
    /**
     * Get service categories for navigation
     */
    public function getServiceCategories($limit = 6) {
        try {
            $stmt = $this->db->prepare("
                SELECT 
                    id,
                    name,
                    slug,
                    icon,
                    image,
                    (SELECT COUNT(*) FROM services WHERE category_id = service_categories.id AND status = 'approved') as service_count
                FROM service_categories
                WHERE is_active = 1
                ORDER BY sort_order ASC
                LIMIT :limit
            ");
            
            $stmt->bindParam(':limit', $limit, PDO::PARAM_INT);
            $stmt->execute();
            
            return $stmt->fetchAll();
            
        } catch(PDOException $e) {
            error_log("Service categories error: " . $e->getMessage());
            return [];
        }
    }
    
    /**
     * Get platform statistics for display
     */
    public function getPlatformStats() {
        try {
            $stats = [];
            
            // Total verified handymen
            $stmt = $this->db->query("
                SELECT COUNT(*) as count 
                FROM users 
                WHERE user_type = 'handyman' 
                  AND is_verified = 1 
                  AND account_status = 'active'
            ");
            $stats['handymen'] = $stmt->fetchColumn();
            
            // Total completed bookings
            $stmt = $this->db->query("
                SELECT COUNT(*) as count 
                FROM bookings 
                WHERE status = 'completed'
            ");
            $stats['bookings'] = $stmt->fetchColumn();
            
            // Average rating
            $stmt = $this->db->query("
                SELECT COALESCE(AVG(overall_rating), 0) as avg 
                FROM reviews 
                WHERE status = 'published'
            ");
            $stats['avg_rating'] = round($stmt->fetchColumn(), 1);
            
            // Cities served
            $stmt = $this->db->query("
                SELECT COUNT(DISTINCT city) as count 
                FROM users 
                WHERE user_type = 'handyman' 
                  AND city IS NOT NULL 
                  AND city != ''
            ");
            $stats['cities'] = $stmt->fetchColumn();
            
            return $stats;
            
        } catch(PDOException $e) {
            error_log("Platform stats error: " . $e->getMessage());
            return [
                'handymen' => '1,000+',
                'bookings' => '5,000+',
                'avg_rating' => '4.9',
                'cities' => '50+'
            ];
        }
    }
}

// Initialize global public view instance
$publicView = new PublicView();
?>