
<?php
require_once __DIR__ . '/functions.php';

$pageTitle = isset($pageTitle) ? $pageTitle : APP_NAME;
$isBuilderPage = ($pageTitle === 'Bicycle Builder');
$currentPage = basename(isset($_SERVER['PHP_SELF']) ? $_SERVER['PHP_SELF'] : '');
$isGaragePage = ($currentPage === 'bicycles.php' || $currentPage === 'projects.php');
$isAdminPage = (strpos($_SERVER['PHP_SELF'], '/admin/') !== false);
$isLoginPage = ($currentPage === 'login.php');
$isRegisterPage = ($currentPage === 'register.php');
$isLogoutPage = ($currentPage === 'logout.php');
$isLoggedIn = logged_in();
$isAdmin = $isLoggedIn && is_admin();

$bodyClass = '';

if ($isLoginPage) {
    $bodyClass = 'login-screen';
} elseif ($isRegisterPage) {
    $bodyClass = 'register-screen';
} elseif ($isLogoutPage) {
    $bodyClass = 'logout-screen';
} elseif ($isAdminPage && $isAdmin) {
    $bodyClass = 'admin-screen admin-user';
} elseif ($isAdmin) {
    $bodyClass = 'admin-user';
}

$profilePicture = isset($_SESSION['user_profile_picture']) ? $_SESSION['user_profile_picture'] : '';
$profilePictureUrl = '';
$userName = isset($_SESSION['user_name']) ? $_SESSION['user_name'] : 'User';
$userEmail = isset($_SESSION['user_email']) ? $_SESSION['user_email'] : '';

$stylePath = __DIR__ . '/../assets/css/style.css';
$styleVersion = is_file($stylePath) ? filemtime($stylePath) : APP_VERSION;

$builderStylePath = __DIR__ . '/../assets/css/builder-wizard.css';
$builderStyleVersion = is_file($builderStylePath) ? filemtime($builderStylePath) : APP_VERSION;

$adminStylePath = __DIR__ . '/../assets/css/admin.css';
$adminStyleVersion = is_file($adminStylePath) ? filemtime($adminStylePath) : APP_VERSION;

