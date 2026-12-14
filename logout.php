<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('index.php');
}

require_csrf();
logout_session();

// Start a clean session only to display the flash message
session_start();
flash_set('info', 'You have been signed out safely.');
redirect('login.php');
