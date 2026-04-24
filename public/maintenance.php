<?php
/**
 * Maintenance Mode Page
 * Displayed when site is under maintenance
 * Location: /handyman_platform/maintenance.php
 */

// Start output buffering
ob_start();

// Define base path
define('BASE_PATH', __DIR__ . '/');

// Include required files
require_once BASE_PATH . 'includes/config/constants.php';
require_once BASE_PATH . 'includes/config/database.php';
require_once BASE_PATH . 'includes/functions/maintenance-functions.php';

global $pdo;

// Check if session is already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Get maintenance information
$maintenance_message = getMaintenanceMessage($pdo);
$maintenance_end = getMaintenanceEndTime($pdo);
$show_timer = shouldShowMaintenanceTimer($pdo);

// Get current time for countdown
$current_time = time();
$end_timestamp = $maintenance_end ? strtotime($maintenance_end) : 0;

// Get base URL dynamically - FIXED: Remove the extra /handyman_platform duplication
$protocol = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https://' : 'http://';
$host = $_SERVER['HTTP_HOST'];

// Since maintenance.php is in /handyman_platform/, the base URL should be just the protocol + host
// The /handyman_platform will be added in the login path
$base_url = $protocol . $host;

// Set the correct login path - FIXED: Use the correct path without duplication
$login_path = '/handyman_platform/public/login.php';

