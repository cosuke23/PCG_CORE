<?php

namespace App\Support\Signing;

/**
 * Just enough DER (ASN.1) reading for certificate revocation lists and CMS signed
 * attributes (docs/DIGITAL_SIGNATURES.md). Never used to decide trust on its own:
 * signatures are always checked by OpenSSL.
 */
class Der
{
    /** @return array{tag:int, start:int, hlen:int, len:int, end:int} element at $o */
    public static function read(string $b, int $o): array
    {
        if ($o + 2 > strlen($b)) {
            throw new \RuntimeException('DER: truncated');
        }
        $tag = ord($b[$o]);
        $len = ord($b[$o + 1]);
        $hlen = 2;
        if ($len & 0x80) {
            $n = $len & 0x7f;
            if ($n < 1 || $n > 4 || $o + 2 + $n > strlen($b)) {
                throw new \RuntimeException('DER: bad length');
            }
            $len = 0;
            for ($i = 0; $i < $n; $i++) {
                $len = ($len << 8) | ord($b[$o + 2 + $i]);
            }
            $hlen += $n;
        }
        if ($o + $hlen + $len > strlen($b)) {
            throw new \RuntimeException('DER: element runs past the end');
        }

        return ['tag' => $tag, 'start' => $o, 'hlen' => $hlen, 'len' => $len, 'end' => $o + $hlen + $len];
    }

    /** @return array<int, array> the elements inside a constructed element */
    public static function children(string $b, array $el): array
    {
        $out = [];
        for ($o = $el['start'] + $el['hlen']; $o < $el['end'];) {
            $c = self::read($b, $o);
            $out[] = $c;
            $o = $c['end'];
        }

        return $out;
    }

    public static function value(string $b, array $el): string
    {
        return substr($b, $el['start'] + $el['hlen'], $el['len']);
    }

    public static function bytes(string $b, array $el): string
    {
        return substr($b, $el['start'], $el['end'] - $el['start']);
    }

    /** Length of the first DER element (signature blobs in PDFs are zero-padded). */
    public static function firstLength(string $b): int
    {
        return self::read($b, 0)['end'];
    }

    public static function oid(string $v): string
    {
        $parts = [intdiv(ord($v[0]), 40), ord($v[0]) % 40];
        $n = 0;
        for ($i = 1; $i < strlen($v); $i++) {
            $n = ($n << 7) | (ord($v[$i]) & 0x7f);
            if (!(ord($v[$i]) & 0x80)) {
                $parts[] = $n;
                $n = 0;
            }
        }

        return implode('.', $parts);
    }

    /** UTCTime (0x17) or GeneralizedTime (0x18) as a Unix time. */
    public static function time(string $b, array $el): ?int
    {
        $v = self::value($b, $el);
        if ($el['tag'] === 0x17 && preg_match('/^(\d{2})(\d{2})(\d{2})(\d{2})(\d{2})(\d{2})?Z$/', $v, $m)) {
            $y = (int) $m[1] < 50 ? 2000 + (int) $m[1] : 1900 + (int) $m[1];
        } elseif ($el['tag'] === 0x18 && preg_match('/^(\d{4})(\d{2})(\d{2})(\d{2})(\d{2})(\d{2})?(?:\.\d+)?Z$/', $v, $m)) {
            $y = (int) $m[1];
        } else {
            return null;
        }

        return gmmktime((int) $m[4], (int) $m[5], (int) ($m[6] ?? 0), (int) $m[2], (int) $m[3], $y) ?: null;
    }

    /** Serial number (INTEGER content) as upper-case hex without leading zeros. */
    public static function serialHex(string $v): string
    {
        return ltrim(strtoupper(bin2hex($v)), '0') ?: '0';
    }

    /** DER encoding of an OID (for byte searches). */
    public static function encodeOid(string $oid): string
    {
        $p = array_map('intval', explode('.', $oid));
        $out = chr($p[0] * 40 + $p[1]);
        foreach (array_slice($p, 2) as $n) {
            $chunk = chr($n & 0x7f);
            while ($n >>= 7) {
                $chunk = chr(0x80 | ($n & 0x7f)) . $chunk;
            }
            $out .= $chunk;
        }

        return "\x06" . chr(strlen($out)) . $out;
    }
}
