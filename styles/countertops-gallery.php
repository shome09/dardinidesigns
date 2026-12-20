
<?php
session_start();
require_once __DIR__ . '/includes/countertops-loader.php';
require_once __DIR__ . '/admin/db.php';

// Get filter parameter
$filter = $_GET['category'] ?? 'all';

// Get countertops
$countertops = getCountertops($filter === 'all' ? null : $filter);
$categories = getProductCategories();

// Check for verification token in URL
$verifyToken = $_GET['verify_token'] ?? null;
$tradeVerified = false;
$verifiedLeadData = null;

if ($verifyToken) {
    try {
        $db = new CountertopsDB();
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
    <title>Dardini Designs - Countertops Gallery</title>
    <link rel="stylesheet" href="styles/main.css">
    <link rel="stylesheet" href="styles/userinfo-modal.css">
    <link rel="icon" type="image/svg+xml" href="ddFavicon.svg">
    <script src="scripts/userinfo-modal.js"></script>
    <style>
        /* Category-specific styles - clean and minimal */
        .gallery-section {
            padding: 100px 0 60px;
            background: #f2f0eb;
            min-height: 100vh;
        }

        .container {
            max-width: 1400px;
            margin: 0 auto;
            padding: 0 20px;
        }

        .gallery-header {
            text-align: center;
            margin-bottom: 60px;
        }

        .gallery-title {
            font-size: 3rem;
            font-weight: 600;
            letter-spacing: 1px;
            margin-bottom: 20px;
            color: #bfa98c;
            text-transform: uppercase;
        }
        
        .gallery-subtitle {
            font-size: 1.5rem;
            font-weight: 400;
            letter-spacing: 1px;
            margin-bottom: 20px;
            color: #6d6d6d;
            text-transform: uppercase;
        }

        .gallery-description {
            font-size: 1.15rem;
            color: #6d6d6d;
            max-width: 800px;
            margin: 0 auto 40px;
            line-height: 1.6;
        }

        /* Filter Section */
        .filter-section {
            display: flex;
            justify-content: center;
            gap: 20px;
            margin-bottom: 50px;
            flex-wrap: wrap;
        }

        .filter-btn {
            padding: 12px 30px;
            background: white;
            border: 2px solid #b3a08e;
            color: #2d2926;
            font-size: 0.95rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            cursor: pointer;
            transition: all 0.3s ease;
            border-radius: 30px;
        }

        .filter-btn:hover,
        .filter-btn.active {
            background: #b3a08e;
            color: white;
            transform: translateY(-2px);
            box-shadow: 0 4px 15px rgba(179, 160, 142, 0.3);
        }

        /* Product Grid */
        .products-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
            gap: 30px;
            margin-bottom: 60px;
        }

        .product-card {
            background: white;
            border-radius: 12px;
            overflow: hidden;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.08);
            transition: all 0.3s ease;
            cursor: pointer;
        }

        .product-card:hover {
            transform: translateY(-8px);
            box-shadow: 0 8px 30px rgba(0, 0, 0, 0.15);
        }

        .product-image-wrapper {
            width: 100%;
            height: 280px;
            overflow: hidden;
            position: relative;
        }

        .product-image-wrapper img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            transition: transform 0.4s ease;
        }

        .product-card:hover .product-image-wrapper img {
            transform: scale(1.1);
        }

        .product-badge {
            position: absolute;
            top: 15px;
            right: 15px;
            background: linear-gradient(135deg, #b3a08e, #a58877);
            color: white;
            padding: 6px 15px;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 600;
            letter-spacing: 0.5px;
            text-transform: uppercase;
        }

        .product-info {
            padding: 25px;
        }

        .product-category {
            font-size: 0.85rem;
            color: #b3a08e;
            text-transform: uppercase;
            letter-spacing: 1px;
            margin-bottom: 8px;
            font-weight: 600;
        }

        .product-title {
            font-size: 1.5rem;
            font-weight: 600;
            color: #222;
            margin-bottom: 12px;
            letter-spacing: 0.3px;
        }

        .product-description {
            font-size: 0.95rem;
            color: #666;
            line-height: 1.5;
            margin-bottom: 15px;
        }

        .product-meta {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding-top: 15px;
            border-top: 1px solid #e5e5e5;
        }

        .product-price {
            display: none;
            font-size: 1.3rem;
            font-weight: 700;
            color: #b3a08e;
        }

        .view-details-btn {
            padding: 8px 20px;
            background: transparent;
            border: 2px solid #b3a08e;
            color: #b3a08e;
            font-size: 0.85rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            cursor: pointer;
            transition: all 0.3s ease;
            border-radius: 20px;
        }

        .view-details-btn:hover {
            background: #b3a08e;
            color: white;
        }

        .get-price-btn {
            padding: 8px 20px;
            background: #b3a08e;
            border: 2px solid #b3a08e;
            color: white;
            font-size: 0.85rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            cursor: pointer;
            transition: all 0.3s ease;
            border-radius: 20px;
            margin-left: 10px;
        }

        .get-price-btn:hover {
            background: #a58877;
            border-color: #a58877;
            box-shadow: 0 4px 12px rgba(179, 160, 142, 0.3);
        }

        /* Responsive Design */
        @media (max-width: 768px) {
            .gallery-section {
                padding: 80px 0 40px;
            }

            .gallery-title {
                font-size: 2.2rem;
            }

            .gallery-description {
                font-size: 1rem;
            }

            .products-grid {
                grid-template-columns: repeat(auto-fill, minmax(250px, 1fr));
                gap: 20px;
            }

            .filter-section {
                gap: 10px;
            }

            .filter-btn {
                padding: 10px 20px;
                font-size: 0.85rem;
            }
        }

        @media (max-width: 480px) {
            .gallery-title {
                font-size: 1.8rem;
            }

            .products-grid {
                grid-template-columns: 1fr;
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

    <!-- Gallery Section -->
    <section class="gallery-section">
        <div class="container">
            <div class="gallery-header">
                <h1 class="gallery-title">Dardini Slab Garden</h1>
                <p class="gallery-description">
                    Discover our curated selection of premium natural stone and engineered surfaces. Each piece is
                    carefully selected for its unique beauty, durability, and timeless elegance.
                </p>
                <!-- <h3 class="gallery-subtitle"><i>Trade Partners ask about our wholesale pricing</i></h3> -->
            </div>

            <!-- Filter Section -->
            <div class="filter-section">
                <button class="filter-btn <?php echo $filter === 'all' ? 'active' : ''; ?>"
                    onclick="window.location.href='?category=all'">All</button>
                <?php foreach ($categories as $cat): ?>
                    <button class="filter-btn <?php echo $filter === strtolower($cat) ? 'active' : ''; ?>"
                        onclick="window.location.href='?category=<?php echo urlencode($cat); ?>'">
                        <?php echo htmlspecialchars($cat); ?>
                    </button>
                <?php endforeach; ?>
            </div>

            <!-- Products Grid -->
            <div class="products-grid">
                <?php foreach ($countertops as $product): ?>
                <div class="product-card" data-category="<?php echo strtolower(esc($product['category'])); ?>"
                    onclick="window.location.href='countertop-detail.php?product=<?php echo urlencode($product['slug']); ?>';">
                    <div class="product-image-wrapper">
                        <?php
                            $imagePath = $product['main_image'];
                            // Ensure path is absolute (starts with /)
                            if (!str_starts_with($imagePath, '/')) {
                                $imagePath = '/' . $imagePath;
                            }
                        ?>
                        <img src="<?php echo esc($imagePath); ?>" alt="<?php echo esc($product['name']); ?>">
                        <span class="product-badge"><?php echo esc($product['badge']); ?></span>
                    </div>
                    <div class="product-info">
                        <div class="product-category"><?php echo esc($product['product_category_label']); ?></div>
                        <h3 class="product-title"><?php echo esc($product['name']); ?></h3>
                        <p class="product-description">
                            <?php echo esc($product['short_description']); ?>
                        </p>
                        <div class="product-meta">
                            <button class="view-details-btn">View Details</button>
                            <button class="get-price-btn" id="price-btn-<?php echo $product['id']; ?>" onclick="event.stopPropagation(); openPriceModal(<?php echo htmlspecialchars(json_encode(['id' => $product['id'], 'name' => $product['name'], 'price' => $product['price'], 'slug' => $product['slug']])); ?>)" style="display: none;">Get Price</button>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
                <!-- Static Products Below - Can be removed after migration -->
                <!-- Product 1 -->
                <!-- <div class="product-card" data-category="marble"
                    onclick="window.location.href='countertop-detail.html?product=calcatta-viola'">
                    <div class="product-image-wrapper">
                        <img src="assets/marbles/Calcatta_ViolaMARBLE/Calcatta_Viola_MARBLE.jpg" alt="Calcatta Viola Marble">
                        <span class="product-badge">In Stock</span>
                    </div>
                    <div class="product-info">
                        <div class="product-category">Natural Marble</div>
                        <h3 class="product-title">Calcatta Viola</h3>
                        <p class="product-description">
                            Stunning white marble with dramatic purple-grey veining. Perfect for creating statement
                            countertops.
                        </p>
                        <div class="product-meta">
                            <span class="product-price">$5,000</span>
                            <button class="view-details-btn">View Details</button>
                        </div>
                    </div>
                </div> -->

                <!-- Product 2 -->
                <!-- <div class="product-card" data-category="marble"
                    onclick="window.location.href='countertop-detail.html?product=blanco-crema'">
                    <div class="product-image-wrapper">
                        <img src="assets/slabs/Blancocrema2.jpg" alt="Blanco Crema Marble">
                        <span class="product-badge">In Stock</span>
                    </div>
                    <div class="product-info">
                        <div class="product-category">Natural Quartzite</div>
                        <h3 class="product-title">Blanco Crema</h3>
                        <p class="product-description">
                            Elegant cream-toned marble with subtle veining, offering warmth and sophistication.
                        </p>
                        <div class="product-meta">
                            <span class="product-price">$1,600</span>
                            <button class="view-details-btn">View Details</button>
                        </div>
                    </div>
                </div> -->

                <!-- Product 3 -->
                <!-- <div class="product-card" data-category="granite"
                    onclick="window.location.href='countertop-detail.html?product=galaxy-black'">
                    <div class="product-image-wrapper">
                        <img src="assets/ddwithoutText/main2.jpg" alt="Galaxy Black Granite">
                        <span class="product-badge">Popular</span>
                    </div>
                    <div class="product-info">
                        <div class="product-category">Natural Granite</div>
                        <h3 class="product-title">Galaxy Black</h3>
                        <p class="product-description">
                            Deep black granite with golden flecks, creating a luxurious night sky effect.
                        </p>
                        <div class="product-meta">
                            <span class="product-price">$4,200</span>
                            <button class="view-details-btn">View Details</button>
                        </div>
                    </div>
                </div> -->

                <!-- Product 4 -->
                <!-- <div class="product-card" data-category="quartzite"
                    onclick="window.location.href='countertop-detail.html?product=taj-mahal'">
                    <div class="product-image-wrapper">
                        <img src="assets/shop/counterTopsAll.jpeg" alt="Taj Mahal Quartzite">
                        <span class="product-badge">Premium</span>
                    </div>
                    <div class="product-info">
                        <div class="product-category">Natural Quartzite</div>
                        <h3 class="product-title">Taj Mahal</h3>
                        <p class="product-description">
                            Soft white and gold tones with delicate veining, combining beauty with durability.
                        </p>
                        <div class="product-meta">
                            <span class="product-price">$5,800</span>
                            <button class="view-details-btn">View Details</button>
                        </div>
                    </div>
                </div> -->

                <!-- Product 5 -->
                <!-- <div class="product-card" data-category="marble"
                    onclick="window.location.href='countertop-detail.html?product=carrara-white'">
                    <div class="product-image-wrapper">
                        <img src="assets/ddwithoutText/main2.jpg" alt="Carrara White Marble">
                    </div>
                    <div class="product-info">
                        <div class="product-category">Natural Marble</div>
                        <h3 class="product-title">Carrara White</h3>
                        <p class="product-description">
                            Classic Italian marble with soft grey veining, a timeless choice for elegant spaces.
                        </p>
                        <div class="product-meta">
                            <span class="product-price">$4,500</span>
                            <button class="view-details-btn">View Details</button>
                        </div>
                    </div>
                </div> -->

                <!-- Product 6 -->
                <!-- <div class="product-card" data-category="quartz"
                    onclick="window.location.href='countertop-detail.html?product=calacatta-laza'">
                    <div class="product-image-wrapper">
                        <img src="assets/shop/blancaCrema.jpeg" alt="Calacatta Laza Quartz">
                        <span class="product-badge">New</span>
                    </div>
                    <div class="product-info">
                        <div class="product-category">Engineered Quartz</div>
                        <h3 class="product-title">Calacatta Laza</h3>
                        <p class="product-description">
                            Engineered quartz with marble-like veining, offering low maintenance and durability.
                        </p>
                        <div class="product-meta">
                            <span class="product-price">$3,800</span>
                            <button class="view-details-btn">View Details</button>
                        </div>
                    </div>
                </div> -->

                <!-- Product 7 -->
                <!-- <div class="product-card" data-category="granite"
                    onclick="window.location.href='countertop-detail.html?product=absolute-black'">
                    <div class="product-image-wrapper">
                        <img src="assets/ddwithoutText/main2.jpg" alt="Absolute Black Granite">
                    </div>
                    <div class="product-info">
                        <div class="product-category">Natural Granite</div>
                        <h3 class="product-title">Absolute Black</h3>
                        <p class="product-description">
                            Pure black granite with minimal variation, perfect for modern and contemporary designs.
                        </p>
                        <div class="product-meta">
                            <span class="product-price">$3,600</span>
                            <button class="view-details-btn">View Details</button>
                        </div>
                    </div>
                </div> -->

                <!-- Product 8 -->
                <!-- <div class="product-card" data-category="quartzite"
                    onclick="window.location.href='countertop-detail.html?product=sea-pearl'">
                    <div class="product-image-wrapper">
                        <img src="assets/shop/calcattaViola.jpeg" alt="Sea Pearl Quartzite">
                        <span class="product-badge">Exclusive</span>
                    </div>
                    <div class="product-info">
                        <div class="product-category">Natural Quartzite</div>
                        <h3 class="product-title">Sea Pearl</h3>
                        <p class="product-description">
                            Luminous white quartzite with subtle gold and grey veining, reminiscent of ocean waves.
                        </p>
                        <div class="product-meta">
                            <span class="product-price">$6,500</span>
                            <button class="view-details-btn">View Details</button>
                        </div>
                    </div>
                </div> -->

                <!-- Product 9 -->
                <!-- <div class="product-card" data-category="quartz"
                    onclick="window.location.href='countertop-detail.html?product=statuario-maximus'">
                    <div class="product-image-wrapper">
                        <img src="assets/shop/counterTopsAll.jpeg" alt="Statuario Maximus Quartz">
                    </div>
                    <div class="product-info">
                        <div class="product-category">Engineered Quartz</div>
                        <h3 class="product-title">Statuario Maximus</h3>
                        <p class="product-description">
                            Bold white quartz with dramatic grey veining, combining the look of marble with quartz
                            strength.
                        </p>
                        <div class="product-meta">
                            <span class="product-price">$4,100</span>
                            <button class="view-details-btn">View Details</button>
                        </div>
                    </div>
                </div> -->

                <!-- Product 10 - Bianco Superiore Quartzite -->
                <!-- <div class="product-card" data-category="quartzite"
                    onclick="window.location.href='countertop-detail.html?product=bianco-superiore'">
                    <div class="product-image-wrapper">
                        <img src="assets/marbles/BIANCO_SUPERIORE_Quartzite/bianco_1.jpg" alt="Bianco Superiore Quartzite">
                        <span class="product-badge">SOLD OUT</span>
                    </div>
                    <div class="product-info">
                        <div class="product-category">Natural Quartzite</div>
                        <h3 class="product-title">Bianco Superiore</h3>
                        <p class="product-description">
                            Luxurious white quartzite with delicate grey veining, offering exceptional durability and elegance.
                        </p>
                        <div class="product-meta">
                            <span class="product-price">$6,000</span>
                            <button class="view-details-btn">View Details</button>
                        </div>
                    </div>
                </div> -->

                <!-- Product 11 - Blue Velvet Quartzite -->
                <!-- <div class="product-card" data-category="quartzite"
                    onclick="window.location.href='countertop-detail.html?product=blue-velvet'">
                    <div class="product-image-wrapper">
                        <img src="assets/marbles/Blue_velvetQuartzite/Blue_velvet_Quartzite.jpg" alt="Blue Velvet Quartzite">
                        <span class="product-badge">Exotic</span>
                    </div>
                    <div class="product-info">
                        <div class="product-category">Natural Quartzite</div>
                        <h3 class="product-title">Green Canyon</h3>
                        <p class="product-description">
                            Stunning blue-grey quartzite with unique velvet-like patterns, perfect for statement designs.
                        </p>
                        <div class="product-meta">
                            <span class="product-price">$1,800</span>
                            <button class="view-details-btn">View Details</button>
                        </div>
                    </div>
                </div> -->

                <!-- Product 12 - Dolce Vita Dolomite Marble -->
                <!-- <div class="product-card" data-category="marble"
                    onclick="window.location.href='countertop-detail.html?product=dolce-vita'">
                    <div class="product-image-wrapper">
                        <img src="assets/marbles/DOLCE_VITADOLOMITEMarble/DOLCE_VITA_DOLOMITE_Marble.jpg" alt="Dolce Vita Dolomite Marble">
                        <span class="product-badge">Exclusive</span>
                    </div>
                    <div class="product-info">
                        <div class="product-category">Dolomite Marble</div>
                        <h3 class="product-title">Dolce Vita</h3>
                        <p class="product-description">
                            Exquisite dolomite marble with soft cream tones and dramatic veining for sophisticated spaces.
                        </p>
                        <div class="product-meta">
                            <span class="product-price">$2,300</span>
                            <button class="view-details-btn">View Details</button>
                        </div>
                    </div>
                </div> -->

                <!-- Product 13 - Emerald_Porcelain -->
                <!--<div class="product-card" data-category="porcelain"-->
                <!--    onclick="window.location.href='countertop-detail.html?product=emerald-porcelain'">-->
                <!--    <div class="product-image-wrapper">-->
                <!--        <img src="assets/marbles/Emerald_Porcelain/EMARALD_porcelain_1.jpg" alt="Emerald_Porcelain">-->
                <!--        <span class="product-badge">Popular</span>-->
                <!--    </div>-->
                <!--    <div class="product-info">-->
                <!--        <div class="product-category">Premium Porcelain</div>-->
                <!--        <h3 class="product-title">Emerald_Porcelain</h3>-->
                <!--        <p class="product-description">-->
                <!--            Rich emerald-green porcelain slab with elegant patterns, combining beauty with durability.-->
                <!--        </p>-->
                <!--        <div class="product-meta">-->
                <!--            <span class="product-price">$4,900</span>-->
                <!--            <button class="view-details-btn">View Details</button>-->
                <!--        </div>-->
                <!--    </div>-->
                <!--</div>-->

                <!-- Product 14 - Italian Green Quartzite -->
                <!-- <div class="product-card" data-category="quartzite"
                    onclick="window.location.href='countertop-detail.html?product=italian-green'">
                    <div class="product-image-wrapper">
                        <img src="assets/marbles/ItalianGreenQuartzite/Italian_Green_Quartzite_(3).jpg" alt="Italian Green Quartzite">
                        <span class="product-badge">In Stock</span>
                    </div>
                    <div class="product-info">
                        <div class="product-category">Natural Quartzite</div>
                        <h3 class="product-title">Botanic Green</h3>
                        <p class="product-description">
                            Rare Italian green quartzite with distinctive veining, bringing natural beauty indoors.
                        </p>
                        <div class="product-meta">
                            <span class="product-price">$4,600</span>
                            <button class="view-details-btn">View Details</button>
                        </div>
                    </div>
                </div> -->

                <!-- Product 15 - Cristalita Blue Marble -->
                <!-- <div class="product-card" data-category="marble"
                    onclick="window.location.href='countertop-detail.html?product=cristalita-blue'">
                    <div class="product-image-wrapper">
                        <img src="assets/marbles/cristalita_blue_marble/2.jpg" alt="Cristalita Blue Marble">
                        <span class="product-badge">New Arrival</span>
                    </div>
                    <div class="product-info">
                        <div class="product-category">Natural Quartzite</div>
                        <h3 class="product-title">Cristalita Blue</h3>
                        <p class="product-description">
                            Mesmerizing blue marble with crystalline patterns, creating a luxurious focal point.
                        </p>
                        <div class="product-meta">
                            <span class="product-price">$1,500</span>
                            <button class="view-details-btn">View Details</button>
                        </div>
                    </div>
                </div> -->

                <!-- Product 16 - TAJ Mahal Quartzite -->
                <!-- <div class="product-card" data-category="quartzite"
                    onclick="window.location.href='countertop-detail.html?product=taj-mahal'">
                    <div class="product-image-wrapper">
                        <img src="assets/marbles/tAJ_Mahal__Quartzite/tAJ_Mahal__Quartzite.jpg" alt="TAJ Mahal Quartzite">
                        <span class="product-badge">Premium</span>
                    </div>
                    <div class="product-info">
                        <div class="product-category">Natural Quartzite</div>
                        <h3 class="product-title">Perla Santana</h3>
                        <p class="product-description">
                            Elegant cream and ivory quartzite with subtle golden veining, exuding timeless sophistication.
                        </p>
                        <div class="product-meta">
                            <span class="product-price">$1,700</span>
                            <button class="view-details-btn">View Details</button>
                        </div>
                    </div>
                </div> -->

                <!-- Product 17 - Calacatta White Marble -->
                <!-- <div class="product-card" data-category="marble"
                    onclick="window.location.href='countertop-detail.html?product=calacatta-white'">
                    <div class="product-image-wrapper">
                        <img src="assets/marbles/Calacatta_white_Marble/Calacatta_white_Marble.jpg" alt="Calacatta White Marble">
                        <span class="product-badge">Luxury</span>
                    </div>
                    <div class="product-info">
                        <div class="product-category">Natural Quartzite</div>
                        <h3 class="product-title">Calacatta White</h3>
                        <p class="product-description">
                            Classic Italian marble with bold grey veining on pristine white, a symbol of luxury.
                        </p>
                        <div class="product-meta">
                            <span class="product-price">$1,600</span>
                            <button class="view-details-btn">View Details</button>
                        </div>
                    </div>
                </div> -->



                <!-- Product 20 - Blue Moon Quartzite -->
                <!-- <div class="product-card" data-category="quartzite"
                    onclick="window.location.href='countertop-detail.html?product=blue-moon'">
                    <div class="product-image-wrapper">
                        <img src="assets/marbles/Blue_Moon_Quartzite/Blue_Moon_Quartzite.jpg" alt="Blue Moon Quartzite">
                        <span class="product-badge">Rare</span>
                    </div>
                    <div class="product-info">
                        <div class="product-category">Natural Quartzite</div>
                        <h3 class="product-title">Blue Moon</h3>
                        <p class="product-description">
                            Celestial blue quartzite with silvery highlights, reminiscent of moonlit skies.
                        </p>
                        <div class="product-meta">
                            <span class="product-price">$1,600</span>
                            <button class="view-details-btn">View Details</button>
                        </div>
                    </div>
                </div> -->

                <!-- Product 21 - Blue Onyx Translucent Marble -->
                <!-- <div class="product-card" data-category="marble"
                    onclick="window.location.href='countertop-detail.html?product=blue-onyx'">
                    <div class="product-image-wrapper">
                        <img src="assets/marbles/Blue_Onyx_Translucent_Marble/Blue_Onyx_Translucent_Marble.jpg" alt="Blue Onyx Marble">
                        <span class="product-badge">Ultra Luxury</span>
                    </div>
                    <div class="product-info">
                        <div class="product-category">Translucent Onyx</div>
                        <h3 class="product-title">Blue Onyx</h3>
                        <p class="product-description">
                            Stunning translucent blue onyx that glows when backlit, creating magical ambiance.
                        </p>
                        <div class="product-meta">
                            <span class="product-price">$1,700</span>
                            <button class="view-details-btn">View Details</button>
                        </div>
                    </div>
                </div> -->

                <!-- Product 22 - Blue Velvet Premium Quartzite -->
                <!--<div class="product-card" data-category="quartzite"-->
                <!--    onclick="window.location.href='countertop-detail.html?product=blue-velvet-premium'">-->
                <!--    <div class="product-image-wrapper">-->
                <!--        <img src="assets/marbles/Blue_Velvet_Quartzite/Blue_Velvet.jpg" alt="Blue Velvet Premium Quartzite">-->
                <!--        <span class="product-badge">Premium</span>-->
                <!--    </div>-->
                <!--    <div class="product-info">-->
                <!--        <div class="product-category">Natural Quartzite</div>-->
                <!--        <h3 class="product-title">Blue Velvet Premium</h3>-->
                <!--        <p class="product-description">-->
                <!--            Rich blue quartzite with luxurious velvet-like texture and dramatic veining patterns.-->
                <!--        </p>-->
                <!--        <div class="product-meta">-->
                <!--            <span class="product-price">$7,900</span>-->
                <!--            <button class="view-details-btn">View Details</button>-->
                <!--        </div>-->
                <!--    </div>-->
                <!--</div>-->

                

                

                <!-- Product 25 - Blanco Crema Quartzite -->
                <!--<div class="product-card" data-category="quartzite"-->
                <!--    onclick="window.location.href='countertop-detail.html?product=blanco-crema-quartzite'">-->
                <!--    <div class="product-image-wrapper">-->
                <!--        <img src="assets/marbles/Blanco_Crema_Quartzite/Blanco_Crema_Quartzite.jpg" alt="Blanco Crema Quartzite">-->
                <!--        <span class="product-badge">Warm Tones</span>-->
                <!--    </div>-->
                <!--    <div class="product-info">-->
                <!--        <div class="product-category">Natural Quartzite</div>-->
                <!--        <h3 class="product-title">Blanco Crema Quartzite</h3>-->
                <!--        <p class="product-description">-->
                <!--            Soft cream quartzite with warm beige undertones, offering durability with elegance.-->
                <!--        </p>-->
                <!--        <div class="product-meta">-->
                <!--            <span class="product-price">$3,000</span>-->
                <!--            <button class="view-details-btn">View Details</button>-->
                <!--        </div>-->
                <!--    </div>-->
                <!--</div>-->

                <!-- Product 26 - Kalahari Quartzite -->
                <!-- <div class="product-card" data-category="quartzite"
                    onclick="window.location.href='countertop-detail.html?product=kalahari'">
                    <div class="product-image-wrapper">
                        <img src="assets/marbles/Kalahari_Quartzite/Kalahari_Quartzite.jpg" alt="Kalahari Quartzite">
                        <span class="product-badge">Earth Tones</span>
                    </div>
                    <div class="product-info">
                        <div class="product-category">Natural Quartzite</div>
                        <h3 class="product-title">Kalahari</h3>
                        <p class="product-description">
                            Desert-inspired quartzite with warm sandy tones and natural veining patterns.
                        </p>
                        <div class="product-meta">
                            <span class="product-price">$3,400</span>
                            <button class="view-details-btn">View Details</button>
                        </div>
                    </div>
                </div> -->

                <!-- Product 27 - MAGBLANC Quartzite -->
                <!-- <div class="product-card" data-category="quartzite"
                    onclick="window.location.href='countertop-detail.html?product=magblanc'">
                    <div class="product-image-wrapper">
                        <img src="assets/marbles/MAGBLANC_Quartzite/MAGBLANC_Quartzite.jpg" alt="MAGBLANC Quartzite">
                        <span class="product-badge">Elegant</span>
                    </div>
                    <div class="product-info">
                        <div class="product-category">Natural Quartzite</div>
                        <h3 class="product-title">Magblanc</h3>
                        <p class="product-description">
                            Sophisticated white quartzite with subtle grey movements, perfect for modern designs.
                        </p>
                        <div class="product-meta">
                            <span class="product-price">$1,650</span>
                            <button class="view-details-btn">View Details</button>
                        </div>
                    </div>
                </div> -->

                <!-- Product 28 - Macabaus Quartzite -->
                <!-- <div class="product-card" data-category="quartzite"
                    onclick="window.location.href='countertop-detail.html?product=macabaus'">
                    <div class="product-image-wrapper">
                        <img src="assets/marbles/Macabaus_Quartzite/Macabaus__Quartzite.jpg" alt="Macabaus Quartzite">
                        <span class="product-badge">Unique</span>
                    </div>
                    <div class="product-info">
                        <div class="product-category">Natural Quartzite</div>
                        <h3 class="product-title">Macabaus</h3>
                        <p class="product-description">
                            Distinctive quartzite with bold patterns and rich color variations for dramatic effect.
                        </p>
                        <div class="product-meta">
                            <span class="product-price">$3,800</span>
                            <button class="view-details-btn">View Details</button>
                        </div>
                    </div>
                </div> -->

                <!-- Product 30 - Alpine SC Pegmatite Granite -->
                <!-- <div class="product-card" data-category="granite"
                    onclick="window.location.href='countertop-detail.html?product=alpine-sc'">
                    <div class="product-image-wrapper">
                        <img src="assets/marbles/ALPINE_SC_Pegmatite_granite/ALPINE_SC_Pegmatite_granite.jpg" alt="Alpine SC Granite">
                        <span class="product-badge">Mountain Beauty</span>
                    </div>
                    <div class="product-info">
                        <div class="product-category">Pegmatite Granite</div>
                        <h3 class="product-title">Alpine SC</h3>
                        <p class="product-description">
                            Majestic pegmatite granite with alpine-inspired patterns and exceptional durability.
                        </p>
                        <div class="product-meta">
                            <span class="product-price">$7,700</span>
                            <button class="view-details-btn">View Details</button>
                        </div>
                    </div>
                </div> -->


                <!-- Product 18 - CALACATTA Marble -->
                <!-- <div class="product-card" data-category="marble"
                    onclick="window.location.href='countertop-detail.html?product=calacatta-gold'">
                    <div class="product-image-wrapper">
                        <img src="assets/marbles/CALACATTA_Marble/CALACATTA_Marble.jpg" alt="CALACATTA Marble">
                        <span class="product-badge">Exclusive</span>
                        <span class="product-badge">New Arrival</span>
                    </div>
                    <div class="product-info">
                        <div class="product-category">Natural Marble</div>
                        <h3 class="product-title">Calacatta</h3>
                        <p class="product-description">
                            Premium white marble with striking gold and grey veining, perfect for statement pieces.
                        </p>
                        <div class="product-meta">
                            <span class="product-price">$2,300</span>
                            <button class="view-details-btn">View Details</button>
                        </div>
                    </div>
                </div> -->

                <!-- Product 19 - Deep Blue Quartzite -->
                <!-- <div class="product-card" data-category="quartzite"
                    onclick="window.location.href='countertop-detail.html?product=deep-blue'">
                    <div class="product-image-wrapper">
                        <img src="assets/marbles/DEEP_BLUE_Quartzite/DEEP_BLUE_Quartzite.jpg" alt="Deep Blue Quartzite">
                        <span class="product-badge">Exotic</span>
                        <span class="product-badge">New Arrival</span>
                    </div>
                    <div class="product-info">
                        <div class="product-category">Natural Quartzite</div>
                        <h3 class="product-title">Deep Blue</h3>
                        <p class="product-description">
                            Dramatic deep blue quartzite with swirling patterns, creating oceanic elegance.
                        </p>
                        <div class="product-meta">
                            <span class="product-price">$1,805</span>
                            <button class="view-details-btn">View Details</button>
                        </div>
                    </div>
                </div> -->


                <!-- Product 23 - Cristallo Murano Quartzite -->
                <!-- <div class="product-card" data-category="quartzite"
                    onclick="window.location.href='countertop-detail.html?product=cristallo-murano'">
                    <div class="product-image-wrapper">
                        <img src="assets/marbles/Cristallo_Murano_Quartzite/Cristallo_Murano_Quartzite.jpg" alt="Cristallo Murano Quartzite">
                        <span class="product-badge">Designer Choice</span>
                        <span class="product-badge">New Arrival</span>
                    </div>
                    <div class="product-info">
                        <div class="product-category">Translucent Cristallo</div>
                        <h3 class="product-title">Cristallo Murano</h3>
                        <p class="product-description">
                            Transparent white quartzite with glass-like clarity, inspired by Venetian art glass.
                        </p>
                        <div class="product-meta">
                            <span class="product-price">$5,200</span>
                            <button class="view-details-btn">View Details</button>
                        </div>
                    </div>
                </div> -->

                

                
                <!-- Product 29 - Sandalus Quartzite -->
                <!-- <div class="product-card" data-category="quartzite"
                    onclick="window.location.href='countertop-detail.html?product=sandalus'">
                    <div class="product-image-wrapper">
                        <img src="assets/marbles/Sandalus_Quartzite/Sandalus_Quartzite.jpg" alt="Sandalus Quartzite">
                        <span class="product-badge">Sold Out!!</span>
                    </div>
                    <div class="product-info">
                        <div class="product-category">Natural Quartzite</div>
                        <h3 class="product-title">Sandalus</h3>
                        <p class="product-description">
                            Organic quartzite with flowing patterns reminiscent of natural landscapes.
                        </p>
                        <div class="product-meta">
                            <span class="product-price">$7,100</span>
                            <button class="view-details-btn">View Details</button>
                        </div>
                    </div>
                </div> -->

                <!-- Product 24 - Crystal White Quartzite -->
                <!-- <div class="product-card" data-category="quartzite"
                    onclick="window.location.href='countertop-detail.html?product=crystal-white'">
                    <div class="product-image-wrapper">
                        <img src="assets/marbles/Crystal_White__Quartzite/Crystal_White__Quartzite.jpg" alt="Crystal White Quartzite">
                        <span class="product-badge">Bright & Clean</span>
                        <span class="product-badge">Sold Out!!</span>
                    </div>
                    <div class="product-info">
                        <div class="product-category">Natural Quartzite</div>
                        <h3 class="product-title">Crystal White</h3>
                        <p class="product-description">
                            Pure white quartzite with crystalline sparkle, bringing luminous elegance to spaces.
                        </p>
                        <div class="product-meta">
                            <span class="product-price">$6,400</span>
                            <button class="view-details-btn">View Details</button>
                        </div>
                    </div>
                </div> -->
            </div>
        </div>
    </section>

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
        // Trade verification status from server
        const TRADE_VERIFIED = <?php echo json_encode($tradeVerified); ?>;
        const TRADE_PROFESSION = <?php echo json_encode($verifiedLeadData['profession'] ?? null); ?>;

        // Filter functionality
        document.querySelectorAll('.filter-btn').forEach(button => {
            button.addEventListener('click', function () {
                // Remove active class from all buttons
                document.querySelectorAll('.filter-btn').forEach(btn => btn.classList.remove('active'));
                // Add active class to clicked button
                this.classList.add('active');

                const filter = this.getAttribute('data-filter');
                const cards = document.querySelectorAll('.product-card');

                cards.forEach(card => {
                    if (filter === 'all' || card.getAttribute('data-category') === filter) {
                        card.style.display = 'block';
                        setTimeout(() => {
                            card.style.opacity = '1';
                            card.style.transform = 'scale(1)';
                        }, 10);
                    } else {
                        card.style.opacity = '0';
                        card.style.transform = 'scale(0.9)';
                        setTimeout(() => {
                            card.style.display = 'none';
                        }, 300);
                    }
                });
            });
        });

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
                clearUserSession();
            }, SESSION_TIMEOUT_MS);
        }

        window.addEventListener('priceUpdated', (e) => {
            console.log('Price Updated:', e.detail);
            userVerificationData = e.detail;

            // Show price buttons after user data collected
            const priceButtons = document.querySelectorAll('.get-price-btn');
            priceButtons.forEach(btn => {
                btn.style.display = 'block';
            });

            // Update all product cards with personalized pricing
            updateAllSlabPrices(e.detail);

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
                            basePrice: null,  // basePrice is extracted from product data in updateAllSlabPrices
                            role: TRADE_PROFESSION
                        };

                        // Store in sessionStorage for persistence
                        sessionStorage.setItem('userVerification', JSON.stringify(verificationData));
                        userVerificationData = verificationData;

                        // Update all prices with profession-specific discount
                        updateAllSlabPrices(verificationData);

                        // Set session timeout
                        setSessionTimeout();
                    } else {
                        console.error('Failed to fetch trade discount:', data.message);
                    }
                })
                .catch(error => {
                    console.error('Error fetching trade discount:', error);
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
                        updateAllSlabPrices(verificationData);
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
                        console.log('Homeowner found in leads - showing all prices');

                        // Homeowner exists, use stored verification data
                        userVerificationData = fallbackData;
                        updateAllSlabPrices(fallbackData);
                    } else {
                        console.log('Homeowner not found - require verification');
                        localStorage.removeItem('userVerification');
                    }
                })
                .catch(err => {
                    console.error('Error checking homeowner:', err);
                    // On error, still show prices if data exists
                    userVerificationData = fallbackData;
                    updateAllSlabPrices(fallbackData);
                });
        }

        function updateAllSlabPrices(verificationData) {
            const { discount, basePrice, role } = verificationData;

            // Show floating clear button
            const floatingBtn = document.getElementById('floatingClearBtn');
            if (floatingBtn) {
                floatingBtn.classList.add('visible');
            }

            // Get all product cards
            const productCards = document.querySelectorAll('.product-card');

            productCards.forEach(card => {
                // Find the button in this card
                const getPriceBtn = card.querySelector('.get-price-btn');
                if (getPriceBtn) {
                    // Get the product data from the button's onclick attribute
                    const onclickAttr = getPriceBtn.getAttribute('onclick');
                    if (onclickAttr) {
                        // Extract the product data JSON from the onclick
                        const match = onclickAttr.match(/openPriceModal\((.*?)\)/);
                        if (match) {
                            try {
                                const productData = JSON.parse(match[1]);
                                const basePrice = productData.price;

                                // Calculate discounted price
                                const discountAmount = basePrice * (discount / 100);
                                const discountedPrice = basePrice - discountAmount;

                                // Create price pill to replace GET PRICE button
                                const pricePill = document.createElement('div');
                                pricePill.className = 'personalized-price';
                                pricePill.style.padding = '8px 20px';
                                pricePill.style.background = '#b3a08e';
                                pricePill.style.color = 'white';
                                pricePill.style.fontSize = '0.85rem';
                                pricePill.style.fontWeight = '600';
                                pricePill.style.textTransform = 'uppercase';
                                pricePill.style.letterSpacing = '0.5px';
                                pricePill.style.borderRadius = '20px';
                                pricePill.style.display = 'flex';
                                pricePill.style.alignItems = 'center';
                                pricePill.style.justifyContent = 'center';
                                pricePill.style.minWidth = '100px';
                                pricePill.style.cursor = 'pointer';
                                // Store product data so we can recreate the button later
                                pricePill.setAttribute('data-product-json', JSON.stringify(productData));
                                pricePill.textContent = '$' + discountedPrice.toFixed(0);

                                // Replace only the GET PRICE button with the price pill
                                getPriceBtn.replaceWith(pricePill);
                            } catch (e) {
                                console.error('Error parsing product data:', e);
                            }
                        }
                    }
                }
            });
        }

        // Function to clear user session and revert prices
        function clearUserSession() {
            console.log('Clearing user verification session');

            // Hide floating clear button
            const floatingBtn = document.getElementById('floatingClearBtn');
            if (floatingBtn) {
                floatingBtn.classList.remove('visible');
            }

            // Remove from localStorage
            localStorage.removeItem('userVerification');
            userVerificationData = null;

            // Revert all personalized prices back to buttons
            const priceDisplays = document.querySelectorAll('.personalized-price');
            priceDisplays.forEach(priceDiv => {
                // Get the onclick data from data attribute if available
                const onclickData = priceDiv.getAttribute('data-product-json');
                if (onclickData) {
                    try {
                        const productData = JSON.parse(onclickData);
                        const button = document.createElement('button');
                        button.className = 'get-price-btn';
                        button.onclick = function(e) {
                            e.stopPropagation();
                            openPriceModal(productData);
                        };
                        button.textContent = 'Get Price';
                        priceDiv.replaceWith(button);
                    } catch (e) {
                        console.error('Error recreating button:', e);
                    }
                }
            });

            console.log('User session cleared and prices reverted');
        }

        // Make clearUserSession globally available
        window.clearUserSession = clearUserSession;

        // Restore prices from sessionStorage on page load
        restoreSessionData();

        // Handle trade verification if user came via token link
        handleTradeVerification();
    </script>

    <script src="scripts/main.js"></script>
</body>

</html>
