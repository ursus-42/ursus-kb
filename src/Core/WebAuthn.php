<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Passkeys (WebAuthn Level 2): Registrierung ohne Attestierung ("none") und Anmeldung.
 * Unterstützt ES256 (-7) und RS256 (-257). Challenges liegen in der Sitzung.
 */
final class WebAuthn
{
    private const SESSION = '_webauthn';

    public static function rpId(Request $r): string
    {
        $host = (string)Config::get('webauthn_rp_id', '');
        if ($host === '') {
            $host = strtolower(preg_replace('/:\d+$/', '', $r->host()) ?? '');
        }
        return $host;
    }

    /** @param list<string> $exclude Credential-IDs (base64url) */
    public static function registrationOptions(Request $r, array $user, array $exclude): array
    {
        $challenge = random_bytes(32);
        $_SESSION[self::SESSION] = ['type' => 'create', 'challenge' => Crypto::b64url($challenge), 'user' => (int)$user['id'], 'at' => time()];
        return [
            'challenge' => Crypto::b64url($challenge),
            'rp' => ['name' => Settings::get('site_name'), 'id' => self::rpId($r)],
            'user' => [
                'id' => Crypto::b64url(hash('sha256', 'kb-user|' . $user['id'] . '|' . Config::get('app_key'), true)),
                'name' => $user['email'],
                'displayName' => $user['name'],
            ],
            'pubKeyCredParams' => [['type' => 'public-key', 'alg' => -7], ['type' => 'public-key', 'alg' => -257]],
            'timeout' => 120000,
            'attestation' => 'none',
            'authenticatorSelection' => ['residentKey' => 'required', 'requireResidentKey' => true, 'userVerification' => 'required'],
            'excludeCredentials' => array_map(static fn($id) => ['type' => 'public-key', 'id' => $id], $exclude),
        ];
    }

    /**
     * Prüft die Antwort von navigator.credentials.create().
     * @return array{credential_id:string, public_key:string, sign_count:int}
     */
    public static function verifyRegistration(Request $r, array $resp): array
    {
        $st = $_SESSION[self::SESSION] ?? null;
        unset($_SESSION[self::SESSION]);
        if (!is_array($st) || $st['type'] !== 'create' || time() - (int)$st['at'] > 300) {
            throw new ValidationError('Die Passkey-Anfrage ist abgelaufen. Bitte nochmals versuchen.');
        }
        $clientJson = Crypto::b64urlDecode((string)($resp['response']['clientDataJSON'] ?? ''));
        self::checkClientData($r, $clientJson, 'webauthn.create', (string)$st['challenge']);

        $att = Cbor::decode(Crypto::b64urlDecode((string)($resp['response']['attestationObject'] ?? '')));
        if (!is_array($att) || !isset($att['authData']) || !$att['authData'] instanceof CborBytes) {
            throw new ValidationError('Antwort des Passkeys ist ungültig.');
        }
        $auth = self::parseAuthData($att['authData']->data, $r, true, true);
        if (!isset($auth['credId'], $auth['cose'])) {
            throw new ValidationError('Der Passkey hat keinen Schlüssel geliefert.');
        }
        return [
            'credential_id' => Crypto::b64url($auth['credId']),
            'public_key' => self::coseToPem($auth['cose']),
            'sign_count' => $auth['signCount'],
        ];
    }

    public static function loginOptions(Request $r): array
    {
        $challenge = random_bytes(32);
        $_SESSION[self::SESSION] = ['type' => 'get', 'challenge' => Crypto::b64url($challenge), 'at' => time()];
        return [
            'challenge' => Crypto::b64url($challenge),
            'rpId' => self::rpId($r),
            'timeout' => 120000,
            'userVerification' => 'required',
            'allowCredentials' => [],
        ];
    }

    /**
     * Prüft die Antwort von navigator.credentials.get() gegen den gespeicherten Schlüssel.
     * @param callable(string):?array $lookup liefert zur Credential-ID den gespeicherten Passkey (public_key, sign_count)
     * @return array{passkey:array, sign_count:int}
     */
    public static function verifyLogin(Request $r, array $resp, callable $lookup): array
    {
        $st = $_SESSION[self::SESSION] ?? null;
        unset($_SESSION[self::SESSION]);
        if (!is_array($st) || $st['type'] !== 'get' || time() - (int)$st['at'] > 300) {
            throw new ValidationError('Die Passkey-Anfrage ist abgelaufen. Bitte nochmals versuchen.');
        }
        $credId = (string)($resp['id'] ?? '');
        $pk = $credId !== '' ? $lookup($credId) : null;
        if ($pk === null) {
            throw new ValidationError('Dieser Passkey ist hier nicht bekannt.');
        }
        $clientJson = Crypto::b64urlDecode((string)($resp['response']['clientDataJSON'] ?? ''));
        self::checkClientData($r, $clientJson, 'webauthn.get', (string)$st['challenge']);
        $authData = Crypto::b64urlDecode((string)($resp['response']['authenticatorData'] ?? ''));
        $auth = self::parseAuthData($authData, $r, false, true);
        $sig = Crypto::b64urlDecode((string)($resp['response']['signature'] ?? ''));
        $ok = openssl_verify($authData . hash('sha256', $clientJson, true), $sig, (string)$pk['public_key'], OPENSSL_ALGO_SHA256);
        if ($ok !== 1) {
            throw new ValidationError('Die Signatur des Passkeys ist ungültig.');
        }
        $old = (int)$pk['sign_count'];
        if ($auth['signCount'] !== 0 && $old !== 0 && $auth['signCount'] <= $old) {
            throw new ValidationError('Der Zähler des Passkeys ist ungültig (möglicherweise kopiert).');
        }
        return ['passkey' => $pk, 'sign_count' => $auth['signCount']];
    }

