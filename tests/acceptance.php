<?php
/*
 * Abnahmetests für ursus-kb.
 *   php tests/acceptance.php
 * Braucht MySQL/MariaDB: KB_TEST_DB (Standard kb_test), KB_TEST_USER/KB_TEST_PASS (Standard kb/kbtest), KB_TEST_ROOT_USER
 * (Standard root, ohne Passwort) zum Neuanlegen der Testdatenbank. Die App läuft aus einer Kopie in einem temporären Ordner
 * (der Update-Test ersetzt dort Dateien). Optional: Passkey-Test mit Playwright (node), falls vorhanden.
 */
declare(strict_types=1);

const ROOT = __DIR__ . '/..';
$dbName = getenv('KB_TEST_DB') ?: 'kb_test';
$dbUser = getenv('KB_TEST_USER') ?: 'kb';
$dbPass = getenv('KB_TEST_PASS') !== false ? (string)getenv('KB_TEST_PASS') : 'kbtest';
$rootUser = getenv('KB_TEST_ROOT_USER') ?: 'root';
$rootPass = (string)(getenv('KB_TEST_ROOT_PASS') ?: '');
$dbHost = getenv('KB_TEST_HOST') ?: 'localhost';

$pass = 0;
$fail = 0;
function setting_val(callable $val, string $k): string { return (string)$val('SELECT value FROM settings WHERE name = ?', [$k]); }
function check(string $name, bool $ok, string $info = ''): void
{
    global $pass, $fail;
    if ($ok) {
        $pass++;
        echo "  \033[32m✓\033[0m $name\n";
    } else {
        $fail++;
        echo "  \033[31m✗ $name\033[0m" . ($info !== '' ? "\n      " . substr(str_replace("\n", "\n      ", $info), 0, 1500) : '') . "\n";
    }
}
function section(string $s): void
{
    echo "\n\033[1m$s\033[0m\n";
}

// ---------- Vorbereitung ----------
$tmp = sys_get_temp_dir() . '/kb-test-' . bin2hex(random_bytes(4));
$app = $tmp . '/app';
mkdir($app . '/storage', 0777, true);
mkdir($tmp . '/mail', 0777, true);
foreach (['src', 'views', 'lib', 'public', 'migrations', 'cli'] as $d) {
    exec('cp -r ' . escapeshellarg(ROOT . '/' . $d) . ' ' . escapeshellarg($app . '/'));
}
foreach (['index.php', '.htaccess', 'LICENSE'] as $f) {
    copy(ROOT . '/' . $f, $app . '/' . $f);
}
copy(ROOT . '/tests/router.php', $app . '/router.php');
file_put_contents($app . '/router.php', str_replace("/../public", "/public", (string)file_get_contents($app . '/router.php')));

$pdo = new PDO("mysql:host=$dbHost;charset=utf8mb4", $rootUser, $rootPass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec("DROP DATABASE IF EXISTS `$dbName`");
$pdo->exec("CREATE DATABASE `$dbName` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");

$port = 8800 + random_int(0, 99);
$upPort = $port + 100;
$base = "http://127.0.0.1:$port";
$cfg = $tmp . '/config.php';
$env = 'KB_CONFIG=' . escapeshellarg($cfg) . ' KB_MAIL_DIR=' . escapeshellarg($tmp . '/mail')
    . ' KB_UPDATE_API=' . escapeshellarg("http://127.0.0.1:$upPort");
$server = proc_open("$env exec php -S 127.0.0.1:$port -t " . escapeshellarg($app . '/public') . " " . escapeshellarg($app . '/router.php'), [1 => ['file', $tmp . '/server.log', 'a'], 2 => ['file', $tmp . '/server.log', 'a']], $pipes, $app);
$fake = null;
register_shutdown_function(static function () use (&$server, &$fake, $tmp): void {
    foreach ([$server, $fake] as $p) {
        if (is_resource($p)) {
            proc_terminate($p);
        }
    }
    if (getenv('KB_TEST_KEEP') === false) {
        exec('rm -rf ' . escapeshellarg($tmp));
    } else {
        echo "Testordner: $tmp\n";
    }
});
for ($i = 0; $i < 50 && @fsockopen('127.0.0.1', $port) === false; $i++) {
    usleep(100000);
}

// ---------- HTTP-Hilfen ----------
final class Client
{
    public array $cookies = [];
    public string $ua = 'Mozilla/5.0 (X11; Linux x86_64) Firefox/130.0 Testbrowser';

    public function __construct(private string $base)
    {
    }

    /** @return array{status:int, body:string, location:string, headers:array} */
    public function req(string $method, string $path, array|string|null $data = null, array $headers = []): array
    {
        $ch = curl_init($this->base . $path);
        $h = ['User-Agent: ' . $this->ua];
        if ($this->cookies !== []) {
            $h[] = 'Cookie: ' . implode('; ', array_map(static fn($k, $v) => "$k=$v", array_keys($this->cookies), $this->cookies));
        }
        foreach ($headers as $k => $v) {
            $h[] = "$k: $v";
        }
        curl_setopt_array($ch, [CURLOPT_CUSTOMREQUEST => $method, CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_HTTPHEADER => $h, CURLOPT_TIMEOUT => 120]);
        if ($data !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, is_array($data) && !self::hasFile($data) ? http_build_query($data) : $data);
        }
        $raw = (string)curl_exec($ch);
        $hs = (int)curl_getinfo($ch, CURLINFO_HEADER_SIZE);
        $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        $head = substr($raw, 0, $hs);
        $loc = '';
        $hdrs = [];
        foreach (explode("\r\n", $head) as $line) {
            if (stripos($line, 'Set-Cookie:') === 0 && preg_match('/^Set-Cookie:\s*([^=]+)=([^;]*)/i', $line, $m)) {
                if ($m[2] === '' || $m[2] === 'deleted') {
                    unset($this->cookies[$m[1]]);
                } else {
                    $this->cookies[$m[1]] = $m[2];
                }
            }
            if (stripos($line, 'Location:') === 0) {
                $loc = trim(substr($line, 9));
            }
            if (str_contains($line, ':')) {
                [$k, $v] = explode(':', $line, 2);
                $hdrs[strtolower(trim($k))] = trim($v);
            }
        }
        return ['status' => $status, 'body' => substr($raw, $hs), 'location' => $loc, 'headers' => $hdrs];
    }

    private static function hasFile(array $d): bool
    {
        foreach ($d as $v) {
            if ($v instanceof CURLFile) {
                return true;
            }
        }
        return false;
    }

    public function get(string $path): array
    {
        return $this->req('GET', $path);
    }

    public function csrf(string $path = '/'): string
    {
        $r = $this->get($path);
        preg_match('/name="_csrf" value="([^"]+)"/', $r['body'], $m);
        if (!isset($m[1])) {
            preg_match('/id="csrf" value="([^"]+)"/', $r['body'], $m);
        }
        return $m[1] ?? '';
    }

    public function post(string $path, array $data, string $csrfFrom = '/'): array
    {
        $data['_csrf'] ??= $this->csrf($csrfFrom);
        return $this->req('POST', $path, $data);
    }

    public function follow(array $r): array
    {
        $n = 0;
        while ($r['location'] !== '' && $n++ < 10) {
            $loc = preg_replace('#^https?://[^/]+#', '', $r['location']);
            $r = $this->get($loc);
        }
        return $r;
    }
}

function totp(string $secret, int $offset = 0): string
{
    $alpha = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $bits = '';
    foreach (str_split(strtoupper(str_replace(' ', '', $secret))) as $c) {
        $bits .= str_pad(decbin(strpos($alpha, $c)), 5, '0', STR_PAD_LEFT);
    }
    $key = '';
    foreach (str_split($bits, 8) as $b) {
        if (strlen($b) === 8) {
            $key .= chr(bindec($b));
        }
    }
    $h = hash_hmac('sha1', pack('J', intdiv(time(), 30) + $offset), $key, true);
    $o = ord($h[19]) & 15;
    $n = ((ord($h[$o]) & 127) << 24) | (ord($h[$o + 1]) << 16) | (ord($h[$o + 2]) << 8) | ord($h[$o + 3]);
    return str_pad((string)($n % 1000000), 6, '0', STR_PAD_LEFT);
}

function lastMail(string $dir, string $to): ?string
{
    $files = glob($dir . '/*.eml') ?: [];
    sort($files);
    foreach (array_reverse($files) as $f) {
        $c = (string)file_get_contents($f);
        if (str_contains($c, "To: $to")) {
            return $c;
        }
    }
    return null;
}

function mailCode(string $dir, string $to): string
{
    $m = lastMail($dir, $to);
    return $m !== null && preg_match('/^\s{4}(\d{6})$/m', $m, $x) ? $x[1] : '';
}

