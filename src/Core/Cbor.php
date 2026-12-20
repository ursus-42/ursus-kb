<?php
declare(strict_types=1);

namespace App\Core;

/** Minimaler CBOR-Leser (RFC 8949) für WebAuthn: Zahlen, Bytes, Text, Listen, Maps, einfache Werte. */
final class Cbor
{
    private int $pos = 0;

    private function __construct(private readonly string $data)
    {
    }

    public static function decode(string $data): mixed
    {
        $c = new self($data);
        $v = $c->item();
        if ($c->pos !== strlen($data)) {
            throw new \InvalidArgumentException('CBOR: überzählige Daten');
        }
        return $v;
    }

    /** Liest ein Element ab $offset und gibt [Wert, Länge] zurück (für authData mit angehängten Erweiterungen). */
    public static function decodePrefix(string $data, int $offset = 0): array
    {
        $c = new self($data);
        $c->pos = $offset;
        $v = $c->item();
        return [$v, $c->pos - $offset];
    }

    private function byte(): int
    {
        if ($this->pos >= strlen($this->data)) {
            throw new \InvalidArgumentException('CBOR: Daten zu kurz');
        }
        return ord($this->data[$this->pos++]);
    }

    private function bytes(int $n): string
    {
        if ($n < 0 || $this->pos + $n > strlen($this->data)) {
            throw new \InvalidArgumentException('CBOR: Daten zu kurz');
        }
        $s = substr($this->data, $this->pos, $n);
        $this->pos += $n;
        return $s;
    }

    private function length(int $info): int
    {
        if ($info < 24) {
            return $info;
        }
        return match ($info) {
            24 => $this->byte(),
            25 => unpack('n', $this->bytes(2))[1],
            26 => unpack('N', $this->bytes(4))[1],
            27 => (int)unpack('J', $this->bytes(8))[1],
            default => throw new \InvalidArgumentException('CBOR: unbestimmte Länge nicht unterstützt'),
        };
    }

    private function item(): mixed
    {
        $b = $this->byte();
        $major = $b >> 5;
        $info = $b & 0x1f;
        switch ($major) {
            case 0:
                return $this->length($info);
            case 1:
                return -1 - $this->length($info);
            case 2:
                return new CborBytes($this->bytes($this->length($info)));
            case 3:
                return $this->bytes($this->length($info));
            case 4:
                $n = $this->length($info);
                $a = [];
                for ($i = 0; $i < $n; $i++) {
                    $a[] = $this->item();
                }
                return $a;
            case 5:
                $n = $this->length($info);
                $m = [];
                for ($i = 0; $i < $n; $i++) {
                    $k = $this->item();
                    if ($k instanceof CborBytes) {
                        $k = $k->data;
                    }
                    $m[$k] = $this->item();
                }
                return $m;
            case 6:
                $this->length($info);
                return $this->item();
            case 7:
                return match ($info) {
                    20 => false,
                    21 => true,
                    22, 23 => null,
                    default => throw new \InvalidArgumentException('CBOR: Wert nicht unterstützt'),
                };
        }
        throw new \InvalidArgumentException('CBOR: ungültig');
    }
}
