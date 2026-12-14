<?php
declare(strict_types=1);

/**
 * Isolated email sending helper (enviarMail), as required by the project specification.
 * Supports:
 *  - 'smtp': PHPMailer (if installed via Composer) or native PHP SMTP client (SSL 465 / STARTTLS 587)
 *  - 'mail': native PHP mail() function
 *  - 'log' : writes emails to storage/mail.log (ideal for local testing without an SMTP server)
 */
function enviarMail(string $para, string $assunto, string $corpoHtml, string $corpoTexto = ''): bool
{
    $driver = defined('MAIL_DRIVER') ? strtolower((string)MAIL_DRIVER) : 'log';
    $fromEmail = defined('MAIL_FROM') ? (string)MAIL_FROM : 'noreply@localhost';
    $fromName = defined('MAIL_FROM_NAME') ? (string)MAIL_FROM_NAME : 'Football Scouting App';

    if ($corpoTexto === '') {
        $corpoTexto = trim(strip_tags(str_replace(['<br>', '<br/>', '<br />', '</p>'], "\n", $corpoHtml)));
    }

    if ($driver === 'log') {
        return _mail_log_local($para, $assunto, $corpoTexto, $corpoHtml);
    }

    if ($driver === 'smtp') {
        $autoload = ROOT_PATH . '/vendor/autoload.php';
        if (is_file($autoload)) {
            require_once $autoload;
            if (class_exists('\PHPMailer\PHPMailer\PHPMailer')) {
                return _mail_send_phpmailer($para, $assunto, $corpoHtml, $corpoTexto, $fromEmail, $fromName);
            }
        }
        return _mail_send_smtp_native($para, $assunto, $corpoHtml, $fromEmail, $fromName);
    }

    // Fallback: native mail()
    $encodedSubject = '=?UTF-8?B?' . base64_encode($assunto) . '?=';
    $encodedFromName = '=?UTF-8?B?' . base64_encode($fromName) . '?=';
    $headers = [
        'MIME-Version: 1.0',
        'Content-Type: text/html; charset=UTF-8',
        'From: ' . $encodedFromName . ' <' . $fromEmail . '>',
        'Reply-To: ' . $fromEmail,
    ];
    return @mail($para, $encodedSubject, $corpoHtml, implode("\r\n", $headers));
}

function _mail_log_local(string $para, string $assunto, string $corpoTexto, string $corpoHtml): bool
{
    $dir = ROOT_PATH . '/storage';
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    $entry = sprintf(
        "[%s] TO: %s | SUBJECT: %s\n%s\n%s\n",
        date('Y-m-d H:i:s'),
        $para,
        $assunto,
        $corpoTexto,
        str_repeat('-', 72)
    );
    @file_put_contents($dir . '/mail.log', $entry, FILE_APPEND | LOCK_EX);

    if (defined('APP_DEBUG') && APP_DEBUG && session_status() === PHP_SESSION_ACTIVE) {
        $_SESSION['dev_last_mail'] = [
            'para' => $para,
            'assunto' => $assunto,
            'html' => $corpoHtml,
        ];
    }
    return true;
}

function _mail_send_phpmailer(
    string $para,
    string $assunto,
    string $corpoHtml,
    string $corpoTexto,
    string $fromEmail,
    string $fromName
): bool {
    try {
        $mail = new \PHPMailer\PHPMailer\PHPMailer(true);
        $mail->CharSet = 'UTF-8';
        $mail->isSMTP();
        $mail->Host = (string)SMTP_HOST;
        $mail->SMTPAuth = true;
        $mail->Username = (string)SMTP_USER;
        $mail->Password = (string)SMTP_PASS;
        $mail->Port = (int)SMTP_PORT;
        $secure = defined('SMTP_SECURE') ? strtolower((string)SMTP_SECURE) : 'ssl';
        $mail->SMTPSecure = ($secure === 'tls')
            ? \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS
            : \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS;

        $mail->setFrom($fromEmail, $fromName);
        $mail->addAddress($para);
        $mail->isHTML(true);
        $mail->Subject = $assunto;
        $mail->Body = $corpoHtml;
        $mail->AltBody = $corpoTexto;
        $mail->send();
        return true;
    } catch (\Throwable $e) {
        error_log('PHPMailer error: ' . $e->getMessage());
        return false;
    }
}

/**
 * Minimal native PHP SMTP client (compatible with smtp.hostinger.com:465 SSL).
 */
function _mail_send_smtp_native(
    string $para,
    string $assunto,
    string $corpoHtml,
    string $fromEmail,
    string $fromName
): bool {
    $host = (string)SMTP_HOST;
    $port = (int)SMTP_PORT;
    $user = (string)SMTP_USER;
    $pass = (string)SMTP_PASS;
    $secure = defined('SMTP_SECURE') ? strtolower((string)SMTP_SECURE) : 'ssl';

    $remote = ($secure === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $port;
    $socket = @stream_socket_client($remote, $errno, $errstr, 15);
    if (!$socket) {
        error_log("SMTP connection failed ($errno): $errstr");
        return false;
    }
    stream_set_timeout($socket, 15);

    $read = static function () use ($socket): string {
        $resp = '';
        while (($line = fgets($socket, 515)) !== false) {
            $resp .= $line;
            if (strlen($line) < 4 || $line[3] === ' ') {
                break;
            }
        }
        return $resp;
    };

    $cmd = static function (string $command, array $expectedCodes) use ($socket, $read): bool {
        fwrite($socket, $command . "\r\n");
        $resp = $read();
        $code = (int)substr($resp, 0, 3);
        return in_array($code, $expectedCodes, true);
    };

    $greeting = $read();
    if ((int)substr($greeting, 0, 3) !== 220) {
        fclose($socket);
        return false;
    }

    $serverName = $_SERVER['SERVER_NAME'] ?? 'localhost';
    if (!$cmd('EHLO ' . $serverName, [250])) {
        fclose($socket);
        return false;
    }

    if ($secure === 'tls') {
        if (!$cmd('STARTTLS', [220])) {
            fclose($socket);
            return false;
        }
        if (!stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
            fclose($socket);
            return false;
        }
        if (!$cmd('EHLO ' . $serverName, [250])) {
            fclose($socket);
            return false;
        }
    }

    if (!$cmd('AUTH LOGIN', [334])
        || !$cmd(base64_encode($user), [334])
        || !$cmd(base64_encode($pass), [235])
        || !$cmd('MAIL FROM:<' . $fromEmail . '>', [250])
        || !$cmd('RCPT TO:<' . $para . '>', [250, 251])
        || !$cmd('DATA', [354])) {
        fclose($socket);
        return false;
    }

    $encodedSubject = '=?UTF-8?B?' . base64_encode($assunto) . '?=';
    $encodedFromName = '=?UTF-8?B?' . base64_encode($fromName) . '?=';

    $message = implode("\r\n", [
        'Date: ' . date('r'),
        'From: ' . $encodedFromName . ' <' . $fromEmail . '>',
        'To: <' . $para . '>',
        'Subject: ' . $encodedSubject,
        'MIME-Version: 1.0',
        'Content-Type: text/html; charset=UTF-8',
        'Content-Transfer-Encoding: base64',
        '',
        chunk_split(base64_encode($corpoHtml)),
        '.',
    ]);

    $ok = $cmd($message, [250]);
    $cmd('QUIT', [221]);
    fclose($socket);
    return $ok;
}
