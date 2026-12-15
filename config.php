<?php
/**
 * Local application configuration.
 * This file is listed in .gitignore and must NEVER be pushed to GitHub.
 */

declare(strict_types=1);

// ---------- Database (MySQL / MariaDB) ----------
define('DB_HOST', 'localhost');
define('DB_PORT', 3306);
define('DB_NAME', 'u506280443_berrodbd');
define('DB_USER', 'u506280443_berrod');
define('DB_PASS', '@l6Ssd84');

// ---------- Application ----------
define('APP_URL', 'http://localhost:8000');
define('APP_NAME', 'Football Scouting App');

// In production (Hostinger) ALWAYS set to false
define('APP_DEBUG', true);

// ---------- Email ----------
// Locally: 'log' saves emails to storage/mail.log and displays the link on screen when APP_DEBUG = true
define('MAIL_DRIVER', 'log');

// SMTP settings (used when MAIL_DRIVER === 'smtp')
define('SMTP_HOST', 'smtp.hostinger.com');
define('SMTP_PORT', 465);
define('SMTP_SECURE', 'ssl');
define('SMTP_USER', 'noreply@yourdomain.com');
define('SMTP_PASS', 'YOUR_SMTP_PASSWORD');
define('MAIL_FROM', 'noreply@yourdomain.com');
define('MAIL_FROM_NAME', 'Football Scouting App');
