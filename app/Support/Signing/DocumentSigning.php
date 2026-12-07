<?php

namespace App\Support\Signing;

use App\Support\SecureFiles;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The signing workflow (TOR V5 1.12, docs/DIGITAL_SIGNATURES.md).
 *
 * HR uploads a PDF and lists its signatories in order. Each signatory signs the current version on
 * their own computer with their PNPKI certificate (Adobe Acrobat, Foxit, DICT's PhilSign), which
 * appends the signature to the file. HR uploads the signed file and the server accepts it only when:
 *  - it starts with the exact bytes of the current version (nothing earlier changed),
 *  - it adds exactly one signature and that signature covers the whole new file,
 *  - the signature is cryptographically valid and made with the certificate registered for that step,
 *  - the certificate leads to the PNPKI trust bundle (when require_trusted), was valid at signing
 *    time and is not revoked.
 * The server never holds anyone's private key and never signs.
 */
class DocumentSigning
{
    public static function ready(): bool
    {
        return Schema::hasTable('signing_documents') && Schema::hasTable('signing_steps')
            && Schema::hasTable('signing_versions') && Schema::hasTable('signing_certificates');
    }

    // ------------------------------------------------------------------ certificates

    /** @return int the new certificate id */
    public static function registerCertificate(string $bytes, string $name, ?string $title, ?int $personnelId, ?int $adminId): int
    {
        if (str_contains($bytes, 'PRIVATE KEY') || self::looksLikePkcs12($bytes)) {
            throw new SigningRefused('That file holds a private key. Never give the HRMIS a private key or .p12 file: export only the public certificate (.cer).');
        }
        $pem = Trust::toPem($bytes);
        if (!$pem) {
            throw new SigningRefused('That file is not an X.509 certificate (.cer, .crt or .pem).');
        }
        $d = Trust::describe($pem);
        if (!Trust::canSign($d)) {
            throw new SigningRefused('That certificate cannot sign documents (it is a CA certificate or lacks the digital signature key usage).');
        }
        if ($d['valid_to'] && $d['valid_to'] < time()) {
            throw new SigningRefused('That certificate expired on ' . gmdate('Y-m-d', $d['valid_to']) . '. PNPKI certificates are not renewed: the signatory applies for a new one.');
        }
        if (DB::table('signing_certificates')->where('fingerprint_sha256', $d['fingerprint'])->exists()) {
            throw new SigningRefused('That certificate is already registered.');
        }
        $chain = Trust::chain($pem);
        if (!$chain['trusted'] && config('pcg.signing.require_trusted', true)) {
            throw new SigningRefused(Trust::bundleInstalled()
                ? 'That certificate does not lead to the PNPKI certificates installed on this server. Register certificates issued by DICT\'s PNPKI only.'
                : 'No PNPKI root certificate is installed on this server yet (see docs/DIGITAL_SIGNATURES.md), so no certificate can be confirmed.');
        }

        return (int) DB::table('signing_certificates')->insertGetId([
            'name' => $name, 'position_title' => $title, 'personnel_id' => $personnelId,
            'certificate_pem' => $pem, 'fingerprint_sha256' => $d['fingerprint'],
            'subject' => mb_substr($d['subject_line'], 0, 500), 'issuer' => mb_substr($d['issuer'], 0, 255), 'serial' => $d['serial'],
            'valid_from' => $d['valid_from'] ? gmdate('Y-m-d H:i:s', $d['valid_from']) : null,
            'valid_to' => $d['valid_to'] ? gmdate('Y-m-d H:i:s', $d['valid_to']) : null,
            'chain_trusted' => $chain['trusted'], 'is_active' => true, 'registered_by' => $adminId,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private static function looksLikePkcs12(string $b): bool
    {
        // PFX: SEQUENCE { INTEGER 3, SEQUENCE { OID pkcs7-data ... } }
        return str_starts_with($b, "\x30") && str_contains(substr($b, 0, 40), "\x02\x01\x03\x30");
    }

    // ------------------------------------------------------------------ documents

    /**
     * @param  array<int, array{certificate_id:int, role_label:?string}>  $steps
     * @return int the new document id
     */
    public static function create(string $title, ?string $reference, ?int $unitId, string $pdf, array $steps, ?int $adminId): int
    {
        if (!str_starts_with($pdf, '%PDF-') || !str_contains(substr($pdf, -1024), '%%EOF')) {
            throw new SigningRefused('That file is not a complete PDF.');
        }
        if ($steps === []) {
            throw new SigningRefused('Choose at least one signatory.');
        }
        $ids = array_map(fn ($s) => (int) $s['certificate_id'], $steps);
        if (count(array_unique($ids)) !== count($ids)) {
            throw new SigningRefused('Each signatory can appear only once.');
        }
        $active = DB::table('signing_certificates')->whereIn('id', $ids)->where('is_active', true)->count();
        if ($active !== count($ids)) {
            throw new SigningRefused('A chosen signatory certificate is not active.');
        }

        return DB::transaction(function () use ($title, $reference, $unitId, $pdf, $steps, $adminId) {
            $id = (int) DB::table('signing_documents')->insertGetId([
                'code' => self::newCode(), 'title' => $title, 'reference' => $reference, 'org_unit_id' => $unitId,
                'original_sha256' => hash('sha256', $pdf), 'current_version' => 1, 'status' => 'in_progress',
                'created_by' => $adminId, 'created_at' => now(), 'updated_at' => now(),
            ]);
            foreach (array_values($steps) as $i => $s) {
                DB::table('signing_steps')->insert([
                    'document_id' => $id, 'position' => $i + 1, 'certificate_id' => (int) $s['certificate_id'],
                    'role_label' => $s['role_label'] ?: null, 'status' => 'waiting', 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
            self::storeVersion($id, 1, $pdf, null, $adminId);

            return $id;
        });
    }

    /**
     * Accepts the file signed by the next signatory.
     *
     * @return array the verifier's result for the new signature
     */
    public static function addSigned(object $doc, string $signed, ?int $adminId): array
    {
        if ($doc->status !== 'in_progress') {
            throw new SigningRefused('This document is not waiting for signatures.');
        }
        $step = DB::table('signing_steps')->where('document_id', $doc->id)->where('status', 'waiting')->orderBy('position')->first();
        if (!$step) {
            throw new SigningRefused('Every signatory has already signed.');
        }
        $cert = DB::table('signing_certificates')->find($step->certificate_id);
        if (!$cert || !$cert->is_active) {
            throw new SigningRefused('The certificate registered for the next signatory was deactivated. Cancel the document and start it again with the new certificate.');
        }
        $previous = self::currentBytes($doc);
        if (strlen($signed) <= strlen($previous) || !str_starts_with($signed, $previous)) {
            throw new SigningRefused('This file is not the current version with a signature added: the earlier content was changed or the file was saved again. Ask the signatory to sign the exact file downloaded from the HRMIS and change nothing else (no "Save as", no page edits).');
        }
        $before = count(SignatureVerifier::pdf($previous));
        $sigs = SignatureVerifier::pdf($signed);
        if (count($sigs) !== $before + 1) {
            throw new SigningRefused(count($sigs) <= $before ? 'No new signature was found in the file.' : 'The file has more than one new signature. Each signatory signs in turn.');
        }
        $sig = end($sigs);
        if (!$sig['covers_whole_file']) {
            throw new SigningRefused('Something was added to the file after the new signature. Upload the file exactly as it was right after signing.');
        }
        if (!$sig['crypto_ok']) {
            throw new SigningRefused('The new signature is not valid: ' . implode(' ', $sig['notes']));
        }
        if (!hash_equals(self::normFp($cert->fingerprint_sha256), self::normFp((string) $sig['fingerprint']))) {
            throw new SigningRefused('The file was signed with a different certificate (' . $sig['signer'] . ') from the one registered for ' . $cert->name . '.');
        }
        if ($sig['state'] === 'invalid' || ($sig['state'] === 'untrusted' && config('pcg.signing.require_trusted', true))) {
            throw new SigningRefused('The signature cannot be accepted: ' . implode(' ', $sig['notes']));
        }

        DB::transaction(function () use ($doc, $step, $signed, $sig, $adminId) {
            $no = (int) $doc->current_version + 1;
            $versionId = self::storeVersion($doc->id, $no, $signed, $step->id, $adminId);
            DB::table('signing_steps')->where('id', $step->id)->update([
                'status' => 'signed', 'signed_version_id' => $versionId,
                'signed_at' => $sig['signed_at'] ? gmdate('Y-m-d H:i:s', $sig['signed_at']) : now(),
                'signature_summary' => json_encode(self::summaryFor($sig)), 'updated_at' => now(),
            ]);
            $left = DB::table('signing_steps')->where('document_id', $doc->id)->where('status', 'waiting')->exists();
            DB::table('signing_documents')->where('id', $doc->id)->update([
                'current_version' => $no, 'status' => $left ? 'in_progress' : 'completed',
                'completed_at' => $left ? null : now(), 'updated_at' => now(),
            ]);
        });

        return $sig;
    }

    public static function cancel(object $doc, string $reason, ?int $adminId): void
    {
        if ($doc->status !== 'in_progress') {
            throw new SigningRefused('Only a document still going round its signatories can be cancelled.');
        }
        DB::table('signing_documents')->where('id', $doc->id)->update([
            'status' => 'cancelled', 'cancelled_at' => now(), 'cancelled_by' => $adminId, 'cancel_reason' => $reason, 'updated_at' => now(),
        ]);
    }

    public static function deactivateCertificate(object $cert, string $reason, ?int $adminId): void
    {
        DB::table('signing_certificates')->where('id', $cert->id)->update([
            'is_active' => false, 'deactivated_at' => now(), 'deactivated_by' => $adminId, 'deactivation_reason' => $reason, 'updated_at' => now(),
        ]);
    }

    // ------------------------------------------------------------------ files

    public static function version(object $doc, ?int $no = null): ?object
    {
        return DB::table('signing_versions')->where('document_id', $doc->id)->where('version_no', $no ?? $doc->current_version)->first();
    }

    public static function fullPath(object $version): string
    {
        return rtrim((string) config('pcg.signing.root'), '/\\') . '/' . substr($version->file_path, strlen('signed-documents/'));
    }

    public static function currentBytes(object $doc): string
    {
        $v = self::version($doc);
        $bytes = SecureFiles::contents(self::fullPath($v), $v->file_path);
        if (hash('sha256', $bytes) !== $v->sha256) {
            throw new \RuntimeException('Stored signing version does not match its recorded hash');
        }

        return $bytes;
    }

    public static function downloadName(object $doc, int $no): string
    {
        $base = preg_replace('/[^A-Za-z0-9 ._-]+/', '', (string) ($doc->reference ?: $doc->title)) ?: 'document';

        return trim(mb_substr($base, 0, 80)) . ' (v' . $no . ').pdf';
    }

    private static function storeVersion(int $docId, int $no, string $bytes, ?int $stepId, ?int $adminId): int
    {
        $rel = $docId . '/v' . $no . '-' . bin2hex(random_bytes(6)) . '.pdf';
        $full = rtrim((string) config('pcg.signing.root'), '/\\') . '/' . $rel;
        if (!is_dir(dirname($full))) {
            mkdir(dirname($full), 0755, true);
        }
        SecureFiles::storeBytes($bytes, $full, 'signed-documents/' . $rel);

        return (int) DB::table('signing_versions')->insertGetId([
            'document_id' => $docId, 'version_no' => $no, 'file_path' => 'signed-documents/' . $rel,
            'sha256' => hash('sha256', $bytes), 'size' => strlen($bytes), 'step_id' => $stepId, 'uploaded_by' => $adminId,
            'created_at' => now(),
        ]);
    }

    // ------------------------------------------------------------------ helpers

    /** What is kept of a signature check: no file content, no certificate body. */
    public static function summaryFor(array $sig): array
    {
        return array_intersect_key($sig, array_flip(['state', 'signer', 'issuer', 'serial', 'fingerprint', 'trusted', 'chain', 'revocation', 'signed_at', 'has_timestamp', 'notes']));
    }

    public static function normFp(string $fp): string
    {
        return strtolower(str_replace(':', '', $fp));
    }

    private static function newCode(): string
    {
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        do {
            $raw = '';
            for ($i = 0; $i < 12; $i++) {
                $raw .= $alphabet[random_int(0, strlen($alphabet) - 1)];
            }
            $code = implode('-', str_split($raw, 4));
        } while (DB::table('signing_documents')->where('code', $code)->exists());

        return $code;
    }
}
