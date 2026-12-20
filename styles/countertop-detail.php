<?php
session_start();
require_once __DIR__ . '/includes/countertops-loader.php';
require_once __DIR__ . '/admin/db.php';

// Get product from URL parameter
$productSlug = $_GET['product'] ?? '';
if (empty($productSlug)) {
    header('Location: countertops-gallery.php');
    exit;
}

$product = getCountertopBySlug($productSlug);
if (!$product) {
    header('Location: countertops-gallery.php');
    exit;
}

// Get related images and specs
$db = new CountertopsDB();
$images = $db->getImages($product['id']);
$specifications = $db->getSpecifications($product['id']);

// Check for verification token in URL
$verifyToken = $_GET['verify_token'] ?? null;
$tradeVerified = false;
$verifiedLeadData = null;

if ($verifyToken) {
    try {
        $leadData = $db->getLeadByVerificationToken($verifyToken);

        if ($leadData && isset($leadData['lead'])) {
            $tradeVerified = true;
            $verifiedLeadData = $leadData['lead'];

            // Mark token as used (optional - uncomment if you want to limit single-use)
            // $db->markTokenAsUsed($leadData['token_id']);

            // Store trade user verification in session
            $_SESSION['trade_verified'] = true;
            $_SESSION['verified_lead_id'] = $leadData['lead']['id'] ?? null;
        }
    } catch (Exception $e) {
        error_log('Token validation error: ' . $e->getMessage());
    }
}

