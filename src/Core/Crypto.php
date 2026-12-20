<?php
declare(strict_types=1);

namespace App\Core;

final class Crypto
{
    public static function token(int $bytes = 32): string
    {
        return self::b64url(random_bytes($bytes));
    }

    public static function b64url(string $bin): string
    {
        return rtrim(strtr(base64_encode($bin), '+/', '-_'), '=');
    }

    public static function b64urlDecode(string $s): string
    {
        $s = strtr($s, '-_', '+/');
        $pad = strlen($s) % 4;
        if ($pad > 0) {
            $s .= str_repeat('=', 4 - $pad);
        }
        $r = base64_decode($s, true);
        if ($r === false) {
            throw new \InvalidArgumentException('Ungültige Base64-Daten');
        }
        return $r;
    }

    private static function key(): string
    {
        $k = (string)Config::get('app_key', '');
        if ($k === '') {
            throw new \RuntimeException('app_key fehlt in der Konfiguration');
        }
        return hash('sha256', 'kb-settings|' . $k, true);
    }

    public static function encrypt(string $plain): string
    {
        $key = self::key();
        if (function_exists('sodium_crypto_secretbox')) {
            $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
            return 'v1:' . base64_encode($nonce . sodium_crypto_secretbox($plain, $nonce, $key));
        }
        $iv = random_bytes(12);
        $tag = '';
        $ct = openssl_encrypt($plain, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag);
        return 'v2:' . base64_encode($iv . $tag . $ct);
    }

    public static function decrypt(string $stored): string
    {
        if ($stored === '') {
            return '';
        }
        $key = self::key();
        if (str_starts_with($stored, 'v1:')) {
            $raw = base64_decode(substr($stored, 3), true) ?: '';
            $nonce = substr($raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
            $p = sodium_crypto_secretbox_open(substr($raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), $nonce, $key);
            return $p === false ? '' : $p;
        }
        if (str_starts_with($stored, 'v2:')) {
            $raw = base64_decode(substr($stored, 3), true) ?: '';
            $p = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', $key, OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16));
            return $p === false ? '' : $p;
        }
        return '';
    }
}
