<?php
declare(strict_types=1);

namespace App\Domain;

use App\Core\Audit;
use App\Core\Db;
use App\Core\Mailer;
use App\Core\Settings;
use App\Core\ValidationError;

/**
 * Kommentare: nur mit bestätigter Mailadresse (Code) oder angemeldetem Konto. Je nach Einstellung erst nach Freischaltung
 * sichtbar. Die Mailadresse wird nie öffentlich angezeigt.
 */
final class Comments
{
    public const MAX_LEN = 3000;

    /** Legt den Kommentar an. Ohne Konto: Status «unverified» + Code per Mail; liefert [commentId, codeId|null]. */
    public static function submit(array $article, string $name, string $email, string $body, ?array $user): array
    {
        if (Settings::get('comments_enabled') !== '1') {
            throw new ValidationError('Kommentare sind ausgeschaltet.');
        }
        if ($article['status'] !== 'published') {
            throw new ValidationError('Diesen Beitrag gibt es nicht.');
        }
        $body = trim(str_replace("\r\n", "\n", $body));
        if ($body === '' || mb_strlen($body) > self::MAX_LEN) {
            throw new ValidationError('Bitte einen Kommentar mit höchstens ' . self::MAX_LEN . ' Zeichen schreiben.');
        }
        if ($user !== null) {
            $name = (string)$user['name'];
            $email = (string)$user['email'];
        }
        $name = trim($name);
        $email = mb_strtolower(trim($email));
        if ($name === '' || mb_strlen($name) > 120) {
            throw new ValidationError('Bitte Ihren Namen angeben.');
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new ValidationError('Bitte eine gültige Mailadresse angeben.');
        }
        $status = $user !== null ? self::afterVerify() : 'unverified';
        $id = Db::insert('comments', [
            'article_id' => $article['id'], 'user_id' => $user['id'] ?? null, 'name' => $name, 'email' => $email,
            'body' => $body, 'status' => $status, 'created_at' => Db::now(),
        ]);
        if ($user !== null) {
            self::notify($id);
            return [$id, null];
        }
        $codeId = EmailCodes::issue($email, 'comment', $id);
        return [$id, $codeId];
    }

    public static function confirm(int $codeId, string $code): array
    {
        $row = EmailCodes::verify($codeId, 'comment', $code);
        $c = Db::one('SELECT * FROM comments WHERE id = :id', ['id' => $row['ref_id']]);
        if ($c === null || $c['status'] !== 'unverified') {
            throw new ValidationError('Diesen Kommentar gibt es nicht mehr.');
        }
        $status = self::afterVerify();
        Db::run('UPDATE comments SET status = :s WHERE id = :id', ['s' => $status, 'id' => $c['id']]);
        self::notify((int)$c['id']);
        $c['status'] = $status;
        return $c;
    }

    private static function afterVerify(): string
    {
        return Settings::get('comments_moderated') === '1' ? 'pending' : 'approved';
    }

    private static function notify(int $id): void
    {
        $to = Settings::get('notify_email');
        if ($to === '') {
            return;
        }
        $c = Db::one('SELECT c.*, a.title FROM comments c JOIN articles a ON a.id = c.article_id WHERE c.id = :id', ['id' => $id]);
        if ($c === null) {
            return;
        }
        try {
            Mailer::send($to, 'Neuer Kommentar: ' . $c['title'], "Neuer Kommentar von {$c['name']} zu «{$c['title']}»"
                . ($c['status'] === 'pending' ? ' (wartet auf Freischaltung)' : '') . ":\n\n{$c['body']}\n\n" . absolute_url('/admin/kommentare') . "\n");
        } catch (\Throwable) {
            // Benachrichtigung ist nicht kritisch
        }
    }

    /** @return list<array<string,mixed>> */
    public static function visible(int $articleId): array
    {
        return Db::all("SELECT id, name, body, created_at FROM comments WHERE article_id = :a AND status = 'approved' ORDER BY created_at", ['a' => $articleId]);
    }

    public static function setStatus(int $id, string $status): void
    {
        if (!in_array($status, ['approved', 'rejected'], true)) {
            throw new ValidationError('Ungültiger Status.');
        }
        Db::run('UPDATE comments SET status = :s WHERE id = :id', ['s' => $status, 'id' => $id]);
        Audit::log('comment_' . $status, 'comment:' . $id);
    }

    public static function delete(int $id): void
    {
        Db::run('DELETE FROM comments WHERE id = :id', ['id' => $id]);
        Audit::log('comment_delete', 'comment:' . $id);
    }

    /** Unbestätigte Kommentare nach 2 Tagen entfernen. */
    public static function purge(): void
    {
        Db::run("DELETE FROM comments WHERE status = 'unverified' AND created_at < DATE_SUB(NOW(), INTERVAL 2 DAY)");
    }
}