define('PAGE_TITLE', 'Maintenance Mode');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Site Under Maintenance - Handyman Platform</title>
    
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    
    <style>
        /* Your existing styles remain exactly the same */
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        :root {
            --primary: #2563eb;
            --primary-dark: #1d4ed8;
            --primary-light: #60a5fa;
            --secondary: #7c3aed;
            --accent: #06b6d4;
            --success: #10b981;
            --warning: #f59e0b;
            --danger: #ef4444;
            --dark: #1e293b;
            --darker: #0f172a;
            --light: #f8fafc;
            --gray: #64748b;
            --gray-light: #94a3b8;
            
            --gradient-primary: linear-gradient(135deg, #2563eb 0%, #7c3aed 100%);
            --gradient-shine: linear-gradient(135deg, rgba(255,255,255,0.1) 0%, rgba(255,255,255,0) 100%);
            
            --shadow-sm: 0 1px 3px rgba(0,0,0,0.12), 0 1px 2px rgba(0,0,0,0.24);
            --shadow-md: 0 4px 6px -1px rgba(0,0,0,0.1), 0 2px 4px -1px rgba(0,0,0,0.06);
            --shadow-lg: 0 10px 15px -3px rgba(0,0,0,0.1), 0 4px 6px -2px rgba(0,0,0,0.05);
            --shadow-xl: 0 20px 25px -5px rgba(37, 99, 235, 0.2), 0 10px 10px -5px rgba(0,0,0,0.04);
            --shadow-2xl: 0 25px 50px -12px rgba(37, 99, 235, 0.3);
            
            --radius-sm: 0.375rem;
            --radius-md: 0.5rem;
            --radius-lg: 0.75rem;
            --radius-xl: 1rem;
            --radius-2xl: 1.5rem;
            --radius-3xl: 2rem;
            --radius-full: 9999px;
        }

        body {
            font-family: 'Inter', sans-serif;
            min-height: 100vh;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            background-attachment: fixed;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
            position: relative;
            overflow-x: hidden;
        }

        /* Animated background elements */
        .bg-shape {
            position: absolute;
            border-radius: 50%;
            background: rgba(255, 255, 255, 0.03);
            animation: float 20s infinite;
            z-index: 0;
        }

        .bg-shape-1 {
            width: 500px;
            height: 500px;
            top: -250px;
            right: -250px;
            animation-delay: 0s;
        }

        .bg-shape-2 {
            width: 400px;
            height: 400px;
            bottom: -200px;
            left: -200px;
            animation-delay: 5s;
        }

        .bg-shape-3 {
            width: 300px;
            height: 300px;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
            animation-delay: 10s;
        }

        @keyframes float {
            0%, 100% { transform: translate(0, 0) scale(1); }
            25% { transform: translate(50px, 50px) scale(1.1); }
            50% { transform: translate(0, 100px) scale(0.9); }
            75% { transform: translate(-50px, 50px) scale(1.05); }
        }

        .maintenance-wrapper {
            position: relative;
            z-index: 10;
            width: 100%;
            max-width: 600px;
        }

        .maintenance-card {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(20px);
            border-radius: var(--radius-3xl);
            padding: 50px 40px;
            box-shadow: var(--shadow-2xl);
            border: 1px solid rgba(255, 255, 255, 0.3);
            position: relative;
            overflow: hidden;
        }

        .maintenance-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 4px;
            background: var(--gradient-primary);
        }

        .maintenance-card::after {
            content: '';
            position: absolute;
            top: -50%;
            right: -50%;
            width: 200%;
            height: 200%;
            background: radial-gradient(circle, rgba(255,255,255,0.1) 0%, transparent 70%);
            animation: rotate 30s linear infinite;
            pointer-events: none;
        }

        @keyframes rotate {
            from { transform: rotate(0deg); }
            to { transform: rotate(360deg); }
        }

        /* Brand Logo */
        .brand {
            text-align: center;
            margin-bottom: 30px;
            position: relative;
        }

        .brand-logo {
            width: 70px;
            height: 70px;
            background: var(--gradient-primary);
            border-radius: var(--radius-xl);
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 15px;
            font-size: 2rem;
            color: white;
            box-shadow: var(--shadow-lg);
            transform: rotate(0deg);
            transition: transform 0.3s ease;
        }

        .brand-logo:hover {
            transform: rotate(10deg) scale(1.1);
        }

        .brand h1 {
            font-size: 2.2rem;
            font-weight: 800;
            background: var(--gradient-primary);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
            letter-spacing: -0.5px;
        }

        .brand-tagline {
            color: var(--gray);
            font-size: 0.95rem;
            margin-top: 5px;
        }

        /* Icon Container */
        .icon-container {
            width: 140px;
            height: 140px;
            margin: 0 auto 25px;
            position: relative;
        }

        .maintenance-icon {
            width: 100%;
            height: 100%;
            background: var(--gradient-primary);
            border-radius: var(--radius-3xl);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 3.5rem;
            color: white;
            box-shadow: var(--shadow-2xl);
            position: relative;
            z-index: 2;
            animation: bounce 3s ease-in-out infinite;
        }

        .maintenance-icon i {
            filter: drop-shadow(0 4px 6px rgba(0,0,0,0.2));
        }

        .icon-ring {
            position: absolute;
            top: -10px;
            left: -10px;
            right: -10px;
            bottom: -10px;
            border: 2px solid rgba(255, 255, 255, 0.3);
            border-radius: var(--radius-3xl);
            animation: pulse-ring 2s cubic-bezier(0.455, 0.03, 0.515, 0.955) infinite;
        }

        .icon-ring::before,
        .icon-ring::after {
            content: '';
            position: absolute;
            top: -10px;
            left: -10px;
            right: -10px;
            bottom: -10px;
            border: 2px solid rgba(255, 255, 255, 0.2);
            border-radius: var(--radius-3xl);
            animation: pulse-ring 2s cubic-bezier(0.455, 0.03, 0.515, 0.955) infinite;
            animation-delay: 0.5s;
        }

        .icon-ring::after {
            animation-delay: 1s;
        }

        @keyframes bounce {
            0%, 100% { transform: translateY(0); }
            50% { transform: translateY(-20px); }
        }

        @keyframes pulse-ring {
            0% { transform: scale(1); opacity: 1; }
            100% { transform: scale(1.3); opacity: 0; }
        }

        /* Status Badge */
        .status-badge {
            display: inline-flex;
            align-items: center;
            background: rgba(37, 99, 235, 0.1);
            color: var(--primary);
            padding: 12px 30px;
            border-radius: var(--radius-full);
            font-weight: 600;
            margin-bottom: 25px;
            border: 1px solid rgba(37, 99, 235, 0.2);
            backdrop-filter: blur(5px);
        }

        .status-badge i {
            margin-right: 10px;
            font-size: 0.8rem;
            animation: blink 1.5s infinite;
        }

        @keyframes blink {
            0%, 100% { opacity: 1; }
            50% { opacity: 0.4; }
        }

        /* Title */
        .main-title {
            font-size: 3.2rem;
            font-weight: 800;
            color: var(--dark);
            margin-bottom: 15px;
            line-height: 1.2;
        }

        .main-title span {
            background: var(--gradient-primary);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }

        /* Message */
        .maintenance-message {
            font-size: 1.1rem;
            color: var(--gray);
            margin-bottom: 30px;
            line-height: 1.7;
            max-width: 450px;
            margin-left: auto;
            margin-right: auto;
        }

        /* Countdown Timer */
        .countdown-card {
            background: linear-gradient(135deg, #f8fafc 0%, #ffffff 100%);
            border-radius: var(--radius-2xl);
            padding: 30px 25px;
            margin-bottom: 30px;
            box-shadow: var(--shadow-lg);
            border: 1px solid rgba(37, 99, 235, 0.1);
        }

        .countdown-header {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
            margin-bottom: 25px;
        }

        .countdown-header i {
            font-size: 1.2rem;
            color: var(--primary);
        }

        .countdown-header h3 {
            font-size: 1rem;
            font-weight: 600;
            color: var(--gray);
            text-transform: uppercase;
            letter-spacing: 2px;
        }

        .countdown-grid {
            display: flex;
            justify-content: center;
            gap: 15px;
            flex-wrap: wrap;
        }

        .countdown-item {
            flex: 1;
            min-width: 90px;
            background: white;
            padding: 20px 10px;
            border-radius: var(--radius-xl);
            box-shadow: var(--shadow-md);
            border: 1px solid #e2e8f0;
            transition: all 0.3s ease;
        }

        .countdown-item:hover {
            transform: translateY(-5px);
            box-shadow: var(--shadow-lg);
            border-color: var(--primary-light);
        }

        .countdown-value {
            font-size: 2.8rem;
            font-weight: 800;
            color: var(--primary);
            line-height: 1;
            font-family: 'Courier New', monospace;
            text-shadow: 2px 2px 4px rgba(37, 99, 235, 0.1);
        }

        .countdown-label {
            font-size: 0.8rem;
            color: var(--gray-light);
            text-transform: uppercase;
            letter-spacing: 1px;
            margin-top: 5px;
            font-weight: 600;
        }

        /* Admin Access Section */
        .admin-section {
            margin-top: 35px;
            padding-top: 30px;
            border-top: 2px dashed rgba(37, 99, 235, 0.2);
        }

        .admin-btn-wrapper {
            position: relative;
            display: inline-block;
        }

        .admin-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            background: var(--gradient-primary);
            color: white;
            text-decoration: none;
            padding: 16px 45px;
            border-radius: var(--radius-full);
            font-weight: 700;
            font-size: 1.1rem;
            transition: all 0.3s ease;
            border: none;
            cursor: pointer;
            box-shadow: var(--shadow-xl);
            position: relative;
            overflow: hidden;
            width: 100%;
            max-width: 320px;
            margin: 0 auto;
            letter-spacing: 0.5px;
        }

        .admin-btn i {
            margin-right: 12px;
            font-size: 1.2rem;
            transition: transform 0.3s ease;
        }

        .admin-btn:hover {
            transform: translateY(-3px);
            box-shadow: 0 25px 40px -10px rgba(37, 99, 235, 0.5);
        }

        .admin-btn:hover i {
            transform: scale(1.1);
        }

        .admin-btn:active {
            transform: translateY(-1px);
        }

        .admin-note {
            margin-top: 20px;
            font-size: 0.95rem;
            color: var(--gray);
            line-height: 1.6;
            max-width: 380px;
            margin-left: auto;
            margin-right: auto;
        }

        .admin-note a {
            color: var(--primary);
            text-decoration: none;
            font-weight: 700;
            transition: all 0.3s;
            border-bottom: 1px dashed var(--primary);
        }

        .admin-note a:hover {
            color: var(--secondary);
            border-bottom-color: var(--secondary);
        }

        /* User Notice */
        .user-notice {
            margin-top: 20px;
            background: #fff9e6;
            padding: 20px 25px;
            border-radius: var(--radius-lg);
            border-left: 4px solid var(--warning);
            text-align: left;
            display: flex;
            align-items: flex-start;
            gap: 15px;
            box-shadow: var(--shadow-md);
        }

        .user-notice i {
            color: var(--warning);
            font-size: 1.3rem;
            flex-shrink: 0;
        }

        .user-notice-content {
            flex: 1;
        }

        .user-notice strong {
            color: var(--dark);
            display: block;
            margin-bottom: 5px;
            font-size: 1rem;
        }

        .user-notice p {
            color: var(--gray);
            font-size: 0.95rem;
            line-height: 1.5;
        }

        .user-type {
            display: inline-block;
            background: var(--primary);
            color: white;
            padding: 4px 12px;
            border-radius: var(--radius-full);
            font-size: 0.8rem;
            font-weight: 600;
            margin: 8px 0 0;
        }

        .user-type i {
            color: white;
            margin-right: 5px;
            font-size: 0.7rem;
        }

        .restricted-badge {
            display: inline-block;
            background: rgba(239, 68, 68, 0.1);
            color: var(--danger);
            padding: 6px 15px;
            border-radius: var(--radius-full);
            font-size: 0.85rem;
            font-weight: 600;
            margin-top: 10px;
        }

        .restricted-badge i {
            color: var(--danger);
            margin-right: 6px;
        }

        /* Social Links */
        .social-links {
            display: flex;
            justify-content: center;
            gap: 12px;
            margin-top: 35px;
        }

        .social-link {
            width: 45px;
            height: 45px;
            background: rgba(37, 99, 235, 0.1);
            border-radius: var(--radius-full);
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--primary);
            transition: all 0.3s ease;
            text-decoration: none;
            border: 1px solid rgba(37, 99, 235, 0.2);
            font-size: 1.2rem;
        }

        .social-link:hover {
            background: var(--gradient-primary);
            color: white;
            transform: translateY(-5px) rotate(360deg);
            box-shadow: var(--shadow-lg);
            border-color: transparent;
        }

        /* Footer */
        .footer {
            margin-top: 30px;
            color: var(--gray-light);
            font-size: 0.85rem;
            position: relative;
            z-index: 2;
        }

        .footer i {
            color: var(--danger);
            margin: 0 3px;
        }

        /* Responsive Design */
        @media (max-width: 640px) {
            .maintenance-card {
                padding: 35px 25px;
            }

            .brand h1 {
                font-size: 1.8rem;
            }

            .main-title {
                font-size: 2.5rem;
            }

            .icon-container {
                width: 120px;
                height: 120px;
            }

            .maintenance-icon {
                font-size: 3rem;
            }

            .countdown-item {
                min-width: 70px;
                padding: 15px 8px;
            }

            .countdown-value {
                font-size: 2.2rem;
            }

            .admin-btn {
                padding: 14px 35px;
                font-size: 1rem;
                max-width: 280px;
            }
        }

        @media (max-width: 480px) {
            .maintenance-card {
                padding: 25px 20px;
            }

            .brand h1 {
                font-size: 1.5rem;
            }

            .main-title {
                font-size: 2rem;
            }

            .countdown-grid {
                gap: 10px;
            }

            .countdown-item {
                min-width: calc(50% - 10px);
            }

            .user-notice {
                flex-direction: column;
                text-align: center;
                gap: 10px;
            }

            .user-notice i {
                margin-bottom: 5px;
            }
        }

        /* Dark mode support */
        @media (prefers-color-scheme: dark) {
            .maintenance-card {
                background: rgba(30, 41, 59, 0.95);
            }

            .main-title {
                color: var(--light);
            }

            .maintenance-message {
                color: var(--gray-light);
            }

            .countdown-card {
                background: rgba(51, 65, 85, 0.5);
                border-color: rgba(37, 99, 235, 0.2);
            }

            .countdown-item {
                background: #334155;
                border-color: #475569;
            }

            .countdown-item:hover {
                border-color: var(--primary);
            }

            .countdown-label {
                color: var(--gray-light);
            }

            .admin-note {
                color: var(--gray-light);
            }

            .social-link {
                background: #334155;
                border-color: #475569;
                color: var(--primary-light);
            }

            .user-notice {
                background: rgba(245, 158, 11, 0.1);
            }

            .footer {
                color: #64748b;
            }
        }
    </style>
