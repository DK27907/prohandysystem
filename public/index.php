<?php
ob_start();

define('PAGE_TITLE', 'Premium Handyman Services - Verified Professionals');

// Include configuration
require_once '../includes/config/constants.php';
require_once '../includes/config/session.php';

// Include header
require_once '../includes/components/header.php';
?>

<!-- ============================================
     PREMIUM STYLING - ADD THIS BEFORE YOUR CONTENT
     ============================================ -->
<style>
/* ===== PREMIUM DESIGN SYSTEM ===== */
:root {
    --primary: #0a2540;
    --primary-light: #1a3a5f;
    --accent: #4cc9f0;
    --accent-dark: #00a6b2;
    --gold: #ffd700;
    --success: #28a745;
    --text-dark: #2d3748;
    --text-light: #718096;
    --bg-light: #f8f9fa;
    --white: #ffffff;
    --shadow-sm: 0 4px 6px rgba(0, 0, 0, 0.05);
    --shadow-md: 0 10px 15px rgba(0, 0, 0, 0.1);
    --shadow-lg: 0 20px 25px rgba(0, 0, 0, 0.15);
    --shadow-xl: 0 25px 50px rgba(0, 0, 0, 0.2);
    --radius-sm: 8px;
    --radius-md: 12px;
    --radius-lg: 20px;
    --radius-xl: 30px;
    --radius-full: 9999px;
}

body {
    font-family: 'Inter', sans-serif;
    color: var(--text-dark);
    overflow-x: hidden;
}

/* Smooth Scroll */
html {
    scroll-behavior: smooth;
    scroll-padding-top: 30px;
}

/* Premium Container */
.container {
    max-width: 1280px;
    margin: 0 auto;
    padding: 0 24px;
}

/* Premium Typography */
h1, h2, h3, h4, h5, h6 {
    font-weight: 700;
    letter-spacing: -0.02em;
}

/* Premium Badge */
.premium-badge {
    display: inline-block;
    background: rgba(255,255,255,0.15);
    backdrop-filter: blur(10px);
    padding: 12px 28px;
    border-radius: var(--radius-full);
    font-weight: 700;
    border: 1px solid rgba(255,255,255,0.2);
    font-size: 1.1rem;
    margin-bottom: 24px;
    box-shadow: var(--shadow-md);
}

.premium-badge i {
    color: var(--accent);
    margin-right: 8px;
}

/* Premium Buttons */
.btn-premium {
    display: inline-block;
    background: var(--white);
    color: var(--primary);
    padding: 16px 48px;
    border-radius: var(--radius-full);
    font-weight: 700;
    font-size: 1.2rem;
    text-decoration: none;
    box-shadow: var(--shadow-lg);
    transition: all 0.3s ease;
    border: none;
    cursor: pointer;
}

.btn-premium:hover {
    transform: translateY(-2px);
    box-shadow: var(--shadow-xl);
}

.btn-outline-premium {
    display: inline-block;
    background: transparent;
    color: var(--white);
    padding: 16px 48px;
    border-radius: var(--radius-full);
    font-weight: 700;
    font-size: 1.2rem;
    text-decoration: none;
    border: 2px solid var(--white);
    transition: all 0.3s ease;
}

.btn-outline-premium:hover {
    background: var(--white);
    color: var(--primary);
    transform: translateY(-2px);
}

/* Premium Cards */
.premium-card {
    background: var(--white);
    border-radius: var(--radius-lg);
    overflow: hidden;
    box-shadow: var(--shadow-md);
    transition: all 0.3s ease;
    border: 1px solid #e9ecef;
    height: 100%;
}

.premium-card:hover {
    transform: translateY(-10px);
    box-shadow: var(--shadow-xl);
    border-color: var(--accent);
}

/* Premium Section Headers */
.section-header {
    text-align: center;
    margin-bottom: 60px;
}

.section-badge {
    display: inline-block;
    background: rgba(10,37,64,0.1);
    color: var(--primary);
    padding: 8px 24px;
    border-radius: var(--radius-full);
    font-size: 0.95rem;
    font-weight: 600;
    margin-bottom: 16px;
}

.section-badge i {
    color: var(--accent-dark);
    margin-right: 8px;
}

.section-header h2 {
    font-size: 3rem;
    font-weight: 800;
    color: var(--primary);
    margin-bottom: 16px;
}

.section-header p {
    font-size: 1.2rem;
    color: var(--text-light);
    max-width: 700px;
    margin: 0 auto;
}

/* Premium Grid */
.premium-grid {
    display: flex;
    flex-wrap: wrap;
    gap: 24px;
}

.premium-grid > * {
    flex: 1 1 calc(25% - 18px);
    min-width: 260px;
}

/* Premium Stats */
.stats-container {
    display: flex;
    flex-wrap: wrap;
    gap: 24px;
    justify-content: center;
}

.stat-item {
    flex: 1 1 calc(25% - 18px);
    min-width: 200px;
    text-align: center;
    animation: fadeInUp 0.8s ease;
}

.stat-number {
    font-size: 3.5rem;
    font-weight: 800;
    color: var(--primary);
    line-height: 1;
    margin-bottom: 8px;
}

.stat-label {
    font-size: 1.2rem;
    font-weight: 600;
    color: var(--text-light);
    margin-bottom: 4px;
}

.stat-small {
    color: var(--accent-dark);
    font-size: 0.95rem;
}

/* Premium Image Container - New for single image */
.premium-image-container {
    border-radius: var(--radius-xl);
    overflow: hidden;
    box-shadow: var(--shadow-xl);
    border: 1px solid rgba(255,255,255,0.1);
    transition: all 0.6s ease;
    width: 100%;
    max-width: 500px;
    aspect-ratio: 4/5;
    margin: 0 auto;
    position: relative;
}

.premium-image-container:hover {
    transform: scale(1.02);
    box-shadow: 0 40px 70px rgba(0,0,0,0.4);
}

.premium-image-container img {
    width: 100%;
    height: 100%;
    object-fit: cover;
    object-position: center 20%;
    display: block;
}

.image-caption-premium {
    position: absolute;
    left: 0;
    right: 0;
    bottom: 0;
    background: linear-gradient(to top, rgba(0,0,0,0.8), transparent);
    padding: 40px 30px;
    text-align: left;
    color: white;
}

.image-caption-premium span {
    background: var(--accent);
    padding: 5px 15px;
    border-radius: var(--radius-full);
    font-size: 0.9rem;
    font-weight: 600;
    display: inline-block;
    margin-bottom: 10px;
}

.image-caption-premium h5 {
    color: var(--white);
    font-size: 1.3rem;
    margin-bottom: 5px;
}

.image-caption-premium p {
    color: rgba(255,255,255,0.9);
    margin: 0;
}

/* Premium Trust Badge */
.trust-badge {
    background: var(--white);
    padding: 12px 25px;
    border-radius: var(--radius-full);
    box-shadow: var(--shadow-lg);
    display: flex;
    align-items: center;
    animation: slideInLeft 0.8s ease;
}

.trust-badge i {
    color: var(--accent-dark);
    font-size: 1.2rem;
    margin-right: 8px;
}

.trust-badge span {
    font-weight: 700;
    color: var(--primary);
}

/* Premium Corner Accent */
.corner-accent {
    background: linear-gradient(135deg, var(--accent), var(--accent-dark));
    padding: 18px;
    border-radius: var(--radius-lg);
    box-shadow: 0 15px 30px rgba(0,166,178,0.3);
    animation: pulse 2s infinite;
}

.corner-accent i {
    color: var(--white);
    font-size: 2.5rem;
}

/* Premium Handyman Card */
.handyman-card {
    background: var(--white);
    border-radius: var(--radius-lg);
    overflow: hidden;
    box-shadow: var(--shadow-md);
    transition: all 0.3s ease;
    border: 1px solid #e9ecef;
    height: 100%;
    position: relative;
}

.handyman-card:hover {
    transform: translateY(-10px);
    box-shadow: var(--shadow-xl);
    border-color: var(--accent);
}

.handyman-image {
    position: relative;
    aspect-ratio: 1;
    overflow: hidden;
}

.handyman-image img {
    width: 100%;
    height: 100%;
    object-fit: cover;
    transition: transform 0.6s ease;
}

.handyman-card:hover .handyman-image img {
    transform: scale(1.1);
}

.verified-tag {
    position: absolute;
    top: 15px;
    left: 15px;
    background: rgba(255,255,255,0.95);
    backdrop-filter: blur(4px);
    padding: 6px 12px;
    border-radius: var(--radius-full);
    font-size: 0.8rem;
    font-weight: 600;
    color: var(--primary);
    box-shadow: var(--shadow-sm);
    display: flex;
    align-items: center;
    z-index: 2;
}

.verified-tag i {
    color: var(--accent-dark);
    margin-right: 4px;
}

.premium-overlay {
    position: absolute;
    top: 0;
    left: 0;
    right: 0;
    bottom: 0;
    background: linear-gradient(135deg, rgba(10,37,64,0.95), rgba(26,58,95,0.95));
    display: flex;
    align-items: center;
    justify-content: center;
    opacity: 0;
    transition: opacity 0.3s ease;
    color: var(--white);
    text-align: center;
    padding: 20px;
    z-index: 3;
}

