<?php
// includes/components/header.php

// Start session if not started
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

// Include config files
require_once dirname(__DIR__) . '/config/constants.php';
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/config/session.php';

// Get current user if logged in
$currentUser = null;
if (isLoggedIn()) {
    $currentUser = getCurrentUser();
}

// Determine current page for active link highlighting
$current_page = basename($_SERVER['PHP_SELF']);
?>
<!DOCTYPE html>
<html lang="en" data-bs-theme="light">
<head>
    <!-- Premium Styles -->
    <link rel="stylesheet" href="<?php echo BASE_URL; ?>assets/css/premium.css">
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo defined('PAGE_TITLE') ? PAGE_TITLE . ' | ' : ''; ?><?php echo SITE_NAME; ?></title>
    
    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&family=Roboto:wght@300;400;500&display=swap" rel="stylesheet">
    
    <!-- Custom CSS -->
    <link rel="stylesheet" href="<?php echo BASE_URL; ?>assets/css/style.css">
    
    <style>
        :root {
            --primary-blue: #1e3a8a;
            --secondary-blue: #3b82f6;
            --accent-blue: #60a5fa;
            --light-blue: #dbeafe;
            --dark-blue: #1e40af;
            --gradient-blue: linear-gradient(135deg, #1e3a8a 0%, #3b82f6 100%);
            --gradient-light: linear-gradient(135deg, #3b82f6 0%, #60a5fa 100%);
            --shadow-sm: 0 2px 8px rgba(30, 58, 138, 0.1);
            --shadow-md: 0 4px 12px rgba(30, 58, 138, 0.15);
            --shadow-lg: 0 10px 25px rgba(30, 58, 138, 0.2);
            --shadow-xl: 0 20px 40px rgba(30, 58, 138, 0.25);
        }
        
        body {
            font-family: 'Roboto', sans-serif;
            color: #1e293b;
            background-color: #ffffff;
            overflow-x: hidden;
            padding-top: 76px; /* Add padding to account for fixed navbar */
        }
        
        h1, h2, h3, h4, h5, h6 {
            font-family: 'Poppins', sans-serif;
            font-weight: 600;
        }
        
        .navbar {
            background: white !important;
            box-shadow: var(--shadow-sm);
            transition: all 0.3s ease;
        }
        
        .navbar.scrolled {
            box-shadow: var(--shadow-lg);
        }
        
        .navbar-brand {
            font-family: 'Poppins', sans-serif;
            font-weight: 700;
            font-size: 1.5rem;
            color: var(--primary-blue) !important;
        }
        
        .nav-link {
            color: #475569 !important;
            font-weight: 500;
            padding: 8px 16px;
            border-radius: 6px;
            transition: all 0.3s ease;
        }
        
        .nav-link:hover {
            color: var(--primary-blue) !important;
            background-color: var(--light-blue);
        }
        
        .nav-link.active {
            color: var(--primary-blue) !important;
            background-color: var(--light-blue);
        }
        
        .btn-primary {
            background: var(--gradient-blue);
            border: none;
            padding: 12px 30px;
            font-weight: 500;
            border-radius: 8px;
            transition: all 0.3s ease;
            box-shadow: var(--shadow-md);
            color: white;
            text-decoration: none;
            display: inline-block;
        }
        
        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: var(--shadow-lg);
            background: var(--gradient-blue);
            color: white;
        }
        
        .btn-outline-primary {
            border: 2px solid var(--secondary-blue);
            color: var(--secondary-blue);
            font-weight: 500;
            padding: 10px 28px;
            border-radius: 8px;
            transition: all 0.3s ease;
            background: transparent;
            text-decoration: none;
            display: inline-block;
        }
        
        .btn-outline-primary:hover {
            background: var(--gradient-blue);
            color: white;
            border-color: transparent;
            transform: translateY(-2px);
            box-shadow: var(--shadow-md);
        }
        
        .section-title {
            position: relative;
            display: inline-block;
            padding-bottom: 10px;
        }
        
        .section-title:after {
            content: '';
            position: absolute;
            bottom: 0;
            left: 0;
            width: 60px;
            height: 4px;
            background: var(--gradient-blue);
            border-radius: 2px;
        }
        
        .text-center .section-title:after {
            left: 50%;
            transform: translateX(-50%);
        }
        
        .feature-card {
            background: white;
            border-radius: 12px;
            padding: 30px;
            height: 100%;
            border: 1px solid #e2e8f0;
            transition: all 0.3s ease;
        }
        
        .feature-card:hover {
            transform: translateY(-5px);
            border-color: var(--accent-blue);
            box-shadow: var(--shadow-lg);
        }
        
        .feature-icon {
            width: 70px;
            height: 70px;
            background: var(--gradient-light);
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-bottom: 20px;
        }
        
        .feature-icon i {
            font-size: 28px;
            color: white;
        }
        
        .service-card {
            border-radius: 12px;
            overflow: hidden;
            transition: all 0.3s ease;
            border: 1px solid #e2e8f0;
        }
        
        .service-card:hover {
            transform: translateY(-10px);
            box-shadow: var(--shadow-xl);
        }
        
        .service-card img {
            height: 200px;
            object-fit: cover;
            transition: transform 0.5s ease;
        }
        
        .service-card:hover img {
            transform: scale(1.05);
        }
        
        .testimonial-card {
            background: white;
            border-radius: 12px;
            padding: 30px;
            border-left: 4px solid var(--secondary-blue);
            box-shadow: var(--shadow-md);
        }
        
        .auth-container {
            background: white;
            border-radius: 16px;
            padding: 40px;
            box-shadow: var(--shadow-xl);
            border: 1px solid #e2e8f0;
            max-width: 800px;
            margin: 0 auto;
        }
        
        .form-control-lg {
            padding: 15px 20px;
            font-size: 1rem;
            border: 2px solid #e2e8f0;
            border-radius: 10px;
        }
        
        .form-control-lg:focus {
            border-color: var(--secondary-blue);
            box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.1);
        }
        
        .hero-section {
            background: linear-gradient(135deg, #f0f9ff 0%, #e0f2fe 100%);
            position: relative;
            overflow: hidden;
        }
        
        .hero-section:before {
            content: '';
            position: absolute;
            top: 0;
            right: 0;
            width: 40%;
            height: 100%;
            background: linear-gradient(135deg, rgba(30, 58, 138, 0.05) 0%, rgba(59, 130, 246, 0.05) 100%);
            clip-path: polygon(100% 0, 0 0, 100% 100%);
        }
        
        .stat-card {
            background: white;
            border-radius: 12px;
            padding: 30px;
            text-align: center;
            border: 1px solid #e2e8f0;
            transition: all 0.3s ease;
        }
        
        .stat-card:hover {
            border-color: var(--secondary-blue);
            box-shadow: var(--shadow-md);
        }
        
        .stat-number {
            font-size: 3rem;
            font-weight: 700;
            background: var(--gradient-blue);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
            line-height: 1;
        }
        
        .user-avatar {
            width: 40px;
            height: 40px;
            background: var(--gradient-light);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-weight: 600;
            cursor: pointer;
        }
        
        .dropdown-menu {
            border: none;
            border-radius: 12px;
            box-shadow: var(--shadow-lg);
            padding: 8px;
            min-width: 220px;
        }
        
        .dropdown-item {
            padding: 10px 16px;
            border-radius: 8px;
            transition: all 0.3s ease;
            font-weight: 500;
            color: #1e293b;
        }
        
        .dropdown-item:hover {
            background-color: var(--light-blue);
            color: var(--primary-blue);
            transform: translateX(5px);
        }
        
        .dropdown-item i {
            width: 20px;
            text-align: center;
        }
        
        @media (max-width: 768px) {
            body {
                padding-top: 66px;
            }
            
            .auth-container {
                padding: 25px;
                margin: 15px;
            }
            
            .hero-section:before {
                width: 70%;
            }
        }
        
        /* Smooth scroll behavior */
        html {
            scroll-behavior: smooth;
            scroll-padding-top: 80px;
        }
    </style>
</head>
<body>
    <!-- Navigation -->
    <nav class="navbar navbar-expand-lg navbar-light fixed-top">
        <div class="container">
            <a class="navbar-brand" href="<?php echo SITE_URL; ?>index.php">
                <i class="fas fa-tools me-2"></i>ProHandyman
            </a>
            
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav" aria-controls="navbarNav" aria-expanded="false" aria-label="Toggle navigation">
                <span class="navbar-toggler-icon"></span>
            </button>
            
            <div class="collapse navbar-collapse" id="navbarNav">
                <ul class="navbar-nav me-auto">
                    <li class="nav-item">
                        <a class="nav-link <?php echo ($current_page == 'index.php') ? 'active' : ''; ?>" href="<?php echo SITE_URL; ?>index.php">
                            <i class="fas fa-home me-1"></i>Home
                        </a>
                    </li>
                    <?php if ($current_page == 'index.php'): ?>
                        <!-- Only show section links on homepage -->
                        <li class="nav-item">
                            <a class="nav-link" href="#how-it-works">How It Works</a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="#services">Services</a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="#testimonials">Testimonials</a>
                        </li>
                    <?php endif; ?>
                    
                    <?php if (isLoggedIn()): ?>
                        <li class="nav-item">
                            <a class="nav-link <?php echo (strpos($current_page, 'dashboard') !== false) ? 'active' : ''; ?>" href="<?php echo BASE_URL; ?>dashboard/<?php echo $_SESSION['user_type']; ?>/dashboard.php">
                                <i class="fas fa-tachometer-alt me-1"></i>Dashboard
                            </a>
                        </li>
                    <?php endif; ?>
                </ul>
                
                <ul class="navbar-nav align-items-center">
                    <?php if (isLoggedIn()): ?>
                        <li class="nav-item dropdown">
                            <a class="nav-link dropdown-toggle d-flex align-items-center" href="#" id="userDropdown" role="button" data-bs-toggle="dropdown" aria-expanded="false">
                                <div class="user-avatar me-2">
                                    <?php if ($currentUser && isset($currentUser['first_name']) && isset($currentUser['last_name'])): ?>
                                        <?php echo strtoupper(substr($currentUser['first_name'], 0, 1) . substr($currentUser['last_name'], 0, 1)); ?>
                                    <?php else: ?>
                                        <i class="fas fa-user"></i>
                                    <?php endif; ?>
                                </div>
                                <span class="d-none d-lg-inline"><?php echo $currentUser ? htmlspecialchars($currentUser['first_name']) : 'Account'; ?></span>
                            </a>
                            <ul class="dropdown-menu dropdown-menu-end" aria-labelledby="userDropdown">
                                <li>
                                    <a class="dropdown-item" href="<?php echo BASE_URL; ?>dashboard/<?php echo $_SESSION['user_type']; ?>/dashboard.php">
                                        <i class="fas fa-tachometer-alt me-2"></i>Dashboard
                                    </a>
                                </li>
                                <li>
                                    <a class="dropdown-item" href="<?php echo BASE_URL; ?>profile.php">
                                        <i class="fas fa-user-circle me-2"></i>My Profile
                                    </a>
                                </li>
                                <li>
                                    <a class="dropdown-item" href="<?php echo BASE_URL; ?>settings.php">
                                        <i class="fas fa-cog me-2"></i>Settings
                                    </a>
                                </li>
                                <?php if ($_SESSION['user_type'] == 'customer'): ?>
                                <li>
                                    <a class="dropdown-item" href="<?php echo BASE_URL; ?>dashboard/customer/bookings.php">
                                        <i class="fas fa-calendar-check me-2"></i>My Bookings
                                    </a>
                                </li>
                                <?php elseif ($_SESSION['user_type'] == 'provider'): ?>
                                <li>
                                    <a class="dropdown-item" href="<?php echo BASE_URL; ?>dashboard/provider/jobs.php">
                                        <i class="fas fa-briefcase me-2"></i>My Jobs
                                    </a>
                                </li>
                                <?php endif; ?>
                                <li><hr class="dropdown-divider"></li>
                                <li>
                                    <a class="dropdown-item text-danger" href="<?php echo SITE_URL; ?>logout.php">
                                        <i class="fas fa-sign-out-alt me-2"></i>Logout
                                    </a>
                                </li>
                            </ul>
                        </li>
                    <?php else: ?>
                        <li class="nav-item me-2">
                            <a class="btn btn-outline-primary" href="<?php echo SITE_URL; ?>login.php">
                                <i class="fas fa-sign-in-alt me-2"></i>Login
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="btn btn-primary" href="<?php echo SITE_URL; ?>register.php">
                                <i class="fas fa-user-plus me-2"></i>Sign Up
                            </a>
                        </li>
                    <?php endif; ?>
                </ul>
            </div>
        </div>
    </nav>
    
    <main>