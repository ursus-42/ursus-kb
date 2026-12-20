<?php
declare(strict_types=1);

namespace App\Domain;

use App\Core\Auth;
use App\Core\Db;

/**
 * Aufrufzähler. Gezählt wird pro Sitzung höchstens alle 30 Minuten einmal; Suchmaschinen/Bots und die Redaktion zählen
 * nicht. Es wird keine IP-Adresse gespeichert.
 */
final class Views
{
    private const BOTS = '/bot|crawl|spider|slurp|bingpreview|facebookexternalhit|embedly|quora link|whatsapp|telegram|preview|monitor|curl|wget|python|httpclient|headless|lighthouse|pingdom|uptime/i';

    public static function count(array $article): bool
    {
        $ua = (string)($_SERVER['HTTP_USER_AGENT'] ?? '');
        if ($ua === '' || preg_match(self::BOTS, $ua) || Auth::isStaff()) {
            return false;
        }
        $id = (int)$article['id'];
        $seen = $_SESSION['views'][$id] ?? 0;
        if (time() - (int)$seen < 1800) {
            return false;
        }
        $_SESSION['views'][$id] = time();
        Db::run('UPDATE articles SET views = views + 1 WHERE id = :id', ['id' => $id]);
        Db::run('INSERT INTO article_views_daily (article_id, day, views) VALUES (:a, CURDATE(), 1) ON DUPLICATE KEY UPDATE views = views + 1', ['a' => $id]);
        return true;
    }

    /** Aufrufe der letzten Tage. @return array<string,int> */
    public static function lastDays(int $articleId, int $days = 30): array
    {
        $out = [];
        foreach (Db::all('SELECT day, views FROM article_views_daily WHERE article_id = :a AND day > DATE_SUB(CURDATE(), INTERVAL ' . (int)$days . ' DAY) ORDER BY day', ['a' => $articleId]) as $r) {
            $out[(string)$r['day']] = (int)$r['views'];
        }
        return $out;
    }
}
