<?php
declare(strict_types=1);

namespace App\Core;

/** Versand über SMTP (STARTTLS/SSL, AUTH LOGIN) oder PHP mail(). Für Tests: KB_MAIL_DIR → Dateien statt Versand. */
final class Mailer
{
    public static function send(string $to, string $subject, string $text): void
    {
        $fromAddr = Settings::get('mail_from');
        if ($fromAddr === '') {
            $fromAddr = 'noreply@' . preg_replace('/:\d+$/', '', (string)($_SERVER['HTTP_HOST'] ?? 'localhost'));
        }
        $fromName = Settings::get('mail_from_name') ?: Settings::get('site_name');
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
            throw new ValidationError('Ungültige Mailadresse.');
        }
        $subject = str_replace(["\r", "\n"], ' ', $subject);
        $headers = [
            'From' => self::encodeName($fromName) . ' <' . $fromAddr . '>',
            'To' => $to,
            'Subject' => self::encodeHeader($subject),
            'Date' => date('r'),
            'Message-ID' => '<' . bin2hex(random_bytes(12)) . '@' . (explode('@', $fromAddr)[1] ?? 'localhost') . '>',
            'MIME-Version' => '1.0',
            'Content-Type' => 'text/plain; charset=UTF-8',
            'Content-Transfer-Encoding' => 'quoted-printable',
            'Auto-Submitted' => 'auto-generated',
        ];
        $body = quoted_printable_encode(str_replace(["\r\n", "\r"], "\n", $text));

        $dir = getenv('KB_MAIL_DIR');
        if ($dir !== false && $dir !== '') {
            @mkdir($dir, 0775, true);
            $raw = '';
            foreach ($headers as $k => $v) {
                $raw .= "$k: $v\n";
            }
            file_put_contents($dir . '/' . microtime(true) . '-' . bin2hex(random_bytes(3)) . '.eml', $raw . "\n" . quoted_printable_decode($body));
            return;
        }

        if (Settings::get('mail_transport') === 'smtp') {
            self::smtp($fromAddr, $to, $headers, $body);
            return;
        }
        $h = $headers;
        unset($h['To'], $h['Subject']);
        $hs = '';
        foreach ($h as $k => $v) {
            $hs .= "$k: $v\r\n";
        }
        if (!mail($to, $headers['Subject'], str_replace("\n", "\r\n", $body), rtrim($hs), '-f' . $fromAddr)) {
            throw new \RuntimeException('Die Mail konnte nicht versendet werden (PHP mail).');
        }
    }

    private static function encodeHeader(string $s): string
    {
        return preg_match('/[^\x20-\x7e]/', $s) ? '=?UTF-8?B?' . base64_encode($s) . '?=' : $s;
    }

    private static function encodeName(string $s): string
    {
        $s = str_replace(['"', "\r", "\n"], '', $s);
        return preg_match('/[^\x20-\x7e]/', $s) ? self::encodeHeader($s) : '"' . $s . '"';
    }

    /** @param array<string,string> $headers */
    private static function smtp(string $from, string $to, array $headers, string $body): void
    {
        $host = Settings::get('smtp_host');
        $port = (int)Settings::get('smtp_port', '587');
        $secure = Settings::get('smtp_secure', 'tls');
        if ($host === '') {
            throw new \RuntimeException('SMTP-Server fehlt in den Einstellungen.');
        }
        $remote = ($secure === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $port;
        $ctx = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'peer_name' => $host]]);
        $s = @stream_socket_client($remote, $errno, $err, 15, STREAM_CLIENT_CONNECT, $ctx);
        if (!$s) {
            throw new \RuntimeException("SMTP-Server nicht erreichbar ($err).");
        }
        stream_set_timeout($s, 20);
        $read = static function () use ($s): array {
            $data = '';
            while (($line = fgets($s, 1024)) !== false) {
                $data .= $line;
                if (strlen($line) < 4 || $line[3] === ' ') {
                    break;
                }
            }
            return [(int)substr($data, 0, 3), $data];
        };
        $cmd = static function (string $c, array $ok) use ($s, $read): string {
            fwrite($s, $c . "\r\n");
            [$code, $data] = $read();
            if (!in_array($code, $ok, true)) {
                $shown = str_starts_with($c, 'AUTH') || preg_match('/^[A-Za-z0-9+\/=]+$/', $c) ? '(Anmeldung)' : $c;
                throw new \RuntimeException('SMTP-Fehler bei ' . $shown . ': ' . trim($data));
            }
            return $data;
        };
        $read();
        $ehlo = 'EHLO ' . (gethostname() ?: 'localhost');
        $cmd($ehlo, [250]);
        if ($secure === 'tls') {
            $cmd('STARTTLS', [220]);
            if (!stream_socket_enable_crypto($s, true, STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT)) {
                throw new \RuntimeException('STARTTLS fehlgeschlagen.');
            }
            $cmd($ehlo, [250]);
        }
        $user = Settings::get('smtp_user');
        if ($user !== '') {
            $cmd('AUTH LOGIN', [334]);
            $cmd(base64_encode($user), [334]);
            $cmd(base64_encode(Settings::get('smtp_pass')), [235]);
        }
        $cmd('MAIL FROM:<' . $from . '>', [250]);
        $cmd('RCPT TO:<' . $to . '>', [250, 251]);
        $cmd('DATA', [354]);
        $raw = '';
        foreach ($headers as $k => $v) {
            $raw .= "$k: $v\r\n";
        }
        $raw .= "\r\n" . str_replace("\n", "\r\n", $body);
        $raw = preg_replace('/^\./m', '..', $raw);
        $cmd($raw . "\r\n.", [250]);
        fwrite($s, "QUIT\r\n");
        fclose($s);
    }
}
