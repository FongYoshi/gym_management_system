<?php
/**
 * Minimal SMTP sender (e.g. through Gmail), because XAMPP has no mail server and mail() fails.
 * Settings live in config/config.php (SMTP_*). Returns false when email isn't set up or sending fails;
 * the reason goes to the PHP error log, never to the page.
 *
 *   send_mail('someone@example.com', 'Subject', "Plain text", '<p>Optional HTML</p>');
 *
 * ponytail: one message per connection, no attachments/retries; switch to PHPMailer if the app ever
 * needs bulk mail or attachments.
 */
declare(strict_types=1);

function mail_is_configured(): bool
{
    return SMTP_USER !== '' && SMTP_PASS !== '';
}

function send_mail(string $to, string $subject, string $text, ?string $html = null): bool
{
    if (!mail_is_configured() || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
        return false;
    }
    try {
        smtp_send($to, $subject, $text, $html);
        return true;
    } catch (RuntimeException $e) {
        error_log('send_mail failed: ' . $e->getMessage());
        return false;
    }
}

/** Talks SMTP: connect -> (STARTTLS) -> login -> send one message. Throws RuntimeException on any error. */
function smtp_send(string $to, string $subject, string $text, ?string $html): void
{
    $remote = (SMTP_SECURE === 'ssl' ? 'ssl://' : 'tcp://') . SMTP_HOST . ':' . SMTP_PORT;
    $socket = @stream_socket_client($remote, $errNo, $errStr, 10);
    if (!$socket) {
        throw new RuntimeException("cannot connect to $remote ($errStr)");
    }
    stream_set_timeout($socket, 10);

    try {
        $talk = function (?string $line, int $expect) use ($socket): string {
            if ($line !== null) {
                fwrite($socket, $line . "\r\n");
            }
            $reply = '';
            while (($row = fgets($socket, 515)) !== false) {
                $reply .= $row;
                if (!isset($row[3]) || $row[3] !== '-') {   // "250-..." = more lines follow, "250 ..." = last line
                    break;
                }
            }
            if ((int) substr($reply, 0, 3) !== $expect) {
                $shown = $line !== null && str_starts_with($line, 'AUTH') ? 'AUTH' : ($line ?? 'greeting');
                throw new RuntimeException("SMTP $shown -> " . trim($reply ?: 'no reply'));
            }
            return $reply;
        };

        $host = gethostname() ?: 'localhost';
        $talk(null, 220);
        $talk("EHLO $host", 250);
        if (SMTP_SECURE === 'tls') {
            $talk('STARTTLS', 220);
            if (!stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT)) {
                throw new RuntimeException('TLS handshake failed');
            }
            $talk("EHLO $host", 250);
        }
        $talk('AUTH LOGIN', 334);
        $talk(base64_encode(SMTP_USER), 334);
        $talk(base64_encode(SMTP_PASS), 235);
        $talk('MAIL FROM:<' . SMTP_USER . '>', 250);
        $talk("RCPT TO:<$to>", 250);
        $talk('DATA', 354);
        // Base64 bodies never start a line with "." and keep lines short, so no dot-stuffing is needed.
        fwrite($socket, build_mime($to, $subject, $text, $html) . "\r\n.\r\n");
        $talk(null, 250);
        $talk('QUIT', 221);
    } finally {
        fclose($socket);
    }
}

function build_mime(string $to, string $subject, string $text, ?string $html): string
{
    $encode = fn (string $s): string => '=?UTF-8?B?' . base64_encode(str_replace(["\r", "\n"], '', $s)) . '?=';
    $body64 = fn (string $s): string => rtrim(chunk_split(base64_encode($s), 76, "\r\n"));
    $domain = substr(strrchr(SMTP_USER, '@') ?: '@localhost', 1);

    $headers = [
        'Date: ' . date('r'),
        'From: ' . $encode(MAIL_FROM_NAME) . ' <' . SMTP_USER . '>',
        "To: <$to>",
        'Subject: ' . $encode($subject),
        'Message-ID: <' . bin2hex(random_bytes(12)) . "@$domain>",
        'MIME-Version: 1.0',
    ];

    if ($html === null) {
        $headers[] = 'Content-Type: text/plain; charset=UTF-8';
        $headers[] = 'Content-Transfer-Encoding: base64';
        return implode("\r\n", $headers) . "\r\n\r\n" . $body64($text);
    }

    $b = 'b_' . bin2hex(random_bytes(8));
    $headers[] = "Content-Type: multipart/alternative; boundary=\"$b\"";
    return implode("\r\n", $headers) . "\r\n\r\n"
        . "--$b\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . $body64($text) . "\r\n"
        . "--$b\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . $body64($html) . "\r\n"
        . "--$b--";
}
