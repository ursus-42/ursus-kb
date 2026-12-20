<?php
declare(strict_types=1);

namespace App\Domain;

use App\Core\Audit;
use App\Core\Config;
use App\Core\Db;
use App\Core\Migrator;
use App\Core\Settings;
use App\UpdateKey;
use App\Version;

/**
 * Selbst-Aktualisierung aus dem öffentlichen Repository.
 *
 * Release-Paket (Standard): GitHub-Release mit ursus-kb-<version>.zip, .zip.sha256 und – sobald ein Schlüssel in
 * UpdateKey hinterlegt ist – .zip.sig (Ed25519). Ablauf: prüfen → sichern (Datenbank + Programm) → entpacken →
 * Dateien ersetzen (config.php und storage/ bleiben) → Migrationen → bei Fehler alles zurück.
 * Git: Ist die Installation ein Git-Checkout und darf PHP Befehle ausführen, geht es auch mit «git pull --ff-only».
 */
final class Updater
{
    public const REPO = 'ursus-42/ursus-kb';

    private static function api(): string
    {
        $e = getenv('KB_UPDATE_API');
        return rtrim($e !== false && $e !== '' ? $e : (string)Config::get('update_api', 'https://api.github.com'), '/');
    }

    private static function repo(): string
    {
        return (string)Config::get('update_repo', self::REPO);
    }

    public static function http(string $url, int $timeout = 60): string
    {
        $ctx = stream_context_create(['http' => [
            'timeout' => $timeout,
            'follow_location' => 1,
            'max_redirects' => 5,
            'header' => "User-Agent: ursus-kb-updater\r\nAccept: application/vnd.github+json, application/octet-stream\r\n",
            'ignore_errors' => true,
        ]]);
        $data = @file_get_contents($url, false, $ctx);
        $status = 0;
        foreach ($http_response_header ?? [] as $h) {
            if (preg_match('#^HTTP/\S+\s+(\d{3})#', $h, $m)) {
                $status = (int)$m[1];
            }
        }
        if ($data === false || $status < 200 || $status >= 300) {
            throw new \RuntimeException('Abruf fehlgeschlagen (' . ($status ?: 'keine Verbindung') . '): ' . preg_replace('#\?.*$#', '', $url));
        }
        return $data;
    }

    public static function isGitCheckout(): bool
    {
        return is_dir(KB_ROOT . '/.git') && function_exists('proc_open');
    }

    /** @return array{current:string, latest:string, available:bool, notes:string, zip:?string, sha:?string, sig:?string, published:?string} */
    public static function check(): array
    {
        $rel = json_decode(self::http(self::api() . '/repos/' . self::repo() . '/releases/latest', 20), true);
        if (!is_array($rel) || !isset($rel['tag_name'])) {
            throw new \RuntimeException('Antwort von GitHub ist ungültig.');
        }
        $latest = ltrim((string)$rel['tag_name'], 'vV');
        $assets = [];
        foreach ((array)($rel['assets'] ?? []) as $a) {
            $assets[(string)$a['name']] = (string)$a['browser_download_url'];
        }
        $zipName = 'ursus-kb-' . $latest . '.zip';
        $out = [
            'current' => Version::VERSION,
            'latest' => $latest,
            'available' => version_compare($latest, Version::VERSION, '>'),
            'notes' => (string)($rel['body'] ?? ''),
            'zip' => $assets[$zipName] ?? null,
            'sha' => $assets[$zipName . '.sha256'] ?? null,
            'sig' => $assets[$zipName . '.sig'] ?? null,
            'published' => isset($rel['published_at']) ? (string)$rel['published_at'] : null,
        ];
        Settings::set('update_last_check', json_encode(['at' => Db::now(), 'latest' => $latest], JSON_UNESCAPED_UNICODE));
        return $out;
    }

    /** Führt das Update aus. @return string Meldung */
    public static function run(string $mode = 'release'): string
    {
        $lock = storage_path('update.lock');
        $fh = fopen($lock, 'c');
        if ($fh === false || !flock($fh, LOCK_EX | LOCK_NB)) {
            throw new \RuntimeException('Es läuft bereits ein Update.');
        }
        try {
            return $mode === 'git' ? self::runGit() : self::runRelease();
        } finally {
            flock($fh, LOCK_UN);
            fclose($fh);
        }
    }