$db = new PDO("mysql:host=$dbHost;dbname=$dbName;charset=utf8mb4", $dbUser, $dbPass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$q = static fn(string $sql, array $p = []) => (function () use ($db, $sql, $p) {
    $st = $db->prepare($sql);
    $st->execute($p);
    return $st;
})();
$val = static fn(string $sql, array $p = []) => $q($sql, $p)->fetchColumn();

// ---------- Installation ----------
section('Installation');
$admin = new Client($base);
$r = $admin->get('/');
check('Ohne Konfiguration → /install', $r['status'] === 303 && str_ends_with($r['location'], '/install'));
$r = $admin->get('/install');
check('Installationsseite mit Voraussetzungen', $r['status'] === 200 && str_contains($r['body'], 'Voraussetzungen') && !str_contains($r['body'], 'class="bad"'), $r['body']);
$r = $admin->post('/install', ['db_host' => $dbHost, 'db_port' => '3306', 'db_name' => $dbName, 'db_user' => $dbUser, 'db_pass' => $dbPass,
    'site_name' => 'Ursus Hilfe', 'base_url' => $base, 'mail_from' => 'noreply@example.ch', 'admin_name' => 'Urs Admin', 'admin_email' => 'admin@example.ch',
    'password' => 'kurz', 'password2' => 'kurz'], '/install');
check('Zu kurzes Passwort abgelehnt', $r['status'] === 303 && !is_file($cfg));
$r = $admin->post('/install', ['db_host' => $dbHost, 'db_port' => '3306', 'db_name' => $dbName, 'db_user' => $dbUser, 'db_pass' => $dbPass,
    'site_name' => 'Ursus Hilfe', 'base_url' => $base, 'mail_from' => 'noreply@example.ch', 'admin_name' => 'Urs Admin', 'admin_email' => 'admin@example.ch',
    'password' => 'Sehr-geheim-2026!', 'password2' => 'Sehr-geheim-2026!'], '/install');
check('Installation → Anmeldung', $r['status'] === 303 && str_ends_with($r['location'], '/admin/login'), $r['body']);
check('config.php geschrieben (ohne Klartext im Repo)', is_file($cfg) && str_contains((string)file_get_contents($cfg), 'app_key'));
check('Tabellen angelegt', (int)$val('SELECT COUNT(*) FROM schema_migrations') >= 1 && (int)$val("SELECT COUNT(*) FROM users WHERE role='admin'") === 1);
$r = $admin->get('/install');
check('Installation danach gesperrt', $r['status'] === 404);

// ---------- Anmeldung ----------
section('Anmeldung Redaktion');
$r = $admin->get('/admin');
check('Backend ohne Anmeldung → Login', $r['status'] === 303 && str_contains($r['location'], '/admin/login'));
$r = $admin->post('/admin/login', ['email' => 'admin@example.ch', 'password' => 'falsch-falsch'], '/admin/login');
check('Falsches Passwort abgelehnt', str_contains($admin->follow($r)['body'], 'Passwort ist falsch'));
$r = $admin->post('/admin/login', ['email' => 'admin@example.ch', 'password' => 'Sehr-geheim-2026!'], '/admin/login');
check('Ohne zweiten Faktor → Einrichtung', str_ends_with($r['location'], '/admin/login/einrichten'));
$r = $admin->get('/admin');
check('Einrichtung erzwungen (noch nicht angemeldet)', $r['status'] === 303);
$r = $admin->get('/admin/login/einrichten');
preg_match('/class="secret">([A-Z2-7 ]+)</', $r['body'], $m);
$secret = str_replace(' ', '', $m[1] ?? '');
check('Geheimnis und QR-Daten angezeigt', strlen($secret) === 32 && str_contains($r['body'], 'data-qr="otpauth://totp/'));
$r = $admin->post('/admin/login/einrichten/totp', ['code' => '000000'], '/admin/login/einrichten');
check('Falscher Code bei Einrichtung abgelehnt', str_contains($admin->follow($r)['body'], 'Code stimmt nicht'));
$r = $admin->post('/admin/login/einrichten/totp', ['code' => totp($secret)], '/admin/login/einrichten');
check('TOTP eingerichtet → Wiederherstellungscodes', str_ends_with($r['location'], '/admin/login/codes'));
$r = $admin->get('/admin/login/codes');
preg_match_all('/<code>([A-Z2-7]{5}-[A-Z2-7]{5})<\/code>/', $r['body'], $m);
$codes = $m[1];
check('10 Wiederherstellungscodes', count($codes) === 10);
$r = $admin->post('/admin/login/fertig', [], '/admin/login/codes');
check('Anmeldung abgeschlossen', str_ends_with($r['location'], '/admin'));
$r = $admin->get('/admin');
check('Backend erreichbar', $r['status'] === 200 && str_contains($r['body'], 'Übersicht'));
check('TOTP-Geheimnis verschlüsselt gespeichert', !str_contains((string)$val("SELECT totp_secret FROM users WHERE email='admin@example.ch'"), $secret));

$r = $admin->post('/admin/abmelden', [], '/admin');
$r = $admin->get('/admin');
check('Abgemeldet', $r['status'] === 303);
$admin->post('/admin/login', ['email' => 'admin@example.ch', 'password' => 'Sehr-geheim-2026!'], '/admin/login');
$r = $admin->post('/admin/login/faktor', ['code' => '123456'], '/admin/login/faktor');
check('Falscher TOTP-Code abgelehnt', str_contains($admin->follow($r)['body'], 'Code ist ungültig'));
$r = $admin->post('/admin/login/faktor', ['code' => $codes[0]], '/admin/login/faktor');
check('Anmeldung mit Wiederherstellungscode', str_ends_with($r['location'], '/admin'));
$admin->post('/admin/abmelden', [], '/admin');
$admin->post('/admin/login', ['email' => 'admin@example.ch', 'password' => 'Sehr-geheim-2026!'], '/admin/login');
$r = $admin->post('/admin/login/faktor', ['code' => $codes[0]], '/admin/login/faktor');
check('Wiederherstellungscode gilt nur einmal', !str_ends_with($r['location'], '/admin'));
$r = $admin->post('/admin/login/faktor', ['code' => totp($secret, 1)], '/admin/login/faktor');
check('Anmeldung mit TOTP', str_ends_with($r['location'], '/admin'));
check('Fehlversuche zurückgesetzt', (int)$val("SELECT failed_logins FROM users WHERE email='admin@example.ch'") === 0);

// Wunsch 24: 90 Tage angemeldet bleiben (Redaktion)
$rm = new Client($base);
$rm->get('/admin/login');
check('Häkchen auf der Anmeldeseite', str_contains($rm->get('/admin/login')['body'], '90 Tage auf diesem Gerät angemeldet bleiben'));
$rm->post('/admin/login', ['email' => 'admin@example.ch', 'password' => 'Sehr-geheim-2026!', 'remember' => '1'], '/admin/login');
$r = $rm->post('/admin/login/faktor', ['code' => $codes[2]], '/admin/login/faktor');
check('Anmeldung mit «angemeldet bleiben»', str_ends_with((string)$r['location'], '/admin'));
$tok1 = $rm->cookies['kb_staff'] ?? '';
check('Cookie kb_staff gesetzt', $tok1 !== '');
check('Gemerkte Anmeldung im Protokoll', (int)$val("SELECT COUNT(*) FROM audit_log WHERE action = 'login_remember'") === 1);
$dev = new Client($base);
$dev->cookies['kb_staff'] = $tok1;
$r = $dev->get('/admin');
check('Neue Sitzung ohne Passwort über das Cookie', $r['status'] === 200 && str_contains($r['body'], 'Übersicht'));
check('Cookie wird bei Nutzung erneuert', ($dev->cookies['kb_staff'] ?? '') !== '' && ($dev->cookies['kb_staff'] ?? '') !== $tok1);
$r = $dev->get('/admin/profil');
check('Profil zeigt «Angemeldete Geräte»', str_contains($r['body'], 'Angemeldete Geräte') && str_contains($r['body'], 'dieses Gerät'));
$old = new Client($base);
$old->cookies['kb_staff'] = 'x' . substr($tok1, 1);
check('Gefälschtes Cookie gilt nicht', $old->get('/admin')['status'] === 303);
$noRem = new Client($base);
$noRem->post('/admin/login', ['email' => 'admin@example.ch', 'password' => 'Sehr-geheim-2026!'], '/admin/login');
$noRem->post('/admin/login/faktor', ['code' => $codes[3]], '/admin/login/faktor');
check('Ohne Häkchen kein Cookie', !isset($noRem->cookies['kb_staff']) && $noRem->get('/admin')['status'] === 200);
$r = $dev->post('/admin/profil/geraete', ['id' => 'all'], '/admin/profil');
$gone = new Client($base);
$gone->cookies['kb_staff'] = $dev->cookies['kb_staff'] ?? $tok1;
check('«Alle abmelden» beendet gemerkte Anmeldungen', $gone->get('/admin')['status'] === 303
    && (int)$val("SELECT COUNT(*) FROM remember_tokens WHERE kind = 'staff'") === 0);
$rm2 = new Client($base);
$rm2->cookies['kb_staff'] = $tok1;
check('Altes Cookie nach «Alle abmelden» ungültig', $rm2->get('/admin')['status'] === 303);

$r = $admin->req('POST', '/admin/kategorien', ['name' => 'Ohne Token']);
check('POST ohne CSRF-Token abgelehnt (419)', $r['status'] === 419);

// ---------- Kategorien, Bausteine, Beiträge ----------
section('Inhalte');
$admin->post('/admin/kategorien', ['name' => 'E-Mail', 'description' => 'Alles rund ums Thema E-Mail', 'icon' => '📧', 'position' => '1'], '/admin/kategorien');
$admin->post('/admin/kategorien', ['name' => 'Sicherheit', 'description' => 'IT-Sicherheit', 'position' => '2'], '/admin/kategorien');
$mail = (int)$val("SELECT id FROM categories WHERE slug='e-mail'");
$sich = (int)$val("SELECT id FROM categories WHERE slug='sicherheit'");
$admin->post('/admin/kategorien', ['name' => 'Microsoft 365', 'parent_id' => (string)$mail], '/admin/kategorien');
$m365 = (int)$val("SELECT id FROM categories WHERE slug='microsoft-365'");
check('Kategorien mit Unterkategorie', $mail > 0 && $sich > 0 && (int)$val('SELECT parent_id FROM categories WHERE id = ?', [$m365]) === $mail);
$r = $admin->post('/admin/kategorien', ['id' => (string)$mail, 'name' => 'E-Mail', 'parent_id' => (string)$m365], '/admin/kategorien');
check('Zirkel in Kategorien verhindert', str_contains($admin->follow($r)['body'], 'nicht in sich selbst'));

$admin->post('/admin/bausteine', ['skey' => 'kontakt', 'title' => 'Kontakt Support', 'body' => "> [!TIPP]\n> Brauchen Sie Hilfe? Unser **Support-Team** hilft gerne."], '/admin/bausteine/neu');
check('Baustein angelegt', (int)$val("SELECT COUNT(*) FROM snippets WHERE skey='kontakt'") === 1);
$r = $admin->post('/admin/bausteine', ['skey' => 'selbst', 'title' => 'Selbst', 'body' => '{{include:selbst}}'], '/admin/bausteine/neu');
check('Baustein bindet sich nicht selbst ein', (int)$val("SELECT COUNT(*) FROM snippets WHERE skey='selbst'") === 0);

$body = "Ein Mailpostfach ist schnell geknackt.\n\n## Passwort ändern\n\nÄndern Sie das Passwort sofort.\n\n> [!WARNUNG]\n> Das alte Passwort nirgends mehr verwenden.\n\n"
    . "| Anbieter | Adresse |\n| --- | --- |\n| Microsoft | https://account.microsoft.com |\n\n## Geräte abmelden\n\nÜberall abmelden.\n\n## Kontakte informieren\n\nText.\n\n"
    . "{{include:kontakt}}\n\n<script>alert('x')</script>\n\n[böse](javascript:alert(1))";
$r = $admin->post('/admin/beitraege', ['title' => 'Mein Mailpostfach ist gehackt! Was nun?', 'summary' => 'Die wichtigsten Schritte nach einem Hack.',
    'body' => $body, 'tags' => 'Passwort, Hack, Phishing', 'categories' => [$mail, $sich], 'action' => 'save'], '/admin/beitraege/neu');
$aid = (int)$val("SELECT id FROM articles WHERE slug='mein-mailpostfach-ist-gehackt-was-nun'");
check('Beitrag als Entwurf angelegt', $aid > 0 && $val('SELECT status FROM articles WHERE id = ?', [$aid]) === 'draft');
$pub = new Client($base);
$r = $pub->get('/beitrag/mein-mailpostfach-ist-gehackt-was-nun');
check('Entwurf öffentlich nicht sichtbar (404)', $r['status'] === 404);
$r = $admin->post('/admin/beitraege/' . $aid . '/aktion', ['do' => 'publish'], '/admin/beitraege/' . $aid);
check('Veröffentlicht', $val('SELECT status FROM articles WHERE id = ?', [$aid]) === 'published');
check('Version festgehalten', (int)$val('SELECT COUNT(*) FROM article_revisions WHERE article_id = ?', [$aid]) === 1);

$r = $pub->get('/beitrag/mein-mailpostfach-ist-gehackt-was-nun');
$b = $r['body'];
check('Beitrag öffentlich', $r['status'] === 200 && str_contains($b, 'Mein Mailpostfach ist gehackt! Was nun?'));
check('Hinweiskasten «Warnung»', str_contains($b, 'callout callout-warning') && str_contains($b, '<p class="callout-title">Warnung</p>'));
check('Baustein eingebunden (mit Tipp-Kasten)', str_contains($b, 'Support-Team') && str_contains($b, 'callout-tip'));
check('Tabelle dargestellt', str_contains($b, '<div class="table-wrap"><table>'));
check('HTML im Inhalt escapt', !str_contains($b, "<script>alert('x')</script>") && str_contains($b, '&lt;script&gt;'));
check('javascript:-Link entschärft', !str_contains($b, 'href="javascript:'));
check('Inhaltsverzeichnis ab 3 Zwischentiteln', str_contains($b, 'class="toc"') && str_contains($b, 'href="#passwort-aendern"'));
check('Kein KI-Vermerk bei Handarbeit', !str_contains($b, 'Mit KI überarbeitet'));
check('Strenge CSP gesetzt', str_contains($r['headers']['content-security-policy'] ?? '', "script-src 'self'"));
$r = $pub->get('/kategorie/e-mail');
check('In Kategorie E-Mail', str_contains($r['body'], 'Mein Mailpostfach ist gehackt') && str_contains($r['body'], 'Microsoft 365') === false, 'Unterkategorie ohne Beiträge wird öffentlich ausgeblendet');
$r = $pub->get('/kategorie/sicherheit');
check('Auch in Kategorie Sicherheit (mehrere Kategorien)', str_contains($r['body'], 'Mein Mailpostfach ist gehackt'));
$r = $pub->get('/');
check('Startseite: Suche zuoberst, dann Themen, dann Schlagworte',
    ($p1 = strpos($r['body'], 'class="bigsearch"')) !== false && ($p2 = strpos($r['body'], 'Themenbereiche')) !== false && ($p3 = strpos($r['body'], 'Schlagworte')) !== false && $p1 < $p2 && $p2 < $p3);
check('Schlagwort auf Startseite', str_contains($r['body'], '/schlagwort/phishing'));
$r = $pub->get('/schlagwort/phishing');
check('Schlagwortseite', str_contains($r['body'], 'Mein Mailpostfach ist gehackt'));

// ---------- Suche ----------
section('Suche');
$r = $pub->get('/suche?q=' . urlencode('Passwort ändern'));
check('Suche findet Beitrag', str_contains($r['body'], 'Mein Mailpostfach ist gehackt') && str_contains($r['body'], '<mark>'));
$r = $pub->get('/suche?q=Support-Team');
check('Suche findet Text aus Baustein', str_contains($r['body'], 'Mein Mailpostfach ist gehackt'));
$r = $pub->get('/suche?q=Phishing');
check('Suche findet Schlagwort', str_contains($r['body'], 'Mein Mailpostfach ist gehackt'));
$r = $pub->get('/suche?q=xyzgibtesnicht');
check('Keine Treffer mit Hinweis', str_contains($r['body'], 'Keine Treffer'));
$r = $pub->get('/suche/vorschlaege?q=Mailpo');
$j = json_decode($r['body'], true);
check('Vorschläge (JSON)', is_array($j) && ($j[0]['title'] ?? '') === 'Mein Mailpostfach ist gehackt! Was nun?');
$admin->post('/admin/bausteine', ['id' => (string)$val("SELECT id FROM snippets WHERE skey='kontakt'"), 'skey' => 'kontakt', 'title' => 'Kontakt', 'body' => 'Rufen Sie die Hotline Bärentatze an.'], '/admin/bausteine');
$r = $pub->get('/suche?q=' . urlencode('Bärentatze'));
check('Baustein geändert → Suche aktualisiert', str_contains($r['body'], 'Mein Mailpostfach ist gehackt'));
$r = $pub->get('/beitrag/mein-mailpostfach-ist-gehackt-was-nun');
check('Baustein geändert → Beitrag zeigt neuen Text', str_contains($r['body'], 'Hotline Bärentatze') && !str_contains($r['body'], 'Support-Team'));

// ---------- Aufrufzähler ----------
section('Aufrufzähler');
$views = static fn() => (int)$val('SELECT views FROM articles WHERE id = ?', [$aid]);
$before = $views();
$pub->get('/beitrag/mein-mailpostfach-ist-gehackt-was-nun');
check('Neuladen in derselben Sitzung zählt nicht doppelt', $views() === $before);
$v2 = new Client($base);
$v2->get('/beitrag/mein-mailpostfach-ist-gehackt-was-nun');
check('Neuer Besucher zählt', $views() === $before + 1);
$bot = new Client($base);
$bot->ua = 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)';
$bot->get('/beitrag/mein-mailpostfach-ist-gehackt-was-nun');
check('Bots zählen nicht', $views() === $before + 1);
$admin->get('/beitrag/mein-mailpostfach-ist-gehackt-was-nun');
check('Redaktion zählt nicht', $views() === $before + 1);
check('Tagesstatistik', (int)$val('SELECT SUM(views) FROM article_views_daily WHERE article_id = ?', [$aid]) === $views());
$r = $pub->get('/beitrag/mein-mailpostfach-ist-gehackt-was-nun');
check('Zähler öffentlich angezeigt', preg_match('/' . $views() . ' Mal gelesen/', $r['body']) === 1);

