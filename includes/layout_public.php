<?php
declare(strict_types=1);

function render_public_header(string $title, string $activeNav = ''): void
{
    $appName = defined('APP_NAME') ? APP_NAME : 'FutebolStats 22/23';
    $user = current_user();
    $flashes = flash_get_all();
    $devMail = (defined('APP_DEBUG') && APP_DEBUG && isset($_SESSION['dev_last_mail'])) ? $_SESSION['dev_last_mail'] : null;
    unset($_SESSION['dev_last_mail']);
    ?>
<!DOCTYPE html>
<html lang="pt">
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
            <span><?= e($appName) ?></span>
        </a>
        <nav class="site-nav">
            <a href="<?= e(url('index.php')) ?>" class="nav-link <?= $activeNav === 'home' ? 'active' : '' ?>">Explorar BD</a>
            <a href="<?= e(url('rankings.php')) ?>" class="nav-link <?= $activeNav === 'rankings' ? 'active' : '' ?>">Rankings</a>
            <a href="<?= e(url('comparar.php')) ?>" class="nav-link <?= $activeNav === 'comparar' ? 'active' : '' ?>">Comparar</a>
            <?php if ($user): ?>
                <?php if ($user['role'] === 'admin'): ?>
                    <a href="<?= e(url('admin/index.php')) ?>" class="btn btn-primary btn-sm">Painel Admin</a>
                <?php endif; ?>
                <span class="nav-user">Olá, <strong><?= e($user['name']) ?></strong></span>
                <form method="post" action="<?= e(url('logout.php')) ?>" class="inline-form">
                    <?= csrf_field() ?>
                    <button type="submit" class="btn btn-outline btn-sm">Sair</button>
                </form>
            <?php else: ?>
                <a href="<?= e(url('login.php')) ?>" class="nav-link <?= $activeNav === 'login' ? 'active' : '' ?>">Entrar</a>
                <a href="<?= e(url('registo.php')) ?>" class="btn btn-primary btn-sm">Criar Conta</a>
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
            <strong>Modo local (<code>MAIL_DRIVER=log</code>) — Email simulado para <?= e($devMail['para']) ?>:</strong>
            <div class="dev-mail-subject">Assunto: <?= e($devMail['assunto']) ?></div>
            <div class="dev-mail-body"><?= $devMail['html'] ?></div>
        </div>
    <?php endif; ?>
    <?php
}

function render_public_footer(): void
{
    $appName = defined('APP_NAME') ? APP_NAME : 'FutebolStats 22/23';
    ?>
</main>
<footer class="site-footer">
    <div class="container footer-inner">
        <p><?= e($appName) ?> — Projeto de Bases de Dados &amp; Programação para a Web (PHP + MySQL/PDO)</p>
        <p class="muted">Dataset: 2022-2023 Football Player Stats (Big 5 Ligas Europeias)</p>
    </div>
</footer>
<script src="<?= e(url('assets/js/app.js')) ?>"></script>
</body>
</html>
    <?php
}
