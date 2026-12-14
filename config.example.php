<?php
/**
 * Example configuration file.
 * Copy this file to config.php and fill in your real credentials.
 * NEVER commit config.php to the GitHub repository!
 */

declare(strict_types=1);

// ---------- Database (MySQL / MariaDB) ----------
define('DB_HOST', '127.0.0.1');
define('DB_PORT', 3306);
define('DB_NAME', 'futebol');
define('DB_USER', 'root');
define('DB_PASS', '');

// ---------- Application ----------
// Without trailing slash. E.g. 'http://localhost:8000' or 'https://berrod.antrob.eu'
define('APP_URL', 'http://localhost:8000');
define('APP_NAME', 'Football Scouting App');

// In production (Hostinger) ALWAYS set to false
define('APP_DEBUG', true);

// ---------- Email ----------
// Options: 'smtp' (Hostinger/production), 'mail' (PHP mail()), 'log' (writes to storage/mail.log for local testing)
define('MAIL_DRIVER', 'log');

// SMTP settings (used when MAIL_DRIVER === 'smtp')
define('SMTP_HOST', 'smtp.hostinger.com');
define('SMTP_PORT', 465);
define('SMTP_SECURE', 'ssl'); // 'ssl' (port 465) or 'tls' (port 587)
define('SMTP_USER', 'noreply@yourdomain.com');
define('SMTP_PASS', 'YOUR_SMTP_PASSWORD');
define('MAIL_FROM', 'noreply@yourdomain.com');
define('MAIL_FROM_NAME', 'Football Scouting App');