// ---------- Entwurf eines veröffentlichten Beitrags ----------
section('Entwurf und Freigabe');
$r = $admin->post('/admin/beitraege/' . $aid, ['title' => 'Mailpostfach gehackt – was tun?', 'slug' => 'mailpostfach-gehackt', 'summary' => 'Neu.', 'body' => "Neuer Text.\n\n{{include:kontakt}}",
    'tags' => 'Passwort, Hack', 'categories' => [$mail], 'action' => 'save'], '/admin/beitraege/' . $aid);
$r = $pub->get('/beitrag/mein-mailpostfach-ist-gehackt-was-nun');
check('Änderung bleibt Entwurf – öffentlich alter Stand', str_contains($r['body'], 'Ein Mailpostfach ist schnell geknackt') && !str_contains($r['body'], 'Neuer Text'));
check('Entwurf vermerkt', $val('SELECT draft_json FROM articles WHERE id = ?', [$aid]) !== null);
$r = $admin->get('/admin');
check('Übersicht zeigt Freigabe', str_contains($r['body'], 'Zur Freigabe') && str_contains($r['body'], 'Änderung'));
$admin->post('/admin/beitraege/' . $aid . '/aktion', ['do' => 'publish'], '/admin/beitraege/' . $aid);
$r = $pub->get('/beitrag/mailpostfach-gehackt');
check('Nach Freigabe neuer Stand unter neuer Adresse', $r['status'] === 200 && str_contains($r['body'], 'Neuer Text'));
$r = $pub->get('/beitrag/mein-mailpostfach-ist-gehackt-was-nun');
check('Alte Adresse leitet weiter (301)', $r['status'] === 301 && str_ends_with($r['location'], '/beitrag/mailpostfach-gehackt'));
$r = $pub->get('/kategorie/sicherheit');
check('Kategorie entfernt → nicht mehr in Sicherheit', !str_contains($r['body'], 'Mailpostfach gehackt'));
check('Zweite Version', (int)$val('SELECT COUNT(*) FROM article_revisions WHERE article_id = ?', [$aid]) === 2);
$r = $pub->get('/beitrag/mailpostfach-gehackt');
check('Versionsnummer JJMM-N unter dem Beitrag', str_contains($r['body'], 'Version ' . date('ym') . '-2'), '');
check('Brotkrümel als eigene Leiste vor dem Beitrag', (int)strpos($r['body'], 'class="crumbbar"') > 0 && strpos($r['body'], 'class="crumbbar"') < strpos($r['body'], '<article') && str_contains($r['body'], 'class="is-current"'));
$r = $pub->get('/kategorie/e-mail');
check('Brotkrümel: aktuelle Kategorie hervorgehoben', (bool)preg_match('~<span class="is-current" aria-current="page">E-Mail</span>~', $r['body']));
$r = $pub->get('/suche?q=Passwort');
check('Brotkrümel auf der Suchseite', str_contains($r['body'], 'aria-current="page">Suche<'));
$r = $admin->get('/admin/beitraege/' . $aid);
check('Versionen im Backend nummeriert', str_contains($r['body'], '>' . date('ym') . '-2 <span class="muted">(aktuell)') && str_contains($r['body'], '>' . date('ym') . '-1<'));
// Änderungswunsch 17 / Fehler B1: Kurzbeschreibung nur in Übersichten
$r = $pub->get('/beitrag/mailpostfach-gehackt');
check('Kurzbeschreibung nicht im Beitrag, aber als Beschreibung für Suchmaschinen', !str_contains($r['body'], 'class="lead"') && str_contains($r['body'], '<meta name="description" content="Neu.">'));
$r = $pub->get('/kategorie/e-mail');
check('Kurzbeschreibung in der Kategorieübersicht', str_contains($r['body'], 'Neu.'));
// Änderungswunsch 18
$r = $pub->get('/');
check('«Themen» statt «Unterthemen»', !str_contains($r['body'], 'Unterthem') && !str_contains($pub->get('/kategorie/e-mail')['body'], 'Unterthem'));
// Änderungswunsch 19: alte Version ansehen, vergleichen, wiederherstellen
$rev1 = (int)$val('SELECT MIN(id) FROM article_revisions WHERE article_id = ?', [$aid]);
check('Versionsliste mit «Ansehen» und «Vergleichen»', str_contains($admin->get('/admin/beitraege/' . $aid)['body'], '/versionen/' . $rev1 . '?vergleich=1'));
$r = $admin->get('/admin/beitraege/' . $aid . '/versionen/' . $rev1);
check('Alte Version ansehen', $r['status'] === 200 && str_contains($r['body'], 'Ein Mailpostfach ist schnell geknackt') && str_contains($r['body'], 'Version ' . date('ym') . '-1'));
$r = $admin->get('/admin/beitraege/' . $aid . '/versionen/' . $rev1 . '?vergleich=1');
check('Version vergleichen (entfernt/hinzugefügt markiert)', (bool)preg_match('~diff-line diff-del".*Ein Mailpostfach ist schnell geknackt~', $r['body']) && (bool)preg_match('~diff-line diff-add".*Neuer Text~', $r['body']) && str_contains($r['body'], '<del class="diff-del">Mein Mailpostfach ist gehackt! Was nun?</del>'));
check('Fremde Version → 404', $admin->get('/admin/beitraege/' . $aid . '/versionen/999999')['status'] === 404);
check('Versionen nur für die Redaktion', $pub->get('/admin/beitraege/' . $aid . '/versionen/' . $rev1)['status'] === 303);
$r = $admin->req('POST', '/admin/beitraege/' . $aid . '/versionen/' . $rev1 . '/wiederherstellen', []);
check('Wiederherstellen ohne CSRF abgelehnt', $val('SELECT draft_json FROM articles WHERE id = ?', [$aid]) === null);
$admin->post('/admin/beitraege/' . $aid . '/versionen/' . $rev1 . '/wiederherstellen', [], '/admin/beitraege/' . $aid . '/versionen/' . $rev1);
$dj = json_decode((string)$val('SELECT draft_json FROM articles WHERE id = ?', [$aid]), true);
check('Wiederherstellen → alte Fassung als Entwurf, Kategorien und Adresse bleiben', is_array($dj) && str_starts_with($dj['body'], 'Ein Mailpostfach ist schnell geknackt') && $dj['title'] === 'Mein Mailpostfach ist gehackt! Was nun?'
    && $dj['categories'] === [$mail] && $dj['slug'] === 'mailpostfach-gehackt' && (int)$val('SELECT COUNT(*) FROM article_revisions WHERE article_id = ?', [$aid]) === 2);
