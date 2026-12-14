<?php
declare(strict_types=1);

function render_public_header(string $title, string $activeNav = ''): void
{
    $appName = defined('APP_NAME') ? APP_NAME : 'Football Scouting App';
    $user = current_user();
    $flashes = flash_get_all();
    $devMail = (defined('APP_DEBUG') && APP_DEBUG && isset($_SESSION['dev_last_mail'])) ? $_SESSION['dev_last_mail'] : null;
    unset($_SESSION['dev_last_mail']);
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($title) ?> — <?= e($appName) ?></title>
    <link rel="stylesheet" href="<?= e(url('assets/css/style.css')) ?>">
</head>
<body class="public-body">
<header class="site-header">
    <div class="container header-inner">
        <a href="<?= e(url('index.php')) ?>" class="brand">
            <span class="brand-badge">FS</span>
            <span>
                <?= e($appName) ?>
                <span class="brand-sub">Big 5 Europe &middot; 2022–23</span>
            </span>
        </a>
        <nav class="site-nav">
            <a href="<?= e(url('index.php')) ?>" class="nav-link <?= $activeNav === 'home' ? 'active' : '' ?>">Scout Players</a>
            <a href="<?= e(url('rankings.php')) ?>" class="nav-link <?= $activeNav === 'rankings' ? 'active' : '' ?>">Rankings</a>
            <a href="<?= e(url('comparar.php')) ?>" class="nav-link <?= $activeNav === 'compare' ? 'active' : '' ?>">Compare</a>
            <span class="nav-divider"></span>
            <?php if ($user): ?>
                <?php if ($user['role'] === 'admin'): ?>
                    <a href="<?= e(url('admin/index.php')) ?>" class="btn btn-primary btn-sm">Admin Panel</a>
                <?php endif; ?>
                <span class="nav-user">Hi, <strong><?= e($user['name']) ?></strong></span>
                <form method="post" action="<?= e(url('logout.php')) ?>" class="inline-form">
                    <?= csrf_field() ?>
                    <button type="submit" class="btn btn-outline-dark btn-sm">Sign Out</button>
                </form>
            <?php else: ?>
                <a href="<?= e(url('login.php')) ?>" class="nav-link <?= $activeNav === 'login' ? 'active' : '' ?>">Sign In</a>
                <a href="<?= e(url('registo.php')) ?>" class="btn btn-primary btn-sm">Create Account</a>
            <?php endif; ?>
        </nav>
    </div>
</header>

<main class="container main-content">
    <?php foreach ($flashes as $f): ?>
        <div class="alert alert-<?= e($f['type']) ?>">
            <?= e($f['message']) ?>
        </div>
    <?php endforeach; ?>

    <?php if ($devMail): ?>
        <div class="alert alert-info dev-mail-box">
            <strong>Local mode (<code>MAIL_DRIVER=log</code>) — Simulated email to <?= e($devMail['para']) ?>:</strong>
            <div class="dev-mail-subject">Subject: <?= e($devMail['assunto']) ?></div>
            <div class="dev-mail-body"><?= $devMail['html'] ?></div>
        </div>
    <?php endif; ?>
    <?php
}

function render_public_footer(): void
{
    $appName = defined('APP_NAME') ? APP_NAME : 'Football Scouting App';
    ?>
</main>
<footer class="site-footer">
    <div class="container footer-inner">
        <p><strong><?= e($appName) ?></strong> &mdash; Databases II &amp; Web Programming (PHP + MySQL/PDO)</p>
        <p>2022–2023 Football Player Stats &middot; Premier League, La Liga, Serie A, Bundesliga &amp; Ligue 1</p>
    </div>
</footer>
<script src="<?= e(url('assets/js/app.js')) ?>"></script>
</body>
</html>
    <?php
}
