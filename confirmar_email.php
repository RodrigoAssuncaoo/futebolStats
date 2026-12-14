<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';

$token = trim((string)($_GET['token'] ?? ''));
$record = find_valid_token($token, 'email_verification');

if (!$record) {
    flash_set('error', 'The verification link is invalid, has already been used, or has expired.');
    redirect('login.php');
}

$pdo = get_pdo();
$pdo->beginTransaction();
try {
    $upd = $pdo->prepare('UPDATE app_user SET email_verified = 1 WHERE id_app_user = :id');
    $upd->execute([':id' => (int)$record['app_user_id']]);
    mark_token_used((int)$record['id_auth_token']);
    $pdo->commit();
    flash_set('success', 'Email verified successfully! You can now sign in.');
} catch (Throwable $e) {
    $pdo->rollBack();
    flash_set('error', 'Could not complete email verification.');
}

redirect('login.php');
