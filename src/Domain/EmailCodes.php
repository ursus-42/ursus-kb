<?php
declare(strict_types=1);

namespace App\Domain;

use App\Core\Db;
use App\Core\Mailer;
use App\Core\Settings;
use App\Core\ValidationError;

/** Bestätigungscodes per Mail (Kommentar, Registrierung, Anmeldung von Kunden). */
final class EmailCodes
{
    public const TTL_MIN = 15;
    public const MAX_PER_HOUR = 5;
    public const MAX_ATTEMPTS = 5;

    private const TEXTS = [
        'comment' => ['Ihr Bestätigungscode für den Kommentar', 'Bitte geben Sie diesen Code ein, um Ihren Kommentar zu bestätigen:'],
        'register' => ['Ihr Code für die Registrierung', 'Bitte geben Sie diesen Code ein, um Ihr Konto zu bestätigen:'],
        'login' => ['Ihr Anmeldecode', 'Bitte geben Sie diesen Code ein, um sich anzumelden:'],
    ];

    public static function issue(string $email, string $purpose, ?int $refId = null): int
    {
        $email = mb_strtolower(trim($email));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new ValidationError('Bitte eine gültige Mailadresse angeben.');
        }
        $n = (int)Db::value('SELECT COUNT(*) FROM email_codes WHERE email = :e AND created_at > DATE_SUB(NOW(), INTERVAL 1 HOUR)', ['e' => $email]);
        if ($n >= self::MAX_PER_HOUR) {
            throw new ValidationError('Es wurden zu viele Codes an diese Adresse gesendet. Bitte versuchen Sie es in einer Stunde nochmals.');
        }
        $code = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $id = Db::insert('email_codes', [
            'email' => $email, 'purpose' => $purpose, 'code_hash' => self::hash($code), 'ref_id' => $refId,
            'expires_at' => date('Y-m-d H:i:s', time() + self::TTL_MIN * 60), 'created_at' => Db::now(),
        ]);
        [$subject, $intro] = self::TEXTS[$purpose] ?? self::TEXTS['login'];
        $site = Settings::get('site_name');
        Mailer::send($email, $subject . ' – ' . $site, "Guten Tag\n\n$intro\n\n    $code\n\nDer Code gilt " . self::TTL_MIN
            . " Minuten. Haben Sie nichts angefordert, können Sie diese Mail ignorieren.\n\nFreundliche Grüsse\n$site\n" . absolute_url('/') . "\n");
        return $id;
    }

    /** Prüft den Code; liefert die Zeile (email, ref_id) oder wirft. */
    public static function verify(int $id, string $purpose, string $code): array
    {
        $row = Db::one('SELECT * FROM email_codes WHERE id = :id AND purpose = :p', ['id' => $id, 'p' => $purpose]);
        $expired = new ValidationError('Der Code ist abgelaufen. Bitte fordern Sie einen neuen an.');
        if ($row === null || $row['used_at'] !== null || strtotime((string)$row['expires_at']) < time()) {
            throw $expired;
        }
        if ((int)$row['attempts'] >= self::MAX_ATTEMPTS) {
            throw new ValidationError('Zu viele Fehlversuche. Bitte fordern Sie einen neuen Code an.');
        }
        $code = preg_replace('/\D/', '', $code) ?? '';
        if (!hash_equals((string)$row['code_hash'], self::hash($code))) {
            Db::run('UPDATE email_codes SET attempts = attempts + 1 WHERE id = :id', ['id' => $id]);
            throw new ValidationError('Der Code ist falsch.');
        }
        Db::run('UPDATE email_codes SET used_at = NOW() WHERE id = :id', ['id' => $id]);
        return $row;
    }

    private static function hash(string $code): string
    {
        return hash_hmac('sha256', $code, (string)\App\Core\Config::get('app_key', ''));
    }

    public static function purge(): void
    {
        Db::run('DELETE FROM email_codes WHERE created_at < DATE_SUB(NOW(), INTERVAL 2 DAY)');
    }
}
