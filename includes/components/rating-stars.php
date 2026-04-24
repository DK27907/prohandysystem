<?php
/**
 * Rating Stars Component
 * Displays star ratings
 * Version: 1.0.0
 */

if (!function_exists('renderRatingStars')) {
    function renderRatingStars($rating, $count = null, $size = 'medium', $show_count = true) {
        $rating = floatval($rating);
        $full_stars = floor($rating);
        $half_star = ($rating - $full_stars) >= 0.5;
        $empty_stars = 5 - $full_stars - ($half_star ? 1 : 0);
        
        $sizes = [
            'small' => '12px',
            'medium' => '16px',
            'large' => '20px'
        ];
        
        $star_size = $sizes[$size] ?? $sizes['medium'];
        
        ?>
        <div class="rating-stars <?php echo $size; ?>">
            <div class="stars-container">
                <?php for ($i = 0; $i < $full_stars; $i++): ?>
                    <i class="fas fa-star star-full"></i>
                <?php endfor; ?>
                
                <?php if ($half_star): ?>
                    <i class="fas fa-star-half-alt star-half"></i>
                <?php endif; ?>
                
                <?php for ($i = 0; $i < $empty_stars; $i++): ?>
                    <i class="far fa-star star-empty"></i>
                <?php endfor; ?>
            </div>
            
            <?php if ($show_count && $count !== null): ?>
                <span class="rating-count">
                    (<?php echo number_format($count); ?> <?php echo $count == 1 ? 'review' : 'reviews'; ?>)
                </span>
            <?php endif; ?>
        </div>
        
        <style>
        .rating-stars {
            display: inline-flex;
            align-items: center;
            gap: 5px;
        }
        
        .stars-container {
            display: inline-flex;
            gap: 2px;
        }
        
        .rating-stars.small .stars-container {
            gap: 1px;
        }
        
        .star-full {
            color: #ffc107;
        }
        
        .star-half {
            color: #ffc107;
        }
        
        .star-empty {
            color: #e4e5e9;
        }
        
        .rating-count {
            color: #6c757d;
            font-size: 0.9em;
            margin-left: 5px;
        }
        
        .rating-stars.small .rating-count {
            font-size: 0.8em;
        }
        
        .rating-stars.large .rating-count {
            font-size: 1em;
        }
        
        /* Interactive rating */
        .rating-input {
            display: inline-flex;
            flex-direction: row-reverse;
            gap: 5px;
        }
        
        .rating-input input {
            display: none;
        }
        
        .rating-input label {
            cursor: pointer;
            color: #e4e5e9;
            font-size: <?php echo $star_size; ?>;
            transition: color 0.2s;
        }
        
        .rating-input label:hover,
        .rating-input label:hover ~ label,
        .rating-input input:checked ~ label {
            color: #ffc107;
        }
        
        /* Tooltip for rating */
        .rating-tooltip {
            position: relative;
            cursor: help;
        }
        
        .rating-tooltip:hover::after {
            content: attr(data-rating) " out of 5";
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
        
        /* Dark mode */
        @media (prefers-color-scheme: dark) {
            .star-empty {
                color: #4a4a4a;
            }
            
            .rating-count {
                color: #adb5bd;
            }
        }
        </style>
        <?php
    }
}

if (!function_exists('renderRatingInput')) {
    function renderRatingInput($name, $value = 0, $size = 'medium') {
        $sizes = [
            'small' => '12px',
            'medium' => '16px',
            'large' => '20px'
        ];
        
        $star_size = $sizes[$size] ?? $sizes['medium'];
        
        ?>
        <div class="rating-input <?php echo $size; ?>">
            <input type="radio" name="<?php echo $name; ?>" value="5" id="<?php echo $name; ?>5" 
                   <?php echo $value == 5 ? 'checked' : ''; ?>>
            <label for="<?php echo $name; ?>5"><i class="fas fa-star"></i></label>
            
            <input type="radio" name="<?php echo $name; ?>" value="4" id="<?php echo $name; ?>4"
                   <?php echo $value == 4 ? 'checked' : ''; ?>>
            <label for="<?php echo $name; ?>4"><i class="fas fa-star"></i></label>
            
            <input type="radio" name="<?php echo $name; ?>" value="3" id="<?php echo $name; ?>3"
                   <?php echo $value == 3 ? 'checked' : ''; ?>>
            <label for="<?php echo $name; ?>3"><i class="fas fa-star"></i></label>
            
            <input type="radio" name="<?php echo $name; ?>" value="2" id="<?php echo $name; ?>2"
                   <?php echo $value == 2 ? 'checked' : ''; ?>>
            <label for="<?php echo $name; ?>2"><i class="fas fa-star"></i></label>
            
            <input type="radio" name="<?php echo $name; ?>" value="1" id="<?php echo $name; ?>1"
                   <?php echo $value == 1 ? 'checked' : ''; ?>>
            <label for="<?php echo $name; ?>1"><i class="fas fa-star"></i></label>
        </div>
        
        <style>
        .rating-input {
            display: inline-flex;
            flex-direction: row-reverse;
            gap: 5px;
        }
        
        .rating-input input {
            display: none;
        }
        
        .rating-input label {
            cursor: pointer;
            color: #e4e5e9;
            font-size: <?php echo $star_size; ?>;
            transition: color 0.2s;
            margin-bottom: 0;
        }
        
        .rating-input label:hover,
        .rating-input label:hover ~ label,
        .rating-input input:checked ~ label {
            color: #ffc107;
        }
        
        .rating-input.small {
            gap: 2px;
        }
        
        .rating-input.small label {
            font-size: <?php echo $sizes['small']; ?>;
        }
        
        .rating-input.large label {
            font-size: <?php echo $sizes['large']; ?>;
        }
        
        /* Disabled state */
        .rating-input.disabled label {
            cursor: default;
            opacity: 0.5;
        }
        
        .rating-input.disabled label:hover,
        .rating-input.disabled label:hover ~ label {
            color: #e4e5e9;
        }
        
        .rating-input.disabled input:checked ~ label {
            color: #ffc107;
        }
        </style>
        <?php
    }
}

if (!function_exists('renderRatingSummary')) {
    function renderRatingSummary($rating, $total_reviews, $breakdown = []) {
        ?>
        <div class="rating-summary">
            <div class="row align-items-center">
                <div class="col-md-4 text-center">
                    <div class="average-rating">
                        <span class="display-4 fw-bold"><?php echo number_format($rating, 1); ?></span>
                        <span class="text-muted">/5</span>
                    </div>
                    <?php renderRatingStars($rating, $total_reviews, 'large', false); ?>
                    <div class="mt-2">
                        <span class="text-muted"><?php echo number_format($total_reviews); ?> reviews</span>
                    </div>
                </div>
                
                <div class="col-md-8">
                    <?php for ($i = 5; $i >= 1; $i--): ?>
                        <?php 
                        $count = $breakdown[$i] ?? 0;
                        $percentage = $total_reviews > 0 ? ($count / $total_reviews) * 100 : 0;
                        ?>
                        <div class="rating-bar-row d-flex align-items-center mb-2">
                            <span class="rating-label me-2" style="min-width: 30px;"><?php echo $i; ?> ★</span>
                            <div class="progress flex-grow-1" style="height: 8px;">
                                <div class="progress-bar bg-warning" role="progressbar" 
                                     style="width: <?php echo $percentage; ?>%;" 
                                     aria-valuenow="<?php echo $percentage; ?>" 
                                     aria-valuemin="0" aria-valuemax="100"></div>
                            </div>
                            <span class="rating-count ms-2" style="min-width: 40px;"><?php echo $count; ?></span>
                        </div>
                    <?php endfor; ?>
                </div>
            </div>
        </div>
        
        <style>
        .rating-summary {
            padding: 20px;
            background-color: #f8f9fa;
            border-radius: 10px;
        }
        
        .average-rating {
            line-height: 1.2;
        }
        
        .rating-bar-row {
            font-size: 0.9rem;
        }
        
        .rating-bar-row .progress {
            background-color: #e9ecef;
        }
        
        .rating-bar-row .rating-count {
            color: #6c757d;
        }
        
        @media (prefers-color-scheme: dark) {
            .rating-summary {
                background-color: #2d2d2d;
            }
            
            .rating-bar-row .progress {
                background-color: #404040;
            }
        }
        </style>
        <?php
    }
}
?>