check('Öffentlich noch die aktuelle Fassung', str_contains($pub->get('/beitrag/mailpostfach-gehackt')['body'], 'Neuer Text'));
check('Wiederherstellen protokolliert', (int)$val("SELECT COUNT(*) FROM audit_log WHERE action = 'article_revision_restore'") === 1);
$admin->post('/admin/beitraege/' . $aid . '/aktion', ['do' => 'discard'], '/admin/beitraege/' . $aid);
$r = $pub->get('/schlagwort/phishing');
check('Ungenutztes Schlagwort entfernt', $r['status'] === 404);
// Fehler B2: Schreibweise der Schlagworte, Schlagwortliste im Backend
$saveTags = function (string $tags) use ($admin, $aid, $mail): void {
    $admin->post('/admin/beitraege/' . $aid, ['title' => 'Mailpostfach gehackt – was tun?', 'slug' => 'mailpostfach-gehackt', 'summary' => 'Neu.', 'body' => "Neuer Text.\n\n{{include:kontakt}}",
        'tags' => $tags, 'categories' => [$mail], 'action' => 'save'], '/admin/beitraege/' . $aid);
};
$saveTags('passwort, Hack');
$admin->post('/admin/beitraege/' . $aid . '/aktion', ['do' => 'publish'], '/admin/beitraege/' . $aid);
$saveTags('Passwort, Hack');
$admin->post('/admin/beitraege/' . $aid . '/aktion', ['do' => 'publish'], '/admin/beitraege/' . $aid);
check('Neue Schreibweise eines Schlagworts wird übernommen (B2)', $val("SELECT name FROM tags WHERE slug='passwort'") === 'Passwort');
$r = $admin->get('/admin/schlagworte');
check('Schlagwortliste im Backend', $r['status'] === 200 && str_contains($r['body'], 'value="Passwort"') && str_contains($r['body'], 'value="Hack"'));
$hack = (int)$val("SELECT id FROM tags WHERE slug='hack'");
$saveTags('Passwort, Hack, Entwurfswort');
$admin->post('/admin/schlagworte/' . $hack, ['name' => 'Gehackt'], '/admin/schlagworte');
check('Schlagwort umbenannt, alte Adresse leitet weiter', $val('SELECT slug FROM tags WHERE id = ?', [$hack]) === 'gehackt' && $pub->get('/schlagwort/hack')['status'] === 301
    && in_array('Gehackt', json_decode((string)$val('SELECT draft_json FROM articles WHERE id = ?', [$aid]), true)['tags'], true));
$admin->post('/admin/schlagworte/' . $hack, ['name' => 'passwort'], '/admin/schlagworte');
check('Umbenennen auf vorhandenes Schlagwort führt zusammen', (int)$val("SELECT COUNT(*) FROM tags WHERE slug IN ('gehackt','passwort')") === 1
    && $val("SELECT name FROM tags WHERE slug='passwort'") === 'passwort' && (int)$val('SELECT COUNT(*) FROM audit_log WHERE action = ?', ['tag_merge']) === 1);
$pw = (int)$val("SELECT id FROM tags WHERE slug='passwort'");
$admin->post('/admin/schlagworte/' . $pw . '/loeschen', [], '/admin/schlagworte');
$dt = json_decode((string)$val('SELECT draft_json FROM articles WHERE id = ?', [$aid]), true)['tags'];
check('Schlagwort gelöscht, auch aus dem Entwurf', (int)$val("SELECT COUNT(*) FROM tags WHERE slug='passwort'") === 0 && $dt === ['Entwurfswort']);
check('Schlagworte nur für die Redaktion', $pub->get('/admin/schlagworte')['status'] === 303);
$admin->post('/admin/beitraege/' . $aid . '/aktion', ['do' => 'discard'], '/admin/beitraege/' . $aid);

// ---------- Rechte ----------
section('Rechte');
$admin->post('/admin/benutzer', ['name' => 'Eva Redaktion', 'email' => 'eva@example.ch', 'role' => 'editor', 'password' => 'Redaktion-2026-ok', 'password2' => 'Redaktion-2026-ok'], '/admin/benutzer');
check('Redaktionskonto angelegt', (int)$val("SELECT COUNT(*) FROM users WHERE email='eva@example.ch' AND role='editor'") === 1);
$eva = new Client($base);
$eva->post('/admin/login', ['email' => 'eva@example.ch', 'password' => 'Redaktion-2026-ok'], '/admin/login');
$r = $eva->get('/admin/login/einrichten');
preg_match('/class="secret">([A-Z2-7 ]+)</', $r['body'], $m);
$es = str_replace(' ', '', $m[1] ?? '');
$eva->post('/admin/login/einrichten/totp', ['code' => totp($es)], '/admin/login/einrichten');
$eva->post('/admin/login/fertig', [], '/admin/login/codes');
$r = $eva->get('/admin/beitraege');
check('Redaktion sieht Beiträge', $r['status'] === 200);
$r = $eva->get('/admin/einstellungen');
check('Redaktion: keine Einstellungen (403)', $r['status'] === 403);
$r = $eva->get('/admin/api');
check('Redaktion: keine API-Schlüssel (403)', $r['status'] === 403);
for ($i = 0; $i < 5; $i++) {
    (new Client($base))->post('/admin/login', ['email' => 'eva@example.ch', 'password' => 'falsch-' . $i], '/admin/login');
}
$r = (new Client($base))->post('/admin/login', ['email' => 'eva@example.ch', 'password' => 'Redaktion-2026-ok'], '/admin/login');
check('Nach 5 Fehlversuchen gesperrt', !str_contains($r['location'], 'faktor'));

// ---------- API ----------
section('API (für Claude)');
$admin->post('/admin/api', ['name' => 'Claude'], '/admin/api');
$r = $admin->get('/admin/api');
preg_match('/class="token">(kb_[A-Za-z0-9_\-]+)</', $r['body'], $m);
$token = $m[1] ?? '';
check('Schlüssel einmal angezeigt', $token !== '' && !str_contains($admin->get('/admin/api')['body'], $token));
check('Nur Hash gespeichert', (int)$val('SELECT COUNT(*) FROM api_tokens WHERE token_hash = ?', [hash('sha256', $token)]) === 1);
$api = new Client($base);
$auth = ['Authorization' => 'Bearer ' . $token, 'Content-Type' => 'application/json'];
$r = $api->req('GET', '/api/v1/status');
check('Ohne Schlüssel 401', $r['status'] === 401);
$r = $api->req('GET', '/api/v1/status', null, $auth);
check('Status mit Schlüssel', $r['status'] === 200 && json_decode($r['body'], true)['ok'] === true);
$r = $api->req('GET', '/api/v1/categories', null, $auth);
$cats = json_decode($r['body'], true);
check('Kategorien mit Pfad', is_array($cats) && in_array('E-Mail › Microsoft 365', array_column($cats, 'path'), true));
$r = $api->req('POST', '/api/v1/articles', json_encode(['title' => 'Outlook-Regeln prüfen', 'summary' => 'Weiterleitungen finden.', 'body' => "## Regeln\n\nSo prüfen Sie Regeln.\n\n{{include:gibtsnicht}}",
    'tags' => ['Outlook', 'Regeln'], 'categories' => ['microsoft-365']]), $auth);
