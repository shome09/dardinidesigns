<?php
/**
 * Unified Navigation Component
 * Provides consistent header navigation across all pages
 */

if (!isset($user)) {
    $user = getCurrentUser();
}

// Get current page for active state
$currentPage = basename($_SERVER['PHP_SELF'], '.php');
// Determine if we're in a subdirectory for path building
$inSubdir = strpos($_SERVER['PHP_SELF'], '/tracking/') !== false;
$pathPrefix = $inSubdir ? '../' : '';
?>

<style>
    /* Adjust body for sidebar */
    body {
        margin-left: 250px;
        transition: margin-left 0.3s;
    }

    body.nav-collapsed {
        margin-left: 60px;
    }

    /* Fixed left sidebar */
    header {
        position: fixed;
        left: 0;
        top: 0;
        height: 100vh;
        width: 250px;
        background: linear-gradient(180deg, #1a1a1a 0%, #2d2d2d 100%);
        border-right: 3px solid #d4af37;
        box-shadow: 2px 0 10px rgba(0,0,0,0.3);
        overflow-y: auto;
        overflow-x: hidden;
        z-index: 1000;
        display: flex;
        flex-direction: column;
        transition: width 0.3s;
    }

    header.collapsed {
        width: 60px;
    }

    nav {
        display: flex;
        flex-direction: column;
        height: 100%;
        padding: 0;
    }

    .nav-left {
        display: flex;
        flex-direction: column;
        flex: 1;
    }

    .logo {
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        text-decoration: none;
        color: #d4af37;
        font-size: 16px;
        font-weight: 700;
        padding: 20px 15px;
        border-bottom: 2px solid #444;
        text-align: center;
        white-space: nowrap;
        overflow: hidden;
    }

    .logo:hover {
        opacity: 0.8;
    }

    .logo img {
        height: 60px;
        margin-bottom: 10px;
        border-radius: 15%;
        transition: all 0.3s;
    }

    header.collapsed .logo img {
        height: 40px;
        margin-bottom: 0;
    }

    .logo span {
        font-size: 14px;
        line-height: 1.3;
        transition: opacity 0.3s;
    }

    header.collapsed .logo span {
        opacity: 0;
        height: 0;
        overflow: hidden;
    }

    .nav-links {
        list-style: none;
        display: flex;
        flex-direction: column;
        gap: 0;
        margin: 0;
        padding: 15px 0;
        flex: 1;
        width:100%;
    }

    .nav-links li {
        position: relative;
        width: 100%;
    }

    .nav-links a, .nav-links .dropdown-toggle {
        color: #ddd;
        text-decoration: none;
        padding: 9px 15px;
        transition: all 0.3s;
        display: flex;
        align-items: center;
        font-weight: 500 !important;
        cursor: pointer;
        background: none;
        border: none;
        border-left: 3px solid transparent;
        font-size: 14px;
        width: 100%;
        text-align: left;
        white-space: nowrap;
        overflow: hidden;
    }

    header.collapsed .nav-links a,
    header.collapsed .nav-links .dropdown-toggle {
        justify-content: center;
        padding: 12px 0;
        font-size: 0;
    }

    header.collapsed .nav-links a::first-letter,
    header.collapsed .nav-links .dropdown-toggle::first-letter {
        font-size: 18px;
        font-weight: 700;
    }

    .nav-links a:hover, .nav-links .dropdown-toggle:hover {
        background: rgba(212, 175, 55, 0.1);
        border-left-color: #d4af37;
    }

    .nav-links a.active, .nav-links .dropdown-toggle.active {
        background: rgba(212, 175, 55, 0.2);
        border-left-color: #d4af37;
        color: #d4af37;
    }

    /* Dropdown - Expandable inline for sidebar */
    .dropdown {
        position: relative;
    }

    .dropdown-toggle {
        justify-content: space-between;
    }

    .dropdown-toggle::after {
        content: '▼';
        font-size: 10px;
        transition: transform 0.3s;
    }

    header.collapsed .dropdown-toggle::after {
        display: none;
    }

    .dropdown.open .dropdown-toggle::after {
        transform: rotate(180deg);
    }

    header.collapsed .dropdown-menu {
        display: none !important;
    }

    .dropdown-menu {
        position: static;
        background: rgba(0,0,0,0.3);
        border: none;
        border-left: 3px solid #555;
        border-radius: 0;
        width: 100%;
        padding: 0;
        display: none;
        max-height: 0;
        overflow: hidden;
        transition: max-height 0.3s ease;
    }

    .dropdown.open .dropdown-menu {
        display: block;
        max-height: 500px;
    }

    .dropdown-menu a {
        padding: 10px 20px 10px 20px;
        display: block;
        color: #ddd;
        text-decoration: none;
        transition: all 0.3s;
        border-radius: 0;
        border-left: 3px solid transparent;
        font-size: 13px;
    }

    .dropdown-menu a:hover, .dropdown-menu a.active {
        background: rgba(212, 175, 55, 0.1);
        border-left-color: #d4af37;
        color: #d4af37;
    }

    .dropdown-menu .category-header {
        padding: 10px 20px 10px 20px;
        color: #d4af37;
        font-size: 10px;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.5px;
        pointer-events: none;
        margin-top: 8px;
    }

    .dropdown-menu .category-header:first-child {
        margin-top: 0;
    }

    .nav-right {
        display: flex;
        flex-direction: column;
        gap: 10px;
        padding: 15px;
        border-top: 2px solid #444;
        margin-top: auto;
    }

    .language-toggle {
        display: flex;
        gap: 8px;
        justify-content: center;
    }

    .language-toggle-btn {
        border: 2px solid #d4af37;
        color: #d4af37;
        padding: 6px 12px;
        border-radius: 4px;
        text-decoration: none;
        font-weight: 600;
        font-size: 12px;
        transition: all 0.3s ease;
        flex: 1;
        text-align: center;
    }

    .language-toggle-btn:hover {
        background: #d4af37;
        color: #1a1a1a;
    }

    .language-toggle-btn.active {
        background: #d4af37;
        color: #1a1a1a;
    }

    .user-info {
        display: flex;
        flex-direction: column;
        align-items: center;
        gap: 8px;
        color: #ddd;
        font-size: 13px;
        padding: 10px 0;
        white-space: nowrap;
        overflow: hidden;
        transition: opacity 0.3s;
    }

    header.collapsed .user-info {
        opacity: 0;
        height: 0;
        padding: 0;
    }

    .role-badge {
        background: #d4af37;
        color: #1a1a1a;
        padding: 4px 12px;
        border-radius: 20px;
        font-size: 11px;
        font-weight: 600;
        text-transform: uppercase;
    }

    .btn-logout {
        background: linear-gradient(135deg, #c62828 0%, #b71c1c 100%);
        color: white;
        border: none;
        padding: 10px 20px;
        border-radius: 6px;
        cursor: pointer;
        font-weight: 600;
        transition: all 0.3s;
        font-size: 13px;
        width: 100%;
    }

    .btn-logout:hover {
        transform: translateY(-2px);
        box-shadow: 0 4px 12px rgba(198, 40, 40, 0.4);
    }

    /* Hamburger toggle button for desktop collapse */
    .nav-toggle {
        position: fixed;
        top: 15px;
        left: 15px;
        z-index: 1001;
        background: #d4af37;
        border: none;
        padding: 10px 12px;
        border-radius: 4px;
        cursor: pointer;
        font-size: 20px;
        color: #1a1a1a;
        width: 44px;
        height: 44px;
        display: flex;
        align-items: center;
        justify-content: center;
        transition: left 0.3s;
    }

    body.nav-collapsed .nav-toggle {
        left: 15px;
    }

    header:not(.collapsed) ~ .nav-toggle {
        left: 195px;
    }

    .nav-toggle:hover {
        background: #c9a332;
    }

    /* Mobile toggle button */
    .mobile-toggle {
        display: none;
        position: fixed;
        top: 15px;
        left: 15px;
        z-index: 1001;
        background: #d4af37;
        border: none;
        padding: 10px 15px;
        border-radius: 4px;
        cursor: pointer;
        font-size: 20px;
        color: #1a1a1a;
    }

    @media (max-width: 768px) {
        body {
            margin-left: 0;
        }

        body.nav-collapsed {
            margin-left: 0;
        }

        header {
            left: -250px;
            transition: left 0.3s;
        }

        header.mobile-open {
            left: 0;
        }

        header.collapsed {
            width: 250px;
        }

        .nav-toggle {
            display: none;
        }

        .mobile-toggle {
            display: block;
        }

        body.sidebar-open {
            overflow: hidden;
        }

        body.sidebar-open::after {
            content: '';
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(0,0,0,0.5);
            z-index: 999;
        }
    }
</style>

<header>
    <nav>
        <div class="nav-left">
            <a href="<?php echo $pathPrefix; ?>dashboard.php" class="logo">
                <img src="<?php echo $pathPrefix; ?>assets/img/ddlogo_black.webp" alt="Dardini Stock Manager">
                <span>Dardini Stock Manager</span>
            </a>

            <ul class="nav-links">
                <li><a href="<?php echo $pathPrefix; ?>dashboard.php" class="<?php echo ($currentPage === 'dashboard' && !$inSubdir) ? 'active' : ''; ?>">Dashboard</a></li>
                

                <?php if (hasAnyRole(['admin', 'manager'])): ?>
                    <li><a href="<?php echo $pathPrefix; ?>customers.php" class="<?php echo $currentPage === 'customers' ? 'active' : ''; ?>">Customers</a></li>
                <?php endif; ?>

                

                <li class="dropdown">
                    <button class="dropdown-toggle <?php echo in_array($currentPage, ['shipping_freight', 'add_freight', 'edit_freight', 'edit_freight_new', 'update', 'detail']) ? 'active' : ''; ?>">
                        Shipping Freight
                    </button>
                    <div class="dropdown-menu">
                        <a href="<?php echo $pathPrefix; ?>shipping_freight.php" class="<?php echo $currentPage === 'shipping_freight' ? 'active' : ''; ?>">Manage Freight</a>
                        <a href="<?php echo $pathPrefix; ?>tracking/dashboard.php" class="<?php echo in_array($currentPage, ['dashboard', 'detail']) ? 'active' : ''; ?>">Tracking Dashboard</a>
                        <?php if (hasAnyRole(['admin', 'manager'])): ?>
                            <a href="<?php echo $pathPrefix; ?>tracking/update.php" class="<?php echo $currentPage === 'update' ? 'active' : ''; ?>">Add Tracking Update</a>
                        <?php endif; ?>
                    </div>
                </li>
                <li><a href="<?php echo $pathPrefix; ?>suppliers.php" class="<?php echo $currentPage === 'suppliers' ? 'active' : ''; ?>">Suppliers</a></li>

                <?php if (hasAnyRole(['admin', 'manager'])): ?>
                    <li><a href="<?php echo $pathPrefix; ?>reports.php" class="<?php echo $currentPage === 'reports' ? 'active' : ''; ?>">Reports</a></li>
                <?php endif; ?>

                <li><a href="<?php echo $pathPrefix; ?>inventory.php" class="<?php echo $currentPage === 'inventory' ? 'active' : ''; ?>">Inventory</a></li>

                <?php if (hasAnyRole(['admin', 'manager'])): ?>
                    <li><a href="<?php echo $pathPrefix; ?>quick_add_inventory.php" class="<?php echo $currentPage === 'quick_add_inventory' ? 'active' : ''; ?>">Quick Add</a></li>
                <?php endif; ?>

                <?php if (hasAnyRole(['admin', 'manager'])): ?>
                    <li><a href="<?php echo $pathPrefix; ?>projects.php" class="<?php echo $currentPage === 'projects' ? 'active' : ''; ?>">Projects</a></li>
                <?php endif; ?>

                <li><a href="https://dardinidesigns.com/admin" target="_blank">CT Management</a></li>

                <?php if (hasRole('admin')): ?>
                    <li><a href="<?php echo $pathPrefix; ?>manage_categories.php" class="<?php echo $currentPage === 'manage_categories' ? 'active' : ''; ?>">Categories</a></li>
                <?php endif; ?>

                <?php if (hasRole('admin')): ?>
                    <li class="dropdown">
                        <button class="dropdown-toggle <?php echo in_array($currentPage, ['users', 'admin_tokens', 'admin_2fa']) ? 'active' : ''; ?>">
                            Settings
                        </button>
                        <div class="dropdown-menu">
                            <div class="category-header">User Management</div>
                            <a href="<?php echo $pathPrefix; ?>users.php" class="<?php echo $currentPage === 'users' ? 'active' : ''; ?>">Users</a>
                            <a href="<?php echo $pathPrefix; ?>admin_2fa.php" class="<?php echo $currentPage === 'admin_2fa' ? 'active' : ''; ?>">2FA Settings</a>
                            <div class="category-header">Security</div>
                            <a href="<?php echo $pathPrefix; ?>admin_tokens.php" class="<?php echo $currentPage === 'admin_tokens' ? 'active' : ''; ?>">API Tokens</a>
                        </div>
                    </li>
                <?php endif; ?>
            </ul>
        </div>

        <div class="nav-right">
            <?php if (function_exists('getCurrentLanguage') && function_exists('getLanguageToggleUrl')): ?>
                <div class="language-toggle">
                    <a href="<?php echo htmlspecialchars(getLanguageToggleUrl('en')); ?>" class="language-toggle-btn <?php echo getCurrentLanguage() === 'en' ? 'active' : ''; ?>">EN</a>
                    <a href="<?php echo htmlspecialchars(getLanguageToggleUrl('zh')); ?>" class="language-toggle-btn <?php echo getCurrentLanguage() === 'zh' ? 'active' : ''; ?>">中文</a>
                </div>
            <?php endif; ?>
            <div class="user-info">
                <span><?php echo htmlspecialchars($user['username'] ?? 'User'); ?></span>
                <span class="role-badge"><?php echo htmlspecialchars($user['role'] ?? 'staff'); ?></span>
            </div>
            <form method="POST" action="<?php echo $pathPrefix; ?>logout.php" style="margin: 0;">
                <button type="submit" class="btn-logout">Logout</button>
            </form>
        </div>
    </nav>
</header>

<!-- Desktop nav toggle button -->
<button class="nav-toggle" onclick="toggleNavCollapse()">☰</button>

<!-- Mobile toggle button -->
<button class="mobile-toggle" onclick="toggleSidebar()">☰</button>

<script>
// Nav collapse functionality (desktop)
function toggleNavCollapse() {
    const header = document.querySelector('header');
    const body = document.body;
    const isCollapsed = header.classList.contains('collapsed');

    if (isCollapsed) {
        header.classList.remove('collapsed');
        body.classList.remove('nav-collapsed');
        localStorage.setItem('navCollapsed', 'false');
    } else {
        header.classList.add('collapsed');
        body.classList.add('nav-collapsed');
        localStorage.setItem('navCollapsed', 'true');
        // Close any open dropdowns when collapsing
        document.querySelectorAll('.dropdown').forEach(d => d.classList.remove('open'));
    }
}

// Restore nav state from localStorage on page load
(function() {
    const navCollapsed = localStorage.getItem('navCollapsed') === 'true';
    if (navCollapsed) {
        document.querySelector('header').classList.add('collapsed');
        document.body.classList.add('nav-collapsed');
    }
})();

// Dropdown toggle functionality
document.querySelectorAll('.dropdown-toggle').forEach(toggle => {
    toggle.addEventListener('click', function(e) {
        e.preventDefault();
        const dropdown = this.parentElement;
        const wasOpen = dropdown.classList.contains('open');

        // Close all dropdowns
        document.querySelectorAll('.dropdown').forEach(d => d.classList.remove('open'));

        // Toggle this dropdown
        if (!wasOpen) {
            dropdown.classList.add('open');
        }
    });
});

// Mobile sidebar toggle
function toggleSidebar() {
    const header = document.querySelector('header');
    const body = document.body;

    header.classList.toggle('mobile-open');
    body.classList.toggle('sidebar-open');
}

// Close sidebar when clicking overlay (mobile)
if (window.innerWidth <= 768) {
    document.addEventListener('click', function(e) {
        const header = document.querySelector('header');
        const toggle = document.querySelector('.mobile-toggle');

        if (body.classList.contains('sidebar-open') &&
            !header.contains(e.target) &&
            !toggle.contains(e.target)) {
            toggleSidebar();
        }
    });
}

// Close dropdowns when clicking outside
document.addEventListener('click', function(e) {
    if (!e.target.closest('.dropdown')) {
        document.querySelectorAll('.dropdown').forEach(d => d.classList.remove('open'));
    }
});
</script>