if ($profilePicture !== '') {
    $profileFile = basename($profilePicture);
    $profilePicturePath = __DIR__ . '/../uploads/profile-pictures/' . $profileFile;

    if (strpos($profilePicture, 'uploads/profile-pictures/') === 0 && is_file($profilePicturePath)) {
        $profilePictureUrl = url('uploads/profile-pictures/' . rawurlencode($profileFile));
    }
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= h($pageTitle) ?> | <?= h(APP_NAME) ?></title>

    <link rel="stylesheet" href="<?= h(url('assets/css/style.css')) ?>?v=<?= h($styleVersion) ?>">

    <?php if ($isBuilderPage): ?>
        <link rel="stylesheet" href="<?= h(url('assets/css/builder-wizard.css')) ?>?v=<?= h($builderStyleVersion) ?>">
    <?php endif; ?>

    <?php if ($isAdmin): ?>
        <link rel="stylesheet" href="<?= h(url('assets/css/admin.css')) ?>?v=<?= h($adminStyleVersion) ?>">
    <?php endif; ?>
</head>

<body class="<?= h($bodyClass) ?>">

<?php if ($isLogoutPage): ?>

    <main class="logout-main">

<?php elseif ($isLoginPage): ?>

    <main class="login-main">

<?php elseif ($isRegisterPage): ?>

    <main class="register-main">

<?php elseif ($isLoggedIn): ?>

    <div class="app-shell <?= $isAdminPage && $isAdmin ? 'admin-app-shell' : '' ?>">

        <button type="button" class="mobile-menu-toggle" id="mobileMenuToggle" aria-label="Open navigation menu" aria-expanded="false">
            <span></span>
            <span></span>
            <span></span>
        </button>

        <div class="mobile-menu-backdrop" id="mobileMenuBackdrop"></div>

        <aside class="sidebar" id="appSidebar">

            <button type="button" class="mobile-menu-close" id="mobileMenuClose" aria-label="Close navigation menu">×</button>

            <div class="admin-sidebar-brand">
                <div class="admin-brand-icon">🚲</div>
                <div>
                    <strong>BICYCLE BUDGETING</strong>
                    <small>PLANNING SYSTEM</small>
                </div>
            </div>

            <?php if ($isAdmin): ?>

                <details class="admin-menu-group">

                    <summary class="admin-menu-trigger <?= $isAdminPage ? 'active' : '' ?>">
                        <span class="admin-menu-main-icon">⚙</span>
                        <span class="admin-menu-trigger-text">Administration</span>
                        <span class="admin-menu-chevron">⌄</span>
                    </summary>

                    <div class="admin-mega-menu">

                        <div class="admin-mega-heading">
                            <div>
                                <span class="admin-mega-eyebrow">SYSTEM MANAGEMENT</span>
                                <h2>Management Interfaces</h2>
                                <p>Choose an interface to manage your bicycle budgeting system.</p>
                            </div>

                            <span class="admin-mega-heading-icon">⚙</span>
                        </div>

                        <div class="admin-mega-grid">

                            <a class="admin-mega-card <?= $currentPage === 'index.php' && $isAdminPage ? 'current' : '' ?>" href="<?= h(url('admin/index.php')) ?>">
                                <span class="admin-mega-card-icon reports-icon">▦</span>
                                <span class="admin-mega-card-content">
                                    <strong>Reports</strong>
                                    <small>View system statistics and summaries.</small>
                                </span>
                                <span class="admin-mega-card-arrow">↗</span>
                            </a>

                            <a class="admin-mega-card <?= $currentPage === 'users.php' && $isAdminPage ? 'current' : '' ?>" href="<?= h(url('admin/users.php')) ?>">
                                <span class="admin-mega-card-icon users-icon">♙</span>
                                <span class="admin-mega-card-content">
                                    <strong>User Management</strong>
                                    <small>Manage registered accounts and roles.</small>
                                </span>
                                <span class="admin-mega-card-arrow">↗</span>
                            </a>

                            <a class="admin-mega-card <?= $currentPage === 'bicycles.php' && $isAdminPage ? 'current' : '' ?>" href="<?= h(url('admin/bicycles.php')) ?>">
                                <span class="admin-mega-card-icon bicycles-icon">🚲</span>
                                <span class="admin-mega-card-content">
                                    <strong>All Bicycles</strong>
                                    <small>View bicycles registered by users.</small>
                                </span>
                                <span class="admin-mega-card-arrow">↗</span>
                            </a>

                            <a class="admin-mega-card <?= $currentPage === 'build-plans.php' && $isAdminPage ? 'current' : '' ?>" href="<?= h(url('admin/build-plans.php')) ?>">
                                <span class="admin-mega-card-icon plans-icon">⚙</span>
                                <span class="admin-mega-card-content">
                                    <strong>Build Plans</strong>
                                    <small>Review saved plans and budgets.</small>
                                </span>
                                <span class="admin-mega-card-arrow">↗</span>
                            </a>

                        </div>

                        <div class="admin-mega-footer">
                            <span>ADMINISTRATOR WORKSPACE</span>
                            <span>4 MANAGEMENT INTERFACES</span>
                        </div>

                    </div>
                </details>

            <?php endif; ?>

            <div class="sidebar-menu-label">MAIN MENU</div>

            <nav class="sidebar-nav">

                <a class="<?= $currentPage === 'dashboard.php' && !$isAdminPage ? 'active' : '' ?>" href="<?= h(url('dashboard.php')) ?>">
                    <span class="sidebar-nav-icon">⌂</span>
                    <span>Dashboard</span>
                </a>

                <a class="<?= $isGaragePage && !$isAdminPage ? 'active' : '' ?>" href="<?= h(url('bicycles.php')) ?>">
                    <span class="sidebar-nav-icon">▣</span>
                    <span>My Garage</span>
                </a>

                <a class="<?= $isBuilderPage ? 'active' : '' ?>" href="<?= h(url('builder/index.php')) ?>">
                    <span class="sidebar-nav-icon">⚙</span>
                    <span>Bicycle Builder</span>
                </a>

                <a class="<?= $currentPage === 'expenses.php' ? 'active' : '' ?>" href="<?= h(url('expenses.php')) ?>">
                    <span class="sidebar-nav-icon">✓</span>
                    <span>Build Purchases</span>
                </a>

                <a class="<?= $currentPage === 'build-history.php' ? 'active' : '' ?>" href="<?= h(url('build-history.php')) ?>">
                    <span class="sidebar-nav-icon">◷</span>
                    <span>Build History</span>
                </a>

                <a class="<?= in_array($currentPage, array('budget-plan.php','savings.php','savings-history.php'), true) ? 'active' : '' ?>" href="<?= h(url('budget-plan.php')) ?>">
                    <span class="sidebar-nav-icon">₱</span>
                    <span>Build Budget</span>
                </a>

            </nav>

            <div class="sidebar-profile">

                <details class="sidebar-profile-menu">

                    <summary class="sidebar-profile-trigger">

                        <?php if ($profilePictureUrl !== ''): ?>

                            <img class="sidebar-avatar" src="<?= h($profilePictureUrl) ?>" alt="Profile picture">

                        <?php else: ?>

                            <span class="sidebar-avatar sidebar-avatar-initial">
                                <?= h(strtoupper(substr($userName, 0, 1))) ?>
                            </span>

                        <?php endif; ?>

                        <span class="sidebar-profile-info">
                            <strong><?= h($userName) ?></strong>
                            <small><?= h($userEmail) ?></small>
                        </span>

                        <span class="sidebar-profile-arrow">⌃</span>

                    </summary>

                    <div class="sidebar-profile-dropdown">

                        <a href="<?= h(url('account.php?section=picture')) ?>">
                            <span>▣</span> Profile Picture
                        </a>

                        <a href="<?= h(url('account.php?section=personal')) ?>">
                            <span>♙</span> Personal Information
                        </a>

                        <a href="<?= h(url('account.php?section=password')) ?>">
                            <span>⚿</span> Change Password
                        </a>

                        <div class="sidebar-dropdown-divider"></div>

                        <a href="<?= h(url('logout.php')) ?>" class="sidebar-logout">
                            <span>↪</span> Logout
                        </a>

                    </div>

                </details>

            </div>

        </aside>

        <div class="app-main">

            <?php if ($isAdminPage && $isAdmin): ?>

                <div class="admin-topbar admin-compact-topbar">
                    <div class="admin-topbar-heading">
                        <span class="admin-topbar-dot"></span>
                        ADMINISTRATION
                    </div>

                    <div class="admin-topbar-current">
                        <?= h($pageTitle) ?>
                    </div>
                </div>

            <?php endif; ?>

            <main class="container">

<?php else: ?>

    <div class="guest-layout">

        <header class="guest-header">

            <a class="brand" href="<?= h(url('index.php')) ?>">

                <svg class="brand-logo" viewBox="0 0 64 64" xmlns="http://www.w3.org/2000/svg" aria-label="Bicycle logo" role="img">
                    <g fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round">
                        <circle cx="15" cy="43" r="11"/>
                        <circle cx="49" cy="43" r="11"/>
                        <path d="M15 43L27 22L38 43H15L32 32L49 43M25 22H33M27 22L38 43M43 20H49L52 25M23 18H30"/>
                    </g>
                    <circle cx="27" cy="22" r="3" fill="#08b9d0"/>
                </svg>

                <span><?= h(APP_NAME) ?></span>

            </a>

            <nav>
                <a class="<?= $currentPage === 'login.php' ? 'active' : '' ?>" href="<?= h(url('login.php')) ?>">Login</a>
                <a class="<?= $currentPage === 'register.php' ? 'active' : '' ?>" href="<?= h(url('register.php')) ?>">Register</a>
            </nav>

        </header>

        <main class="container">

<?php endif; ?>

<?php if ($flash = get_flash()): ?>

    <div class="alert <?= h($flash['type']) ?>">
        <?= h($flash['message']) ?>
    </div>

<?php endif; ?>