$j = json_decode($r['body'], true);
$apiId = (int)($j['id'] ?? 0);
check('API legt Entwurf an (201)', $r['status'] === 201 && ($j['status'] ?? '') === 'draft' && ($j['ai_revised'] ?? false) === true, $r['body']);
check('Warnung zu fehlendem Baustein', in_array('Baustein «gibtsnicht» gibt es nicht.', $j['warnings'] ?? [], true));
$r = $pub->get('/beitrag/outlook-regeln-pruefen');
check('API-Entwurf öffentlich unsichtbar', $r['status'] === 404);
$r = $api->req('GET', '/api/v1/articles/' . $apiId, null, $auth);
check('API: Entwurf ohne Versionsnummer', array_key_exists('version', json_decode($r['body'], true)) && json_decode($r['body'], true)['version'] === null);
$r = $api->req('POST', '/api/v1/articles/' . $apiId . '/review', json_encode(['note' => '']), $auth);
check('Prüfung ohne Notiz abgelehnt (422)', $r['status'] === 422);
$r = $api->req('PUT', '/api/v1/articles/' . $aid, json_encode(['body' => "Von Claude überarbeitet.\n\n{{include:kontakt}}"]), $auth);
$j = json_decode($r['body'], true);
check('API ändert veröffentlichten Beitrag nur als Entwurf', $r['status'] === 200 && ($j['has_draft'] ?? false) === true);
$r = $pub->get('/beitrag/mailpostfach-gehackt');
check('Öffentlich unverändert', str_contains($r['body'], 'Neuer Text') && !str_contains($r['body'], 'Von Claude'));
$r = $api->req('GET', '/api/v1/articles/' . $aid, null, $auth);
$j = json_decode($r['body'], true);
check('API liefert veröffentlichten Stand und Entwurf', str_contains($j['published']['body'] ?? '', 'Neuer Text') && str_contains($j['working']['body'] ?? '', 'Von Claude'));
$r = $admin->get('/admin/beitraege/' . $aid);
check('Backend zeigt KI-Hinweis zur Prüfung', str_contains($r['body'], 'über die API (KI)'));
$admin->post('/admin/beitraege/' . $aid . '/aktion', ['do' => 'publish'], '/admin/beitraege/' . $aid);
$r = $pub->get('/beitrag/mailpostfach-gehackt');
check('Nach Freigabe: KI-Vermerk klein unten', str_contains($r['body'], 'Von Claude') && preg_match('#<p class="ai-note"><small>\(Mit KI überarbeitet\)</small></p>#', $r['body']) === 1);
$png = (static function (): string {
    $im = imagecreatetruecolor(20, 10);
    imagefill($im, 0, 0, imagecolorallocate($im, 45, 117, 182));
    ob_start();
    imagepng($im);
    return (string)ob_get_clean();
})();
$r = $api->req('POST', '/api/v1/media', json_encode(['name' => 'blau.png', 'data' => base64_encode($png)]), $auth);
$j = json_decode($r['body'], true);
check('Bild über API hochgeladen', $r['status'] === 201 && str_starts_with((string)($j['url'] ?? ''), '/media/'));
$r = $pub->get((string)($j['url'] ?? '/x'));
check('Bild ausgeliefert (nosniff)', $r['status'] === 200 && $r['body'] === $png && ($r['headers']['x-content-type-options'] ?? '') === 'nosniff');
$r = $api->req('POST', '/api/v1/media', json_encode(['name' => 'x.svg', 'data' => base64_encode('<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>')]), $auth);
check('SVG abgelehnt', $r['status'] === 422);
$r = $api->req('GET', '/api/v1/reviews/due', null, $auth);
check('Fällige Prüfungen (JSON)', $r['status'] === 200 && is_array(json_decode($r['body'], true)));
$q('UPDATE articles SET reviewed_at = DATE_SUB(NOW(), INTERVAL 7 MONTH) WHERE id = ?', [$aid]);
$r = $api->req('GET', '/api/v1/reviews/due', null, $auth);
check('Prüfung nach 6 Monaten fällig', in_array($aid, array_column(json_decode($r['body'], true), 'id'), true));
$r = $api->req('POST', '/api/v1/articles/' . $aid . '/review', json_encode(['note' => 'Links geprüft (Claude)']), $auth);
check('Prüfung über API festgehalten', $r['status'] === 200 && $val('SELECT review_note FROM articles WHERE id = ?', [$aid]) === 'Links geprüft (Claude)');
check('Protokoll nennt API', (int)$val("SELECT COUNT(*) FROM audit_log WHERE actor = 'api:Claude'") >= 3);
// Kategorien und Weiterleitungen über die API (Änderungswünsche 2 und 3)
$r = $api->req('POST', '/api/v1/categories', json_encode(['name' => '3CX Telefonie', 'description' => 'Telefonie mit 3CX']), $auth);
$c3 = json_decode($r['body'], true);
check('API: Kategorie angelegt (201)', $r['status'] === 201 && ($c3['slug'] ?? '') === '3cx-telefonie' && $c3['parent_id'] === null, $r['body']);
$r = $api->req('POST', '/api/v1/categories', json_encode(['name' => 'Client V20', 'parent' => '3cx-telefonie', 'position' => 2]), $auth);
$cv = json_decode($r['body'], true);
check('API: Unterkategorie über Slug der Oberkategorie', $r['status'] === 201 && ($cv['parent_id'] ?? 0) === $c3['id'] && str_contains($cv['path'] ?? '', '3CX Telefonie › Client V20'), $r['body']);
$r = $api->req('PUT', '/api/v1/categories/' . $c3['id'], json_encode(['parent' => $cv['id']]), $auth);
check('API: Zirkel in Kategorien abgelehnt (422)', $r['status'] === 422, $r['body']);
$r = $api->req('PUT', '/api/v1/categories/' . $cv['id'], json_encode(['name' => 'Client V20 (neu)', 'parent' => null]), $auth);
$cv2 = json_decode($r['body'], true);
check('API: Kategorie geändert und nach oben verschoben', $r['status'] === 200 && $cv2['name'] === 'Client V20 (neu)' && $cv2['parent_id'] === null, $r['body']);
$imgUrl = (string)$val("SELECT CONCAT('/media/', sha256, '.', ext) FROM media ORDER BY id LIMIT 1");
$r = $api->req('PUT', '/api/v1/categories/' . $c3['id'], json_encode(['image' => $imgUrl]), $auth);
$c3b = json_decode($r['body'], true);
check('API: Kategorienbild gesetzt (Wunsch 14)', $r['status'] === 200 && str_ends_with((string)($c3b['image'] ?? ''), $imgUrl) && $c3b['icon'] === '', $r['body']);
$r = $api->req('PUT', '/api/v1/categories/' . $c3['id'], json_encode(['image' => '/media/' . str_repeat('a', 64) . '.png']), $auth);
check('API: unbekanntes Bild abgelehnt', $r['status'] === 422);
$r = $api->req('PUT', '/api/v1/categories/' . $c3['id'], json_encode(['icon' => '☎️']), $auth);
$c3b = json_decode($r['body'], true);
check('API: Symbol ersetzt das Bild', $r['status'] === 200 && $c3b['image'] === null && $c3b['icon'] === '☎️', $r['body']);
$r = $api->req('POST', '/api/v1/categories', json_encode(['name' => '']), $auth);
check('API: Kategorie ohne Namen abgelehnt', $r['status'] === 422);
check('API: Kategorien im Protokoll', (int)$val("SELECT COUNT(*) FROM audit_log WHERE action IN ('category_create','category_update') AND actor = 'api:Claude'") >= 3);
$r = $api->req('POST', '/api/v1/redirects', json_encode(['items' => [
    ['source' => '/content/4/89/de/mein-mailpostfach-ist-gehackt&excl-was-nun&quest.html', 'target' => '/beitrag/mailpostfach-gehackt'],
    ['source' => 'https://kb.example.ch/content/1/2/de/alt.html', 'target' => '/kategorie/e-mail'],
]]), $auth);
check('API: Weiterleitungen in Menge angelegt', $r['status'] === 201 && (json_decode($r['body'], true)['added'] ?? 0) === 2, $r['body']);
$r = $pub->get('/content/4/89/de/mein-mailpostfach-ist-gehackt&excl-was-nun&quest.html');
check('Alte phpMyFAQ-Adresse leitet weiter (301)', $r['status'] === 301 && str_ends_with($r['location'], '/beitrag/mailpostfach-gehackt'), $r['status'] . ' ' . $r['location']);
$r = $pub->get('/content/1/2/de/alt.html');
check('Vollständige alte Adresse: nur der Pfad zählt', $r['status'] === 301 && str_ends_with($r['location'], '/kategorie/e-mail'));
$r = $api->req('POST', '/api/v1/redirects', json_encode(['items' => [['source' => '/ok-1', 'target' => '/beitrag/x'], ['source' => '/ok-2', 'target' => 'ohne-schraegstrich']]]), $auth);
check('API: fehlerhafte Weiterleitung → nichts gespeichert', $r['status'] === 422 && (int)$val("SELECT COUNT(*) FROM redirects WHERE source_path = '/ok-1'") === 0, $r['body']);
$r = $api->req('GET', '/api/v1/redirects', null, $auth);
check('API: Weiterleitungen auflisten', in_array('/content/1/2/de/alt.html', array_column(json_decode($r['body'], true), 'source'), true));

$tid = (int)$val('SELECT id FROM api_tokens LIMIT 1');
$admin->post('/admin/api/' . $tid, ['do' => 'revoke'], '/admin/api');
$r = $api->req('GET', '/api/v1/status', null, $auth);
check('Widerrufener Schlüssel 401', $r['status'] === 401);

