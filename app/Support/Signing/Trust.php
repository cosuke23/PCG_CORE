<?php

namespace App\Support\Signing;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Certificate trust for document signing (docs/DIGITAL_SIGNATURES.md): the PNPKI root and
 * intermediate certificates the server owner installs from DICT (config pcg.signing.trust_bundle),
 * chain building, validity at the signing time and revocation through the CRL named in the
 * certificate (cached until its next update, at most a day). OCSP is not used.
 */
class Trust
{
    private static ?array $bundle = null;

    public static function bundlePath(): string
    {
        return (string) config('pcg.signing.trust_bundle');
    }

    public static function bundleInstalled(): bool
    {
        return self::bundle() !== [];
    }

    /** @return array<string, string> fingerprint => PEM of every certificate in the trust bundle */
    public static function bundle(): array
    {
        if (self::$bundle !== null && (self::$bundle['_path'] ?? null) === self::bundlePath()) {
            return self::$bundle['certs'];
        }
        $certs = [];
        $path = self::bundlePath();
        if ($path !== '' && is_file($path)) {
            foreach (self::splitPem((string) file_get_contents($path)) as $pem) {
                $certs[openssl_x509_fingerprint($pem, 'sha256')] = $pem;
            }
        }
        self::$bundle = ['_path' => $path, 'certs' => $certs];

        return $certs;
    }

    public static function forget(): void
    {
        self::$bundle = null;
    }

    /** @return string[] PEM certificates in a text */
    public static function splitPem(string $text): array
    {
        preg_match_all('/-----BEGIN CERTIFICATE-----.+?-----END CERTIFICATE-----/s', $text, $m);

        return array_values(array_filter($m[0], fn ($pem) => openssl_x509_read($pem) !== false));
    }

    /** A certificate file as PEM (PEM or DER .cer), or null. */
    public static function toPem(string $bytes): ?string
    {
        if (str_contains($bytes, 'PRIVATE KEY')) {
            return null;
        }
        if (str_contains($bytes, '-----BEGIN CERTIFICATE-----')) {
            return self::splitPem($bytes)[0] ?? null;
        }
        $pem = "-----BEGIN CERTIFICATE-----\n" . chunk_split(base64_encode($bytes), 64, "\n") . "-----END CERTIFICATE-----\n";

        return openssl_x509_read($pem) !== false ? $pem : null;
    }

    public static function describe(string $pem): array
    {
        $p = openssl_x509_parse($pem) ?: [];
        $s = $p['subject'] ?? [];
        $flat = fn ($v) => is_array($v) ? implode(', ', $v) : (string) $v;

        return [
            'name' => $flat($s['CN'] ?? ''), 'email' => $flat($s['emailAddress'] ?? ''), 'organization' => $flat($s['O'] ?? ''),
            'issuer' => $flat($p['issuer']['CN'] ?? ''), 'serial' => ltrim(strtoupper((string) ($p['serialNumberHex'] ?? '')), '0'),
            'fingerprint' => openssl_x509_fingerprint($pem, 'sha256'),
            'valid_from' => $p['validFrom_time_t'] ?? null, 'valid_to' => $p['validTo_time_t'] ?? null,
            'subject_line' => $p['name'] ?? '',
            'is_ca' => str_contains(strtoupper((string) ($p['extensions']['basicConstraints'] ?? '')), 'CA:TRUE'),
            'key_usage' => (string) ($p['extensions']['keyUsage'] ?? ''),
            'crl_urls' => self::crlUrls($p),
        ];
    }

    public static function canSign(array $d): bool
    {
        return !$d['is_ca'] && ($d['key_usage'] === '' || str_contains($d['key_usage'], 'Digital Signature') || str_contains($d['key_usage'], 'Non Repudiation'));
    }

    /**
     * Chain from $pem up to a certificate in the trust bundle, using $extra certificates
     * (those embedded in a signature) as intermediates.
     *
     * @return array{trusted: bool, chain: string[], pems: string[]}
     */
    public static function chain(string $pem, array $extra = []): array
    {
        $bundle = self::bundle();
        $pool = array_values(array_unique(array_merge(array_values($bundle), $extra)));
        $chain = [$pem];
        $trusted = false;
        $current = $pem;
        for ($i = 0; $i < 8; $i++) {
            $cp = openssl_x509_parse($current);
            if (!$cp || $cp['subject'] == $cp['issuer']) {
                break;                                              // self-signed: the top
            }
            $issuer = null;
            foreach ($pool as $cand) {
                $cq = openssl_x509_parse($cand);
                if ($cq && $cand !== $current && $cq['subject'] == $cp['issuer'] && openssl_x509_verify($current, openssl_pkey_get_public($cand)) === 1) {
                    $issuer = $cand;
                    break;
                }
            }
            if (!$issuer) {
                break;
            }
            $chain[] = $issuer;
            $trusted = $trusted || isset($bundle[openssl_x509_fingerprint($issuer, 'sha256')]);
            $current = $issuer;
        }

        return ['trusted' => $trusted, 'chain' => array_map(fn ($c) => self::describe($c)['name'], $chain), 'pems' => $chain];
    }

    /** True when every certificate in the chain was valid at $time. */
    public static function validAt(array $pems, int $time): bool
    {
        foreach ($pems as $pem) {
            $d = self::describe($pem);
            if (($d['valid_from'] && $time < $d['valid_from']) || ($d['valid_to'] && $time > $d['valid_to'])) {
                return false;
            }
        }

        return true;
    }

