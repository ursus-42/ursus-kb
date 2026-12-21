<?php
declare(strict_types=1);

namespace App\Core;

final class Settings
{
    /** Vorgaben, solange nichts gespeichert ist. */
    public const DEFAULTS = [
        'site_name' => 'Hilfe-Center',
        'site_tagline' => 'Wie können wir helfen?',
        'company' => '',
        'footer_text' => '',
        'contact_url' => '',
        'contact_label' => 'Kontakt',
        'privacy_url' => '',
        'imprint_url' => '',
        'article_disclaimer' => 'Die Anleitungen sind sorgfältig erstellt, ersetzen aber keine individuelle Beratung. Die Anwendung erfolgt auf eigenes Risiko – bei Eingriffen in Registry, Kommandozeile oder Systemeinstellungen empfehlen wir vorher eine Datensicherung.',
        'comment_rules' => 'Kommentare werden vor der Veröffentlichung geprüft. Bitte keine Passwörter, Kundendaten oder andere vertrauliche Angaben posten. Werbung und beleidigende Beiträge werden nicht freigeschaltet.',
        'mail_from' => '',
        'mail_from_name' => '',
        'mail_transport' => 'mail',
        'smtp_host' => '',
        'smtp_port' => '587',
        'smtp_secure' => 'tls',
        'smtp_user' => '',
        'smtp_pass' => '',
        'notify_email' => '',
        'comments_enabled' => '1',
        'comments_moderated' => '1',
        'review_months' => '6',
        'ai_note' => '(Mit KI überarbeitet)',
        'logo_media' => '',
        'update_channel' => 'release',
        'update_auto' => '0',
    ];

    /** Werte, die verschlüsselt gespeichert werden. */
    private const SECRET = ['smtp_pass'];

    /** @var array<string,string>|null */
    private static ?array $cache = null;

    public static function get(string $name, string $default = ''): string
    {
        if (self::$cache === null) {
            self::$cache = [];
            try {
                foreach (Db::all('SELECT name, value FROM settings') as $r) {
                    self::$cache[$r['name']] = $r['value'];
                }
            } catch (\Throwable) {
                // vor der Installation
            }
        }
        if (array_key_exists($name, self::$cache)) {
            $v = self::$cache[$name];
            return in_array($name, self::SECRET, true) ? Crypto::decrypt($v) : $v;
        }
        return $default !== '' ? $default : (self::DEFAULTS[$name] ?? '');
    }

    public static function set(string $name, string $value): void
    {
        $stored = in_array($name, self::SECRET, true) && $value !== '' ? Crypto::encrypt($value) : $value;
        Db::run('INSERT INTO settings (name, value) VALUES (:n, :v) ON DUPLICATE KEY UPDATE value = VALUES(value)', ['n' => $name, 'v' => $stored]);
        self::$cache = null;
    }

    public static function flush(): void
    {
        self::$cache = null;
    }
}