.handyman-card:hover .premium-overlay {
    opacity: 1;
}

.handyman-content {
    padding: 20px;
}

.handyman-header {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    margin-bottom: 8px;
}

.handyman-header h4 {
    font-weight: 700;
    color: var(--primary);
    margin: 0;
    font-size: 1.2rem;
}

.handyman-category {
    background: #e6f3f5;
    color: var(--accent-dark);
    padding: 4px 10px;
    border-radius: var(--radius-full);
    font-size: 0.75rem;
    font-weight: 600;
}

.handyman-location {
    display: flex;
    align-items: center;
    color: var(--text-light);
    font-size: 0.9rem;
    margin-bottom: 12px;
}

.handyman-location i {
    margin-right: 4px;
    font-size: 0.8rem;
}

.handyman-rating {
    display: flex;
    align-items: center;
    margin-bottom: 15px;
}

.stars {
    display: flex;
    gap: 2px;
    margin-right: 8px;
}

.stars i {
    color: #ffc107;
    font-size: 0.9rem;
}

.rating-value {
    font-weight: 700;
    color: var(--primary);
}

.review-count {
    color: var(--text-light);
    font-size: 0.85rem;
    margin-left: 5px;
}

.handyman-stats {
    display: flex;
    gap: 15px;
    margin-bottom: 20px;
}

.handyman-stats span {
    display: flex;
    align-items: center;
    font-size: 0.85rem;
    font-weight: 600;
}

.handyman-stats i {
    color: var(--accent-dark);
    margin-right: 4px;
    font-size: 0.8rem;
}

.btn-handyman {
    display: block;
    width: 100%;
    padding: 10px 0;
    border: 2px solid var(--primary);
    color: var(--primary);
    border-radius: var(--radius-full);
    font-weight: 600;
    text-decoration: none;
    text-align: center;
    transition: all 0.3s ease;
    background: transparent;
    cursor: pointer;
}

.btn-handyman:hover {
    background: var(--primary);
    color: var(--white);
}

.btn-handyman-locked {
    border-color: var(--text-light);
    color: var(--text-light);
}

.btn-handyman-locked:hover {
    background: var(--text-light);
    color: var(--white);
}

/* Premium Service Card */
.service-card {
    flex: 1 1 calc(33.333% - 16px);
    min-width: 300px;
    background: var(--white);
    border-radius: var(--radius-lg);
    overflow: hidden;
    box-shadow: var(--shadow-md);
    transition: all 0.3s ease;
    border: 1px solid #e9ecef;
}

.service-card:hover {
    transform: translateY(-10px);
    box-shadow: var(--shadow-xl);
    border-color: var(--accent);
}

.service-card img {
    width: 100%;
    height: 200px;
    object-fit: cover;
}

.service-content {
    padding: 24px;
}

.service-icon {
    width: 50px;
    height: 50px;
    background: linear-gradient(135deg, var(--primary), var(--primary-light));
    border-radius: var(--radius-md);
    display: flex;
    align-items: center;
    justify-content: center;
    margin-right: 15px;
}

.service-icon i {
    color: var(--white);
    font-size: 1.3rem;
}

.service-header {
    display: flex;
    align-items: center;
    margin-bottom: 16px;
}

.service-header h5 {
    font-weight: 700;
    color: var(--primary);
    margin: 0;
    font-size: 1.2rem;
}

.service-description {
    color: var(--text-light);
    margin-bottom: 16px;
    line-height: 1.6;
}