// Also check if trade verification is stored in session (persists across page refreshes during session)
if (isset($_SESSION['trade_verified']) && $_SESSION['trade_verified']) {
    $tradeVerified = true;
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dardini Designs - <?php echo esc($product['name']); ?></title>
    <link rel="stylesheet" href="styles/main.css">
    <link rel="stylesheet" href="styles/userinfo-modal.css">
    <link rel="icon" type="image/svg+xml" href="ddFavicon.svg">
    <script src="scripts/userinfo-modal.js"></script>
    <style>
        /* Product Detail Styles */
        .detail-section {
            padding: 100px 0 60px;
            background: #f2f0eb;
            min-height: 100vh;
        }

        .container {
            max-width: 1400px;
            margin: 0 auto;
            padding: 0 20px;
        }

        /* Breadcrumb */
        .breadcrumb {
            display: flex;
            gap: 10px;
            align-items: center;
            margin-bottom: 40px;
            font-size: 0.9rem;
            color: #666;
        }

        .breadcrumb a {
            color: #b3a08e;
            text-decoration: none;
            transition: color 0.3s ease;
        }

        .breadcrumb a:hover {
            color: #2d2926;
        }

        .breadcrumb span {
            color: #999;
        }

        /* Product Layout */
        .product-layout {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 60px;
            margin-bottom: 80px;
        }

        /* Image Gallery */
        .product-gallery {
            position: sticky;
            top: 100px;
            height: fit-content;
        }

        .main-image-container {
            width: 100%;
            height: 600px;
            border-radius: 12px;
            overflow: hidden;
            box-shadow: 0 8px 32px rgba(0, 0, 0, 0.1);
            margin-bottom: 20px;
            background: white;
            position: relative;
        }

        .main-image {
            width: 100%;
            height: 100%;
            object-fit: cover;
            cursor: pointer;
        }

        /* Image Navigation Arrows */
        .image-nav-arrow {
            position: absolute;
            top: 50%;
            transform: translateY(-50%);
            background: rgba(179, 160, 142, 0.9);
            color: white;
            border: none;
            width: 50px;
            height: 50px;
            border-radius: 50%;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.5rem;
            transition: all 0.3s ease;
            z-index: 10;
        }

        .image-nav-arrow:hover {
            background: rgba(179, 160, 142, 1);
            transform: translateY(-50%) scale(1.1);
        }

        .image-nav-arrow.left {
            left: 15px;
        }

        .image-nav-arrow.right {
            right: 15px;
        }

        /* Full Screen Modal */
        .fullscreen-modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.95);
            z-index: 9999;
            opacity: 0;
            transition: opacity 0.3s ease;
        }

        .fullscreen-modal.active {
            display: flex;
            opacity: 1;
        }

        .modal-content-wrapper {
            width: 100%;
            height: 100%;
            display: flex;
            align-items: center;
            justify-content: center;
            position: relative;
        }

        .modal-image {
            max-width: 90%;
            max-height: 90%;
            object-fit: contain;
            border-radius: 8px;
        }

        .modal-close {
            position: absolute;
            top: 30px;
            right: 30px;
            background: rgba(179, 160, 142, 0.9);
            color: white;
            border: none;
            width: 50px;
            height: 50px;
            border-radius: 50%;
            cursor: pointer;
            font-size: 1.8rem;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: all 0.3s ease;
            z-index: 10000;
        }

        .modal-close:hover {
            background: rgba(179, 160, 142, 1);
            transform: scale(1.1);
        }

        .modal-nav-arrow {
            position: absolute;
            top: 50%;
            transform: translateY(-50%);
            background: rgba(179, 160, 142, 0.9);
            color: white;
            border: none;
            width: 60px;
            height: 60px;
            border-radius: 50%;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 2rem;
            transition: all 0.3s ease;
            z-index: 10000;
        }

        .modal-nav-arrow:hover {
            background: rgba(179, 160, 142, 1);
            transform: translateY(-50%) scale(1.1);
        }

        .modal-nav-arrow.left {
            left: 30px;
        }

        .modal-nav-arrow.right {
            right: 30px;
        }

        .thumbnail-gallery {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 15px;
        }

        .thumbnail {
            position: relative;
            width: 100%;
            height: 120px;
            border-radius: 8px;
            overflow: hidden;
            cursor: pointer;
            border: 3px solid transparent;
            transition: all 0.3s ease;
        }

        .thumbnail:hover,
        .thumbnail.active {
            border-color: #b3a08e;
            transform: translateY(-3px);
            box-shadow: 0 4px 15px rgba(179, 160, 142, 0.3);
        }

        .thumbnail img,
        .thumbnail video {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        /* Product Info */
        .product-details {
            padding: 20px 0;
        }

        .product-badge-container {
            display: flex;
            gap: 10px;
            margin-bottom: 20px;
        }

        .badge {
            display: inline-block;
            padding: 8px 18px;
            background: linear-gradient(135deg, #b3a08e, #a58877);
            color: white;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 600;
            letter-spacing: 0.5px;
            text-transform: uppercase;
        }

        .product-category-label {
            font-size: 0.9rem;
            color: #b3a08e;
            text-transform: uppercase;
            letter-spacing: 1.5px;
            margin-bottom: 15px;
            font-weight: 600;
        }

        .product-name {
            font-size: 3rem;
            font-weight: 700;
            color: #222;
            margin-bottom: 20px;
            letter-spacing: 0.5px;
            line-height: 1.2;
        }

        .product-price-section {
            display: none;
            margin: 30px 0;
            padding: 25px;
            background: white;
            border-radius: 12px;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.05);
        }

        .price {
            font-size: 2.5rem;
            font-weight: 700;
            color: #b3a08e;
            margin-bottom: 10px;
        }

        .price-note {
            font-size: 0.9rem;
            color: #666;
            font-style: italic;
        }

        .promo-banner {
            background: linear-gradient(135deg, #b3a08e, #a58877);
            color: white;
            padding: 15px 20px;
            border-radius: 8px;
            margin: 20px 0;
            font-size: 1rem;
            font-weight: 600;
            text-align: center;
        }

        .product-description {
            font-size: 1.1rem;
            color: #2d2926;
            line-height: 1.8;
            margin: 30px 0;
        }

        /* Specifications Table */
        .specifications {
            margin: 40px 0;
        }

        .specifications h3 {
            font-size: 1.5rem;
            font-weight: 600;
            color: #222;
            margin-bottom: 20px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .spec-table {
            background: white;
            border-radius: 12px;
            overflow: hidden;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.05);
        }

        .spec-row {
            display: grid;
            grid-template-columns: 1fr 2fr;
            padding: 20px 25px;
            border-bottom: 1px solid #e5e5e5;
        }

        .spec-row:last-child {
            border-bottom: none;
        }

        .spec-row:nth-child(even) {
            background: #f9f9f9;
        }

        .spec-label {
            font-weight: 600;
            color: #2d2926;
            font-size: 1rem;
        }

        .spec-value {
            color: #666;
            font-size: 1rem;
        }

        /* CTA Buttons */
        .cta-buttons {
            display: flex;
            gap: 20px;
            margin: 40px 0;
        }

        .cta-btn {
            flex: 1;
            padding: 18px 40px;
            border-radius: 50px;
            font-size: 1.1rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 1px;
            cursor: pointer;
            transition: all 0.3s ease;
            text-decoration: none;
            text-align: center;
            border: none;
        }

        .cta-btn.primary {
            background: linear-gradient(135deg, #b3a08e, #a58877);
            color: white;
            box-shadow: 0 6px 20px rgba(179, 160, 142, 0.3);
        }

        .cta-btn.primary:hover {
            transform: translateY(-3px);
            box-shadow: 0 10px 30px rgba(179, 160, 142, 0.4);
            background: linear-gradient(135deg, #a58877, #b3a08e);
        }

        .cta-btn.secondary {
            background: white;
            color: #b3a08e;
            border: 2px solid #b3a08e;
        }

        .cta-btn.secondary:hover {
            background: #b3a08e;
            color: white;
        }

        /* Contact Info Box */
        .contact-box {
            background: #1a1a1a;
            color: white;
            padding: 40px;
            border-radius: 12px;
            margin: 40px 0;
            text-align: center;
        }

        .contact-box h3 {
            font-size: 1.8rem;
            color: #b3a08e;
            margin-bottom: 20px;
            font-weight: 300;
        }

        .contact-info {
            margin-bottom: 15px;
        }

        .contact-info h4 {
            font-size: 1.2rem;
            color: #b3a08e;
            margin-bottom: 8px;
            font-weight: 300;
        }

        .contact-info p {
            font-size: 1.1rem;
            color: #f2f0eb;
            margin: 5px 0;
        }

        .contact-info a {
            color: #b3a08e;
            text-decoration: none;
            transition: all 0.3s ease;
        }

        .contact-info a:hover {
            color: #f2f0eb;
            text-shadow: 0 0 8px rgba(212, 175, 55, 0.5);
        }

        /* Responsive Design */
        @media (max-width: 968px) {
            .product-layout {
                grid-template-columns: 1fr;
                gap: 40px;
            }

            .product-gallery {
                position: relative;
                top: 0;
            }

            .main-image-container {
                height: 400px;
            }

            .thumbnail-gallery {
                grid-template-columns: repeat(4, 1fr);
            }

            .product-name {
                font-size: 2.2rem;
            }

            .price {
                font-size: 2rem;
            }
        }

        @media (max-width: 480px) {
            .detail-section {
                padding: 80px 0 40px;
            }

            .product-name {
                font-size: 1.8rem;
            }

            .main-image-container {
                height: 300px;
            }

            .thumbnail {
                height: 80px;
            }

            .cta-buttons {
                flex-direction: column;
            }

            .spec-row {
                grid-template-columns: 1fr;
                gap: 10px;
            }

            .image-nav-arrow {
                width: 40px;
                height: 40px;
                font-size: 1.2rem;
            }

            .image-nav-arrow.left {
                left: 10px;
            }

            .image-nav-arrow.right {
                right: 10px;
            }

            .modal-close {
                top: 15px;
                right: 15px;
                width: 40px;
                height: 40px;
                font-size: 1.5rem;
            }

            .modal-nav-arrow {
                width: 45px;
                height: 45px;
                font-size: 1.5rem;
            }

            .modal-nav-arrow.left {
                left: 10px;
            }

            .modal-nav-arrow.right {
                right: 10px;
            }

            .modal-image {
                max-width: 95%;
                max-height: 80%;
            }
        }
    </style>
    <style>
        /* ===== RESPONSIVE NAVBAR CSS ===== */
        /* Add this CSS to all your pages */

        /* CSS Variables - REQUIRED */
        :root {
            --color-cream: #f2f0eb;
            --color-dark: #1a1a1a;
            --color-brown: #2d2926;
            --color-accent: #b3a08e;
            --color-gold: #D4AF37;
            --color-light-accent: #a58877;
            --color-text: #2d2926;
            --color-border: #b0a198;

            --font-primary: 'Athena Light', sans-serif;
            --font-script: 'Playfair Display', serif;
            --font-amsterdam: 'Amsterdam 400', sans-serif;

            --transition: all 0.3s ease;
        }

        /* ===== DESKTOP/LAPTOP NAVIGATION STYLES ===== */

        /* Main navbar container - cream background for all screen sizes */
        .desk_navbar {
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            z-index: 1000;
            background-color: var(--color-cream);
            padding: 15px 0;
            border-bottom: 1px solid var(--color-border);
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.05);
        }

        .desk_nav_container {
            max-width: 1200px;
            margin: 0 auto;
            padding: 0 20px;
            display: flex;
            align-items: center;
            justify-content: space-between;
        }

        /* Desktop logo section - left aligned */
        .desk_nav_left {
            display: flex;
            align-items: center;
        }

        .desk_brand_name {
            font-family: var(--font-amsterdam);
            font-size: 32px;
            color: var(--color-dark);
            text-decoration: none;
            letter-spacing: 0.05em;
            position: relative;
            overflow: hidden;
            transition: var(--transition);
            text-transform: none !important;
            line-height: 2 !important;
        }

        /* Gold animate effect on hover for desktop logo */
        .desk_brand_name::before {
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, transparent, var(--color-gold), transparent);
            transition: left 0.8s ease;
            z-index: -1;
        }

        .desk_brand_name:hover::before {
            left: 100%;
        }

        .desk_brand_name:hover {
            color: var(--color-gold);
            text-shadow: 0 0 8px rgba(212, 175, 55, 0.3);
        }

        /* Desktop center section - main navigation menu */
        .desk_nav_center {
            display: flex;
            align-items: center;
            gap: 40px;
        }

        .desk_nav_menu {
            display: flex;
            list-style: none;
            gap: 40px;
            margin: 0;
            padding: 0;
        }

        .desk_nav_menu li {
            position: relative;
        }

        .desk_nav_menu a {
            color: var(--color-dark);
            text-decoration: none;
            font-size: 14px;
            font-weight: 400;
            letter-spacing: 0.1em;
            text-transform: uppercase;
            padding: 10px 0;
            position: relative;
            transition: var(--transition);
        }

        /* Golden underline hover effect for desktop menu items */
        .desk_nav_menu a::after {
            content: '';
            position: absolute;
            bottom: 0;
            left: 0;
            width: 0;
            height: 2px;
            background-color: var(--color-gold);
            transition: width 0.3s ease;
        }

        .desk_nav_menu a:hover::after {
            width: 100%;
        }

        .desk_nav_menu a:hover {
            color: var(--color-gold);
        }

        /* Desktop right section - social icons */
        .desk_nav_right {
            display: flex;
            align-items: center;
            gap: 15px;
        }

        .desk_social_icon {
            display: block;
            width: 18px;
            height: 18px;
            transition: var(--transition);
        }

        .desk_social_icon svg {
            width: 100%;
            height: 100%;
            fill: var(--color-dark);
            transition: var(--transition);
        }

        .desk_social_icon:hover svg {
            fill: var(--color-gold);
            transform: scale(1.1);
        }

        /* ===== MOBILE NAVIGATION STYLES ===== */

        /* Mobile left section - hamburger menu (hidden on desktop) */
        .mobile_nav_left {
            display: none;
            /* Hidden on desktop by default */
            align-items: center;
        }

        .mobile_menu_toggle {
            background: none;
            border: none;
            cursor: pointer;
            padding: 8px;
            display: flex;
            flex-direction: column;
            justify-content: center;
            width: 35px;
            height: 25px;
            transition: var(--transition);
        }

        .mobile_menu_toggle.hidden {
            opacity: 0;
            pointer-events: none;
        }

        .mobile_hamburger_lines {
            width: 25px;
            height: 16px;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
        }

        .mobile_hamburger_lines span {
            display: block;
            height: 2px;
            width: 100%;
            background-color: var(--color-dark);
            transition: var(--transition);
            border-radius: 1px;
        }

        /* Mobile center section - brand name */
        .mobile_nav_center {
            display: none;
            /* Hidden on desktop by default */
            flex: 1;
            justify-content: center;
            align-items: center;
        }

        .mobile_brand_name {
            font-family: var(--font-amsterdam);
            font-size: 24px;
            color: var(--color-dark);
            text-decoration: none;
            letter-spacing: 0.05em;
            position: relative;
            overflow: hidden;
            transition: var(--transition);
            text-transform: none !important;
            line-height: 2 !important;
        }

        /* Mobile Menu Overlay */
        .mobile_menu {
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            z-index: 2000;
            pointer-events: none;
            opacity: 0;
            transition: opacity 0.4s ease;
        }

        .mobile_menu.active {
            pointer-events: all;
            opacity: 1;
        }

        .mobile_menu_sidebar {
            position: absolute;
            top: 0;
            left: 0;
            width: 320px;
            height: 100%;
            background-color: rgba(26, 26, 26, 0.95);
            backdrop-filter: blur(10px);
            padding: 60px 40px 40px 40px;
            transform: translateX(-100%);
            transition: transform 0.4s ease;
            display: flex;
            flex-direction: column;
        }

        .mobile_menu.active .mobile_menu_sidebar {
            transform: translateX(0);
        }

        .mobile_menu_header {
            margin-bottom: 40px;
        }

        .mobile_navigate_text {
            color: var(--color-cream);
            font-size: 10px;
            letter-spacing: 0.2em;
            text-transform: uppercase;
            font-weight: 400;
        }

        .mobile_menu_links {
            display: flex;
            flex-direction: column;
            gap: 20px;
            flex: 1;
        }

        .mobile_menu_links a {
            color: var(--color-cream);
            font-size: 28px;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            font-weight: 300;
            transition: var(--transition);
            line-height: 1.1;
            padding: 5px 0;
            text-decoration: none;
        }

        .mobile_menu_links a:hover {
            color: var(--color-accent);
            transform: translateX(10px);
        }

        .mobile_menu_links a.italic {
            font-style: italic;
            color: var(--color-accent);
            font-weight: 300;
        }

        /* Logo section in mobile menu */
        .mobile_menu_logo_section {
            margin-top: 30px;
            padding-top: 20px;
            border-top: 1px solid rgba(179, 160, 142, 0.3);
            text-align: center;
        }

        .mobile_menu_logo {
            max-width: 120px;
            height: auto;
            opacity: 0.8;
            transition: opacity 0.3s ease;
        }

        .mobile_menu_logo:hover {
            opacity: 1;
        }

        .mobile_menu_close {
            margin-top: auto;
            cursor: pointer;
        }

        .mobile_menu_close span {
            color: var(--color-cream);
            font-size: 10px;
            letter-spacing: 0.35em;
            font-weight: 400;
            text-transform: uppercase;
            transition: var(--transition);
        }

        .mobile_menu_close:hover span {
            color: var(--color-accent);
        }

        /* ===== RESPONSIVE BREAKPOINTS ===== */

        /* Mobile styles - show mobile elements, hide desktop menu */
        @media (max-width: 768px) {

            /* Hide desktop navigation elements */
            .desk_nav_center {
                display: none !important;
            }

            .desk_nav_left {
                display: none !important;
            }

            /* Show mobile navigation elements */
            .mobile_nav_left {
                display: flex !important;
            }

            .mobile_nav_center {
                display: flex !important;
            }

            .desk_nav_container {
                padding: 0 15px;
            }

            .mobile_brand_name {
                font-size: 20px;
            }

            .desk_nav_right {
                gap: 12px;
            }

            .desk_social_icon {
                width: 16px;
                height: 16px;
            }

            .mobile_menu_sidebar {
                width: 280px;
                padding: 40px 25px 25px 25px;
            }

            .mobile_menu_links a {
                font-size: 24px;
            }
        }

        @media (max-width: 480px) {
            .mobile_brand_name {
                font-size: 18px;
            }

            .desk_nav_right {
                gap: 10px;
            }

            .desk_social_icon {
                width: 14px;
                height: 14px;
            }
        }

        /* ===== CONTENT ADJUSTMENT STYLES ===== */
        /* Add these styles to account for fixed navbar */

        /* Adjust your main content to account for navbar height */
        .main-content {
            margin-top: 70px;
            /* Adjust based on your navbar height */
        }

        /* For hero sections */
        .hero {
            margin-top: 60px;
        }

        /* For other top sections */
        .page-section:first-of-type {
            margin-top: 70px;
        }
    </style>

    <style>
        /* ===== CSS ADDITIONS ===== */

        /* Font Import for Athena Light */
        @font-face {
            font-family: 'Athena Light';
            src: url('../assets/fonts/Athena\ Light.ttf') format('truetype');
            font-weight: normal;
            font-style: normal;
        }
    </style>
</head>

<body>
    <!-- ===== RESPONSIVE NAVBAR HTML STRUCTURE ===== -->
    <!-- Navigation -->
    <nav class="desk_navbar">
        <div class="desk_nav_container">

            <!-- Desktop: Logo on left, Mobile: Hidden -->
            <div class="desk_nav_left">
                <a href="index.html" class="desk_brand_name">Dardini Designs</a>
            </div>

            <!-- Mobile: Hamburger menu on left (hidden on desktop) -->
            <div class="mobile_nav_left">
                <button class="mobile_menu_toggle" id="mobileMenuToggle">
                    <div class="mobile_hamburger_lines">
                        <span></span>
                        <span></span>
                    </div>
                </button>
            </div>

            <!-- Desktop: Navigation menu in center, Mobile: Hidden -->
            <div class="desk_nav_center">
                <ul class="desk_nav_menu">
                    <li><a href="index.html">HOME</a></li>
                    <li><a href="about.html">ABOUT</a></li>
                    <li><a href="services.html">SERVICES</a></li>
                    <li><a href="projects.html">OUR WORK</a></li>
                    <li><a href="contact.html">CONTACT</a></li>
                    <li><a href="countertops-gallery.html">SLABS</a></li>
                    <li><a href="shop.html" class="italic">SHOP</a></li>
                </ul>
            </div>

            <!-- Mobile: Brand name in center (hidden on desktop) -->
            <div class="mobile_nav_center">
                <a href="index.html" class="mobile_brand_name">Dardini Designs</a>
            </div>

            <!-- Social icons on right (visible on both desktop and mobile) -->
            <div class="desk_nav_right">
                <a href="https://www.instagram.com/dardini.designs?igsh=d3JidjR4N2pkOTdk" class="desk_social_icon" aria-label="Instagram">
                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 512 512">
                        <circle cx="256" cy="255.833" r="80"></circle>
                        <path d="M177.805 176.887c21.154-21.154 49.28-32.93 79.195-32.93s58.04 11.838 79.195 32.992c13.422 13.42 23.01 29.55 28.232 47.55H448.5v-113c0-26.51-20.49-47-47-47h-288c-26.51 0-49 20.49-49 47v113h85.072c5.222-18 14.81-34.19 28.233-47.614zM416.5 147.7c0 7.07-5.73 12.8-12.8 12.8h-38.4c-7.07 0-12.8-5.73-12.8-12.8v-38.4c0-7.07 5.73-12.8 12.8-12.8h38.4c7.07 0 12.8 5.73 12.8 12.8v38.4zm-80.305 187.58c-21.154 21.153-49.28 32.678-79.195 32.678s-58.04-11.462-79.195-32.616c-21.115-21.115-32.76-49.842-32.803-78.842H64.5v143c0 26.51 22.49 49 49 49h288c26.51 0 47-22.49 47-49v-143h-79.502c-.043 29-11.687 57.664-32.803 78.78z"></path>
                    </svg>
                </a>
                <a href="https://www.facebook.com/profile.php?id=61580199706585" class="desk_social_icon" aria-label="Facebook">
                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 512 512">
                        <path d="M400 32H112C67.8 32 32 67.8 32 112v288c0 44.2 35.8 80 80 80h144V320h-64v-80h64v-48c0-70.7 43-109 105.8-109 30.8 0 63 5.5 63 5.5v69.2h-35.5c-35 0-45.9 21.7-45.9 44v52.8h78.1l-12.5 80H312.3v160H400c44.2 0 80-35.8 80-80V112c0-44.2-35.8-80-80-80z"></path>
                    </svg>
                </a>
                <a href="https://www.pinterest.com/DardiniDesigns/" class="desk_social_icon" aria-label="Pinterest">
                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 496 512">
                        <path d="M496 256c0 137-111 248-248 248-25.6 0-50.2-3.9-73.4-11.1 10.1-16.5 25.2-43.5 30.8-65 3-11.6 15.4-59 15.4-59 8.1 15.4 31.7 28.5 56.8 28.5 74.8 0 128.7-68.8 128.7-154.3 0-81.9-66.9-143.2-152.9-143.2-107 0-163.9 71.8-163.9 150.1 0 36.4 19.4 81.7 50.3 96.1 4.7 2.2 7.2 1.2 8.3-3.3.8-3.4 5-20.3 6.9-28.1.6-2.5.3-4.7-1.7-7.1-10.1-12.5-18.3-35.3-18.3-56.6 0-54.7 41.4-107.6 112-107.6 60.9 0 103.6 41.5 103.6 100.9 0 67.1-33.9 113.6-78 113.6-24.3 0-42.6-20.1-36.7-44.8 7-29.5 20.5-61.3 20.5-82.6 0-19-10.2-34.9-31.4-34.9-24.9 0-44.9 25.7-44.9 60.2 0 22 7.4 36.8 7.4 36.8s-24.5 103.8-29 123.2c-5 21.4-3 51.6-.9 71.2C65.4 450.9 0 361.1 0 256 0 119 111 8 248 8s248 111 248 248z"></path>
                    </svg>
                </a>
            </div>
        </div>
    </nav>

    <!-- Mobile Menu Overlay - Add this after the navbar -->
    <div class="mobile_menu" id="mobileMenu">
        <div class="mobile_menu_sidebar">
            <div class="mobile_menu_header">
                <span class="mobile_navigate_text">NAVIGATE</span>
            </div>
            <nav class="mobile_menu_links">
                <a href="index.html">HOME</a>
                <a href="about.html">ABOUT</a>
                <a href="services.html">SERVICES</a>
                <a href="projects.html">OUR WORK</a>
                <a href="countertops-gallery.html">SLABS</a>
                <a href="contact.html">CONTACT</a>
                <a href="shop.html" class="italic">SHOP</a>
            </nav>

            <!-- Logo section -->
            <div class="mobile_menu_logo_section">
                <img src="assets/Dardini Designs Logo (2).png" alt="Dardini Designs Logo" class="mobile_menu_logo">
            </div>

            <div class="mobile_menu_close" id="mobileMenuClose">
                <span>✕ CLOSE MENU</span>
            </div>
        </div>
    </div>

    <!-- Product Detail Section -->
    <section class="detail-section">
        <div class="container">
            <!-- Breadcrumb -->
            <div class="breadcrumb">
                <a href="index.html">Home</a>
                <span>></span>
                <a href="shop.html">Shop</a>
                <span>></span>
                <a href="countertops-gallery.php">Surface Collections</a>
                <span>></span>
                <span id="breadcrumb-product">Product</span>
            </div>

            <!-- Product Layout -->
            <div class="product-layout">
                <!-- Image Gallery -->
                <div class="product-gallery">
                    <div class="main-image-container">
                        <?php
                            $mainImagePath = $product['main_image'];
                            if (!str_starts_with($mainImagePath, '/')) {
                                $mainImagePath = '/' . $mainImagePath;
                            }
                        ?>
                        <img src="<?php echo esc($mainImagePath); ?>" alt="<?php echo esc($product['name']); ?>" class="main-image"
                            id="mainImage" onclick="openFullscreenModal()">
                        <video class="main-image" id="mainVideo" onclick="openFullscreenModal()"
                            style="display: none;" autoplay loop muted playsinline></video>
                        <button class="image-nav-arrow left" onclick="navigateImage(-1)">‹</button>
                        <button class="image-nav-arrow right" onclick="navigateImage(1)">›</button>
                    </div>
                    <div class="thumbnail-gallery">
                        <div class="thumbnail active" onclick="changeImage('<?php echo esc($mainImagePath); ?>', this)">
                            <img src="<?php echo esc($mainImagePath); ?>" alt="<?php echo esc($product['name']); ?>">
                        </div>
                        <?php foreach ($images as $image): ?>
                        <?php
                            $imagePath = $image['image_path'];
                            if (!str_starts_with($imagePath, '/')) {
                                $imagePath = '/' . $imagePath;
                            }
                        ?>
                        <div class="thumbnail" onclick="changeImage('<?php echo esc($imagePath); ?>', this)">
                            <?php if (preg_match('/\.(mp4|webm|ogg)$/i', $imagePath)): ?>
                                <video style="width: 100%; height: 100%; object-fit: cover;">
                                    <source src="<?php echo esc($imagePath); ?>">
                                </video>
                                <span style="position: absolute; top: 50%; left: 50%; transform: translate(-50%, -50%); color: white; font-size: 20px;">▶</span>
                            <?php else: ?>
                                <img src="<?php echo esc($imagePath); ?>" alt="<?php echo esc($image['alt_text']); ?>">
                            <?php endif; ?>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <!-- Product Details -->
                <div class="product-details">
                    <div class="product-badge-container">
                        <span class="badge"><?php echo esc($product['badge']); ?></span>
                    </div>

                    <div class="product-category-label"><?php echo esc($product['product_category_label']); ?></div>
                    <h1 class="product-name"><?php echo esc($product['name']); ?></h1>

                    <?php if (!empty($product['promo_banner'])): ?>
                    <div class="promo-banner">
                        <?php echo esc($product['promo_banner']); ?>
                    </div>
                    <?php endif; ?>

                    <!-- <div class="product-price-section">
                        <div class="price"><?php if ($product['price']): ?>$<?php echo number_format($product['price'], 2); ?><?php endif; ?></div>
                        <div class="price-note">Price per slab. Professional installation available.</div>
                    </div> -->

                    <div class="product-description">
                        <p><?php echo esc($product['short_description']); ?></p>
                        <?php if (!empty($product['description'])): ?>
                            <p><?php echo esc($product['description']); ?></p>
                        <?php endif; ?>
                    </div>

                    <!-- Specifications -->
                    <?php if (!empty($specifications)): ?>
                    <div class="specifications">
                        <h3>Specifications</h3>
                        <div class="spec-table">
                            <?php foreach ($specifications as $spec): ?>
                            <div class="spec-row">
                                <div class="spec-label"><?php echo esc($spec['spec_label']); ?></div>
                                <div class="spec-value"><?php echo esc($spec['spec_value']); ?></div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <?php endif; ?>

                    <!-- CTA Buttons -->
                    <div class="cta-buttons">
                        <button id="price-quote-btn" onclick="openPriceModal(<?php echo htmlspecialchars(json_encode(['id' => $product['id'], 'name' => $product['name'], 'price' => $product['price'], 'slug' => $product['slug']])); ?>)" class="cta-btn primary">
                            Get Price Quote
                        </button>
                        <a href="countertops-gallery.php" class="cta-btn secondary">
                            View More Options
                        </a>
                    </div>

                    <!-- Contact Box -->
                    <div class="contact-box">
                        <h3>Questions? We're Here to Help</h3>
                        <div class="contact-info">
                            <h4>Email</h4>
                            <p><a href="mailto:contact@dardinidesigns.com">contact@dardinidesigns.com</a></p>
                        </div>
                        <div class="contact-info">
                            <h4>Phone</h4>
                            <p><a href="tel:+14809782650">480-978-2650</a></p>
                        </div>
                        <div class="contact-info">
                            <h4>Office Hours</h4>
                            <p>Monday - Friday</p>
                            <p>7:00 AM - 4:00 PM PST</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Fullscreen Image Modal -->
    <div class="fullscreen-modal" id="fullscreenModal">
        <div class="modal-content-wrapper">
            <button class="modal-close" onclick="closeFullscreenModal()">×</button>
            <button class="modal-nav-arrow left" onclick="navigateModalImage(-1)">‹</button>
            <img src="" alt="Fullscreen Image" class="modal-image" id="modalImage" style="display: block;">
            <video class="modal-image" id="modalVideo" style="display: none;" autoplay loop muted playsinline controls></video>
            <button class="modal-nav-arrow right" onclick="navigateModalImage(1)">›</button>
        </div>
    </div>

    <!-- Footer -->
        <!-- Footer -->
    <footer class="footer">
        <div class="footer-container">
            <!-- Top Section: Social Icons, Logo, Newsletter (Horizontal Layout) -->
            <div class="footer-top-section">
                 <!-- Social Icons Section - Left -->
                <div class="footer-social-section">
                    <div class="footer-social-icons">
                        <a href="https://www.instagram.com/dardini.designs?igsh=d3JidjR4N2pkOTdk" aria-label="Instagram">
                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 512 512">
                                <circle cx="256" cy="255.833" r="80"></circle>
                                <path
                                    d="M177.805 176.887c21.154-21.154 49.28-32.93 79.195-32.93s58.04 11.838 79.195 32.992c13.422 13.42 23.01 29.55 28.232 47.55H448.5v-113c0-26.51-20.49-47-47-47h-288c-26.51 0-49 20.49-49 47v113h85.072c5.222-18 14.81-34.19 28.233-47.614zM416.5 147.7c0 7.07-5.73 12.8-12.8 12.8h-38.4c-7.07 0-12.8-5.73-12.8-12.8v-38.4c0-7.07 5.73-12.8 12.8-12.8h38.4c7.07 0 12.8 5.73 12.8 12.8v38.4zm-80.305 187.58c-21.154 21.153-49.28 32.678-79.195 32.678s-58.04-11.462-79.195-32.616c-21.115-21.115-32.76-49.842-32.803-78.842H64.5v143c0 26.51 22.49 49 49 49h288c26.51 0 47-22.49 47-49v-143h-79.502c-.043 29-11.687 57.664-32.803 78.78z">
                                </path>
                            </svg>
                        </a>
                        <a href="https://www.facebook.com/profile.php?id=61580199706585" aria-label="Facebook">
                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 512 512">
                                <path
                                    d="M400 32H112C67.8 32 32 67.8 32 112v288c0 44.2 35.8 80 80 80h144V320h-64v-80h64v-48c0-70.7 43-109 105.8-109 30.8 0 63 5.5 63 5.5v69.2h-35.5c-35 0-45.9 21.7-45.9 44v52.8h78.1l-12.5 80H312.3v160H400c44.2 0 80-35.8 80-80V112c0-44.2-35.8-80-80-80z" />
                            </svg>
                        </a>
                        <a href="https://www.pinterest.com/DardiniDesigns/" aria-label="Pinterest">
                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 496 512">
                                <path
                                    d="M496 256c0 137-111 248-248 248-25.6 0-50.2-3.9-73.4-11.1 10.1-16.5 25.2-43.5 30.8-65 3-11.6 15.4-59 15.4-59 8.1 15.4 31.7 28.5 56.8 28.5 74.8 0 128.7-68.8 128.7-154.3 0-81.9-66.9-143.2-152.9-143.2-107 0-163.9 71.8-163.9 150.1 0 36.4 19.4 81.7 50.3 96.1 4.7 2.2 7.2 1.2 8.3-3.3.8-3.4 5-20.3 6.9-28.1.6-2.5.3-4.7-1.7-7.1-10.1-12.5-18.3-35.3-18.3-56.6 0-54.7 41.4-107.6 112-107.6 60.9 0 103.6 41.5 103.6 100.9 0 67.1-33.9 113.6-78 113.6-24.3 0-42.6-20.1-36.7-44.8 7-29.5 20.5-61.3 20.5-82.6 0-19-10.2-34.9-31.4-34.9-24.9 0-44.9 25.7-44.9 60.2 0 22 7.4 36.8 7.4 36.8s-24.5 103.8-29 123.2c-5 21.4-3 51.6-.9 71.2C65.4 450.9 0 361.1 0 256 0 119 111 8 248 8s248 111 248 248z" />
                            </svg>
                        </a>
                    </div>
                </div>

                <!-- Logo Section - Center -->
                <div class="footer-logo-section">
                    <h2 class="footer-logo">
                        <span class="footer-logo-line">Dardini</span>
                        <span class="footer-logo-line">Designs</span>
                    </h2>
                </div>

                <!-- Newsletter Section - Right -->
                <div class="footer-newsletter">
                    <h3 class="footer-newsletter-title">Stay Connected</h3>
                    <p class="footer-newsletter-description">
                        Subscribe to our email list to receive monthly project spotlights and exciting Dardini Design updates.
                    </p>
                    <form class="footer-newsletter-form" id="newsletterForm">
                        <input type="text" name="fname" placeholder="FIRST NAME" required>
                        <input type="text" name="lname" placeholder="LAST NAME" required>
                        <input type="email" name="email" placeholder="EMAIL ADDRESS" required>
                        <button type="submit">KEEP ME UPDATED!</button>
                    </form>
                </div>
            </div>

            <!-- Footer Links Section - Horizontal -->
            <div class="footer-links-section">
                <div class="footer-links-grid">
                    <div class="footer-links-column">
                        <a href="index.html">HOME</a>
                        <a href="about.html">ABOUT</a>
                        <a href="services.html">SERVICES</a>
                    </div>
                    <div class="footer-links-column">
                        <a href="projects.html">OUR WORK</a>
                        <a href="countertops-gallery.html">SLABS</a>
                        <a href="contact.html">CONTACT</a>
                    </div>
                    <div class="footer-links-column">
                        <a href="mailto:contact@dardinidesigns.com">contact@dardinidesign.com</a>
                        <span class="footer-tagline">Curating Excellence since 2020</span>
                    </div>
                    <div class="footer-links-column">
                        <a href="comingsoon.html">PRIVACY</a>
                        <a href="comingsoon.html">CREDIT</a>
                    </div>
                </div>
            </div>

            <!-- Footer Bottom -->
            <div class="footer-bottom">
                <p>7845 E Redfield Rd Scottsdale, AZ 85260 | &copy; 2023 Dardini Designs.</p>
            </div>
        </div>
    </footer>

    <script>
        // Product data is now served server-side from PHP database
        // The following object is kept for reference but no longer used
        /*
        const products = {
            'calcatta-viola': {
                name: 'Calcatta Viola - New Arrival',
                category: 'Natural Marble',
                price: '$5,200',
                badge: 'In Stock',
                images: [
                    'assets/marbles/Calcatta_ViolaMARBLE/Calcatta_Viola_MARBLE_(3).jpeg',
                    'assets/marbles/Calcatta_ViolaMARBLE/Calcatta_Viola_MARBLE_(2).jpg'
                ],
                description: `
                    <p>Experience the breathtaking elegance of Calcatta Viola, a premium natural marble distinguished by its stunning white background and dramatic purple-grey veining. This exquisite stone combines timeless beauty with contemporary sophistication, making it the perfect choice for those seeking to create truly statement-worthy countertops.</p>
                    <p>Each slab is a unique work of art, featuring bold, sweeping veins that create visual drama and depth. The interplay of pure white and rich violet tones adds an element of luxury and refinement to any kitchen or bathroom design.</p>
                `,
                specs: {
                    material: 'Natural Marble',
                    origin: 'Italy',
                    color: 'White with Purple-Grey Veining',
                    finish: 'Polished, Honed, Leathered',
                    size: 'Slab: 120" x 75" (approx.)',
                    thickness: '2cm or 3cm',
                    use: 'Kitchen Countertops, Bathroom Vanities, Feature Walls',
                    availability: 'In Stock'
                }
            },
            'blanco-crema': {
                name: 'Blanco Crema',
                category: 'Natural Marble',
                price: '$1,800',
                badge: 'In Stock',
                images: [
                    'assets/slabs/Blancocrema5.jpg',
                    'assets/slabs/Blancocrema2.jpg',
                    'assets/slabs/Blancocrema3.jpg',
                    'assets/slabs/Blancocrema4.jpg',
                    'assets/slabs/Blancocrema1.jpg',
                    'assets/blancocrema.mp4'
                ],
                description: `
                    <p>Discover the warm sophistication of Blanco Crema, an elegant cream-toned marble that brings a sense of warmth and tranquility to any space. Its subtle veining and soft color palette make it a versatile choice for both traditional and contemporary designs.</p>
                    <p>This beautiful marble features delicate veins in soft beige and cream tones, creating a harmonious and inviting aesthetic perfect for creating serene, luxurious environments.</p>
                `,
                specs: {
                    material: 'Natural Marble',
                    origin: 'Spain',
                    color: 'Cream with Subtle Beige Veining',
                    finish: 'Polished, Honed',
                    size: 'Slab: 118" x 72" (approx.)',
                    thickness: '2cm or 3cm',
                    use: 'Kitchen Countertops, Bathroom Vanities, Backsplashes',
                    availability: 'In Stock'
                }
            },
            'galaxy-black': {
                name: 'Galaxy Black',
                category: 'Natural Granite',
                price: '$4,600',
                badge: 'Popular',
                images: [
                    'assets/ddwithoutText/main2.jpg',
                    'assets/shop/counterTopsAll.jpeg',
                    'assets/shop/calcattaViola.jpeg',
                    'assets/shop/blancaCrema.jpeg'
                ],
                description: `
                    <p>Immerse yourself in the cosmic beauty of Galaxy Black granite, featuring a deep black background adorned with golden and bronze flecks that shimmer like stars in the night sky. This stunning natural stone brings drama and sophistication to any design.</p>
                    <p>The unique mineral composition creates a luxurious depth and dimension, making each slab a one-of-a-kind masterpiece that transforms ordinary spaces into extraordinary showcases of natural beauty.</p>
                `,
                specs: {
                    material: 'Natural Granite',
                    origin: 'India',
                    color: 'Deep Black with Golden Flecks',
                    finish: 'Polished, Honed, Leathered',
                    size: 'Slab: 120" x 75" (approx.)',
                    thickness: '2cm or 3cm',
                    use: 'Kitchen Countertops, Islands, Bar Tops',
                    availability: 'In Stock'
                }
            },
            'bianco-superiore': {
                name: 'Bianco Superiore',
                category: 'Natural Quartzite',
                price: '$6,000',
                badge: 'SOLD OUT',
                images: [
                    'assets/marbles/BIANCO_SUPERIORE_Quartzite/bianco_1.jpg',
                    'assets/marbles/BIANCO_SUPERIORE_Quartzite/bianco_2.jpg',
                    'assets/marbles/BIANCO_SUPERIORE_Quartzite/bianco_3.jpg'
                ],
                description: `
                    <p>Discover the unparalleled beauty of Bianco Superiore, a luxurious white quartzite that combines the aesthetic appeal of marble with the exceptional durability of quartzite. Its pristine white background is elegantly adorned with delicate grey veining, creating a sophisticated and timeless look.</p>
                    <p>This premium quartzite is harder than marble, making it highly resistant to scratching, etching, and heat - perfect for high-traffic kitchens where both beauty and functionality are essential.</p>
                `,
                specs: {
                    material: 'Natural Quartzite',
                    origin: 'Brazil',
                    color: 'White with Grey Veining',
                    finish: 'Polished, Honed, Leathered',
                    size: 'Slab: 125" x 75" (approx.)',
                    thickness: '2cm or 3cm',
                    use: 'Kitchen Countertops, Bathroom Vanities, Feature Walls',
                    availability: 'In Stock'
                }
            },
            'blue-velvet': {
                name: 'Green Canyon',
                category: 'Natural Quartzite',
                price: '$1,800',
                badge: 'Exotic',
                images: [
                    'assets/marbles/Blue_velvetQuartzite/Blue_velvet_Quartzite.jpg',
                    //'assets/marbles/Blue_velvetQuartzite/Blue_velvet_Quartzite_(2).jpg',
                    //'assets/marbles/Blue_velvetQuartzite/Blue_velvet_Quartzite_(3).jpg'
                ],
                description: `
                    <p>Experience the mesmerizing beauty of Green Canyon Quartzite, an extraordinary exotic stone featuring stunning blue-grey tones with unique velvet-like patterns. This rare quartzite is perfect for creating statement designs that captivate and inspire.</p>
                    <p>The rich, dramatic veining and color variations make each slab a unique masterpiece, ideal for creating focal points in luxury kitchens and bathrooms that demand attention and admiration.</p>
                `,
                specs: {
                    material: 'Natural Quartzite',
                    origin: 'India',
                    color: 'Blue-Grey with Velvet Patterns',
                    finish: 'Polished, Leathered',
                    size: 'Slab: 120" x 75" (approx.)',
                    thickness: '2cm or 3cm',
                    use: 'Kitchen Islands, Bathroom Vanities, Accent Walls',
                    availability: 'Limited Availability'
                }
            },
            'dolce-vita': {
                name: 'Dolce Vita',
                category: 'Dolomite Marble',
                price: '$2,300',
                badge: 'Exclusive',
                images: [
                    'assets/marbles/DOLCE_VITADOLOMITEMarble/DOLCE_VITA_DOLOMITE_Marble.jpg',
                    'assets/marbles/DOLCE_VITADOLOMITEMarble/DOLCE_VITA_DOLOMITE_Marble_(2).jpg',
                    'assets/marbles/DOLCE_VITADOLOMITEMarble/DOLCE_VITA_DOLOMITE_Marble_(3).jpg'
                ],
                description: `
                    <p>Indulge in the refined elegance of Dolce Vita, an exquisite dolomite marble featuring soft cream tones enhanced by dramatic, flowing veining. This exclusive stone brings sophistication and warmth to any sophisticated space.</p>
                    <p>Dolomite marble offers a unique combination of marble's beauty with enhanced durability, making it more resistant to scratching while maintaining the luxurious appearance that marble is known for.</p>
                `,
                specs: {
                    material: 'Dolomite Marble',
                    origin: 'Italy',
                    color: 'Cream with Dramatic Veining',
                    finish: 'Polished, Honed',
                    size: 'Slab: 122" x 74" (approx.)',
                    thickness: '2cm or 3cm',
                    use: 'Kitchen Countertops, Bathroom Surfaces, Backsplashes',
                    availability: 'In Stock'
                }
            },
            'emerald-porcelain': {
                name: 'Emerald_Porcelain - New Arrival',
                category: 'Premium Porcelain',
                price: '$5,700',
                badge: 'Popular',
                images: [
                    'assets/marbles/Emerald_Porcelain/EMARALD_porcelain_1.jpg',
                    'assets/marbles/Emerald_Porcelain/EMARALD_porcelain_2.jpg',
                    'assets/marbles/Emerald_Porcelain/EMARALD_porcelain_3.jpg'
                ],
                description: `
                    <p>Embrace the bold sophistication of Emerald_Porcelain, a stunning premium porcelain slab featuring rich emerald-green tones with elegant natural patterns. This innovative material combines exceptional beauty with unmatched durability and practicality.</p>
                    <p>Porcelain slabs are completely non-porous, highly resistant to stains, scratches, heat, and UV rays, making them ideal for both indoor and outdoor applications where performance is as important as aesthetics.</p>
                `,
                specs: {
                    material: 'Premium Porcelain',
                    origin: 'Spain',
                    color: 'Emerald Green with Natural Patterns',
                    finish: 'Polished, Matte',
                    size: 'Slab: 126" x 63" (approx.)',
                    thickness: '12mm, 20mm',
                    use: 'Kitchen Countertops, Outdoor Kitchens, Fireplace Surrounds',
                    availability: 'In Stock'
                }
            },
            'italian-green': {
                name: 'Botanic Green',
                category: 'Natural Quartzite',
                price: '$4,600',
                badge: 'In Stock',
                images: [
                    'assets/marbles/ItalianGreenQuartzite/Italian_Green_Quartzite.jpg',
                    //'assets/marbles/ItalianGreenQuartzite/Italian_Green_Quartzite_(2).jpg',
                    'assets/marbles/ItalianGreenQuartzite/Italian_Green_Quartzite_(3).jpg'
                ],
                description: `
                    <p>Discover the rare beauty of Botanic Green Quartzite, a distinctive natural stone sourced from the heart of Italy. Its unique green tones with characteristic veining bring the beauty of nature indoors, creating spaces that feel alive and vibrant.</p>
                    <p>This exceptional quartzite combines the elegance of fine marble with superior hardness and durability, making it an excellent choice for both residential and commercial projects seeking to make a lasting impression.</p>
                `,
                specs: {
                    material: 'Natural Quartzite',
                    origin: 'Italy',
                    color: 'Green with Natural Veining',
                    finish: 'Polished, Leathered',
                    size: 'Slab: 120" x 75" (approx.)',
                    thickness: '2cm or 3cm',
                    use: 'Kitchen Countertops, Bar Tops, Feature Walls',
                    availability: 'In Stock'
                }
            },
            'cristalita-blue': {
                name: 'Cristalita Blue',
                category: 'Natural Marble',
                price: '$1,700',
                badge: 'New Arrival',
                images: [
                    'assets/marbles/cristalita_blue_marble/4.jpeg',
                    'assets/marbles/cristalita_blue_marble/2.jpg',
                    'assets/marbles/cristalita_blue_marble/3.jpg'
                ],
                description: `
                    <p>Immerse yourself in the captivating allure of Cristalita Blue Marble, a mesmerizing natural stone featuring stunning blue tones with crystalline patterns that shimmer and dance in the light. This extraordinary marble creates a luxurious focal point in any space.</p>
                    <p>The unique crystalline structure and vivid blue coloration make each slab a one-of-a-kind work of art, perfect for those seeking to create truly spectacular and unforgettable design statements.</p>
                `,
                specs: {
                    material: 'Natural Marble',
                    origin: 'Turkey',
                    color: 'Blue with Crystalline Patterns',
                    finish: 'Polished, Honed',
                    size: 'Slab: 118" x 72" (approx.)',
                    thickness: '2cm or 3cm',
                    use: 'Kitchen Islands, Bathroom Vanities, Statement Walls',
                    availability: 'Limited Stock'
                }
            },
            'taj-mahal': {
                name: 'Perla Santana',
                category: 'Natural Quartzite',
                price: '$1,700',
                badge: 'Premium',
                images: [
                    'assets/marbles/tAJ_Mahal__Quartzite/tAJ_Mahal__Quartzite.jpg',
                    'assets/marbles/tAJ_Mahal__Quartzite/tAJ_Mahal__Quartzite_(4).webp',
                    'assets/marbles/tAJ_Mahal__Quartzite/tAJ_Mahal__Quartzite_(5).webp',
                    'assets/marbles/tAJ_Mahal__Quartzite/tAJ_Mahal__Quartzite_(6).webp'
                ],
                description: `
                    <p>Experience the majestic beauty of Perla Santana Quartzite, one of the most sought-after natural stones in the world. This elegant quartzite features soft cream and ivory tones with subtle golden and grey veining, creating a timeless aesthetic that exudes sophistication.</p>
                    <p>Named after the iconic monument, this quartzite embodies the same grace and beauty, while offering superior durability perfect for both residential and commercial applications.</p>
                `,
                specs: {
                    material: 'Natural Quartzite',
                    origin: 'Brazil',
                    color: 'Cream-Ivory with Golden Veining',
                    finish: 'Polished, Honed, Leathered',
                    size: 'Slab: 125" x 75" (approx.)',
                    thickness: '2cm or 3cm',
                    use: 'Kitchen Countertops, Bathroom Vanities, Flooring',
                    availability: 'In Stock'
                }
            },
            'calacatta-white': {
                name: 'Calacatta White',
                category: 'Natural Quartzite',
                price: '$1,800',
                badge: 'Luxury',
                images: [
                    'assets/marbles/Calacatta_white_Marble/Calacatta_white_Marble.jpg',
                    'assets/marbles/Calacatta_white_Marble/Calacatta_white_Marble_(2).jpg',
                    'assets/marbles/Calacatta_white_Marble/Calacatta_white_Marble_(3).jpg'
                ],
                description: `
                    <p>Discover the epitome of Italian luxury with Calacatta White Marble, featuring a brilliant white background adorned with bold, dramatic grey veining. This classic marble has been a symbol of opulence and refinement for centuries.</p>
                    <p>Each slab tells its own story through unique veining patterns, making your installation truly one-of-a-kind and adding timeless value to any space.</p>
                `,
                specs: {
                    material: 'Natural Quartzite',
                    origin: 'Italy',
                    color: 'White with Bold Grey Veining',
                    finish: 'Polished, Honed',
                    size: 'Slab: 120" x 75" (approx.)',
                    thickness: '2cm or 3cm',
                    use: 'Kitchen Countertops, Bathroom Vanities, Feature Walls',
                    availability: 'In Stock'
                }
            },
            'calacatta-gold': {
                name: 'Calacatta - New Arrival',
                category: 'Natural Marble',
                price: '$2,300',
                badge: 'Exclusive',
                images: [
                    'assets/marbles/CALACATTA_Marble/CALACATTA_Marble.jpg',
                    'assets/marbles/CALACATTA_Marble/CALACATTA_Marble_(2).jpg',
                    //'assets/marbles/CALACATTA_Marble/CALACATTA_Marble_(3).jpg'
                ],
                description: `
                    <p>Indulge in the rarest form of Calacatta marble - Calacatta Gold. This premium white marble features distinctive gold and grey veining that creates dramatic, bold patterns perfect for creating statement pieces that command attention.</p>
                    <p>Quarried from exclusive Italian mines, Calacatta Gold represents the pinnacle of natural stone luxury and is favored by designers worldwide for high-end residential and commercial projects.</p>
                `,
                specs: {
                    material: 'Natural Marble',
                    origin: 'Italy',
                    color: 'White with Gold-Grey Veining',
                    finish: 'Polished, Honed',
                    size: 'Slab: 118" x 72" (approx.)',
                    thickness: '2cm or 3cm',
                    use: 'Kitchen Islands, Bathroom Vanities, Statement Walls',
                    availability: 'Limited Availability'
                }
            },
            'deep-blue': {
                name: 'Deep Blue - New Arrival',
                category: 'Natural Quartzite',
                price: '$1,805',
                badge: 'Exotic',
                images: [
                    'assets/marbles/DEEP_BLUE_Quartzite/DEEP_BLUE_Quartzite.jpg',
                    //'assets/marbles/DEEP_BLUE_Quartzite/DEEP_BLUE_Quartzite_(2).jpg',
                    'assets/marbles/DEEP_BLUE_Quartzite/DEEP_BLUE_Quartzite_(3).jpg'
                ],
                description: `
                    <p>Dive into the dramatic beauty of Deep Blue Quartzite, a stunning exotic stone that captures the essence of the ocean's depths. This rare quartzite features intense blue tones with swirling patterns that create a mesmerizing, oceanic aesthetic.</p>
                    <p>Perfect for those seeking to make a bold design statement, Deep Blue combines exceptional beauty with the durability and performance characteristics that quartzite is known for.</p>
                `,
                specs: {
                    material: 'Natural Quartzite',
                    origin: 'Brazil',
                    color: 'Deep Blue with Swirling Patterns',
                    finish: 'Polished, Leathered',
                    size: 'Slab: 120" x 75" (approx.)',
                    thickness: '2cm or 3cm',
                    use: 'Kitchen Islands, Bar Tops, Accent Walls',
                    availability: 'In Stock'
                }
            },
            'blue-moon': {
                name: 'Blue Moon',
                category: 'Natural Quartzite',
                price: '$1,800',
                badge: 'Rare',
                images: [
                    'assets/marbles/Blue_Moon_Quartzite/Blue_Moon_Quartzite.jpg',
                    //'assets/marbles/Blue_Moon_Quartzite/Blue_Moon_Quartzite_(2).jpg',
                    //'assets/marbles/Blue_Moon_Quartzite/Blue_Moon_Quartzite_(3).jpg'
                ],
                description: `
                    <p>Experience the ethereal beauty of Blue Moon Quartzite, a celestial-inspired stone featuring soft blue tones with silvery highlights that evoke the magical glow of moonlight. This rare quartzite brings a serene, sophisticated ambiance to any space.</p>
                    <p>The unique color palette and natural veining make Blue Moon an exceptional choice for creating tranquil, spa-like environments in both residential and hospitality settings.</p>
                `,
                specs: {
                    material: 'Natural Quartzite',
                    origin: 'India',
                    color: 'Blue with Silvery Highlights',
                    finish: 'Polished, Honed, Leathered',
                    size: 'Slab: 125" x 75" (approx.)',
                    thickness: '2cm or 3cm',
                    use: 'Kitchen Countertops, Bathroom Vanities, Spa Installations',
                    availability: 'Limited Stock'
                }
            },
            'blue-onyx': {
                name: 'Blue Onyx',
                category: 'Translucent Onyx',
                price: '$1,700',
                badge: 'Ultra Luxury',
                images: [
                    'assets/marbles/Blue_Onyx_Translucent_Marble/Blue_Onyx_Translucent_Marble.jpg',
                    'assets/marbles/Blue_Onyx_Translucent_Marble/Blue_Onyx_Translucent_Marble_(2).jpg',
                    'assets/marbles/Blue_Onyx_Translucent_Marble/Blue_Onyx_Translucent_Marble_(3).jpg'
                ],
                description: `
                    <p>Enter a realm of pure luxury with Blue Onyx, a stunning translucent stone that transforms spaces when backlit, creating an ethereal, glowing ambiance. This rare onyx features mesmerizing blue tones that come alive with light, making it the ultimate statement material.</p>
                    <p>Perfect for feature walls, bar fronts, and artistic installations where dramatic visual impact is desired. When illuminated, Blue Onyx creates magical, jewel-like effects that captivate and inspire.</p>
                `,
                specs: {
                    material: 'Translucent Onyx',
                    origin: 'Brazil',
                    color: 'Translucent Blue with Natural Banding',
                    finish: 'Polished',
                    size: 'Slab: 120" x 70" (approx.)',
                    thickness: '2cm',
                    use: 'Backlit Walls, Bar Fronts, Artistic Installations',
                    availability: 'Limited Stock'
                }
            },
            'blue-velvet-premium': {
                name: 'Blue Velvet Premium',
                category: 'Natural Quartzite',
                price: '$8,100',
                badge: 'Premium',
                images: [
                    'assets/marbles/Blue_Velvet_Quartzite/Blue_Velvet.jpg',
                    //'assets/marbles/Blue_Velvet_Quartzite/Blue_Velvet_(2).jpg',
                    //'assets/marbles/Blue_Velvet_Quartzite/Blue_Velvet_(3).jpg'
                ],
                description: `
                    <p>Discover the luxurious Blue Velvet Premium Quartzite, featuring rich blue tones with a distinctive velvet-like texture and dramatic veining patterns. This premium-grade quartzite offers an unparalleled combination of exotic beauty and exceptional durability.</p>
                    <p>The deep, saturated blue color and unique surface texture make this stone ideal for creating sophisticated, memorable spaces that stand out from conventional designs.</p>
                `,
                specs: {
                    material: 'Natural Quartzite',
                    origin: 'India',
                    color: 'Rich Blue with Velvet Texture',
                    finish: 'Polished, Leathered',
                    size: 'Slab: 120" x 75" (approx.)',
                    thickness: '2cm or 3cm',
                    use: 'Kitchen Countertops, Bathroom Surfaces, Feature Elements',
                    availability: 'In Stock'
                }
            },
            'cristallo-murano': {
                name: 'Cristallo Murano - New Arrival',
                category: 'Natural Quartzite',
                price: '$5,200',
                badge: 'Designer Choice',
                images: [
                    'assets/marbles/Cristallo_Murano_Quartzite/Cristallo_Murano_Quartzite.jpg',
                    'assets/marbles/Cristallo_Murano_Quartzite/Cristallo_Murano_Quartzite_(2).jpg',
                    'assets/marbles/Cristallo_Murano_Quartzite/Cristallo_Murano_Quartzite_(3).jpg'
                ],
                description: `
                    <p>Inspired by the legendary glass artisans of Venice, Cristallo Murano Quartzite features a transparent white appearance with exceptional clarity and glass-like qualities. This designer-favorite stone brings an artistic, refined aesthetic to high-end projects.</p>
                    <p>The crystalline structure and unique translucency create depth and dimension, making it a stunning choice for both contemporary and classical design schemes.</p>
                `,
                specs: {
                    material: 'Natural Quartzite',
                    origin: 'Brazil',
                    color: 'Transparent White with Glass-like Clarity',
                    finish: 'Polished, Honed',
                    size: 'Slab: 125" x 75" (approx.)',
                    thickness: '2cm or 3cm',
                    use: 'Kitchen Countertops, Waterfall Islands, Backsplashes',
                    availability: 'In Stock'
                }
            },
            'crystal-white': {
                name: 'Crystal White - Sold Out',
                category: 'Natural Quartzite',
                price: '$6,400',
                badge: 'Bright & Clean',
                images: [
                    'assets/marbles/Crystal_White__Quartzite/Crystal_White__Quartzite.jpg',
                    'assets/marbles/Crystal_White__Quartzite/Crystal_White__Quartzite_(2).jpg',
                    'assets/marbles/Crystal_White__Quartzite/Crystal_White__Quartzite_(3).jpg'
                ],
                description: `
                    <p>Illuminate your space with Crystal White Quartzite, a pure white stone featuring natural crystalline sparkle that catches and reflects light beautifully. This bright, clean quartzite creates an airy, spacious feel while offering exceptional durability.</p>
                    <p>Perfect for modern, minimalist designs or as a fresh backdrop for colorful décor, Crystal White combines pristine aesthetics with the practical benefits of quartzite's hardness and resistance to wear.</p>
                `,
                specs: {
                    material: 'Natural Quartzite',
                    origin: 'Brazil',
                    color: 'Pure White with Crystalline Sparkle',
                    finish: 'Polished, Honed',
                    size: 'Slab: 125" x 75" (approx.)',
                    thickness: '2cm or 3cm',
                    use: 'Kitchen Countertops, Bathrooms, Clean Modern Spaces',
                    availability: 'In Stock'
                }
            },
            'blanco-crema-quartzite': {
                name: 'Blanco Crema Quartzite',
                category: 'Natural Quartzite',
                price: '$3,400',
                badge: 'Warm Tones',
                images: [
                    'assets/marbles/Blanco_Crema_Quartzite/Blanco_Crema_Quartzite.jpg',
                    //'assets/marbles/Blanco_Crema_Quartzite/Blanco_Crema_Quartzite_(2).jpg',
                    //'assets/marbles/Blanco_Crema_Quartzite/Blanco_Crema_Quartzite_(3).jpg'
                ],
                description: `
                    <p>Embrace the warm sophistication of Blanco Crema Quartzite, featuring soft cream tones with gentle beige undertones that create a welcoming, inviting atmosphere. This versatile quartzite offers the perfect balance of elegance and practicality.</p>
                    <p>The subtle color variations and natural veining add depth and character, while the quartzite's superior durability ensures your surfaces remain beautiful for years to come.</p>
                `,
                specs: {
                    material: 'Natural Quartzite',
                    origin: 'Spain',
                    color: 'Cream with Warm Beige Undertones',
                    finish: 'Polished, Honed, Leathered',
                    size: 'Slab: 120" x 75" (approx.)',
                    thickness: '2cm or 3cm',
                    use: 'Kitchen Countertops, Bathroom Vanities, Fireplaces',
                    availability: 'In Stock'
                }
            },
            'kalahari': {
                name: 'Kalahari',
                category: 'Natural Quartzite',
                price: '$3,400',
                badge: 'Earth Tones',
                images: [
                    'assets/marbles/Kalahari_Quartzite/Kalahari_Quartzite.jpg',
                    'assets/marbles/Kalahari_Quartzite/Kalahari_Quartzite_(2).jpg',
                    'assets/marbles/Kalahari_Quartzite/Kalahari_Quartzite_(3).jpg'
                ],
                description: `
                    <p>Journey to the heart of Africa with Kalahari Quartzite, a desert-inspired stone featuring warm sandy tones and natural veining that evokes the beauty of ancient landscapes. This earthy quartzite brings organic warmth to contemporary and traditional spaces alike.</p>
                    <p>The rich, layered coloration and natural patterns create visual interest and depth, making each installation unique while maintaining the durability that makes quartzite ideal for high-traffic areas.</p>
                `,
                specs: {
                    material: 'Natural Quartzite',
                    origin: 'Brazil',
                    color: 'Warm Sandy Tones with Natural Veining',
                    finish: 'Polished, Leathered',
                    size: 'Slab: 125" x 75" (approx.)',
                    thickness: '2cm or 3cm',
                    use: 'Kitchen Countertops, Outdoor Kitchens, Fireplaces',
                    availability: 'In Stock'
                }
            },
            'magblanc': {
                name: 'Magblanc',
                category: 'Natural Quartzite',
                price: '$1,650',
                badge: 'Elegant',
                images: [
                    'assets/marbles/MAGBLANC_Quartzite/MAGBLANC_Quartzite.jpg',
                    //'assets/marbles/MAGBLANC_Quartzite/MAGBLANC_Quartzite_(2).jpg',
                    'assets/marbles/MAGBLANC_Quartzite/MAGBLANC_Quartzite_(3).jpg'
                ],
                description: `
                    <p>Discover the refined elegance of Magblanc Quartzite, featuring sophisticated white tones with subtle grey movements that create a timeless, versatile aesthetic. This elegant quartzite is perfect for modern, minimalist designs that demand both beauty and durability.</p>
                    <p>The clean, contemporary appearance pairs beautifully with a wide range of design styles, while the natural stone's inherent strength ensures lasting performance in even the busiest spaces.</p>
                `,
                specs: {
                    material: 'Natural Quartzite',
                    origin: 'Brazil',
                    color: 'White with Subtle Grey Movements',
                    finish: 'Polished, Honed',
                    size: 'Slab: 125" x 75" (approx.)',
                    thickness: '2cm or 3cm',
                    use: 'Kitchen Countertops, Bathroom Surfaces, Modern Interiors',
                    availability: 'In Stock'
                }
            },
            'macabaus': {
                name: 'Macabaus',
                category: 'Natural Quartzite',
                price: '$3,800',
                badge: 'Unique',
                images: [
                    'assets/marbles/Macabaus_Quartzite/Macabaus__Quartzite.jpg',
                    'assets/marbles/Macabaus_Quartzite/Macabaus__Quartzite_(2).jpg',
                    'assets/marbles/Macabaus_Quartzite/Macabaus__Quartzite_(3).jpg'
                ],
                description: `
                    <p>Make a bold statement with Macabaus Quartzite, a distinctive stone featuring dramatic patterns and rich color variations that create immediate visual impact. This unique quartzite is ideal for those seeking to create spaces that stand out and make lasting impressions.</p>
                    <p>The complex interplay of colors and patterns ensures that no two slabs are alike, offering truly bespoke surfaces that become the centerpiece of any design.</p>
                `,
                specs: {
                    material: 'Natural Quartzite',
                    origin: 'Brazil',
                    color: 'Bold Patterns with Rich Color Variations',
                    finish: 'Polished, Leathered',
                    size: 'Slab: 120" x 75" (approx.)',
                    thickness: '2cm or 3cm',
                    use: 'Kitchen Islands, Statement Walls, Bar Tops',
                    availability: 'In Stock'
                }
            },
            'sandalus': {
                name: 'Sandalus',
                category: 'Natural Quartzite',
                price: '$7,100',
                badge: 'Sold Out!!',
                images: [
                    'assets/marbles/Sandalus_Quartzite/Sandalus_Quartzite.jpg',
                    'assets/marbles/Sandalus_Quartzite/Sandalus_Quartzite_(2).jpg',
                    'assets/marbles/Sandalus_Quartzite/Sandalus_Quartzite_(3).jpg'
                ],
                description: `
                    <p>Connect with nature through Sandalus Quartzite, an organic stone featuring flowing patterns that evoke natural landscapes and geological formations. This beautiful quartzite brings the tranquility and majesty of the natural world into interior spaces.</p>
                    <p>The soft, harmonious color palette and graceful veining create serene, sophisticated environments perfect for creating peaceful retreats and spa-like bathrooms.</p>
                `,
                specs: {
                    material: 'Natural Quartzite',
                    origin: 'Brazil',
                    color: 'Flowing Patterns with Natural Landscape Tones',
                    finish: 'Polished, Honed, Leathered',
                    size: 'Slab: 125" x 75" (approx.)',
                    thickness: '2cm or 3cm',
                    use: 'Bathroom Vanities, Spa Installations, Nature-Inspired Spaces',
                    availability: 'In Stock'
                }
            },
            'alpine-sc': {
                name: 'Alpine SC',
                category: 'Pegmatite Granite',
                price: '$7,700',
                badge: 'Mountain Beauty',
                images: [
                    'assets/marbles/ALPINE_SC_Pegmatite_granite/ALPINE_SC_Pegmatite_granite.jpg',
                    'assets/marbles/ALPINE_SC_Pegmatite_granite/ALPINE_SC_Pegmatite_granite_(2).jpg',
                    'assets/marbles/ALPINE_SC_Pegmatite_granite/ALPINE_SC_Pegmatite_granite_(3).jpg'
                ],
                description: `
                    <p>Embrace the majestic beauty of Alpine SC Pegmatite Granite, a distinctive stone featuring alpine-inspired patterns that evoke snow-capped peaks and mountain landscapes. This exceptional granite combines dramatic aesthetics with the legendary durability granite is known for.</p>
                    <p>Perfect for both residential and commercial applications, Alpine SC offers exceptional resistance to heat, scratching, and staining, making it ideal for high-performance surfaces that need to look stunning for decades.</p>
                `,
                specs: {
                    material: 'Pegmatite Granite',
                    origin: 'United States',
                    color: 'Alpine-Inspired Patterns with Mountain Tones',
                    finish: 'Polished, Honed, Leathered',
                    size: 'Slab: 120" x 75" (approx.)',
                    thickness: '2cm or 3cm',
                    use: 'Kitchen Countertops, Outdoor Kitchens, Commercial Applications',
                    availability: 'In Stock'
                }
            }
        };
        */

        // Get product from URL parameter
        function getProductFromURL() {
            const urlParams = new URLSearchParams(window.location.search);
            return urlParams.get('product') || 'calcatta-viola';
        }

        // Load product data
        function loadProductData() {
            // Product data is already rendered server-side in PHP, no need to load
            // Thumbnails are generated in PHP and sent to the client
        }

        // Track current image index
        let currentImageIndex = 0;
        let currentProductImages = [];

        // Helper function to check if source is a video
        function isVideo(src) {
            return src.match(/\.(mp4|webm|ogg)$/i) !== null;
        }

        // Change image/video function
        function changeImage(mediaSrc, element) {
            const mainImage = document.getElementById('mainImage');
            const mainVideo = document.getElementById('mainVideo');

            if (isVideo(mediaSrc)) {
                // Show video, hide image
                mainImage.style.display = 'none';
                mainVideo.style.display = 'block';
                mainVideo.src = mediaSrc;
                mainVideo.load();
                mainVideo.play();
            } else {
                // Show image, hide video
                mainVideo.style.display = 'none';
                mainImage.style.display = 'block';
                mainImage.src = mediaSrc;
            }

            // Update current index
            currentImageIndex = currentProductImages.indexOf(mediaSrc);

            // Remove active class from all thumbnails
            document.querySelectorAll('.thumbnail').forEach(thumb => {
                thumb.classList.remove('active');
            });

            // Add active class to clicked thumbnail
            if (element) {
                element.classList.add('active');
            }
        }

        // Navigate images on main page
        function navigateImage(direction) {
            if (currentProductImages.length === 0) return;

            currentImageIndex += direction;

            // Loop around
            if (currentImageIndex < 0) {
                currentImageIndex = currentProductImages.length - 1;
            } else if (currentImageIndex >= currentProductImages.length) {
                currentImageIndex = 0;
            }

            const newMedia = currentProductImages[currentImageIndex];
            const mainImage = document.getElementById('mainImage');
            const mainVideo = document.getElementById('mainVideo');

            if (isVideo(newMedia)) {
                // Show video, hide image
                mainImage.style.display = 'none';
                mainVideo.style.display = 'block';
                mainVideo.src = newMedia;
                mainVideo.load();
                mainVideo.play();
            } else {
                // Show image, hide video
                mainVideo.style.display = 'none';
                mainImage.style.display = 'block';
                mainImage.src = newMedia;
            }

            // Update active thumbnail
            const thumbnails = document.querySelectorAll('.thumbnail');
            thumbnails.forEach((thumb, index) => {
                if (index === currentImageIndex) {
                    thumb.classList.add('active');
                } else {
                    thumb.classList.remove('active');
                }
            });
        }

        // Open fullscreen modal
        function openFullscreenModal() {
            const mainImage = document.getElementById('mainImage');
            const mainVideo = document.getElementById('mainVideo');
            const modal = document.getElementById('fullscreenModal');
            const modalImage = document.getElementById('modalImage');
            const modalVideo = document.getElementById('modalVideo');

            // Check if currently showing video or image
            if (mainVideo.style.display === 'block') {
                // Show video in modal
                modalImage.style.display = 'none';
                modalVideo.style.display = 'block';
                modalVideo.src = mainVideo.src;
                modalVideo.load();
                modalVideo.play();
            } else {
                // Show image in modal
                modalVideo.style.display = 'none';
                modalImage.style.display = 'block';
                modalImage.src = mainImage.src;
            }

            modal.classList.add('active');

            // Prevent body scroll when modal is open
            document.body.style.overflow = 'hidden';
        }

        // Close fullscreen modal
        function closeFullscreenModal() {
            const modal = document.getElementById('fullscreenModal');
            modal.classList.remove('active');

            // Restore body scroll
            document.body.style.overflow = 'auto';
        }

        // Navigate images in modal
        function navigateModalImage(direction) {
            if (currentProductImages.length === 0) return;

            currentImageIndex += direction;

            // Loop around
            if (currentImageIndex < 0) {
                currentImageIndex = currentProductImages.length - 1;
            } else if (currentImageIndex >= currentProductImages.length) {
                currentImageIndex = 0;
            }

            const newMedia = currentProductImages[currentImageIndex];
            const mainImage = document.getElementById('mainImage');
            const mainVideo = document.getElementById('mainVideo');
            const modalImage = document.getElementById('modalImage');
            const modalVideo = document.getElementById('modalVideo');

            if (isVideo(newMedia)) {
                // Show video in both modal and main
                modalImage.style.display = 'none';
                modalVideo.style.display = 'block';
                modalVideo.src = newMedia;
                modalVideo.load();
                modalVideo.play();

                mainImage.style.display = 'none';
                mainVideo.style.display = 'block';
                mainVideo.src = newMedia;
                mainVideo.load();
                mainVideo.play();
            } else {
                // Show image in both modal and main
                modalVideo.style.display = 'none';
                modalImage.style.display = 'block';
                modalImage.src = newMedia;

                mainVideo.style.display = 'none';
                mainImage.style.display = 'block';
                mainImage.src = newMedia;
            }

            // Update active thumbnail
            const thumbnails = document.querySelectorAll('.thumbnail');
            thumbnails.forEach((thumb, index) => {
                if (index === currentImageIndex) {
                    thumb.classList.add('active');
                } else {
                    thumb.classList.remove('active');
                }
            });
        }

        // Close modal with Escape key
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') {
                closeFullscreenModal();
            } else if (e.key === 'ArrowLeft') {
                navigateModalImage(-1);
            } else if (e.key === 'ArrowRight') {
                navigateModalImage(1);
            }
        });

        // Close modal when clicking outside the image
        document.getElementById('fullscreenModal').addEventListener('click', function (e) {
            if (e.target === this || e.target.classList.contains('modal-content-wrapper')) {
                closeFullscreenModal();
            }
        });

        // Trade verification status from server
        const TRADE_VERIFIED = <?php echo json_encode($tradeVerified); ?>;
        const TRADE_PROFESSION = <?php echo json_encode($verifiedLeadData['profession'] ?? null); ?>;

        // Configuration
        const SESSION_TIMEOUT_MS = 2 * 60 * 1000; // 2 minutes - can be changed here
        let userVerificationData = null;
        let sessionTimeoutId = null;

        // Function to set session timeout
        function setSessionTimeout() {
            // Clear any existing timeout
            if (sessionTimeoutId) {
                clearTimeout(sessionTimeoutId);
            }

            // Set new timeout to clear session
            sessionTimeoutId = setTimeout(() => {
                console.log('Session timeout reached - clearing user verification');
                clearUserSessionDetail();
            }, SESSION_TIMEOUT_MS);
        }

        window.addEventListener('priceUpdated', (e) => {
            console.log('Price Updated on detail page:', e.detail);
            userVerificationData = e.detail;

            // Show price quote button after user data collected
            const priceQuoteBtn = document.getElementById('price-quote-btn');
            if (priceQuoteBtn) {
                priceQuoteBtn.style.display = 'block';
            }

            // Update the main product price display
            updateDetailPagePrice(e.detail);

            // Set session timeout (disabled - no auto-clear)
            // setSessionTimeout();
        });

        // Handle trade user verification via URL token
        function handleTradeVerification() {
            if (!TRADE_VERIFIED) {
                console.log('Trade verification not active');
                return;
            }

            if (!TRADE_PROFESSION) {
                console.log('Trade profession not found');
                return;
            }

            console.log('Trade user verified - fetching pricing discount for profession:', TRADE_PROFESSION);

            // Fetch the discount for the specific profession (designer, builder, or fabricator)
            fetch(`/api/pricing-api.php?action=get_role_discount&role=${TRADE_PROFESSION}`)
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        console.log(`${TRADE_PROFESSION} discount fetched:`, data.discount_percentage);

                        // Create verification data with profession-specific discount
                        const verificationData = {
                            discount: data.discount_percentage,
                            basePrice: null,  // basePrice is extracted from product data
                            role: TRADE_PROFESSION
                        };

                        // Store in sessionStorage for persistence
                        sessionStorage.setItem('userVerification', JSON.stringify(verificationData));
                        userVerificationData = verificationData;

                        // Update price on this page
                        updateDetailPagePrice(verificationData);

                        // Set session timeout
                        setSessionTimeout();
                    } else {
                        console.error('Failed to fetch discount:', data.message);
                    }
                })
                .catch(error => {
                    console.error('Error fetching discount:', error);
                });
        }

        // Restore prices from localStorage on page load
        function restoreSessionData() {
            const savedData = localStorage.getItem('userVerification');
            if (savedData) {
                try {
                    const verificationData = JSON.parse(savedData);
                    console.log('Restoring session data:', verificationData);

                    // If saved data exists, check if homeowner is still in leads
                    if (verificationData.email && verificationData.customerType === 'homeowner') {
                        checkReturningHomeowner(verificationData.email, verificationData);
                    } else {
                        userVerificationData = verificationData;
                        updateDetailPagePrice(verificationData);
                    }
                } catch (e) {
                    console.error('Error restoring session data:', e);
                    localStorage.removeItem('userVerification');
                }
            }
        }

        // Check if homeowner exists in leads table
        function checkReturningHomeowner(email, fallbackData) {
            console.log('Checking if homeowner exists:', email);

            fetch('/api/check-returning-user.php?action=check_returning_homeowner', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: 'email=' + encodeURIComponent(email)
            })
                .then(response => response.json())
                .then(data => {
                    if (data.success && data.is_returning) {
                        console.log('Homeowner found in leads - showing pricing');

                        // Homeowner exists, use stored verification data
                        userVerificationData = fallbackData;
                        updateDetailPagePrice(fallbackData);
                    } else {
                        console.log('Homeowner not found - require verification');
                        localStorage.removeItem('userVerification');
                    }
                })
                .catch(err => {
                    console.error('Error checking homeowner:', err);
                    // On error, still show prices if data exists
                    userVerificationData = fallbackData;
                    updateDetailPagePrice(fallbackData);
                });
        }

        function updateDetailPagePrice(verificationData) {
            const { discount, basePrice, role } = verificationData;
            const productBasePrice = <?php echo $product['price'] ?? 0; ?>;

            // Show floating clear button
            const floatingBtn = document.getElementById('floatingClearBtn');
            if (floatingBtn) {
                floatingBtn.classList.add('visible');
            }

            // Calculate discounted price
            const discountAmount = productBasePrice * (discount / 100);
            const discountedPrice = productBasePrice - discountAmount;

            // Find and update the Get Price Quote button
            const getPriceBtn = document.querySelector('.cta-btn.primary');
            if (getPriceBtn && getPriceBtn.textContent.includes('Get Price')) {
                const priceDisplay = document.createElement('div');
                priceDisplay.className = 'personalized-price-detail';
                // Store the button element reference so we can restore it later
                priceDisplay.setAttribute('data-original-button', 'true');
                priceDisplay.innerHTML = `
                    <div style="text-align: center; padding: 20px 40px; border-radius: 30px; background: linear-gradient(135deg, #b3a08e 0%, #9d8b7a 100%); color: white;">
                        <div style="font-size: 2.5rem; font-weight: 700; letter-spacing: -1px;">
                            $${discountedPrice.toFixed(0)}
                        </div>
                    </div>
                `;

                // Store reference to original button HTML
                priceDisplay.setAttribute('data-original-button-html', getPriceBtn.outerHTML);

                // Find the parent container and replace the button
                const buttonContainer = getPriceBtn.parentElement;
                if (buttonContainer) {
                    getPriceBtn.replaceWith(priceDisplay);
                }
            }
        }

        // Function to clear user session and revert price
        function clearUserSessionDetail() {
            console.log('Clearing user verification session on detail page');

            // Hide floating clear button
            const floatingBtn = document.getElementById('floatingClearBtn');
            if (floatingBtn) {
                floatingBtn.classList.remove('visible');
            }

            // Remove from localStorage
            localStorage.removeItem('userVerification');
            userVerificationData = null;

            // Revert personalized price back to button
            const priceDisplay = document.querySelector('.personalized-price-detail');
            if (priceDisplay) {
                const originalButtonHtml = priceDisplay.getAttribute('data-original-button-html');
                if (originalButtonHtml) {
                    priceDisplay.outerHTML = originalButtonHtml;
                    console.log('Price reverted to button');
                }
            }

            console.log('User session cleared on detail page');
        }

        // Make clearUserSessionDetail globally available
        window.clearUserSessionDetail = clearUserSessionDetail;

        // Restore prices from sessionStorage when page loads
        document.addEventListener('DOMContentLoaded', function () {
            // First, restore session data if available
            restoreSessionData();

            // Handle trade verification if user came via token link
            handleTradeVerification();

            // Initialize images array for navigation
            currentProductImages = [
                '<?php
                    $path = $product['main_image'];
                    if (!str_starts_with($path, '/')) {
                        $path = '/' . $path;
                    }
                    echo esc($path);
                ?>'
                <?php foreach ($images as $image): ?>
                , '<?php
                    $path = $image['image_path'];
                    if (!str_starts_with($path, '/')) {
                        $path = '/' . $path;
                    }
                    echo esc($path);
                ?>'
                <?php endforeach; ?>
            ];
        });
    </script>

    <script src="scripts/main.js"></script>
</body>

</html>