// ---------- Kommentare ----------
section('Kommentare');
$anna = new Client($base);
$r = $anna->post('/beitrag/mailpostfach-gehackt/kommentar', ['name' => 'Anna', 'email' => 'anna@example.ch', 'body' => 'Sehr hilfreich, danke!'], '/beitrag/mailpostfach-gehackt');
$code = mailCode($tmp . '/mail', 'anna@example.ch');
check('Code per Mail gesendet', strlen($code) === 6);
check('Kommentar unbestätigt', $val("SELECT status FROM comments WHERE email='anna@example.ch'") === 'unverified');
$r = $anna->post('/beitrag/mailpostfach-gehackt/kommentar/bestaetigen', ['code' => '000000' === $code ? '111111' : '000000'], '/beitrag/mailpostfach-gehackt');
check('Falscher Code abgelehnt', $val("SELECT status FROM comments WHERE email='anna@example.ch'") === 'unverified');
$anna->post('/beitrag/mailpostfach-gehackt/kommentar/bestaetigen', ['code' => $code], '/beitrag/mailpostfach-gehackt');
check('Bestätigt → wartet auf Freischaltung', $val("SELECT status FROM comments WHERE email='anna@example.ch'") === 'pending');
check('Benachrichtigung an Admin', lastMail($tmp . '/mail', 'admin@example.ch') !== null);
$r = $pub->get('/beitrag/mailpostfach-gehackt');
check('Noch nicht öffentlich', !str_contains($r['body'], 'Sehr hilfreich'));
$cid = (int)$val("SELECT id FROM comments WHERE email='anna@example.ch'");
$admin->post('/admin/kommentare/' . $cid, ['do' => 'approved', 'from' => 'pending'], '/admin/kommentare');
$r = $pub->get('/beitrag/mailpostfach-gehackt');
check('Nach Freischaltung öffentlich, Mailadresse nicht', str_contains($r['body'], 'Sehr hilfreich') && !str_contains($r['body'], 'anna@example.ch'));
$bob = new Client($base);
$bob->post('/beitrag/mailpostfach-gehackt/kommentar', ['name' => 'Bob', 'email' => 'bob@example.ch', 'body' => 'Erster', 'register' => '1'], '/beitrag/mailpostfach-gehackt');
$bob->post('/beitrag/mailpostfach-gehackt/kommentar/bestaetigen', ['code' => mailCode($tmp . '/mail', 'bob@example.ch')], '/beitrag/mailpostfach-gehackt');
check('Mit Registrierung: Kundenkonto angelegt', (int)$val("SELECT COUNT(*) FROM users WHERE email='bob@example.ch' AND role='customer'") === 1);
$mails = count(glob($tmp . '/mail/*.eml') ?: []);
$bob->post('/beitrag/mailpostfach-gehackt/kommentar', ['body' => 'Zweiter ohne Code'], '/beitrag/mailpostfach-gehackt');
check('Angemeldet: Kommentar ohne Code', $val("SELECT status FROM comments WHERE body='Zweiter ohne Code'") === 'pending'
    && lastMail($tmp . '/mail', 'bob@example.ch') !== null && count(glob($tmp . '/mail/*.eml') ?: []) === $mails + 1);
$spam = new Client($base);
$spam->post('/beitrag/mailpostfach-gehackt/kommentar', ['name' => 'Spam', 'email' => 'spam@example.ch', 'body' => 'Kauf!', 'website' => 'http://spam'], '/beitrag/mailpostfach-gehackt');
check('Honigtopf-Feld fängt Spam', (int)$val("SELECT COUNT(*) FROM comments WHERE email='spam@example.ch'") === 0);
$r = $pub->get('/beitrag/mailpostfach-gehackt');
$x = new Client($base);
$x->post('/beitrag/mailpostfach-gehackt/kommentar', ['name' => 'X', 'email' => 'x@example.ch', 'body' => '<img src=x onerror=alert(1)>'], '/beitrag/mailpostfach-gehackt');
$x->post('/beitrag/mailpostfach-gehackt/kommentar/bestaetigen', ['code' => mailCode($tmp . '/mail', 'x@example.ch')], '/beitrag/mailpostfach-gehackt');
$admin->post('/admin/kommentare/' . (int)$val("SELECT id FROM comments WHERE email='x@example.ch'"), ['do' => 'approved'], '/admin/kommentare');
$r = $pub->get('/beitrag/mailpostfach-gehackt');
check('Kommentar escapt', !str_contains($r['body'], '<img src=x') && str_contains($r['body'], '&lt;img src=x'));

// ---------- Kundenkonto ----------
section('Kundenkonto');
$c = new Client($base);
$c->post('/konto/code', ['email' => 'carla@example.ch', 'name' => 'Carla', 'remember' => '1'], '/konto');
$c->post('/konto/bestaetigen', ['code' => mailCode($tmp . '/mail', 'carla@example.ch')], '/konto');
$r = $c->get('/konto');
check('Registrierung mit Code', str_contains($r['body'], 'Mein Konto') && str_contains($r['body'], 'Carla'));
check('«Angemeldet bleiben»-Cookie', isset($c->cookies['kb_remember']));
$c2 = new Client($base);
$c2->cookies = ['kb_remember' => $c->cookies['kb_remember']];
$r = $c2->get('/konto');
check('Cookie meldet in neuer Sitzung an', str_contains($r['body'], 'Mein Konto'));
$r = $c->get('/admin');
check('Kunde kommt nicht ins Backend', $r['status'] === 303 && str_contains($r['location'], '/admin/login'));
$r = (new Client($base))->post('/konto/code', ['email' => 'admin@example.ch'], '/konto');
check('Redaktionskonto nicht über Mailcode', (int)$val("SELECT COUNT(*) FROM email_codes WHERE email='admin@example.ch'") === 0);
for ($i = 0; $i < 6; $i++) {
    (new Client($base))->post('/konto/code', ['email' => 'flood@example.ch', 'name' => 'F'], '/konto');
}
check('Höchstens 5 Codes pro Stunde', (int)$val("SELECT COUNT(*) FROM email_codes WHERE email='flood@example.ch'") === 5);
// Änderungswunsch 22: Konto selbst löschen
$c->post('/beitrag/mailpostfach-gehackt/kommentar', ['body' => 'Kommentar von Carla'], '/beitrag/mailpostfach-gehackt');
check('Kundin hat einen Kommentar', (int)$val("SELECT COUNT(*) FROM comments WHERE email='carla@example.ch'") === 1);
check('«Konto löschen» unter Mein Konto', str_contains($c->get('/konto')['body'], '/konto/loeschen'));
$c->post('/konto/loeschen', [], '/konto');
check('Ohne Bestätigung nichts gelöscht', (int)$val("SELECT COUNT(*) FROM users WHERE email='carla@example.ch'") === 1);
$c->post('/konto/loeschen', ['confirm' => '1'], '/konto');
check('Konto samt Kommentaren und Codes gelöscht', (int)$val("SELECT COUNT(*) FROM users WHERE email='carla@example.ch'") === 0
    && (int)$val("SELECT COUNT(*) FROM comments WHERE email='carla@example.ch'") === 0 && (int)$val("SELECT COUNT(*) FROM email_codes WHERE email='carla@example.ch'") === 0
    && (int)$val("SELECT COUNT(*) FROM audit_log WHERE action='account_delete'") === 1);
check('Danach abgemeldet, auch das Merk-Cookie gilt nicht mehr', !str_contains($c->get('/konto')['body'], 'Mein Konto') && !str_contains($c2->get('/konto')['body'], 'Mein Konto'));

// ---------- Bausteine: Zirkel ----------
section('Bausteine');
$admin->post('/admin/bausteine', ['skey' => 'a', 'title' => 'A', 'body' => 'A-Text {{include:b}}'], '/admin/bausteine/neu');
$admin->post('/admin/bausteine', ['skey' => 'b', 'title' => 'B', 'body' => 'B-Text {{include:a}}'], '/admin/bausteine/neu');
$r = $admin->req('POST', '/admin/vorschau', ['body' => '{{include:a}}', '_csrf' => $admin->csrf('/admin')]);
$j = json_decode($r['body'], true);
check('Zirkel erkannt und gemeldet', str_contains(implode(' ', $j['warnings'] ?? []), 'Zirkel') && str_contains($j['html'] ?? '', 'A-Text'));
$r = $admin->req('POST', '/admin/vorschau', ['body' => "> [!WARNUNG]\n> Erster Kasten.\n\n> [!TIPP]\n> Zweiter Kasten.", '_csrf' => $admin->csrf('/admin')]);
$h = json_decode($r['body'], true)['html'] ?? '';
check('Zwei Hinweiskästen hintereinander bleiben getrennt', str_contains($h, 'callout-warning') && str_contains($h, 'callout-tip') && !str_contains($h, '[!TIPP]'), $h);
$r = $admin->req('POST', '/admin/vorschau', ['body' => "![Bild](/media/a.png){.rahmen .mitte width=480} ![B](/media/b.png){.unbekannt}\n\n[**Rot**]{.rot} [x]{.lila} `[c]{.rot}`", '_csrf' => $admin->csrf('/admin')]);
$h = json_decode($r['body'], true)['html'] ?? '';
check('Bild mit Rahmen, Ausrichtung und Breite', str_contains($h, 'class="img-rahmen img-mitte" width="480"') && str_contains($h, '{.unbekannt}'), $h);
check('Schriftfarbe nur aus der Auswahl, nicht in Code', str_contains($h, '<span class="farbe-rot"><strong>Rot</strong></span>') && str_contains($h, '[x]{.lila}') && str_contains($h, '<code>[c]{.rot}</code>'), $h);
// Codeblock wie Kommandozeile (Wunsch 15), draw.io-Zeichnung (Wunsch 16)
$r = $admin->req('POST', '/admin/vorschau', ['body' => "```ps1\nGet-Process <x>\n# zwei\n```\n\n```\nohne Sprache\n```\n\n![Zeichnung](/media/d.png){.drawio}", '_csrf' => $admin->csrf('/admin')]);
$h = json_decode($r['body'], true)['html'] ?? '';
check('Codeblock als Terminal mit Sprache und Zeilennummern', str_contains($h, '<div class="term"><div class="term-head" data-label="PowerShell">') && str_contains($h, 'data-n="1&#10;2"') && str_contains($h, '<code class="language-powershell">Get-Process &lt;x&gt;'), $h);
check('Codeblock ohne Sprache: Kopfzeile «Code»', str_contains($h, 'data-label="Code"') && str_contains($h, '<code>ohne Sprache</code>'), $h);
check('draw.io-Zeichnung als normales Bild', str_contains($h, 'class="img-drawio"') && !str_contains($h, '{.drawio}'), $h);
check('Kopfzeile und Zeilennummern nicht im Text (Suche, Kopieren)', !str_contains(strip_tags($h), 'PowerShell') && !preg_match('~>\s*1\s*<~', $h), $h);
$r = $admin->get('/admin/beitraege/neu');
check('CSP: draw.io nur im Backend', str_contains($r['headers']['content-security-policy'] ?? '', 'frame-src https://embed.diagrams.net') && str_contains($r['body'], 'data-md="drawio"'));
$r = $pub->get('/');
check('CSP: Frontend ohne fremde Frames', str_contains($r['headers']['content-security-policy'] ?? '', "frame-src 'none'"));
$r = $admin->req('POST', '/admin/vorschau', ['body' => '![x](/media/a.png){width=480 onerror=alert(1)} [y]{.rot" onclick="x}', '_csrf' => $admin->csrf('/admin')]);
$h = json_decode($r['body'], true)['html'] ?? '';
check('Zusatzschreibweise lässt keine Attribute einschleusen', !str_contains($h, 'onerror=') || str_contains($h, '{width=480 onerror=alert(1)}'), $h);
$r = $admin->post('/admin/bausteine/' . (int)$val("SELECT id FROM snippets WHERE skey='kontakt'") . '/loeschen', [], '/admin/bausteine');
check('Verwendeter Baustein nicht löschbar', (int)$val("SELECT COUNT(*) FROM snippets WHERE skey='kontakt'") === 1);
$r = $admin->post('/admin/kategorien/' . $mail . '/loeschen', [], '/admin/kategorien');
check('Kategorie mit Inhalt nicht löschbar', (int)$val('SELECT COUNT(*) FROM categories WHERE id = ?', [$mail]) === 1);