    private static function checkClientData(Request $r, string $json, string $type, string $challenge): void
    {
        $c = json_decode($json, true);
        if (!is_array($c) || ($c['type'] ?? '') !== $type) {
            throw new ValidationError('Antwort des Passkeys ist ungültig (Typ).');
        }
        if (!hash_equals($challenge, (string)($c['challenge'] ?? ''))) {
            throw new ValidationError('Antwort des Passkeys passt nicht zur Anfrage.');
        }
        $origin = (string)($c['origin'] ?? '');
        $expected = (string)Config::get('webauthn_origin', '');
        if ($expected === '') {
            $expected = $r->origin();
        }
        if (!hash_equals(rtrim($expected, '/'), rtrim($origin, '/'))) {
            throw new ValidationError('Der Passkey wurde für eine andere Adresse erstellt.');
        }
    }

    /** @return array{signCount:int, credId?:string, cose?:array} */
    private static function parseAuthData(string $d, Request $r, bool $needCred, bool $needUv): array
    {
        if (strlen($d) < 37) {
            throw new ValidationError('Antwort des Passkeys ist zu kurz.');
        }
        if (!hash_equals(hash('sha256', self::rpId($r), true), substr($d, 0, 32))) {
            throw new ValidationError('Der Passkey gehört zu einer anderen Domain.');
        }
        $flags = ord($d[32]);
        if (($flags & 0x01) === 0) {
            throw new ValidationError('Der Passkey wurde nicht bestätigt (keine Anwesenheit).');
        }
        if ($needUv && ($flags & 0x04) === 0) {
            throw new ValidationError('Der Passkey verlangt eine Bestätigung mit PIN oder Biometrie.');
        }
        $out = ['signCount' => unpack('N', substr($d, 33, 4))[1]];
        if ($needCred) {
            if (($flags & 0x40) === 0 || strlen($d) < 55) {
                throw new ValidationError('Der Passkey hat keine Zugangsdaten geliefert.');
            }
            $len = unpack('n', substr($d, 53, 2))[1];
            $out['credId'] = substr($d, 55, $len);
            [$cose] = Cbor::decodePrefix($d, 55 + $len);
            if (!is_array($cose)) {
                throw new ValidationError('Schlüssel des Passkeys ist ungültig.');
            }
            $out['cose'] = $cose;
        }
        return $out;
    }

    private static function coseToPem(array $k): string
    {
        $bytes = static fn($v): string => $v instanceof CborBytes ? $v->data : (string)$v;
        $kty = $k[1] ?? null;
        $alg = $k[3] ?? null;
        if ($kty === 2 && $alg === -7 && ($k[-1] ?? null) === 1) {
            $x = $bytes($k[-2] ?? '');
            $y = $bytes($k[-3] ?? '');
            if (strlen($x) !== 32 || strlen($y) !== 32) {
                throw new ValidationError('Schlüssel des Passkeys ist ungültig (EC).');
            }
            $der = hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200') . "\x04" . $x . $y;
        } elseif ($kty === 3 && $alg === -257) {
            $n = $bytes($k[-1] ?? '');
            $e = $bytes($k[-2] ?? '');
            $int = static function (string $v): string {
                $v = ltrim($v, "\x00");
                if ($v === '' || (ord($v[0]) & 0x80)) {
                    $v = "\x00" . $v;
                }
                return "\x02" . self::derLen(strlen($v)) . $v;
            };
            $seq = static fn(string $c): string => "\x30" . self::derLen(strlen($c)) . $c;
            $rsaKey = $seq($int($n) . $int($e));
            $algId = hex2bin('300d06092a864886f70d0101010500');
            $der = $seq($algId . "\x03" . self::derLen(strlen($rsaKey) + 1) . "\x00" . $rsaKey);
        } else {
            throw new ValidationError('Dieser Passkey-Typ wird nicht unterstützt.');
        }
        $pem = "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($der), 64, "\n") . "-----END PUBLIC KEY-----\n";
        if (openssl_pkey_get_public($pem) === false) {
            throw new ValidationError('Schlüssel des Passkeys ist ungültig.');
        }
        return $pem;
    }

    private static function derLen(int $len): string
    {
        if ($len < 0x80) {
            return chr($len);
        }
        $b = ltrim(pack('N', $len), "\x00");
        return chr(0x80 | strlen($b)) . $b;
    }
}
