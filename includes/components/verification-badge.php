<?php
/**
 * Verification Badge Component
 * Displays verification status badge
 * Version: 1.0.0
 */

if (!function_exists('renderVerificationBadge')) {
    function renderVerificationBadge($status, $type = 'user', $size = 'medium') {
        $sizes = [
            'small' => 'badge-sm',
            'medium' => 'badge-md',
            'large' => 'badge-lg'
        ];
        
        $status_config = [
            'verified' => [
                'class' => 'bg-success',
                'icon' => 'fa-check-circle',
                'text' => 'Verified'
            ],
            'pending' => [
                'class' => 'bg-warning text-dark',
                'icon' => 'fa-clock',
                'text' => 'Pending'
            ],
            'rejected' => [
                'class' => 'bg-danger',
                'icon' => 'fa-times-circle',
                'text' => 'Rejected'
            ],
            'not_started' => [
                'class' => 'bg-secondary',
                'icon' => 'fa-circle',
                'text' => 'Not Verified'
            ],
            'expired' => [
                'class' => 'bg-secondary',
                'icon' => 'fa-exclamation-circle',
                'text' => 'Expired'
            ],
            'in_progress' => [
                'class' => 'bg-info',
                'icon' => 'fa-spinner fa-spin',
                'text' => 'In Progress'
            ]
        ];
        
        $config = $status_config[$status] ?? $status_config['not_started'];
        
        $badge_class = $sizes[$size] ?? $sizes['medium'];
        
        ?>
        <span class="badge verification-badge <?php echo $config['class']; ?> <?php echo $badge_class; ?>">
            <i class="fas <?php echo $config['icon']; ?>"></i>
            <?php echo $config['text']; ?>
        </span>
        
        <style>
        .verification-badge {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            padding: 5px 10px;
            border-radius: 20px;
            font-weight: 500;
        }
        
        .verification-badge.badge-sm {
            font-size: 0.75rem;
            padding: 3px 8px;
        }
        
        .verification-badge.badge-md {
            font-size: 0.875rem;
            padding: 5px 12px;
        }
        
        .verification-badge.badge-lg {
            font-size: 1rem;
            padding: 8px 16px;
        }
        
        .verification-badge i {
            font-size: 0.9em;
        }
        
        /* Verification levels */
        .verification-level {
            display: inline-block;
            margin-left: 5px;
        }
        
        .level-basic {
            color: #6c757d;
        }
        
        .level-documented {
            color: #17a2b8;
        }
        
        .level-badged {
            color: #28a745;
        }
        
        /* Tooltip */
        .verification-tooltip {
            position: relative;
            cursor: help;
        }
        
        .verification-tooltip:hover::after {
            content: attr(data-tooltip);
            position: absolute;
            bottom: 100%;
            left: 50%;
            transform: translateX(-50%);
            background-color: rgba(0,0,0,0.8);
            color: white;
            padding: 5px 10px;
            border-radius: 5px;
            font-size: 0.75rem;
            white-space: nowrap;
            z-index: 1000;
        }
        </style>
        <?php
    }
}

if (!function_exists('renderVerificationLevel')) {
    function renderVerificationLevel($level) {
        $levels = [
            'basic' => [
                'class' => 'level-basic',
                'icon' => 'fa-circle',
                'text' => 'Basic'
            ],
            'documented' => [
                'class' => 'level-documented',
                'icon' => 'fa-file-alt',
                'text' => 'Documented'
            ],
            'badged' => [
                'class' => 'level-badged',
                'icon' => 'fa-shield-alt',
                'text' => 'Badged'
            ]
        ];
        
        $config = $levels[$level] ?? $levels['basic'];
        
        ?>
        <span class="verification-level <?php echo $config['class']; ?> verification-tooltip" 
              data-tooltip="<?php echo ucfirst($level); ?> Verification Level">
            <i class="fas <?php echo $config['icon']; ?>"></i>
            <?php echo $config['text']; ?>
        </span>
        <?php
    }
}

if (!function_exists('renderDocumentStatus')) {
    function renderDocumentStatus($document) {
        $status = $document['status'] ?? 'pending';
        $expiry_date = $document['expiry_date'] ?? null;
        $now = new DateTime();
        
        // Check if expired
        if ($expiry_date && $status == 'approved') {
            $expiry = new DateTime($expiry_date);
            if ($expiry < $now) {
                $status = 'expired';
            }
        }
        
        ?>
        <div class="document-status">
            <div class="d-flex align-items-center justify-content-between">
                <div>
                    <strong><?php echo ucfirst(str_replace('_', ' ', $document['document_type'])); ?></strong>
                    <?php if ($document['document_number']): ?>
                        <br><small class="text-muted">#<?php echo htmlspecialchars($document['document_number']); ?></small>
                    <?php endif; ?>
                </div>
                <?php renderVerificationBadge($status, 'document', 'small'); ?>
            </div>
            
            <?php if ($expiry_date): ?>
                <div class="mt-2 small <?php echo $status == 'expired' ? 'text-danger' : 'text-muted'; ?>">
                    <i class="far fa-calendar-alt"></i>
                    Expires: <?php echo date('M d, Y', strtotime($expiry_date)); ?>
                </div>
            <?php endif; ?>
            
            <?php if ($document['rejection_reason'] && $status == 'rejected'): ?>
                <div class="mt-2 alert alert-danger py-2 px-3 small">
                    <i class="fas fa-exclamation-triangle"></i>
                    <?php echo htmlspecialchars($document['rejection_reason']); ?>
                </div>
            <?php endif; ?>
            
            <?php if ($status == 'pending'): ?>
                <div class="mt-2 text-muted small">
                    <i class="far fa-clock"></i>
                    Submitted: <?php echo date('M d, Y', strtotime($document['uploaded_at'])); ?>
                </div>
            <?php endif; ?>
        </div>
        <?php
    }
}
?>