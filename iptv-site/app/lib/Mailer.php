<?php
declare(strict_types=1);

namespace App;

/** Email via SMTP (if configured in Settings) or PHP mail(). Plain text only. */
final class Mailer
{
    public static function send(string $to, string $subject, string $body): bool
    {
        $site    = (string) setting('site_name');
        $from    = (string) setting('mail_from') ?: (string) setting('support_email') ?: 'no-reply@' . preg_replace('/^www\./', '', (string) ($_SERVER['HTTP_HOST'] ?? 'localhost'));
        $subject = '[' . $site . '] ' . $subject;
        if (!empty(CONFIG['mail_log_only'])) {
            Log::info("MAIL to=$to subject=$subject");
            @file_put_contents(APP_ROOT . '/storage/logs/mail.log', "To: $to\nSubject: $subject\n\n$body\n-----\n", FILE_APPEND);
            return true;
        }
        if (setting('smtp_host')) {
            return self::smtp($to, $from, $site, $subject, $body);
        }
        $headers = 'From: ' . self::header($site) . " <$from>\r\nContent-Type: text/plain; charset=UTF-8\r\nMIME-Version: 1.0";
        return @mail($to, self::header($subject), $body, $headers);
    }

    private static function header(string $s): string
    {
        return '=?UTF-8?B?' . base64_encode(str_replace(["\r", "\n"], '', $s)) . '?=';
    }

    private static function smtp(string $to, string $from, string $site, string $subject, string $body): bool
    {
        $host   = (string) setting('smtp_host');
        $port   = (int) setting('smtp_port', 587);
        $secure = (string) setting('smtp_secure', 'tls');
        $fp     = @stream_socket_client(($secure === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $port, $errno, $err, 15);
        if (!$fp) {
            Log::error("SMTP connect failed: $err");
            return false;
        }
        stream_set_timeout($fp, 15);
        $read = static function () use ($fp): string {
            $data = '';
            while (($line = fgets($fp, 515)) !== false) {
                $data .= $line;
                if (isset($line[3]) && $line[3] === ' ') {
                    break;
                }
            }
            return $data;
        };
        $cmd = static function (string $c, array $ok) use ($fp, $read): bool {
            fwrite($fp, $c . "\r\n");
            $r = $read();
            if (!in_array((int) substr($r, 0, 3), $ok, true)) {
                Log::error('SMTP unexpected reply to ' . strtok($c, ' ') . ': ' . trim($r));
                return false;
            }
            return true;
        };
        $read();
        $ehlo = 'EHLO ' . ($_SERVER['SERVER_NAME'] ?? 'localhost');
        $ok   = $cmd($ehlo, [250]);
        if ($ok && $secure === 'tls') {
            $ok = $cmd('STARTTLS', [220]) && stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT) && $cmd($ehlo, [250]);
        }
        if ($ok && setting('smtp_user')) {
            $ok = $cmd('AUTH LOGIN', [334]) && $cmd(base64_encode((string) setting('smtp_user')), [334]) && $cmd(base64_encode((string) setting('smtp_pass')), [235]);
        }
        $msg = 'From: ' . self::header($site) . " <$from>\r\nTo: <$to>\r\nSubject: " . self::header($subject) . "\r\nDate: " . date('r') . "\r\nMIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: 8bit\r\n\r\n" . preg_replace('/^\./m', '..', str_replace("\n", "\r\n", $body));
        $ok = $ok && $cmd("MAIL FROM:<$from>", [250]) && $cmd("RCPT TO:<$to>", [250, 251]) && $cmd('DATA', [354]) && $cmd($msg . "\r\n.", [250]);
        @fwrite($fp, "QUIT\r\n");
        fclose($fp);
        return $ok;
    }
}