</head>
<body>
    <!-- Animated Background Shapes -->
    <div class="bg-shape bg-shape-1"></div>
    <div class="bg-shape bg-shape-2"></div>
    <div class="bg-shape bg-shape-3"></div>

    <div class="maintenance-wrapper">
        <div class="maintenance-card">
            <!-- Brand -->
            <div class="brand">
                <div class="brand-logo">
                    <i class="fas fa-tools"></i>
                </div>
                <h1>Handyman Platform</h1>
                <div class="brand-tagline">Professional Handyman Services</div>
            </div>

            <!-- Icon Container -->
            <div class="icon-container">
                <div class="maintenance-icon">
                    <i class="fas fa-cogs"></i>
                </div>
                <div class="icon-ring"></div>
            </div>

            <!-- Status Badge -->
            <div class="status-badge">
                <i class="fas fa-circle"></i>
                <span>System Maintenance in Progress</span>
            </div>

            <!-- Title -->
            <h2 class="main-title">
                <span>Under</span> Maintenance
            </h2>

            <!-- Message -->
            <div class="maintenance-message">
                <?php echo htmlspecialchars($maintenance_message ?: 'We are currently performing scheduled maintenance to improve your experience. We apologize for any inconvenience.'); ?>
            </div>

            <!-- Countdown Timer -->
            <?php if ($show_timer && $maintenance_end): ?>
                <div class="countdown-card">
                    <div class="countdown-header">
                        <i class="fas fa-clock"></i>
                        <h3>Estimated Time Until Completion</h3>
                    </div>
                    <div class="countdown-grid" id="countdown">
                        <div class="countdown-item">
                            <div class="countdown-value" id="days">00</div>
                            <div class="countdown-label">Days</div>
                        </div>
                        <div class="countdown-item">
                            <div class="countdown-value" id="hours">00</div>
                            <div class="countdown-label">Hours</div>
                        </div>
                        <div class="countdown-item">
                            <div class="countdown-value" id="minutes">00</div>
                            <div class="countdown-label">Minutes</div>
                        </div>
                        <div class="countdown-item">
                            <div class="countdown-value" id="seconds">00</div>
                            <div class="countdown-label">Seconds</div>
                        </div>
                    </div>
                </div>
            <?php endif; ?>

            <!-- Admin Access Section - FIXED LOGIN PATH -->
            <div class="admin-section">
                <a href="<?php echo $base_url . $login_path; ?>" class="admin-btn">
                    <i class="fas fa-shield-alt"></i>
                    Administrator Access
                </a>
                
                <p class="admin-note">
                    <i class="fas fa-info-circle"></i>
                    Only administrators can access the system during maintenance.
                    <br>
                    <a href="<?php echo $base_url . $login_path; ?>">Click here to login</a> if you have administrator privileges.
                </p>
                
                <!-- User Status Notice -->
                <?php if (isset($_SESSION['user_id'])): 
                    $user_type = $_SESSION['user_type'] ?? 'user';
                ?>
                    <div class="user-notice">
                        <i class="fas <?php echo $user_type === 'admin' ? 'fa-check-circle' : 'fa-exclamation-triangle'; ?>"></i>
                        <div class="user-notice-content">
                            <strong>
                                <?php if ($user_type === 'admin'): ?>
                                    Administrator Account Detected
                                <?php else: ?>
                                    Standard User Account
                                <?php endif; ?>
                            </strong>
                            <p>You are currently logged in as:</p>
                            <span class="user-type">
                                <i class="fas <?php echo $user_type === 'admin' ? 'fa-crown' : 'fa-user'; ?>"></i>
                                <?php echo ucfirst($user_type); ?>
                            </span>
                            
                            <?php if ($user_type !== 'admin'): ?>
                                <div class="restricted-badge">
                                    <i class="fas fa-ban"></i>
                                    Access Restricted During Maintenance
                                </div>
                                <p style="margin-top: 10px; font-size: 0.9rem;">
                                    Non-administrator accounts cannot access the system while maintenance is in progress.
                                </p>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Social Links -->
            <div class="social-links">
                <a href="#" class="social-link"><i class="fab fa-facebook-f"></i></a>
                <a href="#" class="social-link"><i class="fab fa-twitter"></i></a>
                <a href="#" class="social-link"><i class="fab fa-instagram"></i></a>
                <a href="#" class="social-link"><i class="fab fa-linkedin-in"></i></a>
            </div>

            <!-- Footer -->
            <div class="footer">
                <p>
                    <i class="fas fa-copyright"></i> <?php echo date('Y'); ?> Handyman Platform. 
                    All rights reserved.
                </p>
            </div>
        </div>
    </div>

    <!-- Countdown Timer Script -->
    <?php if ($show_timer && $maintenance_end): ?>
    <script>
        function updateCountdown() {
            const endTime = new Date('<?php echo $maintenance_end; ?>').getTime();
            const now = new Date().getTime();
            const distance = endTime - now;
            
            if (distance < 0) {
                const countdownElement = document.getElementById('countdown');
                if (countdownElement) {
                    countdownElement.innerHTML = 
                        '<div style="grid-column: 1/-1; text-align: center;">' +
                        '<p style="color: var(--success); font-weight: 600;">' +
                        '<i class="fas fa-check-circle" style="margin-right: 8px;"></i>' +
                        'Maintenance should be complete. Please refresh the page.</p>' +
                        '</div>';
                }
                return;
            }
            
            const days = Math.floor(distance / (1000 * 60 * 60 * 24));
            const hours = Math.floor((distance % (1000 * 60 * 60 * 24)) / (1000 * 60 * 60));
            const minutes = Math.floor((distance % (1000 * 60 * 60)) / (1000 * 60));
            const seconds = Math.floor((distance % (1000 * 60)) / 1000);
            
            const daysElement = document.getElementById('days');
            const hoursElement = document.getElementById('hours');
            const minutesElement = document.getElementById('minutes');
            const secondsElement = document.getElementById('seconds');
            
            if (daysElement) daysElement.textContent = String(days).padStart(2, '0');
            if (hoursElement) hoursElement.textContent = String(hours).padStart(2, '0');
            if (minutesElement) minutesElement.textContent = String(minutes).padStart(2, '0');
            if (secondsElement) secondsElement.textContent = String(seconds).padStart(2, '0');
        }
        
        updateCountdown();
        setInterval(updateCountdown, 1000);
    </script>
    <?php endif; ?>
</body>
</html>
<?php ob_end_flush(); ?>