    private static function runRelease(): string
    {
        $info = self::check();
        if (!$info['available']) {
            return 'Die App ist aktuell (Version ' . Version::VERSION . ').';
        }
        if ($info['zip'] === null || $info['sha'] === null) {
            throw new \RuntimeException('Das Release ' . $info['latest'] . ' enthält kein Update-Paket.');
        }
        $zipData = self::http($info['zip'], 300);
        $sha = strtolower(trim(explode(' ', trim(self::http($info['sha'], 30)))[0]));
        if (!hash_equals($sha, hash('sha256', $zipData))) {
            throw new \RuntimeException('Prüfsumme des Update-Pakets stimmt nicht – Update abgebrochen.');
        }
        $pub = UpdateKey::PUBLIC_KEY;
        if ($pub !== '') {
            if ($info['sig'] === null) {
                throw new \RuntimeException('Das Update-Paket ist nicht signiert – Update abgebrochen.');
            }
            $sig = base64_decode(trim(self::http($info['sig'], 30)), true);
            if ($sig === false || !function_exists('sodium_crypto_sign_verify_detached')
                || !sodium_crypto_sign_verify_detached($sig, $zipData, (string)base64_decode($pub, true))) {
                throw new \RuntimeException('Die Signatur des Update-Pakets ist ungültig – Update abgebrochen.');
            }
        }

        $tmp = storage_path('tmp/update-' . bin2hex(random_bytes(4)));
        mkdir($tmp, 0770, true);
        $zipFile = $tmp . '.zip';
        file_put_contents($zipFile, $zipData);
        $zip = new \ZipArchive();
        if ($zip->open($zipFile) !== true) {
            throw new \RuntimeException('Das Update-Paket lässt sich nicht öffnen.');
        }
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $n = (string)$zip->getNameIndex($i);
            if (str_contains($n, '..') || str_starts_with($n, '/') || str_contains($n, '\\')) {
                throw new \RuntimeException('Das Update-Paket enthält ungültige Pfade.');
            }
        }
        $zip->extractTo($tmp);
        $zip->close();
        $verFile = $tmp . '/src/Version.php';
        if (!is_file($verFile) || !preg_match("/VERSION = '([^']+)'/", (string)file_get_contents($verFile), $m) || $m[1] !== $info['latest']) {
            self::rmrf($tmp);
            throw new \RuntimeException('Das Update-Paket passt nicht zur Version ' . $info['latest'] . '.');
        }

        $backup = Backup::create('vor-' . $info['latest']);
        try {
            self::replaceCode($tmp);
            Migrator::run();
        } catch (\Throwable $e) {
            Backup::restoreCode($backup['files']);
            Backup::restoreDb($backup['db']);
            self::rmrf($tmp);
            @unlink($zipFile);
            Audit::log('update_failed', 'version:' . $info['latest'], $e->getMessage());
            throw new \RuntimeException('Update fehlgeschlagen, alter Stand wiederhergestellt: ' . $e->getMessage(), 0, $e);
        }
        self::rmrf($tmp);
        @unlink($zipFile);
        Backup::prune();
        if (function_exists('opcache_reset')) {
            @opcache_reset();
        }
        Audit::log('update', 'version:' . $info['latest'], 'von ' . Version::VERSION);
        Settings::set('update_last', json_encode(['at' => Db::now(), 'from' => Version::VERSION, 'to' => $info['latest']], JSON_UNESCAPED_UNICODE));
        return 'Update auf Version ' . $info['latest'] . ' installiert.';
    }

    private static function runGit(): string
    {
        if (!self::isGitCheckout()) {
            throw new \RuntimeException('Diese Installation ist kein Git-Checkout oder PHP darf keine Befehle ausführen.');
        }
        $backup = Backup::create('vor-git-pull');
        [$code, $out] = self::exec(['git', '-C', KB_ROOT, 'pull', '--ff-only']);
        if ($code !== 0) {
            throw new \RuntimeException('git pull fehlgeschlagen: ' . trim($out));
        }
        try {
            $applied = Migrator::run();
        } catch (\Throwable $e) {
            Backup::restoreDb($backup['db']);
            throw new \RuntimeException('Migration fehlgeschlagen, Datenbank wiederhergestellt: ' . $e->getMessage(), 0, $e);
        }
        Backup::prune();
        if (function_exists('opcache_reset')) {
            @opcache_reset();
        }
        Audit::log('update_git', '', trim($out));
        return 'git pull: ' . trim($out) . ($applied !== [] ? ' – Migrationen: ' . implode(', ', $applied) : '');
    }

    /** @param list<string> $cmd @return array{0:int,1:string} */
    private static function exec(array $cmd): array
    {
        $p = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if (!is_resource($p)) {
            return [1, 'Befehl kann nicht gestartet werden'];
        }
        $out = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        return [proc_close($p), (string)$out];
    }

    /** Ersetzt die Programmdateien durch die aus $src. Dateien, die es im neuen Stand nicht mehr gibt, werden entfernt. */
    private static function replaceCode(string $src): void
    {
        $root = realpath(KB_ROOT);
        foreach (Backup::CODE_DIRS as $d) {
            if (!is_dir($src . '/' . $d)) {
                continue;
            }
            $new = [];
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($src . '/' . $d, \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $f) {
                if (!$f->isFile()) {
                    continue;
                }
                $rel = substr($f->getPathname(), strlen($src) + 1);
                $new[$rel] = true;
                $target = $root . '/' . $rel;
                if (!is_dir(dirname($target))) {
                    mkdir(dirname($target), 0775, true);
                }
                if (!copy($f->getPathname(), $target . '.new') || !rename($target . '.new', $target)) {
                    throw new \RuntimeException('Datei kann nicht ersetzt werden: ' . $rel);
                }
            }
            if (is_dir($root . '/' . $d)) {
                $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root . '/' . $d, \FilesystemIterator::SKIP_DOTS));
                foreach ($it as $f) {
                    $rel = substr($f->getPathname(), strlen($root) + 1);
                    if ($f->isFile() && !isset($new[$rel])) {
                        @unlink($f->getPathname());
                    }
                }
            }
        }
        foreach (Backup::CODE_FILES as $f) {
            if (is_file($src . '/' . $f)) {
                copy($src . '/' . $f, $root . '/' . $f);
            }
        }
    }

    private static function rmrf(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($it as $f) {
            $f->isDir() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
        }
        @rmdir($dir);
    }
}
