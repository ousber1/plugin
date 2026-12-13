<?php
/**
 * Serveur SMTP de test minimal (sans TLS ni authentification) : chaque message reçu est
 * enregistré dans un fichier .eml du dossier indiqué. Usage : php smtp_sink.php <port> <dossier>
 */
declare(strict_types=1);

$port = (int) ($argv[1] ?? 2525);
$dir = (string) ($argv[2] ?? sys_get_temp_dir());
@mkdir($dir, 0700, true);
$server = stream_socket_server('tcp://127.0.0.1:' . $port, $errno, $errstr);
if (!$server) {
    fwrite(STDERR, "SMTP sink : {$errstr}\n");
    exit(1);
}
$n = 0;
while ($c = @stream_socket_accept($server, -1)) {
    stream_set_timeout($c, 10);
    fwrite($c, "220 sink ESMTP\r\n");
    $data = null;
    $env = '';
    while (($line = fgets($c)) !== false) {
        if ($data !== null) {
            if (rtrim($line, "\r\n") === '.') {
                file_put_contents($dir . '/' . sprintf('%05d', ++$n) . '.eml', $env . "\r\n" . $data);
                $data = null;
                fwrite($c, "250 OK queued\r\n");
                continue;
            }
            $data .= $line;
            continue;
        }
        $cmd = strtoupper(substr(trim($line), 0, 4));
        if ($cmd === 'EHLO' || $cmd === 'HELO') {
            fwrite($c, "250-sink\r\n250 8BITMIME\r\n");
        } elseif ($cmd === 'MAIL' || $cmd === 'RCPT') {
            $env .= 'X-Envelope: ' . trim($line) . "\r\n";
            fwrite($c, "250 OK\r\n");
        } elseif ($cmd === 'DATA') {
            $data = '';
            fwrite($c, "354 go\r\n");
        } elseif ($cmd === 'QUIT') {
            fwrite($c, "221 bye\r\n");
            break;
        } else {
            fwrite($c, "250 OK\r\n");
        }
    }
    fclose($c);
}
