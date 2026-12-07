<?php

namespace App\Support\Signing;

/**
 * Verifies digital signatures made with PNPKI (or any X.509) certificates
 * (TOR V5 1.12, docs/DIGITAL_SIGNATURES.md):
 *  - PDF signatures (adbe.pkcs7.detached / ETSI.CAdES.detached, as Adobe Acrobat, Foxit and
 *    DICT's PhilSign make them), several per file, each an incremental update;
 *  - detached CMS signatures (.p7s) over any other file.
 *
 * For each signature: the cryptographic check (OpenSSL), which bytes it covers, the signer's
 * certificate, the chain to the PNPKI certificates in the trust bundle, validity at the signing
 * time and revocation. Nothing here signs anything and no private key is ever handled.
 */
class SignatureVerifier
{
    private const OID_SIGNING_TIME = '1.2.840.113549.1.9.5';
    private const OID_TIMESTAMP = '1.2.840.113549.1.9.16.2.14';

    /** @return array<int, array> one entry per signature, in file order */
    public static function pdf(string $pdf): array
    {
        $size = strlen($pdf);
        $out = [];
        preg_match_all('#/ByteRange\s*\[\s*(\d+)\s+(\d+)\s+(\d+)\s+(\d+)\s*\]#', $pdf, $m, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
        $seen = [];
        foreach ($m as $hit) {
            [$a, $b, $c, $d] = [(int) $hit[1][0], (int) $hit[2][0], (int) $hit[3][0], (int) $hit[4][0]];
            $key = "$a $b $c $d";
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $entry = ['byte_range' => [$a, $b, $c, $d], 'covers_to' => $c + $d, 'covers_whole_file' => false];
            if ($a !== 0 || $b <= 0 || $c <= $b + 1 || $c + $d > $size || $pdf[$b] !== '<' || $pdf[$c - 1] !== '>') {
                $out[] = $entry + self::failed('The signature\'s byte range does not fit this file.');
                continue;
            }
            $hex = preg_replace('/\s+/', '', substr($pdf, $b + 1, $c - $b - 2));
            $der = ctype_xdigit($hex) && strlen($hex) % 2 === 0 ? hex2bin($hex) : false;
            if (!$der || $der[0] !== "\x30") {
                $out[] = $entry + self::failed('The signature value is not readable.');
                continue;
            }
            try {
                $der = substr($der, 0, Der::firstLength($der));
            } catch (\Throwable $e) {
                $out[] = $entry + self::failed('The signature value is not readable.');
                continue;
            }
            $data = substr($pdf, 0, $b) . substr($pdf, $c, $d);
            $entry['covers_whole_file'] = $c + $d === $size;
            $entry['field_time'] = self::pdfDate(substr($pdf, max(0, $hit[0][1] - 2000), 4000));
            $out[] = $entry + self::check($data, $der, $entry['field_time']);
        }

        return $out;
    }

    /** A detached CMS signature (.p7s, DER or PEM) over $data. */
    public static function detached(string $data, string $p7s): array
    {
        if (str_contains($p7s, '-----BEGIN')) {
            $p7s = base64_decode(preg_replace('/-----[^-]+-----|\s+/', '', $p7s)) ?: '';
        }
        if ($p7s === '' || $p7s[0] !== "\x30") {
            return ['covers_whole_file' => false] + self::failed('The signature file is not a CMS/PKCS#7 signature.');
        }

        return ['covers_whole_file' => true] + self::check($data, $p7s, null);
    }

    /**
     * Overall verdict for a set of signatures.
     *
     * @return array{state: string, headline: string}
     */
    public static function summary(array $sigs): array
    {
        if ($sigs === []) {
            return ['state' => 'none', 'headline' => 'This file has no digital signature.'];
        }
        $states = array_column($sigs, 'state');
        $last = end($sigs);
        if (in_array('invalid', $states, true)) {
            return ['state' => 'invalid', 'headline' => 'At least one signature is not valid.'];
        }
        if (!$last['covers_whole_file']) {
            return ['state' => 'invalid', 'headline' => 'The file was changed after the last signature.'];
        }
        if (in_array('untrusted', $states, true)) {
            return ['state' => 'untrusted', 'headline' => 'The signatures are intact, but not every signer\'s certificate leads to PNPKI.'];
        }
        $n = count($sigs);

        return ['state' => 'valid', 'headline' => $n === 1 ? 'The signature is valid and the file is unchanged since it was signed.'
            : "All {$n} signatures are valid and the file is unchanged since the last one."];
    }

    // ------------------------------------------------------------------ internals

    private static function check(string $data, string $der, ?int $fieldTime): array
    {
        $dir = sys_get_temp_dir();
        $f = ['data' => tempnam($dir, 'pcgsd'), 'sig' => tempnam($dir, 'pcgss'), 'signer' => tempnam($dir, 'pcgsc')];
        try {
            file_put_contents($f['data'], $data);
            file_put_contents($f['sig'], $der);
            $flags = OPENSSL_CMS_BINARY | OPENSSL_CMS_DETACHED | OPENSSL_CMS_NOVERIFY;
            $ok = @openssl_cms_verify($f['data'], $flags, $f['signer'], [], null, null, null, $f['sig'], OPENSSL_ENCODING_DER);
            while (openssl_error_string() !== false) {
                // clear OpenSSL's error queue
            }
            $signerPem = Trust::splitPem((string) @file_get_contents($f['signer']))[0] ?? null;
        } finally {
            foreach ($f as $p) {
                @unlink($p);
            }
        }

        $embedded = self::embeddedCerts($der);
        if (!$signerPem) {
            return self::failed($ok ? 'The signer\'s certificate is not in the signature.' : 'The signature does not match the signed data: the file was changed after signing.');
        }
        $cert = Trust::describe($signerPem);
        $base = [
            'signer' => $cert['name'], 'signer_email' => $cert['email'], 'organization' => $cert['organization'],
            'issuer' => $cert['issuer'], 'serial' => $cert['serial'], 'fingerprint' => $cert['fingerprint'],
            'cert_valid_from' => $cert['valid_from'], 'cert_valid_to' => $cert['valid_to'],
        ];
        if (!$ok) {
            return $base + self::failed('The signature does not match the signed data: the file was changed after signing.');
        }

        $signedAt = self::attrTime($der) ?? $fieldTime;
        $hasTimestamp = str_contains($der, Der::encodeOid(self::OID_TIMESTAMP));
        $chain = Trust::chain($signerPem, $embedded);
        $notes = [];
        $when = $signedAt ?? time();
        $timeOk = Trust::validAt($chain['pems'], $when);
        $issuerPem = $chain['pems'][1] ?? null;
        $rev = Trust::revocation($signerPem, $issuerPem);

        $state = 'valid';
        if (!$timeOk) {
            $state = 'invalid';
            $notes[] = 'A certificate in the chain was not valid at the signing time.';
        }
        if ($rev['state'] === 'revoked') {
            $state = 'invalid';
            $notes[] = 'The signer\'s certificate was revoked' . (isset($rev['revoked_at']) ? ' on ' . gmdate('Y-m-d', $rev['revoked_at']) : '') . '.';
        } elseif ($rev['state'] !== 'good') {
            $notes[] = $rev['note'];
        }
        if ($state === 'valid' && !$chain['trusted']) {
            $state = 'untrusted';
            $notes[] = Trust::bundleInstalled()
                ? 'The certificate does not lead to the PNPKI certificates installed on this server.'
                : 'No PNPKI root certificate is installed on this server yet, so no signer can be confirmed.';
        }
        if (!$signedAt) {
            $notes[] = 'The signature carries no signing time; the time of this check was used.';
        }
        $notes[] = $hasTimestamp ? 'Includes a timestamp from a time-stamping authority (shown for information).' : 'No timestamp from a time-stamping authority; the signing time is the signer\'s own computer clock.';

        return $base + [
            'crypto_ok' => true, 'state' => $state, 'signed_at' => $signedAt, 'has_timestamp' => $hasTimestamp,
            'trusted' => $chain['trusted'], 'chain' => $chain['chain'], 'revocation' => $rev['state'], 'notes' => $notes,
        ];
    }

    private static function failed(string $why): array
    {
        return ['crypto_ok' => false, 'state' => 'invalid', 'signer' => null, 'fingerprint' => null, 'trusted' => false,
            'chain' => [], 'revocation' => 'not_checked', 'signed_at' => null, 'has_timestamp' => false, 'notes' => [$why]];
    }

    /** @return string[] PEM certificates carried inside the CMS structure */
    private static function embeddedCerts(string $der): array
    {
        $pem = "-----BEGIN PKCS7-----\n" . chunk_split(base64_encode($der), 64, "\n") . "-----END PKCS7-----\n";
        $certs = [];

        return @openssl_pkcs7_read($pem, $certs) ? array_values($certs) : [];
    }

    /** The signingTime signed attribute, if any. */
    private static function attrTime(string $der): ?int
    {
        $oid = Der::encodeOid(self::OID_SIGNING_TIME);
        $pos = strpos($der, $oid);
        if ($pos === false) {
            return null;
        }
        try {
            $set = Der::read($der, $pos + strlen($oid));
            $kids = $set['tag'] === 0x31 ? Der::children($der, $set) : [];

            return isset($kids[0]) ? Der::time($der, $kids[0]) : null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    /** The /M date of the signature dictionary, e.g. (D:20261207093000+08'00'). */
    private static function pdfDate(string $around): ?int
    {
        if (!preg_match("#/M\s*\(D:(\d{4})(\d{2})(\d{2})(\d{2})(\d{2})(\d{2})?(Z|[+-]\d{2}'?\d{2}'?)?#", $around, $m)) {
            return null;
        }
        $t = gmmktime((int) $m[4], (int) $m[5], (int) ($m[6] ?? 0), (int) $m[2], (int) $m[3], (int) $m[1]);
        if (!empty($m[7]) && $m[7] !== 'Z') {
            $sign = $m[7][0] === '-' ? -1 : 1;
            $digits = preg_replace('/\D/', '', $m[7]);
            $t -= $sign * ((int) substr($digits, 0, 2) * 3600 + (int) substr($digits, 2, 2) * 60);
        }

        return $t ?: null;
    }
}
