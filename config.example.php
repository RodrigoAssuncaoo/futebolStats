<?php
/**
 * Ficheiro de exemplo de configuração.
 * Copie este ficheiro para config.php e preencha com as suas credenciais reais.
 * NUNCA faça commit do ficheiro config.php no repositório GitHub!
 */

declare(strict_types=1);

// ---------- Base de Dados (MySQL / MariaDB) ----------
define('DB_HOST', '127.0.0.1');
define('DB_PORT', 3306);
define('DB_NAME', 'football_db');
define('DB_USER', 'root');
define('DB_PASS', '');

// ---------- Aplicação ----------
// Sem barra final. Ex: 'http://localhost:8000' ou 'https://aluno01.dominio.pt'
define('APP_URL', 'http://localhost:8000');
define('APP_NAME', 'FutebolStats 22/23');

// Em produção (Hostinger) colocar SEMPRE false
define('APP_DEBUG', true);

// ---------- Email ----------
// Opções: 'smtp' (Hostinger/produção), 'mail' (função mail() do PHP), 'log' (guarda em storage/mail.log para testes locais)
define('MAIL_DRIVER', 'log');

// Configurações SMTP (usadas quando MAIL_DRIVER === 'smtp')
define('SMTP_HOST', 'smtp.hostinger.com');
define('SMTP_PORT', 465);
define('SMTP_SECURE', 'ssl'); // 'ssl' (porta 465) ou 'tls' (porta 587)
define('SMTP_USER', 'noreply@teudominio.pt');
define('SMTP_PASS', 'COLOCAR_PASSWORD_SMTP');
define('MAIL_FROM', 'noreply@teudominio.pt');
define('MAIL_FROM_NAME', 'FutebolStats 22/23');
