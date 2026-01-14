<?php
function isActive($page_name) {
    return basename($_SERVER['PHP_SELF']) === $page_name ? 'active' : '';
}
?>

<nav>
    <div class="container">
        <div class="logo">Margin Calls Simulator</div>
        <div class="links">
            <a href="/" class="<?= isActive('index.php') ?>">Home</a>
            <a href="/about.php" class="<?= isActive('about.php') ?>">Read Me</a>
            <a href="/login.php" class="<?= isActive('login.php') ?>">Login</a>
        </div>
    </div>
</nav>
