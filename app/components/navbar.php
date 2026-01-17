<?php
function isActive($page_name) {
    return basename($_SERVER['PHP_SELF']) === $page_name ? 'active' : '';
}
$is_logged_in = isset($_SESSION['logged_in']) && $_SESSION['logged_in'] === true;
$is_admin = isset($_SESSION['role']) && $_SESSION['role'] === 'admin';
?>
<nav>
    <div class="container">
        <div class="logo">Margin Calls Simulator</div>
        <div class="links">
            <a href="/" class="<?= isActive('index.php') ?>">Home</a>
            <a href="/about.php" class="<?= isActive('about.php') ?>">Read Me</a>
            
            <?php if ($is_logged_in): ?>
                <?php if ($is_admin): ?>
                    <a href="/admin/panel.php" class="<?= isActive('panel.php') ?>">Admin Panel</a>
                <?php else: ?>
                    <a href="/platform/dashboard.php" class="<?= isActive('dashboard.php') ?>">Dashboard</a>
                <?php endif; ?>
                <a href="/actions/logout.php">Logout</a>
            <?php else: ?>
                <a href="/login.php" class="<?= isActive('login.php') ?>">Login</a>
            <?php endif; ?>
        </div>
    </div>
</nav>