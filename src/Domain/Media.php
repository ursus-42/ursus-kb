<?php
declare(strict_types=1);

namespace App\Domain;

use App\Core\Audit;
use App\Core\Db;
use App\Core\ValidationError;

/** Bilder (PNG, JPG, GIF, WebP; kein SVG). Ablage inhaltsadressiert unter storage/media, Ausgabe über /media/…. */
final class Media
{
    public const MAX_BYTES = 8 * 1024 * 1024;
    private const TYPES = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/gif' => 'gif', 'image/webp' => 'webp'];

    public static function storeUpload(array $file): array
    {
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file((string)$file['tmp_name'])) {
            throw new ValidationError('Das Bild konnte nicht hochgeladen werden.');
        }
        return self::store((string)file_get_contents((string)$file['tmp_name']), (string)($file['name'] ?? 'bild'));
    }

    public static function store(string $data, string $name): array
    {
        if (strlen($data) === 0 || strlen($data) > self::MAX_BYTES) {
            throw new ValidationError('Bilder dürfen höchstens 8 MB gross sein.');
        }
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($data) ?: '';
        if (!isset(self::TYPES[$mime])) {
            throw new ValidationError('Nur PNG, JPG, GIF oder WebP sind erlaubt.');
        }
        $info = @getimagesizefromstring($data);
        if ($info === false || $info[0] < 1 || $info[1] < 1 || $info[0] > 12000 || $info[1] > 12000) {
            throw new ValidationError('Die Datei ist kein gültiges Bild.');
        }
        $sha = hash('sha256', $data);
        $ext = self::TYPES[$mime];
        $existing = Db::one('SELECT * FROM media WHERE sha256 = :s', ['s' => $sha]);
        $dir = storage_path('media');
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        $path = $dir . '/' . $sha . '.' . $ext;
        if (!is_file($path)) {
            file_put_contents($path, $data, LOCK_EX);
        }
        if ($existing !== null) {
            return $existing + ['url' => self::url($existing)];
        }
        $row = [
            'sha256' => $sha, 'ext' => $ext, 'mime' => $mime, 'size' => strlen($data), 'width' => $info[0], 'height' => $info[1],
            'original_name' => mb_substr(basename($name), 0, 200), 'created_at' => Db::now(),
        ];
        $row['id'] = Db::insert('media', $row);
        Audit::log('media_upload', 'media:' . $row['id'], $row['original_name']);
        return $row + ['url' => self::url($row)];
    }

    public static function url(array $m): string
    {
        return url('/media/' . $m['sha256'] . '.' . $m['ext']);
    }

    /** @return list<array<string,mixed>> */
    public static function recent(int $n = 60): array
    {
        return Db::all('SELECT * FROM media ORDER BY id DESC LIMIT ' . max(1, $n));
    }

    public static function serve(string $file): void
    {
        if (!preg_match('/^([a-f0-9]{64})\.(png|jpg|gif|webp)$/', $file, $m)) {
            throw new \App\Core\HttpException(404, 'Bild nicht gefunden');
        }
        $row = Db::one('SELECT * FROM media WHERE sha256 = :s AND ext = :e', ['s' => $m[1], 'e' => $m[2]]);
        $path = storage_path('media/' . $file);
        if ($row === null || !is_file($path)) {
            throw new \App\Core\HttpException(404, 'Bild nicht gefunden');
        }
        header('Content-Type: ' . $row['mime']);
        header('Content-Length: ' . filesize($path));
        header('Cache-Control: public, max-age=31536000, immutable');
        header('X-Content-Type-Options: nosniff');
        header("Content-Security-Policy: default-src 'none'; sandbox");
        readfile($path);
    }
}