    // ------------------------------------------------------------------ revocation

    /**
     * @return array{state: string, note: string, revoked_at?: int}
     *   state: good | revoked | unknown | not_checked
     */
    public static function revocation(string $pem, ?string $issuerPem): array
    {
        if (!config('pcg.signing.check_revocation', true)) {
            return ['state' => 'not_checked', 'note' => 'Revocation checking is switched off.'];
        }
        $d = self::describe($pem);
        if (!$issuerPem) {
            return ['state' => 'unknown', 'note' => 'The issuing certificate is not known, so its revocation list cannot be checked.'];
        }
        if (!$d['crl_urls']) {
            return ['state' => 'unknown', 'note' => 'The certificate names no revocation list.'];
        }
        foreach ($d['crl_urls'] as $url) {
            $crl = self::fetchCrl($url);
            if ($crl === null) {
                continue;
            }
            try {
                $parsed = self::parseCrl($crl, $issuerPem);
            } catch (\Throwable $e) {
                Log::warning('signing.crl_unreadable', ['url' => $url, 'error' => $e->getMessage()]);
                continue;
            }
            if (isset($parsed['revoked'][$d['serial']])) {
                return ['state' => 'revoked', 'note' => 'The certificate is on the revocation list.', 'revoked_at' => $parsed['revoked'][$d['serial']]];
            }

            return ['state' => 'good', 'note' => 'Not on the revocation list of ' . gmdate('Y-m-d', $parsed['this_update']) . '.'];
        }

        return ['state' => 'unknown', 'note' => 'The revocation list could not be reached or read.'];
    }

    private static function crlUrls(array $parsed): array
    {
        preg_match_all('#URI:(https?://\S+)#', (string) ($parsed['extensions']['crlDistributionPoints'] ?? ''), $m);

        return array_values(array_unique($m[1]));
    }

    private static function fetchCrl(string $url): ?string
    {
        $dir = storage_path('framework/cache/pcg-crl');
        $file = $dir . '/' . sha1($url) . '.crl';
        if (is_file($file) && filemtime($file) > time() - 86400) {
            return (string) file_get_contents($file);
        }
        try {
            $r = Http::timeout((int) config('pcg.signing.crl_timeout', 5))->withOptions(['allow_redirects' => false])->get($url);
            if (!$r->successful() || strlen($r->body()) > 10 * 1024 * 1024) {
                return is_file($file) ? (string) file_get_contents($file) : null;   // an older copy beats none
            }
            $body = $r->body();
            if (str_contains($body, '-----BEGIN X509 CRL-----')) {
                $body = base64_decode(preg_replace('/-----[^-]+-----|\s+/', '', $body)) ?: $body;
            }
            if (!is_dir($dir)) {
                @mkdir($dir, 0755, true);
            }
            @file_put_contents($file, $body);   // public data (a revocation list), not an upload

            return $body;
        } catch (\Throwable $e) {
            return is_file($file) ? (string) file_get_contents($file) : null;
        }
    }

    /**
     * Revoked serials of a CRL whose signature checks out against $issuerPem.
     *
     * @return array{revoked: array<string, int>, this_update: int, next_update: ?int}
     */
    public static function parseCrl(string $der, string $issuerPem): array
    {
        $root = Der::read($der, 0);
        [$tbs, $alg, $sig] = Der::children($der, $root);
        $algo = self::algo(Der::oid(Der::value($der, Der::children($der, $alg)[0])));
        $signature = substr(Der::value($der, $sig), 1);
        if ($algo === null || openssl_verify(Der::bytes($der, $tbs), $signature, openssl_pkey_get_public($issuerPem), $algo) !== 1) {
            throw new \RuntimeException('CRL signature does not match the issuer');
        }
        $f = Der::children($der, $tbs);
        $i = 0;
        if ($f[$i]['tag'] === 0x02) {
            $i++;                                                   // version
        }
        $i += 2;                                                    // signature algorithm, issuer
        $thisUpdate = Der::time($der, $f[$i++]);
        $next = isset($f[$i]) && in_array($f[$i]['tag'], [0x17, 0x18], true) ? Der::time($der, $f[$i++]) : null;
        $revoked = [];
        if (isset($f[$i]) && $f[$i]['tag'] === 0x30) {
            foreach (Der::children($der, $f[$i]) as $entry) {
                $e = Der::children($der, $entry);
                $revoked[Der::serialHex(Der::value($der, $e[0]))] = Der::time($der, $e[1]);
            }
        }

        return ['revoked' => $revoked, 'this_update' => (int) $thisUpdate, 'next_update' => $next];
    }

    private static function algo(string $oid): ?int
    {
        return [
            '1.2.840.113549.1.1.5' => OPENSSL_ALGO_SHA1, '1.2.840.113549.1.1.11' => OPENSSL_ALGO_SHA256,
            '1.2.840.113549.1.1.12' => OPENSSL_ALGO_SHA384, '1.2.840.113549.1.1.13' => OPENSSL_ALGO_SHA512,
            '1.2.840.10045.4.3.2' => OPENSSL_ALGO_SHA256, '1.2.840.10045.4.3.3' => OPENSSL_ALGO_SHA384, '1.2.840.10045.4.3.4' => OPENSSL_ALGO_SHA512,
        ][$oid] ?? null;
    }
}
