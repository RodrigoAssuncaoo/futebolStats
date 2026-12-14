<?php
declare(strict_types=1);

function render_admin_header(string $title, string $activeSection = 'dashboard'): void
{
    $appName = defined('APP_NAME') ? APP_NAME : 'Football Scouting App';
    $user = current_user();
    $flashes = flash_get_all();

    $navItems = [
        'dashboard'     => ['label' => 'Dashboard', 'href' => 'admin/index.php', 'icon' => '&#9638;'],
        'jogadores'     => ['label' => 'Players', 'href' => 'admin/jogadores.php', 'icon' => '&#9823;'],
        'equipas'       => ['label' => 'Teams', 'href' => 'admin/equipas.php', 'icon' => '&#9873;'],
        'competicoes'   => ['label' => 'Competitions', 'href' => 'admin/competicoes.php', 'icon' => '&#9733;'],
        'participacoes' => ['label' => 'Appearances & Stats', 'href' => 'admin/participacoes.php', 'icon' => '&#9776;'],
        'nacoes'        => ['label' => 'Nations', 'href' => 'admin/nacoes.php', 'icon' => '&#9872;'],
        'posicoes'      => ['label' => 'Positions', 'href' => 'admin/posicoes.php', 'icon' => '&#9678;'],
        'utilizadores'  => ['label' => 'Users', 'href' => 'admin/utilizadores.php', 'icon' => '&#9786;'],
    ];
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($title) ?> — Admin <?= e($appName) ?></title>
    <link rel="stylesheet" href="<?= e(url('assets/css/style.css')) ?>">
</head>
<body class="admin-body">
<div class="admin-shell">
    <aside class="admin-sidebar" id="adminSidebar">
        <div class="sidebar-brand">
            <a href="<?= e(url('admin/index.php')) ?>" class="brand brand-light">
                <span class="brand-badge">FS</span>
                <span>Admin Panel</span>
            </a>
        </div>
        <div class="sidebar-section-label">Database Management</div>
        <nav class="sidebar-nav">
            <?php foreach ($navItems as $key => $item): ?>
                <?php if ($key === 'utilizadores'): ?>
                    <div class="sidebar-section-label">System</div>
                <?php endif; ?>
                <a href="<?= e(url($item['href'])) ?>" class="sidebar-link <?= $activeSection === $key ? 'active' : '' ?>">
                    <span class="sidebar-icon"><?= $item['icon'] ?></span>
                    <span><?= e($item['label']) ?></span>
                </a>
            <?php endforeach; ?>
        </nav>
        <div class="sidebar-footer">
            <a href="<?= e(url('index.php')) ?>" class="sidebar-link">&larr; View public site</a>
        </div>
    </aside>

    <div class="admin-main">
        <header class="admin-topbar">
            <div class="topbar-left">
                <button type="button" class="btn btn-outline btn-sm mobile-menu-btn" id="sidebarToggle" aria-label="Menu">&#9776;</button>
                <h1 class="topbar-title"><?= e($title) ?></h1>
            </div>
            <div class="topbar-right">
                <span class="topbar-user">
                    <?= e($user['name'] ?? '') ?>
                    <span class="badge badge-admin">Admin</span>
                </span>
                <form method="post" action="<?= e(url('logout.php')) ?>" class="inline-form">
                    <?= csrf_field() ?>
                    <button type="submit" class="btn btn-outline btn-sm">Sign Out</button>
                </form>
            </div>
        </header>

        <div class="admin-content">
            <?php foreach ($flashes as $f): ?>
                <div class="alert alert-<?= e($f['type']) ?>">
                    <?= e($f['message']) ?>
                </div>
            <?php endforeach; ?>
    <?php
}

function render_admin_footer(): void
{
    ?>
        </div>
    </div>
</div>
<script src="<?= e(url('assets/js/app.js')) ?>"></script>
</body>
</html>
    <?php
}
