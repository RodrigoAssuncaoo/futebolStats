<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('index.php');
}

require_csrf();
logout_session();

// Inicia nova sessão limpa apenas para mostrar mensagem flash
session_start();
flash_set('info', 'Sessão terminada com segurança.');
redirect('login.php');