.service-footer {
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.service-count {
    color: var(--accent-dark);
    font-weight: 700;
}

.btn-service {
    padding: 10px 24px;
    border: 2px solid var(--primary);
    color: var(--primary);
    border-radius: var(--radius-full);
    font-weight: 600;
    text-decoration: none;
    transition: all 0.3s ease;
    background: transparent;
    cursor: pointer;
}

.btn-service:hover {
    background: var(--primary);
    color: var(--white);
}

/* Premium Step Card */
.step-card {
    flex: 1 1 calc(33.333% - 16px);
    min-width: 280px;
    text-align: center;
    padding: 32px;
}

.step-number {
    width: 100px;
    height: 100px;
    background: linear-gradient(135deg, var(--primary), var(--primary-light));
    color: var(--white);
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    margin: 0 auto 25px;
    font-size: 2.5rem;
    font-weight: 800;
    box-shadow: var(--shadow-lg);
}

.step-card h4 {
    font-weight: 700;
    color: var(--primary);
    font-size: 1.5rem;
    margin-bottom: 15px;
}

.step-card p {
    color: var(--text-light);
    font-size: 1.1rem;
    line-height: 1.6;
}

.step-link {
    display: inline-block;
    margin-top: 16px;
    color: var(--accent-dark);
    font-weight: 600;
    font-size: 1.1rem;
    text-decoration: none;
}

.step-link:hover {
    text-decoration: underline;
}

/* Premium Testimonial Card */
.testimonial-card {
    flex: 1 1 calc(33.333% - 16px);
    min-width: 280px;
    background: var(--white);
    padding: 30px;
    border-radius: var(--radius-lg);
    box-shadow: var(--shadow-md);
    transition: all 0.3s ease;
    border: 1px solid #e9ecef;
}

.testimonial-card:hover {
    transform: translateY(-5px);
    box-shadow: var(--shadow-xl);
}

.testimonial-header {
    display: flex;
    align-items: center;
    margin-bottom: 24px;
}

.testimonial-avatar {
    width: 60px;
    height: 60px;
    border-radius: 50%;
    object-fit: cover;
    margin-right: 15px;
    border: 3px solid var(--white);
    box-shadow: var(--shadow-md);
}

.testimonial-author h5 {
    font-weight: 700;
    color: var(--primary);
    margin-bottom: 2px;
}

.testimonial-author p {
    color: var(--text-light);
    font-size: 0.9rem;
    margin: 0;
}

.testimonial-rating {
    display: flex;
    gap: 2px;
    margin-bottom: 15px;
}

.testimonial-rating i {
    color: #ffc107;
}

.testimonial-text {
    color: var(--text-dark);
    font-style: italic;
    line-height: 1.7;
    margin: 0;
    font-size: 1rem;
}

/* Premium CTA Section */
.cta-section {
    background: linear-gradient(135deg, var(--primary), var(--primary-light));
    border-radius: var(--radius-xl);
    padding: 70px;
    position: relative;
    overflow: hidden;
}

.cta-badge {
    background: rgba(255,255,255,0.15);
    backdrop-filter: blur(10px);
    padding: 12px 28px;
    border-radius: var(--radius-full);
    font-weight: 700;
    display: inline-block;
    margin-bottom: 20px;
    border: 1px solid rgba(255,255,255,0.2);
    color: var(--white);
}

.cta-badge i {
    color: var(--gold);
    margin-right: 8px;
}

.cta-title {
    font-size: 3rem;
    font-weight: 800;
    color: var(--white);
    margin-bottom: 15px;
}

.cta-text {
    font-size: 1.4rem;
    color: var(--white);
    opacity: 0.95;
    max-width: 600px;
}

.cta-button {
    display: inline-flex;
    align-items: center;
    gap: 10px;
    background: var(--white);
    color: var(--primary);
    padding: 16px 48px;
    border-radius: var(--radius-full);
    font-weight: 700;
    font-size: 1.2rem;
    text-decoration: none;
    box-shadow: var(--shadow-xl);
    transition: all 0.3s ease;
}

.cta-button:hover {
    transform: translateY(-2px);
    box-shadow: 0 20px 40px rgba(0,0,0,0.3);
}

.cta-note {
    color: rgba(255,255,255,0.7);
    margin-top: 15px;
    font-size: 0.95rem;
}

.cta-note i {
    color: var(--accent);
    margin-right: 4px;
}

/* Premium Feature Card */
.feature-card {
    flex: 1 1 calc(25% - 18px);
    min-width: 200px;
    text-align: center;
    padding: 20px;
}

.feature-icon {
    width: 90px;
    height: 90px;
    background: #e6f3f5;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    margin: 0 auto 20px;
}

.feature-icon i {
    color: var(--accent-dark);
    font-size: 2.5rem;
}

.feature-card h6 {
    font-weight: 700;
    color: var(--primary);
    font-size: 1.1rem;
    margin-bottom: 8px;
}

.feature-card p {
    color: var(--text-light);
    font-size: 0.95rem;
    margin: 0;
}

/* Premium Modal */
.premium-modal .modal-content {
    border: none;
    border-radius: var(--radius-lg);
    overflow: hidden;
}

.premium-modal-header {
    background: linear-gradient(135deg, var(--primary), var(--primary-light));
    color: var(--white);
    border: none;
    padding: 30px;
    text-align: center;
    position: relative;
}

.premium-modal-icon {
    width: 80px;
    height: 80px;
    background: rgba(255,255,255,0.2);
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    margin: 0 auto 15px;
    border: 2px solid rgba(255,255,255,0.3);
}

.premium-modal-icon i {
    font-size: 2.5rem;
    color: var(--white);
}

.premium-modal-body {
    padding: 40px 30px;
}

.premium-modal-feature {
    display: flex;
    align-items: center;
    gap: 15px;
    background: var(--bg-light);
    padding: 15px;
    border-radius: var(--radius-md);
    margin-bottom: 25px;
}

.premium-modal-feature i {
    color: var(--accent-dark);
    font-size: 2rem;
}

.premium-modal-feature p {
    font-weight: 700;
    color: var(--primary);
    margin-bottom: 2px;
}

.premium-modal-feature small {
    color: var(--text-light);
}

/* Premium Animations */
@keyframes fadeInUp {
    from {
        opacity: 0;
        transform: translateY(30px);
    }
    to {
        opacity: 1;
        transform: translateY(0);
    }
}

@keyframes fadeInRight {
    from {
        opacity: 0;
        transform: translateX(30px);
    }
    to {
        opacity: 1;
        transform: translateX(0);
    }
}

@keyframes slideInLeft {
    from {
        opacity: 0;
        transform: translateX(-30px);
    }
    to {
        opacity: 1;
        transform: translateX(0);
    }
}

@keyframes pulse {
    0% {
        transform: scale(1);
        box-shadow: 0 15px 30px rgba(0,166,178,0.3);
    }
    50% {
        transform: scale(1.05);
        box-shadow: 0 20px 40px rgba(0,166,178,0.4);
    }
    100% {
        transform: scale(1);
        box-shadow: 0 15px 30px rgba(0,166,178,0.3);
    }
}

/* Responsive Design */
@media (max-width: 1200px) {
    h1 { font-size: 3.2rem !important; }
    h2 { font-size: 2.8rem !important; }
}

@media (max-width: 992px) {
    h1 { font-size: 2.8rem !important; }
    h2 { font-size: 2.5rem !important; }
    .btn-premium, .btn-outline-premium { padding: 14px 36px; }
}

@media (max-width: 768px) {
    h1 { font-size: 2.5rem !important; }
    h2 { font-size: 2rem !important; }
    .premium-grid > * { flex: 1 1 100%; }
    .stats-container { gap: 16px; }
    .stat-item { flex: 1 1 calc(50% - 16px); }
    .cta-section { padding: 40px 24px; }
    .cta-title { font-size: 2rem; }
    .cta-text { font-size: 1.2rem; }
}

@media (max-width: 576px) {
    h1 { font-size: 2rem !important; }
    .btn-premium, .btn-outline-premium { 
        padding: 12px 24px; 
        font-size: 1rem;
        width: 100%;
        text-align: center;
    }
    .stat-item { flex: 1 1 100%; }
    .trust-badge { padding: 10px 15px; }
    .trust-badge span { font-size: 0.85rem; }
}
</style>

<!-- ============================================
     SMALL GAP BETWEEN HEADER AND HERO
     ============================================ -->
<div style="height: 20px; background: transparent;"></div>

<!-- ============================================
     HERO SECTION WITH SINGLE IMAGE - ELEGANT SIMPLICITY
     ============================================ -->
<section style="background: linear-gradient(135deg, #0a2540 0%, #1a3a5f 100%); padding: 40px 0 80px; position: relative; overflow: hidden;">
    <!-- Animated background pattern -->
    <div style="position: absolute; top: 0; left: 0; right: 0; bottom: 0; background-image: url('data:image/svg+xml,%3Csvg%20width%3D%2260%22%20height%3D%2260%22%20viewBox%3D%220%200%2060%2060%22%20xmlns%3D%22http%3A%2F%2Fwww.w3.org%2F2000%2Fsvg%22%3E%3Cpath%20d%3D%22M30%200L60%2030L30%2060L0%2030L30%200Z%22%20fill%3D%22rgba%28255%2C255%2C255%2C0.02%29%22%2F%3E%3C%2Fsvg%3E'); background-size: 60px 60px; opacity: 0.1;"></div>
    
    <div class="container position-relative" style="z-index: 2;">
        <div class="row align-items-center g-5">
            <div class="col-lg-6 text-white">
                <!-- Premium badge with entrance animation -->
                <div class="premium-badge" style="animation: fadeInUp 0.8s ease;">
                    <i class="fas fa-shield-alt me-2" style="color: #4cc9f0;"></i>
                    Verified Professionals
                </div>
                
                <!-- Main headline with animation -->
                <h1 style="font-weight: 800; margin-bottom: 24px; line-height: 1.2; text-shadow: 0 2px 10px rgba(0,0,0,0.2); font-size: 3.8rem; letter-spacing: -0.02em; color: white; animation: fadeInUp 0.8s ease 0.1s both;">
                    Find <span style="color: #4cc9f0;">Trusted Handymen</span><br>
                    For Your <span style="color: #4cc9f0;">Home</span>
                </h1>
                
                <!-- Subheadline with animation -->
                <p style="font-size: 1.3rem; opacity: 0.95; font-weight: 400; margin-bottom: 30px; color: white; animation: fadeInUp 0.8s ease 0.2s both;">
                    Connect with verified, background-checked professionals. 
                    Quality service guaranteed with our 100% satisfaction promise.
                </p>
                
                <!-- CTA Buttons with animation -->
                <div style="display: flex; flex-wrap: wrap; gap: 16px; margin-bottom: 40px; animation: fadeInUp 0.8s ease 0.3s both;">
                    <?php if (!isLoggedIn()): ?>
                        <a href="#featured-handymen" class="smooth-scroll btn-premium">
                            <i class="fas fa-search me-2"></i> Find a Handyman
                        </a>
                        <a href="<?php echo SITE_URL; ?>register.php?user_type=handyman" class="btn-outline-premium">
                            <i class="fas fa-user-plus me-2"></i> Join as Professional
                        </a>
                    <?php else: ?>
                        <a href="<?php echo BASE_URL; ?>dashboard/<?php echo $_SESSION['user_type'] ?? 'homeowner'; ?>/dashboard.php" class="btn-premium">
                            <i class="fas fa-tachometer-alt me-2"></i> Go to Dashboard
                        </a>
                    <?php endif; ?>
                </div>
                
                <!-- Trust badges with animation -->
                <div style="display: flex; flex-wrap: wrap; gap: 24px; animation: fadeInUp 0.8s ease 0.4s both;">
                    <div style="display: flex; align-items: center;">
                        <div style="width: 55px; height: 55px; background: rgba(255,255,255,0.1); border-radius: 50%; display: flex; align-items: center; justify-content: center; margin-right: 12px; border: 1px solid rgba(255,255,255,0.2); flex-shrink: 0;">
                            <i class="fas fa-shield-alt" style="color: #4cc9f0; font-size: 1.8rem;"></i>
                        </div>
                        <div>
                            <p style="margin-bottom: 0; font-weight: 700; color: white; font-size: 1.1rem;">Verified</p>
                            <p style="color: rgba(255,255,255,0.7); margin-bottom: 0; font-size: 0.9rem;">Background checked</p>
                        </div>
                    </div>
                    <div style="display: flex; align-items: center;">
                        <div style="width: 55px; height: 55px; background: rgba(255,255,255,0.1); border-radius: 50%; display: flex; align-items: center; justify-content: center; margin-right: 12px; border: 1px solid rgba(255,255,255,0.2); flex-shrink: 0;">
                            <i class="fas fa-star" style="color: #ffd700; font-size: 1.8rem;"></i>
                        </div>
                        <div>
                            <p style="margin-bottom: 0; font-weight: 700; color: white; font-size: 1.1rem;">4.9/5</p>
                            <p style="color: rgba(255,255,255,0.7); margin-bottom: 0; font-size: 0.9rem;">10k+ reviews</p>
                        </div>
                    </div>
                    <div style="display: flex; align-items: center;">
                        <div style="width: 55px; height: 55px; background: rgba(255,255,255,0.1); border-radius: 50%; display: flex; align-items: center; justify-content: center; margin-right: 12px; border: 1px solid rgba(255,255,255,0.2); flex-shrink: 0;">
                            <i class="fas fa-clock" style="color: #4cc9f0; font-size: 1.8rem;"></i>
                        </div>
                        <div>
                            <p style="margin-bottom: 0; font-weight: 700; color: white; font-size: 1.1rem;">24/7</p>
                            <p style="color: rgba(255,255,255,0.7); margin-bottom: 0; font-size: 0.9rem;">Support</p>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- SINGLE IMAGE SECTION - JUST IMAGE NUMBER 2 -->
            <div class="col-lg-6" style="position: relative; animation: fadeInRight 1s ease;">
                <div style="position: relative; display: flex; justify-content: center; align-items: center;">
                    
                    <!-- Single Premium Image Container -->
                    <div class="premium-image-container">
                        <img src="https://images.unsplash.com/photo-1621905252507-b35492cc74b4?ixlib=rb-4.0.3&auto=format&fit=crop&w=800&h=1000&q=80&fit=crop&crop=faces,edges" 
                             alt="Professional Electrician">
                        <div class="image-caption-premium">
                            <span style="background: #4cc9f0;">Electrical Expert</span>
                            <h5>James Wilson</h5>
                            <p>12+ years experience • 4.9 ★</p>
                        </div>
                    </div>
                    
                    <!-- Premium corner accent -->
                    <div style="position: absolute; top: -10px; right: 20px; z-index: 10; animation: pulse 2s infinite;">
                        <div class="corner-accent">
                            <i class="fas fa-check-circle"></i>
                        </div>
                    </div>
                    
                    <!-- Premium trust badge -->
                    <div style="position: absolute; bottom: -15px; left: 20px; z-index: 10; animation: slideInLeft 0.8s ease;">
                        <div class="trust-badge">
                            <i class="fas fa-shield-alt" style="color: #00a6b2;"></i>
                            <span>Trusted by 10k+ homeowners</span>
                        </div>
                    </div>
                    
                    <!-- Decorative glow effects -->
                    <div style="position: absolute; top: 20%; right: 0; width: 150px; height: 150px; background: rgba(76, 201, 240, 0.2); border-radius: 50%; filter: blur(60px); z-index: 1;"></div>
                    <div style="position: absolute; bottom: 10%; left: 0; width: 150px; height: 150px; background: rgba(255, 255, 255, 0.1); border-radius: 50%; filter: blur(60px); z-index: 1;"></div>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- ============================================
     STATS SECTION - BUSINESS CLASS
     ============================================ -->
<section style="padding: 70px 0; background: #f8f9fa; border-bottom: 1px solid #e9ecef;">
    <div class="container">
        <div class="stats-container">
            <div class="stat-item" style="animation: fadeInUp 0.8s ease 0.1s both;">
                <div class="stat-number">1,000+</div>
                <p class="stat-label">Verified Professionals</p>
                <small class="stat-small">Background checked</small>
            </div>
            <div class="stat-item" style="animation: fadeInUp 0.8s ease 0.2s both;">
                <div class="stat-number">5,000+</div>
                <p class="stat-label">Projects Completed</p>
                <small class="stat-small">Satisfied customers</small>
            </div>
            <div class="stat-item" style="animation: fadeInUp 0.8s ease 0.3s both;">
                <div class="stat-number">98%</div>
                <p class="stat-label">Satisfaction Rate</p>
                <small class="stat-small">Would recommend</small>
            </div>
            <div class="stat-item" style="animation: fadeInUp 0.8s ease 0.4s both;">
                <div class="stat-number">24/7</div>
                <p class="stat-label">Support Available</p>
                <small class="stat-small">Always here to help</small>
            </div>
        </div>
    </div>
</section>

<!-- ============================================
     FEATURED VERIFIED HANDYMEN - PREMIUM GRID
     ============================================ -->
<section id="featured-handymen" style="padding: 80px 0; background: white;">
    <div class="container">
        <!-- Section header -->
        <div class="section-header">
            <div class="section-badge">
                <i class="fas fa-crown"></i>TOP VERIFIED PROFESSIONALS
            </div>
            <h2>Meet Our Premium Handymen</h2>
            <p>All professionals are background-checked, fully verified, and ready to help with your home projects.</p>
        </div>
        
        <!-- Handyman Grid -->
        <div class="premium-grid">
            <!-- Handyman 1 - James Wilson -->
            <div class="handyman-card">
                <div class="handyman-image">
                    <img src="https://images.unsplash.com/photo-1621905252507-b35492cc74b4?w=400&h=400&fit=crop" alt="James Wilson">
                    <div class="verified-tag">
                        <i class="fas fa-check-circle"></i> Verified
                    </div>
                    
                    <?php if (!isLoggedIn()): ?>
                    <div class="premium-overlay">
                        <div>
                            <i class="fas fa-lock" style="font-size: 3rem; margin-bottom: 12px;"></i>
                            <h5 style="font-weight: 700; margin-bottom: 10px; color: white;">Premium Member</h5>
                            <p style="font-size: 0.9rem; margin-bottom: 15px;">Create account to view full profile</p>
                            <a href="<?php echo SITE_URL; ?>register.php" class="btn-premium" style="padding: 10px 24px; font-size: 0.9rem; display: inline-block;">
                                <i class="fas fa-user-plus me-2"></i>Sign Up Free
                            </a>
                        </div>
                    </div>
                    <?php endif; ?>
                </div>
                
                <div class="handyman-content">
                    <div class="handyman-header">
                        <h4>James Wilson</h4>
                        <span class="handyman-category">Electrical</span>
                    </div>
                    
                    <div class="handyman-location">
                        <i class="fas fa-map-marker-alt"></i> Nairobi, Kenya
                    </div>
                    
                    <div class="handyman-rating">
                        <div class="stars">
                            <i class="fas fa-star"></i>
                            <i class="fas fa-star"></i>
                            <i class="fas fa-star"></i>
                            <i class="fas fa-star"></i>
                            <i class="fas fa-star-half-alt"></i>
                        </div>
                        <span class="rating-value">4.9</span>
                        <span class="review-count">(234 reviews)</span>
                    </div>
                    
                    <div class="handyman-stats">
                        <span><i class="fas fa-briefcase"></i> 12+ yrs</span>
                        <span><i class="fas fa-check-circle"></i> 99%</span>
                        <span><i class="fas fa-tag"></i> Kes 2000/hr</span>
                    </div>
                    
                    <?php if (isLoggedIn()): ?>
                    <a href="#" class="btn-handyman">
                        <i class="fas fa-user me-2"></i>View Full Profile
                    </a>
                    <?php else: ?>
                    <button type="button" class="btn-handyman btn-handyman-locked" data-bs-toggle="modal" data-bs-target="#loginPromptModal">
                        <i class="fas fa-lock me-2"></i>Sign in to Book
                    </button>
                    <?php endif; ?>
                </div>
            </div>
            
            <!-- Handyman 2 - Michael Chen -->
            <div class="handyman-card">
                <div class="handyman-image">
                    <img src="https://images.unsplash.com/photo-1581578731548-c64695cc6952?w=400&h=400&fit=crop" alt="Michael Chen">
                    <div class="verified-tag">
                        <i class="fas fa-check-circle"></i> Verified
                    </div>
                    
                    <?php if (!isLoggedIn()): ?>
                    <div class="premium-overlay">
                        <div>
                            <i class="fas fa-lock" style="font-size: 3rem; margin-bottom: 12px;"></i>
                            <h5 style="font-weight: 700; margin-bottom: 10px; color: white;">Premium Member</h5>
                            <p style="font-size: 0.9rem; margin-bottom: 15px;">Create account to view full profile</p>
                            <a href="<?php echo SITE_URL; ?>register.php" class="btn-premium" style="padding: 10px 24px; font-size: 0.9rem; display: inline-block;">
                                <i class="fas fa-user-plus me-2"></i>Sign Up Free
                            </a>
                        </div>
                    </div>
                    <?php endif; ?>
                </div>
                
                <div class="handyman-content">
                    <div class="handyman-header">
                        <h4>Michael Chen</h4>
                        <span class="handyman-category">Plumbing</span>
                    </div>
                    
                    <div class="handyman-location">
                        <i class="fas fa-map-marker-alt"></i> Kisumu,Kenya 
                    </div>
                    
                    <div class="handyman-rating">
                        <div class="stars">
                            <i class="fas fa-star"></i>
                            <i class="fas fa-star"></i>
                            <i class="fas fa-star"></i>
                            <i class="fas fa-star"></i>
                            <i class="fas fa-star"></i>
                        </div>
                        <span class="rating-value">5.0</span>
                        <span class="review-count">(567 reviews)</span>
                    </div>
                    
                    <div class="handyman-stats">
                        <span><i class="fas fa-briefcase"></i> 15+ yrs</span>
                        <span><i class="fas fa-check-circle"></i> 100%</span>
                        <span><i class="fas fa-tag"></i> Kes 5000/hr</span>
                    </div>
                    
                    <?php if (isLoggedIn()): ?>
                    <a href="#" class="btn-handyman">
                        <i class="fas fa-user me-2"></i>View Full Profile
                    </a>
                    <?php else: ?>
                    <button type="button" class="btn-handyman btn-handyman-locked" data-bs-toggle="modal" data-bs-target="#loginPromptModal">
                        <i class="fas fa-lock me-2"></i>Sign in to Book
                    </button>
                    <?php endif; ?>
                </div>
            </div>
            
            <!-- Handyman 3 - David Martinez -->
            <div class="handyman-card">
                <div class="handyman-image">
                    <img src="https://images.unsplash.com/photo-1589939705384-5185137a7f0f?w=400&h=400&fit=crop" alt="David Martinez">
                    <div class="verified-tag">
                        <i class="fas fa-check-circle"></i> Verified
                    </div>
                    
                    <?php if (!isLoggedIn()): ?>
                    <div class="premium-overlay">
                        <div>
                            <i class="fas fa-lock" style="font-size: 3rem; margin-bottom: 12px;"></i>
                            <h5 style="font-weight: 700; margin-bottom: 10px; color: white;">Premium Member</h5>
                            <p style="font-size: 0.9rem; margin-bottom: 15px;">Create account to view full profile</p>
                            <a href="<?php echo SITE_URL; ?>register.php" class="btn-premium" style="padding: 10px 24px; font-size: 0.9rem; display: inline-block;">
                                <i class="fas fa-user-plus me-2"></i>Sign Up Free
                            </a>
                        </div>
                    </div>
                    <?php endif; ?>
                </div>
                
                <div class="handyman-content">
                    <div class="handyman-header">
                        <h4>David Martinez</h4>
                        <span class="handyman-category">Carpentry</span>
                    </div>
                    
                    <div class="handyman-location">
                        <i class="fas fa-map-marker-alt"></i> Mombasa,Kenya 
                    </div>
                    
                    <div class="handyman-rating">
                        <div class="stars">
                            <i class="fas fa-star"></i>
                            <i class="fas fa-star"></i>
                            <i class="fas fa-star"></i>
                            <i class="fas fa-star"></i>
                            <i class="fas fa-star"></i>
                        </div>
                        <span class="rating-value">4.8</span>
                        <span class="review-count">(789 reviews)</span>
                    </div>
                    
                    <div class="handyman-stats">
                        <span><i class="fas fa-briefcase"></i> 20+ yrs</span>
                        <span><i class="fas fa-check-circle"></i> 98%</span>
                        <span><i class="fas fa-tag"></i> Kes 2000/hr</span>
                    </div>
                    
                    <?php if (isLoggedIn()): ?>
                    <a href="#" class="btn-handyman">
                        <i class="fas fa-user me-2"></i>View Full Profile
                    </a>
                    <?php else: ?>
                    <button type="button" class="btn-handyman btn-handyman-locked" data-bs-toggle="modal" data-bs-target="#loginPromptModal">
                        <i class="fas fa-lock me-2"></i>Sign in to Book
                    </button>
                    <?php endif; ?>
                </div>
            </div>
            
            <!-- Handyman 4 - Robert Johnson -->
            <div class="handyman-card">
                <div class="handyman-image">
                    <img src="https://media.istockphoto.com/id/468877697/photo/concentrating-while-decorating.webp?a=1&b=1&s=612x612&w=0&k=20&c=_0n3WvqtBFZPQ8c4qUePuiBLvzsWaI-9wO1pbzsLVXQ=" alt="Robert Johnson">
                    <div class="verified-tag">
                        <i class="fas fa-check-circle"></i> Verified
                    </div>
                    
                    <?php if (!isLoggedIn()): ?>
                    <div class="premium-overlay">
                        <div>
                            <i class="fas fa-lock" style="font-size: 3rem; margin-bottom: 12px;"></i>
                            <h5 style="font-weight: 700; margin-bottom: 10px; color: white;">Premium Member</h5>
                            <p style="font-size: 0.9rem; margin-bottom: 15px;">Create account to view full profile</p>
                            <a href="<?php echo SITE_URL; ?>register.php" class="btn-premium" style="padding: 10px 24px; font-size: 0.9rem; display: inline-block;">
                                <i class="fas fa-user-plus me-2"></i>Sign Up Free
                            </a>
                        </div>
                    </div>
                    <?php endif; ?>
                </div>
                
                <div class="handyman-content">
                    <div class="handyman-header">
                        <h4>Robert Johnson</h4>
                        <span class="handyman-category">Painting</span>
                    </div>
                    
                    <div class="handyman-location">
                        <i class="fas fa-map-marker-alt"></i> Nakuru,Kenya 
                    </div>
                    
                    <div class="handyman-rating">
                        <div class="stars">
                            <i class="fas fa-star"></i>
                            <i class="fas fa-star"></i>
                            <i class="fas fa-star"></i>
                            <i class="fas fa-star"></i>
                            <i class="fas fa-star-half-alt"></i>
                        </div>
                        <span class="rating-value">4.7</span>
                        <span class="review-count">(123 reviews)</span>
                    </div>
                    
                    <div class="handyman-stats">
                        <span><i class="fas fa-briefcase"></i> 8+ yrs</span>
                        <span><i class="fas fa-check-circle"></i> 97%</span>
                        <span><i class="fas fa-tag"></i> Kes 3000/hr</span>
                    </div>
                    
                    <?php if (isLoggedIn()): ?>
                    <a href="#" class="btn-handyman">
                        <i class="fas fa-user me-2"></i>View Full Profile
                    </a>
                    <?php else: ?>
                    <button type="button" class="btn-handyman btn-handyman-locked" data-bs-toggle="modal" data-bs-target="#loginPromptModal">
                        <i class="fas fa-lock me-2"></i>Sign in to Book
                    </button>
                    <?php endif; ?>
                </div>
            </div>
            
            <!-- Handyman 5 - Thomas Anderson -->
            <div class="handyman-card" style="margin-top: 24px;">
                <div class="handyman-image">
                    <img src="https://images.unsplash.com/photo-1621905251189-08b45d6a269e?w=400&h=400&fit=crop" alt="Thomas Anderson">
                    <div class="verified-tag">
                        <i class="fas fa-check-circle"></i> Verified
                    </div>
                    
                    <?php if (!isLoggedIn()): ?>
                    <div class="premium-overlay">
                        <div>
                            <i class="fas fa-lock" style="font-size: 3rem; margin-bottom: 12px;"></i>
                            <h5 style="font-weight: 700; margin-bottom: 10px; color: white;">Premium Member</h5>
                            <p style="font-size: 0.9rem; margin-bottom: 15px;">Create account to view full profile</p>
                            <a href="<?php echo SITE_URL; ?>register.php" class="btn-premium" style="padding: 10px 24px; font-size: 0.9rem; display: inline-block;">
                                <i class="fas fa-user-plus me-2"></i>Sign Up Free
                            </a>
                        </div>
                    </div>
                    <?php endif; ?>
                </div>
                
                <div class="handyman-content">
                    <div class="handyman-header">
                        <h4>Thomas Anderson</h4>
                        <span class="handyman-category">HVAC</span>
                    </div>
                    
                    <div class="handyman-location">
                        <i class="fas fa-map-marker-alt"></i> Eldoret,Kenya
                    </div>
                    
                    <div class="handyman-rating">
                        <div class="stars">
                            <i class="fas fa-star"></i>
                            <i class="fas fa-star"></i>
                            <i class="fas fa-star"></i>
                            <i class="fas fa-star"></i>
                            <i class="fas fa-star-half-alt"></i>
                        </div>
                        <span class="rating-value">4.9</span>
                        <span class="review-count">(456 reviews)</span>
                    </div>
                    
                    <div class="handyman-stats">
                        <span><i class="fas fa-briefcase"></i> 14+ yrs</span>
                        <span><i class="fas fa-check-circle"></i> 99%</span>
                        <span><i class="fas fa-tag"></i> Kes 1200/hr</span>
                    </div>
                    
                    <?php if (isLoggedIn()): ?>
                    <a href="#" class="btn-handyman">
                        <i class="fas fa-user me-2"></i>View Full Profile
                    </a>
                    <?php else: ?>
                    <button type="button" class="btn-handyman btn-handyman-locked" data-bs-toggle="modal" data-bs-target="#loginPromptModal">
                        <i class="fas fa-lock me-2"></i>Sign in to Book
                    </button>
                    <?php endif; ?>
                </div>
            </div>
            
            <!-- Handyman 6 - Kevin Lee -->
            <div class="handyman-card" style="margin-top: 24px;">
                <div class="handyman-image">
                    <img src="https://images.unsplash.com/photo-1583947581924-860bda6a26df?w=400&h=400&fit=crop" alt="Kevin Lee">
                    <div class="verified-tag">
                        <i class="fas fa-check-circle"></i> Verified
                    </div>
                    
                    <?php if (!isLoggedIn()): ?>
                    <div class="premium-overlay">
                        <div>
                            <i class="fas fa-lock" style="font-size: 3rem; margin-bottom: 12px;"></i>
                            <h5 style="font-weight: 700; margin-bottom: 10px; color: white;">Premium Member</h5>
                            <p style="font-size: 0.9rem; margin-bottom: 15px;">Create account to view full profile</p>
                            <a href="<?php echo SITE_URL; ?>register.php" class="btn-premium" style="padding: 10px 24px; font-size: 0.9rem; display: inline-block;">
                                <i class="fas fa-user-plus me-2"></i>Sign Up Free
                            </a>
                        </div>
                    </div>
                    <?php endif; ?>
                </div>
                
                <div class="handyman-content">
                    <div class="handyman-header">
                        <h4>Kevin Lee</h4>
                        <span class="handyman-category">Cleaning</span>
                    </div>
                    
                    <div class="handyman-location">
                        <i class="fas fa-map-marker-alt"></i> Kilifi,Kenya
                    </div>
                    
                    <div class="handyman-rating">
                        <div class="stars">
                            <i class="fas fa-star"></i>
                            <i class="fas fa-star"></i>
                            <i class="fas fa-star"></i>
                            <i class="fas fa-star"></i>
                            <i class="fas fa-star"></i>
                        </div>
                        <span class="rating-value">5.0</span>
                        <span class="review-count">(345 reviews)</span>
                    </div>
                    
                    <div class="handyman-stats">
                        <span><i class="fas fa-briefcase"></i> 6+ yrs</span>
                        <span><i class="fas fa-check-circle"></i> 100%</span>
                        <span><i class="fas fa-tag"></i> Kes 2000/hr</span>
                    </div>
                    
                    <?php if (isLoggedIn()): ?>
                    <a href="#" class="btn-handyman">
                        <i class="fas fa-user me-2"></i>View Full Profile
                    </a>
                    <?php else: ?>
                    <button type="button" class="btn-handyman btn-handyman-locked" data-bs-toggle="modal" data-bs-target="#loginPromptModal">
                        <i class="fas fa-lock me-2"></i>Sign in to Book
                    </button>
                    <?php endif; ?>
                </div>
            </div>
            
            <!-- Handyman 7 - Carlos Rodriguez -->
            <div class="handyman-card" style="margin-top: 24px;">
                <div class="handyman-image">
                    <img src="https://images.unsplash.com/photo-1607472586893-edb57bdc0e39?w=400&h=400&fit=crop" alt="Carlos Rodriguez">
                    <div class="verified-tag">
                        <i class="fas fa-check-circle"></i> Verified
                    </div>
                    
                    <?php if (!isLoggedIn()): ?>
                    <div class="premium-overlay">
                        <div>
                            <i class="fas fa-lock" style="font-size: 3rem; margin-bottom: 12px;"></i>
                            <h5 style="font-weight: 700; margin-bottom: 10px; color: white;">Premium Member</h5>
                            <p style="font-size: 0.9rem; margin-bottom: 15px;">Create account to view full profile</p>
                            <a href="<?php echo SITE_URL; ?>register.php" class="btn-premium" style="padding: 10px 24px; font-size: 0.9rem; display: inline-block;">
                                <i class="fas fa-user-plus me-2"></i>Sign Up Free
                            </a>
                        </div>
                    </div>
                    <?php endif; ?>
                </div>
                
                <div class="handyman-content">
                    <div class="handyman-header">
                        <h4>Carlos Rodriguez</h4>
                        <span class="handyman-category">Appliance</span>
                    </div>
                    
                    <div class="handyman-location">
                        <i class="fas fa-map-marker-alt"></i> Kiambu,Kenya
                    </div>
                    
                    <div class="handyman-rating">
                        <div class="stars">
                            <i class="fas fa-star"></i>
                            <i class="fas fa-star"></i>
                            <i class="fas fa-star"></i>
                            <i class="fas fa-star"></i>
                            <i class="fas fa-star"></i>
                        </div>
                        <span class="rating-value">4.8</span>
                        <span class="review-count">(234 reviews)</span>
                    </div>
                    
                    <div class="handyman-stats">
                        <span><i class="fas fa-briefcase"></i> 10+ yrs</span>
                        <span><i class="fas fa-check-circle"></i> 98%</span>
                        <span><i class="fas fa-tag"></i> 2000/hr</span>
                    </div>
                    
                    <?php if (isLoggedIn()): ?>
                    <a href="#" class="btn-handyman">
                        <i class="fas fa-user me-2"></i>View Full Profile
                    </a>
                    <?php else: ?>
                    <button type="button" class="btn-handyman btn-handyman-locked" data-bs-toggle="modal" data-bs-target="#loginPromptModal">
                        <i class="fas fa-lock me-2"></i>Sign in to Book
                    </button>
                    <?php endif; ?>
                </div>
            </div>
            
            <!-- Handyman 8 - Andrew Smith -->
            <div class="handyman-card" style="margin-top: 24px;">
                <div class="handyman-image">
                    <img src="https://images.unsplash.com/photo-1581622558663-b2e33377dfb2?w=400&h=400&fit=crop" alt="Andrew Smith">
                    <div class="verified-tag">
                        <i class="fas fa-check-circle"></i> Verified
                    </div>
                    
                    <?php if (!isLoggedIn()): ?>
                    <div class="premium-overlay">
                        <div>
                            <i class="fas fa-lock" style="font-size: 3rem; margin-bottom: 12px;"></i>
                            <h5 style="font-weight: 700; margin-bottom: 10px; color: white;">Premium Member</h5>
                            <p style="font-size: 0.9rem; margin-bottom: 15px;">Create account to view full profile</p>
                            <a href="<?php echo SITE_URL; ?>register.php" class="btn-premium" style="padding: 10px 24px; font-size: 0.9rem; display: inline-block;">
                                <i class="fas fa-user-plus me-2"></i>Sign Up Free
                            </a>
                        </div>
                    </div>
                    <?php endif; ?>
                </div>
                
                <div class="handyman-content">
                    <div class="handyman-header">
                        <h4>Andrew Smith</h4>
                        <span class="handyman-category">Flooring</span>
                    </div>
                    
                    <div class="handyman-location">
                        <i class="fas fa-map-marker-alt"></i> Ruiru,Kenya
                    </div>
                    
                    <div class="handyman-rating">
                        <div class="stars">
                            <i class="fas fa-star"></i>
                            <i class="fas fa-star"></i>
                            <i class="fas fa-star"></i>
                            <i class="fas fa-star"></i>
                            <i class="fas fa-star"></i>
                        </div>
                        <span class="rating-value">4.9</span>
                        <span class="review-count">(678 reviews)</span>
                    </div>
                    
                    <div class="handyman-stats">
                        <span><i class="fas fa-briefcase"></i> 16+ yrs</span>
                        <span><i class="fas fa-check-circle"></i> 99%</span>
                        <span><i class="fas fa-tag"></i> Kes 4000/hr</span>
                    </div>
                    
                    <?php if (isLoggedIn()): ?>
                    <a href="#" class="btn-handyman">
                        <i class="fas fa-user me-2"></i>View Full Profile
                    </a>
                    <?php else: ?>
                    <button type="button" class="btn-handyman btn-handyman-locked" data-bs-toggle="modal" data-bs-target="#loginPromptModal">
                        <i class="fas fa-lock me-2"></i>Sign in to Book
                    </button>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        
        <?php if (!isLoggedIn()): ?>
        <div style="text-align: center; margin-top: 60px;">
            <p style="color: #6c757d; margin-bottom: 16px; font-size: 1.1rem;">
                👆 Hover over any handyman card to see what you're missing
            </p>
            <a href="<?php echo SITE_URL; ?>register.php" class="btn-premium" style="display: inline-block;">
                <i class="fas fa-user-plus me-2"></i> Create Free Account to View Full Profiles
            </a>
            <p style="margin-top: 16px; color: #6c757d; font-size: 0.9rem;">
                <i class="fas fa-check-circle me-1" style="color: #28a745;"></i> No credit card required 
                <i class="fas fa-check-circle me-1 ms-3" style="color: #28a745;"></i> Free to browse 
                <i class="fas fa-check-circle me-1 ms-3" style="color: #28a745;"></i> Cancel anytime
            </p>
        </div>
        <?php endif; ?>
    </div>
</section>

<!-- ============================================
     SERVICES GALLERY - BUSINESS CLASS
     ============================================ -->
<section id="services" style="padding: 80px 0; background: #f8f9fa;">
    <div class="container">
        <div class="section-header">
            <div class="section-badge">
                <i class="fas fa-tools"></i>PROFESSIONAL SERVICES
            </div>
            <h2>Our Professional Services</h2>
            <p>Quality solutions for all your home needs from verified experts</p>
        </div>
        
        <div style="display: flex; flex-wrap: wrap; gap: 24px;">
            <!-- Plumbing Service -->
            <div class="service-card">
                <img src="https://images.unsplash.com/photo-1607472586893-edb57bdc0e39?ixlib=rb-4.0.3&auto=format&fit=crop&w=800&q=80" alt="Plumbing Service">
                <div class="service-content">
                    <div class="service-header">
                        <div class="service-icon">
                            <i class="fas fa-faucet"></i>
                        </div>
                        <h5>Plumbing</h5>
                    </div>
                    <p class="service-description">Expert plumbing solutions for leaks, installations, and repairs by certified professionals with years of experience.</p>
                    <div class="service-footer">
                        <span class="service-count">124 available</span>
                        <?php if (isLoggedIn()): ?>
                        <a href="#" class="btn-service">Find Plumbers</a>
                        <?php else: ?>
                        <button type="button" class="btn-service" data-bs-toggle="modal" data-bs-target="#loginPromptModal">
                            <i class="fas fa-lock me-1"></i>View Plumbers
                        </button>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            
            <!-- Electrical Service -->
            <div class="service-card">
                <img src="https://images.unsplash.com/photo-1621905252507-b35492cc74b4?ixlib=rb-4.0.3&auto=format&fit=crop&w=800&q=80" alt="Electrical Service">
                <div class="service-content">
                    <div class="service-header">
                        <div class="service-icon">
                            <i class="fas fa-bolt"></i>
                        </div>
                        <h5>Electrical</h5>
                    </div>
                    <p class="service-description">Safe electrical work including wiring, fixture installation, and repairs by licensed electricians. All work guaranteed.</p>
                    <div class="service-footer">
                        <span class="service-count">98 available</span>
                        <?php if (isLoggedIn()): ?>
                        <a href="#" class="btn-service">Find Electricians</a>
                        <?php else: ?>
                        <button type="button" class="btn-service" data-bs-toggle="modal" data-bs-target="#loginPromptModal">
                            <i class="fas fa-lock me-1"></i>View Electricians
                        </button>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            
            <!-- Carpentry Service -->
            <div class="service-card">
                <img src="https://images.unsplash.com/photo-1589939705384-5185137a7f0f?ixlib=rb-4.0.3&auto=format&fit=crop&w=800&q=80" alt="Carpentry Service">
                <div class="service-content">
                    <div class="service-header">
                        <div class="service-icon">
                            <i class="fas fa-hammer"></i>
                        </div>
                        <h5>Carpentry</h5>
                    </div>
                    <p class="service-description">Custom furniture, cabinet making, and woodwork by skilled carpenters. Custom designs and repairs.</p>
                    <div class="service-footer">
                        <span class="service-count">87 available</span>
                        <?php if (isLoggedIn()): ?>
                        <a href="#" class="btn-service">Find Carpenters</a>
                        <?php else: ?>
                        <button type="button" class="btn-service" data-bs-toggle="modal" data-bs-target="#loginPromptModal">
                            <i class="fas fa-lock me-1"></i>View Carpenters
                        </button>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            
            <!-- Painting Service -->
            <div class="service-card" style="margin-top: 24px;">
                <img src="https://images.unsplash.com/photo-1562564055-71e051d33c19?ixlib=rb-4.0.3&auto=format&fit=crop&w=800&q=80" alt="Painting Service">
                <div class="service-content">
                    <div class="service-header">
                        <div class="service-icon">
                            <i class="fas fa-paint-roller"></i>
                        </div>
                        <h5>Painting</h5>
                    </div>
                    <p class="service-description">Interior and exterior painting with premium materials and professional finish. Free color consultation.</p>
                    <div class="service-footer">
                        <span class="service-count">76 available</span>
                        <?php if (isLoggedIn()): ?>
                        <a href="#" class="btn-service">Find Painters</a>
                        <?php else: ?>
                        <button type="button" class="btn-service" data-bs-toggle="modal" data-bs-target="#loginPromptModal">
                            <i class="fas fa-lock me-1"></i>View Painters
                        </button>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            
            <!-- Cleaning Service -->
            <div class="service-card" style="margin-top: 24px;">
                <img src="https://images.unsplash.com/photo-1583947581924-860bda6a26df?ixlib=rb-4.0.3&auto=format&fit=crop&w=800&q=80" alt="Cleaning Service">
                <div class="service-content">
                    <div class="service-header">
                        <div class="service-icon">
                            <i class="fas fa-broom"></i>
                        </div>
                        <h5>Cleaning</h5>
                    </div>
                    <p class="service-description">Deep cleaning, maintenance, and specialized cleaning services for homes and offices. Eco-friendly products.</p>
                    <div class="service-footer">
                        <span class="service-count">112 available</span>
                        <?php if (isLoggedIn()): ?>
                        <a href="#" class="btn-service">Find Cleaners</a>
                        <?php else: ?>
                        <button type="button" class="btn-service" data-bs-toggle="modal" data-bs-target="#loginPromptModal">
                            <i class="fas fa-lock me-1"></i>View Cleaners
                        </button>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            
            <!-- HVAC Service -->
            <div class="service-card" style="margin-top: 24px;">
                <img src="https://images.unsplash.com/photo-1621905251189-08b45d6a269e?ixlib=rb-4.0.3&auto=format&fit=crop&w=800&q=80" alt="HVAC Service">
                <div class="service-content">
                    <div class="service-header">
                        <div class="service-icon">
                            <i class="fas fa-wind"></i>
                        </div>
                        <h5>HVAC</h5>
                    </div>
                    <p class="service-description">Heating, ventilation, and air conditioning installation, repair, and maintenance. 24/7 emergency service.</p>
                    <div class="service-footer">
                        <span class="service-count">65 available</span>
                        <?php if (isLoggedIn()): ?>
                        <a href="#" class="btn-service">Find HVAC Techs</a>
                        <?php else: ?>
                        <button type="button" class="btn-service" data-bs-toggle="modal" data-bs-target="#loginPromptModal">
                            <i class="fas fa-lock me-1"></i>View HVAC Techs
                        </button>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
        
        <div style="text-align: center; margin-top: 48px;">
            <a href="#" class="btn-service" style="display: inline-block; padding: 16px 48px; font-size: 1.1rem;">
                View All Services <i class="fas fa-arrow-right ms-2"></i>
            </a>
        </div>
    </div>
</section>

<!-- ============================================
     HOW IT WORKS - BUSINESS CLASS
     ============================================ -->
<section id="how-it-works" style="padding: 80px 0; background: white;">
    <div class="container">
        <div class="section-header">
            <div class="section-badge" style="background: #e6f3f5; color: #00a6b2;">
                <i class="fas fa-magic"></i>SIMPLE PROCESS
            </div>
            <h2>How It Works</h2>
            <p>Get your home projects done in three easy steps</p>
        </div>
        
        <div style="display: flex; flex-wrap: wrap; gap: 24px;">
            <div class="step-card">
                <div class="step-number">1</div>
                <h4>Create Free Account</h4>
                <p>Sign up as a homeowner in less than 2 minutes. It's completely free and no credit card required.</p>
                <?php if (!isLoggedIn()): ?>
                <a href="<?php echo SITE_URL; ?>register.php" class="step-link">
                    Create Account <i class="fas fa-arrow-right ms-1"></i>
                </a>
                <?php endif; ?>
            </div>
            
            <div class="step-card">
                <div class="step-number">2</div>
                <h4>Find & Compare</h4>
                <p>Browse verified handymen, read authentic reviews from homeowners, and compare prices instantly.</p>
                <?php if (!isLoggedIn()): ?>
                <a href="#featured-handymen" class="smooth-scroll step-link">
                    Browse Pros <i class="fas fa-arrow-right ms-1"></i>
                </a>
                <?php endif; ?>
            </div>
            
            <div class="step-card">
                <div class="step-number">3</div>
                <h4>Book & Relax</h4>
                <p>Book your preferred handyman, get the job done by professionals, and enjoy your beautiful home.</p>
                <?php if (!isLoggedIn()): ?>
                <a href="<?php echo SITE_URL; ?>register.php" class="step-link">
                    Get Started <i class="fas fa-arrow-right ms-1"></i>
                </a>
                <?php endif; ?>
            </div>
        </div>
    </div>
</section>

<!-- ============================================
     TESTIMONIALS - BUSINESS CLASS
     ============================================ -->
<section id="testimonials" style="padding: 80px 0; background: #f8f9fa;">
    <div class="container">
        <div class="section-header">
            <div class="section-badge" style="background: #fff3e0; color: #ff9800;">
                <i class="fas fa-star"></i>TRUSTED BY THOUSANDS
            </div>
            <h2>What Our Customers Say</h2>
            <p>Join 10,000+ happy homeowners who found their perfect handyman</p>
        </div>
        
        <div style="display: flex; flex-wrap: wrap; gap: 24px;">
            <!-- Testimonial 1 -->
            <div class="testimonial-card">
                <div class="testimonial-header">
                    <img src="https://randomuser.me/api/portraits/women/45.jpg" alt="Sarah Johnson" class="testimonial-avatar">
                    <div class="testimonial-author">
                        <h5>Sarah Johnson</h5>
                        <p>Nakuru, Kenya.</p>
                    </div>
                </div>
                <div class="testimonial-rating">
                    <i class="fas fa-star"></i>
                    <i class="fas fa-star"></i>
                    <i class="fas fa-star"></i>
                    <i class="fas fa-star"></i>
                    <i class="fas fa-star"></i>
                </div>
                <p class="testimonial-text">"Found an amazing plumber within minutes! The verification process gave me peace of mind. Professional service at reasonable rates. Will definitely use again!"</p>
            </div>
            
            <!-- Testimonial 2 -->
            <div class="testimonial-card">
                <div class="testimonial-header">
                    <img src="https://randomuser.me/api/portraits/men/32.jpg" alt="Mike Rodriguez" class="testimonial-avatar">
                    <div class="testimonial-author">
                        <h5>Mike Rodriguez</h5>
                        <p>Professional Handyman</p>
                    </div>
                </div>
                <div class="testimonial-rating">
                    <i class="fas fa-star"></i>
                    <i class="fas fa-star"></i>
                    <i class="fas fa-star"></i>
                    <i class="fas fa-star"></i>
                    <i class="fas fa-star"></i>
                </div>
                <p class="testimonial-text">"This platform has transformed my business. Consistent quality jobs, fair pricing, and excellent support. Highly recommend to fellow professionals!"</p>
            </div>
            
            <!-- Testimonial 3 -->
            <div class="testimonial-card">
                <div class="testimonial-header">
                    <img src="https://randomuser.me/api/portraits/women/67.jpg" alt="Lisa Chen" class="testimonial-avatar">
                    <div class="testimonial-author">
                        <h5>Lisa Chen</h5>
                        <p>Mombasa,Kenya</p>
                    </div>
                </div>
                <div class="testimonial-rating">
                    <i class="fas fa-star"></i>
                    <i class="fas fa-star"></i>
                    <i class="fas fa-star"></i>
                    <i class="fas fa-star"></i>
                    <i class="fas fa-star"></i>
                </div>
                <p class="testimonial-text">"From electrical work to painting, every professional has been exceptional. The rating system helps choose the best for each job. Highly recommended!"</p>
            </div>
        </div>
    </div>
</section>

<!-- ============================================
     PREMIUM CTA SECTION - BUSINESS CLASS
     ============================================ -->
<section style="padding: 80px 0;">
    <div class="container">
        <div class="cta-section">
            <!-- Animated background pattern -->
            <div style="position: absolute; top: -50%; right: -50%; width: 200%; height: 200%; background: radial-gradient(circle, rgba(255,255,255,0.05) 0%, transparent 70%); animation: rotate 30s linear infinite;"></div>
            
            <div style="position: relative; z-index: 2;">
                <div style="display: flex; flex-wrap: wrap; align-items: center;">
                    <div style="flex: 1 1 60%; color: white;">
                        <span class="cta-badge">
                            <i class="fas fa-crown"></i>LIMITED TIME OFFER
                        </span>
                        <h2 class="cta-title">Ready to Get Started?</h2>
                        <p class="cta-text">
                            Join thousands of satisfied homeowners. Create your free account today and find your perfect handyman!
                        </p>
                    </div>
                    <div style="flex: 1 1 40%; text-align: right;">
                        <?php if (!isLoggedIn()): ?>
                        <a href="<?php echo SITE_URL; ?>register.php" class="cta-button">
                            <i class="fas fa-user-plus"></i>
                            Sign Up Free
                            <i class="fas fa-arrow-right"></i>
                        </a>
                        <p class="cta-note">
                            <i class="fas fa-check-circle"></i> No credit card required
                        </p>
                        <?php else: ?>
                        <a href="<?php echo BASE_URL; ?>dashboard/<?php echo $_SESSION['user_type'] ?? 'homeowner'; ?>/dashboard.php" class="cta-button">
                            <i class="fas fa-tachometer-alt"></i>
                            Go to Dashboard
                            <i class="fas fa-arrow-right"></i>
                        </a>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- ============================================
     WHY CHOOSE US - BUSINESS CLASS
     ============================================ -->
<section style="padding: 80px 0; background: white;">
    <div class="container">
        <div style="display: flex; flex-wrap: wrap; gap: 24px;">
            <div class="feature-card">
                <div class="feature-icon">
                    <i class="fas fa-user-shield"></i>
                </div>
                <h6>Verified Professionals</h6>
                <p>All handymen undergo thorough background checks and identity verification.</p>
            </div>
            
            <div class="feature-card">
                <div class="feature-icon">
                    <i class="fas fa-money-bill-wave"></i>
                </div>
                <h6>Fair Pricing</h6>
                <p>Transparent quotes with no hidden charges. Pay only for the work done.</p>
            </div>
            
            <div class="feature-card">
                <div class="feature-icon">
                    <i class="fas fa-clock"></i>
                </div>
                <h6>Quick Response</h6>
                <p>Get connected with professionals in minutes, not days.</p>
            </div>
            
            <div class="feature-card">
                <div class="feature-icon">
                    <i class="fas fa-headset"></i>
                </div>
                <h6>24/7 Support</h6>
                <p>Dedicated customer support team always available to help you.</p>
            </div>
        </div>
    </div>
</section>

<!-- ============================================
     LOGIN PROMPT MODAL - BUSINESS CLASS
     ============================================ -->
<div class="modal fade premium-modal" id="loginPromptModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="premium-modal-header">
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close" style="position: absolute; top: 20px; right: 20px;"></button>
                <div class="premium-modal-icon">
                    <i class="fas fa-lock"></i>
                </div>
                <h4 style="font-weight: 700; color: white; font-size: 1.5rem;">Premium Member Only</h4>
                <p style="opacity: 0.9;">Unlock full access to our verified professionals</p>
            </div>
            <div class="premium-modal-body">
                <div class="premium-modal-feature">
                    <i class="fas fa-shield-alt"></i>
                    <div>
                        <p>1,000+ Verified Professionals</p>
                        <small>All handymen are background-checked and fully verified</small>
                    </div>
                </div>
                
                <p style="font-size: 1.2rem; color: #0a2540; margin-bottom: 25px; font-weight: 500;">
                    Create a free account to view full profiles, read all reviews, and book services instantly.
                </p>
                
                <div style="display: flex; flex-direction: column; gap: 12px;">
                    <a href="<?php echo SITE_URL; ?>register.php" class="btn-premium" style="text-align: center; padding: 16px 0;">
                        <i class="fas fa-user-plus me-2"></i>Create Free Account
                    </a>
                    <a href="<?php echo SITE_URL; ?>login.php" class="btn-service" style="text-align: center; padding: 16px 0; border-color: #dee2e6;">
                        Already have an account? Sign In
                    </a>
                </div>
                
                <div style="text-align: center; margin-top: 25px;">
                    <p style="color: #6c757d; font-size: 0.85rem;">
                        <i class="fas fa-check-circle me-1" style="color: #28a745;"></i> No credit card required 
                        <span style="margin: 0 8px;">•</span>
                        <i class="fas fa-check-circle me-1" style="color: #28a745;"></i> Free to browse
                    </p>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- ============================================
     ENHANCED ANIMATIONS AND SMOOTH NAVIGATION
     ============================================ -->
<style>
/* Animation Keyframes (keeping your original animations) */
@keyframes fadeInUp {
    from {
        opacity: 0;
        transform: translateY(30px);
    }
    to {
        opacity: 1;
        transform: translateY(0);
    }
}

@keyframes fadeInRight {
    from {
        opacity: 0;
        transform: translateX(30px);
    }
    to {
        opacity: 1;
        transform: translateX(0);
    }
}

@keyframes slideInLeft {
    from {
        opacity: 0;
        transform: translateX(-30px);
    }
    to {
        opacity: 1;
        transform: translateX(0);
    }
}

@keyframes pulse {
    0% {
        transform: scale(1);
        box-shadow: 0 15px 30px rgba(0,166,178,0.3);
    }
    50% {
        transform: scale(1.05);
        box-shadow: 0 20px 40px rgba(0,166,178,0.4);
    }
    100% {
        transform: scale(1);
        box-shadow: 0 15px 30px rgba(0,166,178,0.3);
    }
}

@keyframes float {
    0% { transform: translateY(0px); }
    50% { transform: translateY(-10px); }
    100% { transform: translateY(0px); }
}

@keyframes rotate {
    from { transform: rotate(0deg); }
    to { transform: rotate(360deg); }
}

/* Business class typography */
body {
    font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Oxygen, Ubuntu, Cantarell, 'Open Sans', 'Helvetica Neue', sans-serif;
    letter-spacing: -0.01em;
}

h1, h2, h3, h4, h5, h6 {
    letter-spacing: -0.02em;
}

/* Smooth transitions */
.btn, a, button, .handyman-card, .service-card, .testimonial-card {
    transition: all 0.3s cubic-bezier(0.23, 1, 0.32, 1);
}

/* Smooth navigation for anchor links */
html {
    scroll-behavior: smooth;
    scroll-padding-top: 30px;
}

/* Responsive adjustments */
@media (max-width: 768px) {
    h1 {
        font-size: 2.5rem !important;
    }
    
    .image-caption-premium {
        padding: 20px !important;
    }
    
    .image-caption-premium h5 {
        font-size: 1.1rem !important;
    }
    
    .cta-section {
        padding: 40px 24px !important;
    }
    
    .cta-title {
        font-size: 2rem !important;
    }
    
    .cta-text {
        font-size: 1.1rem !important;
    }
}
</style>

<!-- Smooth Navigation Script -->
<script>
document.addEventListener('DOMContentLoaded', function() {
    // Smooth scrolling for anchor links
    const smoothScrollLinks = document.querySelectorAll('a.smooth-scroll, a[href^="#"]:not([href="#"])');
    
    smoothScrollLinks.forEach(link => {
        link.addEventListener('click', function(e) {
            const href = this.getAttribute('href');
            
            if (href.startsWith('#')) {
                e.preventDefault();
                
                const targetElement = document.querySelector(href);
                
                if (targetElement) {
                    window.scrollTo({
                        top: targetElement.offsetTop - 30,
                        behavior: 'smooth'
                    });
                }
            }
        });
    });
    
    // Add smooth-scroll class to navigation links
    document.querySelectorAll('.navbar a, nav a, .nav-link').forEach(link => {
        if (link.getAttribute('href') && link.getAttribute('href').startsWith('#')) {
            link.classList.add('smooth-scroll');
        }
    });
    
    // Animate stats numbers on scroll
    const statNumbers = document.querySelectorAll('.stat-number');
    
    function animateNumbers() {
        statNumbers.forEach(stat => {
            const statText = stat.innerText;
            if (statText.includes('+') || statText.includes('%')) {
                const number = parseInt(statText.replace(/[^0-9]/g, ''));
                let current = 0;
                const increment = Math.ceil(number / 50);
                const timer = setInterval(() => {
                    current += increment;
                    if (current >= number) {
                        stat.innerText = statText;
                        clearInterval(timer);
                    } else {
                        if (statText.includes('%')) {
                            stat.innerText = current + '%';
                        } else {
                            stat.innerText = current + '+';
                        }
                    }
                }, 20);
            }
        });
    }
    
    // Trigger animation when stats section is visible
    const statsSection = document.querySelector('section[style*="background: #f8f9fa;"]');
    if (statsSection) {
        const observer = new IntersectionObserver((entries) => {
            entries.forEach(entry => {
                if (entry.isIntersecting) {
                    animateNumbers();
                    observer.unobserve(entry.target);
                }
            });
        }, { threshold: 0.5 });
        
        observer.observe(statsSection);
    }
});
</script>

<!-- Google Fonts Inter -->
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">

<?php
// Include footer
require_once '../includes/components/footer.php';

ob_end_flush();
?>