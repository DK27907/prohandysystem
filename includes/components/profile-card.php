<?php
/**
 * PROFILE CARD COMPONENT
 * Reusable profile display card
 * Phase 2 - Handyman Platform
 * 
 * Usage: 
 * include 'profile-card.php';
 * renderProfileCard($user_data);
 */

function renderProfileCard($user, $options = []) {
    $show_rating = $options['show_rating'] ?? true;
    $show_verify = $options['show_verify'] ?? true;
    $show_location = $options['show_location'] ?? true;
    $show_button = $options['show_button'] ?? true;
    $button_text = $options['button_text'] ?? 'View Profile';
    $button_link = $options['button_link'] ?? '#';
    $size = $options['size'] ?? 'md'; // sm, md, lg
    $class = $options['class'] ?? '';
    
    $avatar_size = [
        'sm' => '60px',
        'md' => '80px',
        'lg' => '100px'
    ][$size];
    
    $font_size = [
        'sm' => 'h6',
        'md' => 'h5',
        'lg' => 'h4'
    ][$size];
    ?>
    
    <div class="card profile-card h-100 border-0 shadow-sm <?php echo $class; ?>">
        <div class="card-body">
            <div class="text-center">
                <!-- Avatar -->
                <div class="position-relative d-inline-block mb-3">
                    <img src="<?php echo getFileUrl($user['avatar'] ?? 'default-avatar.png'); ?>" 
                         alt="<?php echo htmlspecialchars($user['name'] ?? $user['first_name'] . ' ' . $user['last_name']); ?>"
                         class="rounded-circle img-fluid border border-3 border-white shadow"
                         style="width: <?php echo $avatar_size; ?>; height: <?php echo $avatar_size; ?>; object-fit: cover;">
                    
                    <?php if ($show_verify && isset($user['is_verified']) && $user['is_verified']): ?>
                        <span class="position-absolute bottom-0 end-0 bg-success rounded-circle p-1 border border-2 border-white">
                            <i class="fas fa-check text-white" style="font-size: 12px;"></i>
                        </span>
                    <?php endif; ?>
                </div>
                
                <!-- Name -->
                <<?php echo $font_size; ?> class="mb-1">
                    <?php echo htmlspecialchars($user['name'] ?? $user['first_name'] . ' ' . ($user['last_name'] ?? '')); ?>
                </<?php echo $font_size; ?>>
                
                <?php if (!empty($user['business_name'])): ?>
                    <p class="text-muted small mb-2"><?php echo htmlspecialchars($user['business_name']); ?></p>
                <?php endif; ?>
                
                <!-- Rating -->
                <?php if ($show_rating && isset($user['rating_avg'])): ?>
                    <div class="d-flex justify-content-center align-items-center mb-2">
                        <div class="rating-stars me-2">
                            <?php for ($i = 1; $i <= 5; $i++): ?>
                                <i class="fas fa-star <?php echo $i <= round($user['rating_avg']) ? 'text-warning' : 'text-muted'; ?>"></i>
                            <?php endfor; ?>
                        </div>
                        <span class="small">(<?php echo $user['rating_count'] ?? 0; ?>)</span>
                    </div>
                <?php endif; ?>
                
                <!-- Location -->
                <?php if ($show_location && !empty($user['location'])): ?>
                    <p class="text-muted small mb-2">
                        <i class="fas fa-map-marker-alt me-1"></i>
                        <?php echo htmlspecialchars($user['location']); ?>
                    </p>
                <?php endif; ?>
                
                <!-- Stats -->
                <?php if (isset($user['jobs_completed'])): ?>
                    <div class="d-flex justify-content-center gap-3 mb-3">
                        <div class="text-center">
                            <div class="fw-bold"><?php echo number_format($user['jobs_completed']); ?></div>
                            <small class="text-muted">Jobs</small>
                        </div>
                        <?php if (isset($user['completion_rate'])): ?>
                            <div class="text-center">
                                <div class="fw-bold"><?php echo $user['completion_rate']; ?>%</div>
                                <small class="text-muted">Complete</small>
                            </div>
                        <?php endif; ?>
                        <?php if (isset($user['hourly_rate'])): ?>
                            <div class="text-center">
                                <div class="fw-bold text-primary">$<?php echo number_format($user['hourly_rate'], 2); ?></div>
                                <small class="text-muted">/hr</small>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
                
                <!-- Verification Badge -->
                <?php if ($show_verify && isset($user['verification_badge'])): ?>
                    <div class="mb-3">
                        <?php renderVerificationBadge($user['verification_level'] ?? 'basic', $user['is_verified'] ?? false); ?>
                    </div>
                <?php endif; ?>
                
                <!-- Button -->
                <?php if ($show_button): ?>
                    <a href="<?php echo $button_link; ?>" class="btn btn-outline-primary w-100">
                        <i class="fas fa-eye me-2"></i><?php echo $button_text; ?>
                    </a>
                <?php endif; ?>
            </div>
        </div>
    </div>
    
    <?php
}

/**
 * Render multiple profile cards in a grid
 */
function renderProfileGrid($users, $options = []) {
    $cols = $options['cols'] ?? 3;
    ?>
    
    <div class="row g-4">
        <?php foreach ($users as $user): ?>
            <div class="col-md-<?php echo 12 / $cols; ?>">
                <?php renderProfileCard($user, $options); ?>
            </div>
        <?php endforeach; ?>
    </div>
    
    <?php
}