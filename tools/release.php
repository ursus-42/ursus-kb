<?php
/*
 * Release-Paket bauen (auf dem Entwicklungsrechner, nicht auf dem Server):
 *   php tools/release.php keygen              → Schlüsselpaar erzeugen; öffentlichen Teil in src/UpdateKey.php eintragen,
 *                                               geheimen Teil sicher ablegen (KeePass), NIE ins Repository
 *   php tools/release.php build [--key=DATEI]  → dist/ursus-kb-<version>.zip, .sha256 und (mit Schlüssel) .sig
 * Normalerweise erledigt das die GitHub Action .github/workflows/release.yml beim Pushen eines Versions-Tags.
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}
$root = dirname(__DIR__);
$cmd = $argv[1] ?? '';

if ($cmd === 'keygen') {
    $kp = sodium_crypto_sign_keypair();
    echo "Öffentlich (src/UpdateKey.php): " . base64_encode(sodium_crypto_sign_publickey($kp)) . "\n";
    echo "Geheim (sicher ablegen!):       " . base64_encode(sodium_crypto_sign_secretkey($kp)) . "\n";
    exit(0);
}
if ($cmd !== 'build') {
    fwrite(STDERR, "Aufruf: php tools/release.php keygen | build [--key=DATEI]\n");
    exit(1);
}
preg_match("/VERSION = '([^']+)'/", (string)file_get_contents($root . '/src/Version.php'), $m);
$version = $m[1] ?? '';
if ($version === '') {
    fwrite(STDERR, "Version nicht gefunden.\n");
    exit(1);
}
$dist = $root . '/dist';
@mkdir($dist, 0775, true);
$zipFile = $dist . '/ursus-kb-' . $version . '.zip';
@unlink($zipFile);

// Nur versionierte Dateien, ohne Tests/Werkzeuge
exec('git -C ' . escapeshellarg($root) . ' ls-files', $files, $code);
if ($code !== 0) {
    fwrite(STDERR, "git ls-files fehlgeschlagen.\n");
    exit(1);
}
$skip = ['tests/', 'tools/', 'dist/', '.github/', 'docs/', '.gitignore', 'CLAUDE.md'];
$zip = new ZipArchive();
$zip->open($zipFile, ZipArchive::CREATE);
$n = 0;
foreach ($files as $f) {
    foreach ($skip as $s) {
        if (str_starts_with($f, $s)) {
            continue 2;
        }
    }
    $zip->addFile($root . '/' . $f, $f);
    $zip->setExternalAttributesName($f, ZipArchive::OPSYS_UNIX, 0644 << 16);
    $n++;
}
$zip->close();
$data = (string)file_get_contents($zipFile);
file_put_contents($zipFile . '.sha256', hash('sha256', $data) . '  ' . basename($zipFile) . "\n");
echo "$zipFile ($n Dateien)\n";

foreach ($argv as $a) {
    if (str_starts_with($a, '--key=')) {
        $sk = base64_decode(trim((string)file_get_contents(substr($a, 6))), true);
        if ($sk === false || strlen($sk) !== SODIUM_CRYPTO_SIGN_SECRETKEYBYTES) {
            fwrite(STDERR, "Geheimer Schlüssel ungültig.\n");
            exit(1);
        }
        file_put_contents($zipFile . '.sig', base64_encode(sodium_crypto_sign_detached($data, $sk)) . "\n");
        echo "signiert: $zipFile.sig\n";
    }
}
