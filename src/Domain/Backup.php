<?php
declare(strict_types=1);

namespace App\Domain;

use App\Core\Db;

/**
 * Sicherung vor einem Update: Datenbank als SQL (gzip) und Programmdateien als ZIP unter storage/backups.
 * Bilder (storage/media) und config.php werden beim Update nicht angetastet und deshalb nicht mitgesichert.
 */
final class Backup
{
    /** Ordner, die zum Programm gehören (werden beim Update ersetzt). */
    public const CODE_DIRS = ['src', 'views', 'lib', 'migrations', 'cli', 'public'];
    public const CODE_FILES = ['index.php', '.htaccess', 'README.md', 'LICENSE', 'CHANGELOG.md'];

    public static function dir(): string
    {
        $d = storage_path('backups');
        if (!is_dir($d)) {
            mkdir($d, 0770, true);
        }
        if (!is_file($d . '/.htaccess')) {
            file_put_contents($d . '/.htaccess', "Require all denied\nDeny from all\n");
            file_put_contents($d . '/index.html', '');
        }
        return $d;
    }

    /** @return array{dir:string, db:string, files:string} */
    public static function create(string $label): array
    {
        $name = date('Ymd-His') . '-' . preg_replace('/[^A-Za-z0-9.]+/', '-', $label) . '-' . bin2hex(random_bytes(4));
        $dir = self::dir() . '/' . $name;
        mkdir($dir, 0770, true);
        $db = $dir . '/datenbank.sql.gz';
        self::dumpDb($db);
        $files = $dir . '/programm.zip';
        self::zipCode($files);
        return ['dir' => $dir, 'db' => $db, 'files' => $files];
    }

    public static function dumpDb(string $file): void
    {
        $gz = gzopen($file, 'wb6');
        if ($gz === false) {
            throw new \RuntimeException('Sicherung kann nicht geschrieben werden: ' . $file);
        }
        $pdo = Db::pdo();
        gzwrite($gz, "-- ursus-kb Sicherung " . date('c') . "\nSET FOREIGN_KEY_CHECKS=0;\n");
        foreach ($pdo->query('SHOW TABLES')->fetchAll(\PDO::FETCH_COLUMN) as $t) {
            $create = $pdo->query('SHOW CREATE TABLE `' . $t . '`')->fetch(\PDO::FETCH_NUM)[1];
            gzwrite($gz, "DROP TABLE IF EXISTS `$t`;\n$create;\n");
            $st = $pdo->query('SELECT * FROM `' . $t . '`');
            $batch = [];
            while ($row = $st->fetch(\PDO::FETCH_NUM)) {
                $batch[] = '(' . implode(',', array_map(static fn($v) => $v === null ? 'NULL' : $pdo->quote((string)$v), $row)) . ')';
                if (count($batch) >= 200) {
                    gzwrite($gz, "INSERT INTO `$t` VALUES " . implode(",\n", $batch) . ";\n");
                    $batch = [];
                }
            }
            if ($batch !== []) {
                gzwrite($gz, "INSERT INTO `$t` VALUES " . implode(",\n", $batch) . ";\n");
            }
        }
        gzwrite($gz, "SET FOREIGN_KEY_CHECKS=1;\n");
        gzclose($gz);
    }

    public static function restoreDb(string $file): void
    {
        $sql = gzdecode((string)file_get_contents($file));
        if ($sql === false) {
            throw new \RuntimeException('Sicherung der Datenbank ist beschädigt.');
        }
        $pdo = Db::pdo();
        $buf = '';
        $inStr = false;
        $len = strlen($sql);
        for ($i = 0; $i < $len; $i++) {
            $ch = $sql[$i];
            $buf .= $ch;
            if ($ch === '\\' && $inStr) {
                $buf .= $sql[++$i] ?? '';
                continue;
            }
            if ($ch === "'") {
                $inStr = !$inStr;
            } elseif ($ch === ';' && !$inStr) {
                $stmt = trim(preg_replace('/^--.*$/m', '', $buf) ?? '');
                if ($stmt !== '' && $stmt !== ';') {
                    $pdo->exec($stmt);
                }
                $buf = '';
            }
        }
    }

    public static function zipCode(string $file): void
    {
        $zip = new \ZipArchive();
        if ($zip->open($file, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException('ZIP kann nicht angelegt werden.');
        }
        $root = realpath(KB_ROOT);
        foreach (self::CODE_DIRS as $d) {
            if (!is_dir($root . '/' . $d)) {
                continue;
            }
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root . '/' . $d, \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $f) {
                if ($f->isFile()) {
                    $zip->addFile($f->getPathname(), substr($f->getPathname(), strlen($root) + 1));
                }
            }
        }
        foreach (self::CODE_FILES as $f) {
            if (is_file($root . '/' . $f)) {
                $zip->addFile($root . '/' . $f, $f);
            }
        }
        $zip->close();
    }

    public static function restoreCode(string $file): void
    {
        $zip = new \ZipArchive();
        if ($zip->open($file) !== true) {
            throw new \RuntimeException('Programm-Sicherung ist beschädigt.');
        }
        $zip->extractTo(KB_ROOT);
        $zip->close();
    }

    /** Alte Sicherungen entfernen, die neusten $keep bleiben. */
    public static function prune(int $keep = 5): void
    {
        $dirs = glob(self::dir() . '/*', GLOB_ONLYDIR) ?: [];
        rsort($dirs);
        foreach (array_slice($dirs, $keep) as $d) {
            foreach (glob($d . '/*') ?: [] as $f) {
                @unlink($f);
            }
            @rmdir($d);
        }
    }

    /** @return list<array{name:string, size:int}> */
    public static function list(): array
    {
        $out = [];
        $dirs = glob(self::dir() . '/*', GLOB_ONLYDIR) ?: [];
        rsort($dirs);
        foreach ($dirs as $d) {
            $size = 0;
            foreach (glob($d . '/*') ?: [] as $f) {
                $size += (int)filesize($f);
            }
            $out[] = ['name' => basename($d), 'size' => $size];
        }
        return $out;
    }
}