// ---------- Sammelaktionen, Editor, Design (Änderungswünsche 1, 3, 4, 5) ----------
section('Sammelaktionen und Editor');
$admin->post('/admin/beitraege', ['title' => 'Sammel Eins', 'body' => 'Text eins.', 'categories' => [$sich], 'action' => 'save'], '/admin/beitraege/neu');
$admin->post('/admin/beitraege', ['title' => 'Sammel Zwei', 'body' => 'Text zwei.', 'action' => 'save'], '/admin/beitraege/neu');
$s1 = (int)$val("SELECT id FROM articles WHERE slug='sammel-eins'");
$s2 = (int)$val("SELECT id FROM articles WHERE slug='sammel-zwei'");
$r = $admin->get('/admin/beitraege');
check('Beitragsliste mit Auswahl und Sammelaktion', str_contains($r['body'], 'name="ids[]" value="' . $s1 . '"') && str_contains($r['body'], 'Ausgewählte veröffentlichen'));
$r = $admin->post('/admin/beitraege/sammelaktion', ['do' => 'publish', 'ids' => [$s1, $s2]], '/admin/beitraege');
$body = $admin->follow($r)['body'];
check('Sammelaktion: mit Kategorie veröffentlicht', $val('SELECT status FROM articles WHERE id = ?', [$s1]) === 'published' && str_contains($body, '1 Beitrag'), $body);
check('Sammelaktion: ohne Kategorie bleibt Entwurf mit Meldung', $val('SELECT status FROM articles WHERE id = ?', [$s2]) === 'draft' && str_contains($body, 'nicht veröffentlicht'));
$r = $admin->post('/admin/beitraege/sammelaktion', ['do' => 'publish'], '/admin/beitraege');
check('Sammelaktion ohne Auswahl → Hinweis', str_contains($admin->follow($r)['body'], 'mindestens einen Beitrag'));
$r = $eva->post('/admin/beitraege/sammelaktion', ['do' => 'publish', 'ids' => [$s2]], '/admin/beitraege');
check('Sammelaktion auch für Redaktion', $r['status'] === 303);
$r = (new Client($base))->req('POST', '/admin/beitraege/sammelaktion', ['do' => 'publish', 'ids' => [$s2]]);
check('Sammelaktion ohne Anmeldung abgelehnt, nichts veröffentlicht', $r['status'] !== 200 && $val('SELECT status FROM articles WHERE id = ?', [$s2]) === 'draft');

$r = $admin->post('/admin/weiterleitungen', ['do' => 'bulk', 'lines' => "# alte Seite\n/content/9/1/de/a.html ; /beitrag/sammel-eins\nhttps://kb.example.ch/content/9/2/de/b.html\t/kategorie/sicherheit\n"], '/admin/weiterleitungen');
check('Weiterleitungen als Liste gespeichert', str_contains($admin->follow($r)['body'], '2 Weiterleitung') && $pub->get('/content/9/2/de/b.html')['location'] !== '');
$r = $admin->post('/admin/weiterleitungen', ['do' => 'bulk', 'lines' => "/content/9/3/de/c.html ; /x\nnur-eine-spalte"], '/admin/weiterleitungen');
check('Fehlerhafte Liste: Zeilennummer, nichts gespeichert', str_contains($admin->follow($r)['body'], 'Zeile 2') && (int)$val("SELECT COUNT(*) FROM redirects WHERE source_path = '/content/9/3/de/c.html'") === 0);

$r = $admin->get('/admin/beitraege/neu');
check('Editor mit Ansichten Normal/Markdown/Vorschau', str_contains($r['body'], 'data-md-editor') && str_contains($r['body'], 'data-mode="normal"') && str_contains($r['body'], 'data-mode="preview"') && str_contains($r['body'], 'editor.bundle.js'));
check('Editor-Bündel ausgeliefert', ($b = $pub->get('/assets/vendor/editor/editor.bundle.js'))['status'] === 200 && str_contains($b['body'], 'KbEditor'));
check('Editor-Bündel nur auf Editor-Seiten', !str_contains($admin->get('/admin')['body'], 'editor.bundle.js'));
$r = $admin->get('/admin/bausteine/neu');
check('Bausteine nutzen denselben Editor', str_contains($r['body'], 'data-md-editor'));
$r = $pub->get('/');
check('Design-Umschalter auf der Seite', str_contains($r['body'], 'data-theme-toggle') && str_contains($r['body'], 'theme.js'));
check('Design-Umschalter im Backend', str_contains($admin->get('/admin')['body'], 'data-theme-toggle'));

// ---------- Archiv, Sitemap ----------
section('Archiv und Sitemap');
$r = $pub->get('/sitemap.xml');
check('Sitemap enthält Beitrag', str_contains($r['body'], '/beitrag/mailpostfach-gehackt'));
$admin->post('/admin/beitraege/' . $aid . '/aktion', ['do' => 'archive'], '/admin/beitraege/' . $aid);
check('Archiviert → öffentlich weg', $pub->get('/beitrag/mailpostfach-gehackt')['status'] === 404);
$admin->post('/admin/beitraege/' . $aid . '/aktion', ['do' => 'restore'], '/admin/beitraege/' . $aid);
check('Wiederhergestellt', $pub->get('/beitrag/mailpostfach-gehackt')['status'] === 200);
$r = $admin->post('/admin/weiterleitungen', ['source' => 'https://kb.example.ch/content/4/89/de/mein-mailpostfach.html', 'target' => '/beitrag/mailpostfach-gehackt'], '/admin/weiterleitungen');
$r = $pub->get('/content/4/89/de/mein-mailpostfach.html');
check('Alte phpMyFAQ-Adresse leitet weiter', $r['status'] === 301 && str_ends_with($r['location'], '/beitrag/mailpostfach-gehackt'));

// ---------- Einstellungen ----------
section('Einstellungen');
$r = $pub->get('/beitrag/mailpostfach-gehackt');
check('Vorgabe: Haftungshinweis unter dem Beitrag und Kommentarregeln', str_contains($r['body'], 'class="disclaimer"') && str_contains($r['body'], 'Anwendung erfolgt auf eigenes Risiko')
    && str_contains($r['body'], 'class="comment-rules small"'));
$admin->post('/admin/einstellungen', ['site_name' => 'Ursus Hilfe-Center', 'site_tagline' => 'Wie können wir Ihnen helfen?', 'review_months' => '12', 'ai_note' => '(Mit KI überarbeitet)',
    'mail_transport' => 'smtp', 'smtp_host' => 'smtp.example.ch', 'smtp_pass' => 'smtp-geheim', 'comments_enabled' => '1', 'comments_moderated' => '1'], '/admin/einstellungen');
$r = $pub->get('/');
check('Name und Frage übernommen', str_contains($r['body'], 'Ursus Hilfe-Center') && str_contains($r['body'], 'Wie können wir Ihnen helfen?'));
check('SMTP-Passwort verschlüsselt', !str_contains((string)$val("SELECT value FROM settings WHERE name='smtp_pass'"), 'smtp-geheim'));
$admin->post('/admin/einstellungen', ['site_name' => 'Ursus Hilfe-Center', 'review_months' => '12', 'mail_transport' => 'mail', 'comments_enabled' => '1', 'comments_moderated' => '1'], '/admin/einstellungen');
check('Leeres Passwortfeld lässt es unverändert', (string)$val("SELECT value FROM settings WHERE name='smtp_pass'") !== '');
$admin->post('/admin/einstellungen', ['site_name' => 'Ursus Hilfe-Center', 'review_months' => '12', 'mail_transport' => 'mail', 'comments_enabled' => '1', 'comments_moderated' => '1',
    'privacy_url' => 'https://www.example.ch/datenschutz', 'imprint_url' => 'https://www.example.ch/impressum', 'article_disclaimer' => 'Eigener Hinweis.', 'comment_rules' => ''], '/admin/einstellungen');
$r = $pub->get('/beitrag/mailpostfach-gehackt');
check('Impressum- und Datenschutz-Link im Fuss', str_contains($r['body'], 'href="https://www.example.ch/impressum">Impressum<') && str_contains($r['body'], '>Datenschutz<'));
check('Hinweistexte änderbar, leer = ausgeblendet', str_contains($r['body'], 'Eigener Hinweis.') && !str_contains($r['body'], 'comment-rules'));
$r = $admin->post('/admin/einstellungen', ['site_name' => 'Ursus Hilfe-Center', 'imprint_url' => 'javascript:alert(1)'], '/admin/einstellungen');
check('Impressum-Link nur mit https:// oder /', setting_val($val, 'imprint_url') === 'https://www.example.ch/impressum');
// Eigenes Bild für Kategorien (Änderungswunsch 14)
$catFile = $tmp . '/kat.png';
file_put_contents($catFile, $png);
$mailId = (int)$val("SELECT id FROM categories WHERE slug = 'e-mail'");
$mailCat = $q('SELECT * FROM categories WHERE id = ?', [$mailId])->fetch(PDO::FETCH_ASSOC);
$catBase = ['id' => (string)$mailId, 'name' => $mailCat['name'], 'parent_id' => (string)($mailCat['parent_id'] ?? ''), 'description' => $mailCat['description'], 'position' => (string)$mailCat['position'], 'slug' => $mailCat['slug']];
$admin->post('/admin/kategorien', $catBase + ['look' => 'icon', 'icon' => '📧', 'image' => new CURLFile($catFile, 'image/png', 'kat.png')], '/admin/kategorien');
$r = $pub->get('/kategorie/e-mail');
check('Kategorie: hochgeladenes Bild statt Symbol', (int)$val('SELECT image_id FROM categories WHERE id = ?', [$mailId]) > 0 && $val('SELECT icon FROM categories WHERE id = ?', [$mailId]) === '' && str_contains($r['body'], 'class="h-icon has-img"'));
$r = $pub->get('/');
check('Startseite: Kachel mit Kategorienbild', (bool)preg_match('~<span class="cat-icon has-img" aria-hidden="true"><img src="/media/[0-9a-f]{64}\.png" alt=""~', $r['body']));
$admin->post('/admin/kategorien', $catBase + ['look' => 'image'], '/admin/kategorien');
check('Kategorie: Bild bleibt ohne neues Hochladen', (int)$val('SELECT image_id FROM categories WHERE id = ?', [$mailId]) > 0);
$admin->post('/admin/kategorien', $catBase + ['look' => 'icon', 'icon' => '📧'], '/admin/kategorien');
check('Kategorie: zurück auf Symbol (entweder oder)', $val('SELECT image_id FROM categories WHERE id = ?', [$mailId]) === null && $val('SELECT icon FROM categories WHERE id = ?', [$mailId]) === '📧');
$r = $admin->post('/admin/kategorien', $catBase + ['look' => 'icon', 'icon' => ''], '/admin/kategorien');
check('Kategorie: Symbol gewählt, aber leer → Fehler', $val('SELECT icon FROM categories WHERE id = ?', [$mailId]) === '📧');
// Kopfzeile mit Logo (Änderungswunsch 8)
$logoFile = $tmp . '/logo.png';
file_put_contents($logoFile, $png);
$base2 = ['site_name' => 'Ursus Hilfe-Center', 'review_months' => '12', 'mail_transport' => 'mail', 'comments_enabled' => '1', 'comments_moderated' => '1'];
$admin->post('/admin/einstellungen', $base2 + ['brand_show_name' => '1', 'logo' => new CURLFile($logoFile, 'image/png', 'logo.png')], '/admin/einstellungen');
$r = $pub->get('/');
check('Kopfzeile: Logo | Titel', str_contains($r['body'], 'class="brand has-logo"') && str_contains($r['body'], 'class="brand-logo"') && str_contains($r['body'], '<span class="brand-name">Ursus Hilfe-Center</span>'), substr($r['body'], 0, 0));
$admin->post('/admin/einstellungen', $base2, '/admin/einstellungen');
$r = $pub->get('/');
check('Kopfzeile: Titel neben dem Logo ausblendbar', !str_contains($r['body'], 'class="brand-name"') && str_contains($r['body'], 'aria-label="Ursus Hilfe-Center – Startseite"'));
$admin->post('/admin/einstellungen', $base2 + ['brand_show_name' => '1', 'logo_remove' => '1'], '/admin/einstellungen');
$r = $pub->get('/');
check('Ohne Logo: Zeichen und Titel', str_contains($r['body'], 'class="brand-mark"') && str_contains($r['body'], 'class="brand-name"'));
check('Standard-Design hell (Umschalter beginnt bei Hell)', str_contains($r['body'], 'data-mode="light"') && str_contains($r['body'], 'content="light"') && !str_contains((string)file_get_contents(ROOT . '/public/assets/app.css'), 'prefers-color-scheme'));

// ---------- Aktualisierung ----------
section('Aktualisierung');
$rel = $tmp . '/release';
mkdir($rel . '/repos/ursus-42/ursus-kb/releases', 0777, true);
$newVer = '2026.12.9999';
$build = $tmp . '/build';
exec('cp -r ' . escapeshellarg($app) . ' ' . escapeshellarg($build));
exec('rm -rf ' . escapeshellarg($build . '/storage') . ' ' . escapeshellarg($build . '/router.php'));
file_put_contents($build . '/src/Version.php', preg_replace("/VERSION = '[^']+'/", "VERSION = '$newVer'", (string)file_get_contents($build . '/src/Version.php')));
file_put_contents($build . '/migrations/900_test_update.sql', "CREATE TABLE update_test (id INT PRIMARY KEY) ENGINE=InnoDB;\n");
file_put_contents($build . '/views/neu-im-update.txt', 'neu');
$zipFile = $rel . "/ursus-kb-$newVer.zip";
$zip = new ZipArchive();
$zip->open($zipFile, ZipArchive::CREATE);
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($build, FilesystemIterator::SKIP_DOTS));
foreach ($it as $f) {
    $zip->addFile($f->getPathname(), substr($f->getPathname(), strlen($build) + 1));
}
$zip->close();
file_put_contents($zipFile . '.sha256', hash_file('sha256', $zipFile) . "  ursus-kb-$newVer.zip\n");
$writeRelease = static function (string $sha) use ($rel, $newVer, $upPort, $zipFile): void {
    file_put_contents($zipFile . '.sha256', $sha . "\n");
    file_put_contents($rel . '/repos/ursus-42/ursus-kb/releases/latest', json_encode([
        'tag_name' => $newVer, 'body' => "- Testversion\n- **neu**", 'published_at' => date('c'),
        'assets' => [
            ['name' => "ursus-kb-$newVer.zip", 'browser_download_url' => "http://127.0.0.1:$upPort/ursus-kb-$newVer.zip"],
            ['name' => "ursus-kb-$newVer.zip.sha256", 'browser_download_url' => "http://127.0.0.1:$upPort/ursus-kb-$newVer.zip.sha256"],
        ],
    ]));
};
$writeRelease(str_repeat('0', 64));
$fake = proc_open("exec php -S 127.0.0.1:$upPort -t " . escapeshellarg($rel), [1 => ['file', $tmp . '/fake.log', 'a'], 2 => ['file', $tmp . '/fake.log', 'a']], $p2);
for ($i = 0; $i < 50 && @fsockopen('127.0.0.1', $upPort) === false; $i++) {
    usleep(100000);
}
$admin->post('/admin/aktualisierung', ['do' => 'check'], '/admin/aktualisierung');
$r = $admin->get('/admin/aktualisierung');
check('Neue Version gefunden', str_contains($r['body'], 'Neue Version <strong>' . $newVer));
$r = $admin->follow($admin->post('/admin/aktualisierung', ['do' => 'install'], '/admin/aktualisierung'));
check('Falsche Prüfsumme → Abbruch', str_contains($r['body'], 'Prüfsumme') && !str_contains((string)file_get_contents($app . '/src/Version.php'), $newVer));
$writeRelease(hash_file('sha256', $zipFile));
$r = $admin->follow($admin->post('/admin/aktualisierung', ['do' => 'install'], '/admin/aktualisierung'));
check('Update installiert', str_contains($r['body'], 'Update auf Version ' . $newVer), strip_tags(substr($r['body'], 0, 3000)));
check('Neue Version auf der Platte', str_contains((string)file_get_contents($app . '/src/Version.php'), $newVer));
check('Neue Datei übernommen', is_file($app . '/views/neu-im-update.txt'));
check('Migration eingespielt', (int)$val("SELECT COUNT(*) FROM schema_migrations WHERE version = '900_test_update.sql'") === 1);
check('config.php unangetastet', is_file($cfg));
check('Sicherung vor dem Update', count(glob($app . '/storage/backups/*-vor-' . $newVer . '-*/datenbank.sql.gz') ?: []) === 1);
check('Sicherungsordner gesperrt (.htaccess)', is_file($app . '/storage/backups/.htaccess'));
$r = $pub->get('/beitrag/mailpostfach-gehackt');
check('App läuft nach dem Update', $r['status'] === 200);
$admin->post('/admin/aktualisierung', ['do' => 'check'], '/admin/aktualisierung');
$r = $admin->get('/admin/aktualisierung');
check('Danach aktuell', str_contains($r['body'], 'Die App ist aktuell'));

// Wiederherstellung einer Sicherung (Datenbank)
require ROOT . '/src/bootstrap.php';
\App\Core\Config::set(['db' => ['host' => $dbHost, 'name' => $dbName, 'user' => $dbUser, 'pass' => $dbPass], 'app_key' => 'x', 'storage' => $app . '/storage']);
$dump = (glob($app . '/storage/backups/*/datenbank.sql.gz') ?: [''])[0];
$before = (int)$val('SELECT COUNT(*) FROM articles');
$q('DELETE FROM comments');
\App\Domain\Backup::restoreDb($dump);
check('Sicherung lässt sich zurückspielen', (int)$val('SELECT COUNT(*) FROM comments') > 0 && (int)$val('SELECT COUNT(*) FROM articles') === $before);

// Genug Kategorien für den Filter in der Kategorienwahl (Änderungswunsch 20)
$admin->post('/admin/kategorien', ['name' => 'Betriebssysteme', 'look' => 'none'], '/admin/kategorien');
$bs = (int)$val("SELECT id FROM categories WHERE name='Betriebssysteme'");
foreach (['Windows 10', 'Windows 11', 'Apple iOS', 'Linux', 'Android', 'macOS', 'ChromeOS', 'Server 2022'] as $n) {
    $admin->post('/admin/kategorien', ['name' => $n, 'parent_id' => (string)$bs, 'look' => 'none'], '/admin/kategorien');
}
check('Testkategorien für den Filter angelegt', (int)$val('SELECT COUNT(*) FROM categories') > 8);

// ---------- Passkey (Browser) ----------
section('Passkey (Playwright)');
$node = trim((string)shell_exec('command -v node'));
$hasPw = $node !== '' && trim((string)shell_exec('node -e "require(\'playwright\');console.log(1)" 2>/dev/null')) === '1';
if (!$hasPw) {
    echo "  – übersprungen (node/playwright fehlt)\n";
} else {
    $out = shell_exec('node ' . escapeshellarg(ROOT . '/tests/passkey.js') . ' ' . escapeshellarg($base) . ' admin@example.ch ' . escapeshellarg('Sehr-geheim-2026!') . ' ' . escapeshellarg($codes[1]) . ' 2>&1');
    foreach (explode("\n", trim((string)$out)) as $line) {
        if (str_starts_with($line, 'OK ')) {
            check(substr($line, 3), true);
        } elseif (str_starts_with($line, 'FAIL ')) {
            check(substr($line, 5), false);
        } elseif ($line !== '') {
            echo "      $line\n";
        }
    }
    check('Passkey gespeichert', (int)$val('SELECT COUNT(*) FROM passkeys') >= 1);
}

$log = (string)@file_get_contents($tmp . '/server.log');
$errors = array_filter(explode("\n", $log), static fn($l) => preg_match('/PHP (Fatal|Warning|Deprecated|Notice)|ursus-kb: /', $l));
check('Keine PHP-Fehler/Warnungen im Server-Log', $errors === [], implode("\n", array_slice($errors, 0, 10)));

echo "\n" . ($fail === 0 ? "\033[32m" : "\033[31m") . "$pass bestanden, $fail fehlgeschlagen\033[0m\n";
exit($fail === 0 ? 0 : 1);
