<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * Retention archiving (TOR IV retention and archiving, docs/PRIVACY_RECORD.md, owner request 2026-12-07).
 * Records past their retention period (config('pcg.privacy.retention')) are copied into encrypted archive
 * files (the "archives" upload area, AES-256-GCM like every upload) with a plain manifest that holds no
 * personal data. Copying never changes the database. Removing the archived rows is a separate, explicit
 * step that needs a verified archive and the owner's approval reference; it deletes only the ids that are
 * in the archive and still past the period. Personnel records, 201 files and approved leave are never
 * archived here.
 */
class Archiver
{
    public const PART_ROWS = 10000;

    /** @return array<string, array{label:string, table:string, days_key:string}> */
    public static function categories(): array
    {
        return [
            'contact_messages' => ['label' => 'Contact form messages', 'table' => 'contact_messages', 'days_key' => 'contact_message_days'],
            'leave_declined' => ['label' => 'Declined or cancelled leave requests', 'table' => 'leave_requests', 'days_key' => 'leave_days'],
            'audit_logs' => ['label' => 'Admin console activity records (admin_audit_logs)', 'table' => 'admin_audit_logs', 'days_key' => 'audit_days'],
        ];
    }

    public static function root(): string
    {
        return rtrim((string) config('pcg.archive.root'), '/\\');
    }

    public static function days(string $category): int
    {
        return (int) config('pcg.privacy.retention.' . self::categories()[$category]['days_key']);
    }

    public static function cutoff(string $category): \Illuminate\Support\Carbon
    {
        return now()->subDays(self::days($category));
    }

    /** The rows past their period, or null when the table is missing. */
    public static function expired(string $category)
    {
        $c = self::categories()[$category] ?? throw new RuntimeException('Unknown category ' . $category);
        if (!Schema::hasTable($c['table'])) {
            return null;
        }
        $q = DB::table($c['table']);

        return match ($category) {
            'leave_declined' => $q->whereRaw('LOWER(status) IN (?, ?)', ['declined', 'cancelled'])->where('updated_at', '<', self::cutoff($category)),
            default => $q->where('created_at', '<', self::cutoff($category)),
        };
    }

    /** @return list<array{category:string, label:string, days:int, cutoff:string, count:?int}> */
    public static function summary(): array
    {
        $out = [];
        foreach (self::categories() as $key => $c) {
            $q = self::expired($key);
            $out[] = ['category' => $key, 'label' => $c['label'], 'days' => self::days($key), 'cutoff' => self::cutoff($key)->toDateString(), 'count' => $q?->count()];
        }

        return $out;
    }

    /**
     * Copy the expired rows of one category into encrypted part files and write the manifest.
     *
     * @return array<string, mixed>|null the manifest, or null when nothing is past the period
     */
    public static function archive(string $category, ?string $actor = null): ?array
    {
        $q = self::expired($category);
        if (!$q || !(clone $q)->exists()) {
            return null;
        }
        $stamp = now()->format('Ymd-His');
        $name = $category . '-' . $stamp;
        $dir = self::root() . '/' . $name;
        if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
            throw new RuntimeException('Cannot create the archive folder.');
        }
        $parts = [];
        $total = 0;
        $minId = null;
        $maxId = null;
        $buffer = [];
        $flush = function () use (&$buffer, &$parts, $dir, $name) {
            if (!$buffer) {
                return;
            }
            $file = 'part-' . str_pad((string) (count($parts) + 1), 4, '0', STR_PAD_LEFT) . '.jsonl';
            $bytes = implode("\n", $buffer) . "\n";
            SecureFiles::storeBytes($bytes, $dir . '/' . $file, 'archives/' . $name . '/' . $file);
            $parts[] = ['file' => $file, 'rows' => count($buffer), 'sha256' => hash('sha256', $bytes)];
            $buffer = [];
        };
        (clone $q)->orderBy('id')->chunkById(1000, function ($rows) use (&$buffer, &$total, &$minId, &$maxId, $flush) {
            foreach ($rows as $r) {
                $buffer[] = json_encode($r, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                $total++;
                $minId ??= (int) $r->id;
                $maxId = (int) $r->id;
                if (count($buffer) >= self::PART_ROWS) {
                    $flush();
                }
            }
        });
        $flush();
        $manifest = [
            'archive' => $name, 'category' => $category, 'table' => self::categories()[$category]['table'],
            'retention_days' => self::days($category), 'cutoff' => self::cutoff($category)->toIso8601String(),
            'created_at' => now()->toIso8601String(), 'rows' => $total, 'min_id' => $minId, 'max_id' => $maxId,
            'parts' => $parts, 'removed_at' => null, 'removal_approval' => null,
        ];
        file_put_contents($dir . '/manifest.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)); // no personal data
        Log::channel('audit')->info('data.archived', ['archive' => $name, 'category' => $category, 'rows' => $total, 'actor' => $actor ?? 'system']);

        return $manifest;
    }

    /** @return list<array<string, mixed>> manifests, newest first */
    public static function list(): array
    {
        $out = [];
        foreach (glob(self::root() . '/*/manifest.json') ?: [] as $f) {
            $m = json_decode((string) file_get_contents($f), true);
            if (is_array($m)) {
                $out[] = $m;
            }
        }
        usort($out, fn ($a, $b) => strcmp($b['created_at'] ?? '', $a['created_at'] ?? ''));

        return $out;
    }

    public static function manifest(string $name): array
    {
        if (!preg_match('/^[a-z_]+-\d{8}-\d{6}$/', $name)) {
            throw new RuntimeException('Not an archive name.');
        }
        $f = self::root() . '/' . $name . '/manifest.json';
        $m = is_file($f) ? json_decode((string) file_get_contents($f), true) : null;
        if (!is_array($m)) {
            throw new RuntimeException('Archive ' . $name . ' not found.');
        }

        return $m;
    }

    /**
     * Decrypt every part, check its checksum and row count. Returns the archived ids.
     *
     * @return list<int>
     */
    public static function verify(string $name): array
    {
        $m = self::manifest($name);
        $ids = [];
        foreach ($m['parts'] as $p) {
            $bytes = SecureFiles::contents(self::root() . '/' . $name . '/' . $p['file'], 'archives/' . $name . '/' . $p['file']);
            if (!hash_equals($p['sha256'], hash('sha256', $bytes))) {
                throw new RuntimeException('Part ' . $p['file'] . ' does not match its checksum.');
            }
            $lines = array_values(array_filter(explode("\n", $bytes), fn ($l) => $l !== ''));
            if (count($lines) !== (int) $p['rows']) {
                throw new RuntimeException('Part ' . $p['file'] . ' has ' . count($lines) . ' rows, the manifest says ' . $p['rows'] . '.');
            }
            foreach ($lines as $l) {
                $ids[] = (int) (json_decode($l, true)['id'] ?? 0);
            }
        }
        if (count($ids) !== (int) $m['rows']) {
            throw new RuntimeException('The archive holds ' . count($ids) . ' rows, the manifest says ' . $m['rows'] . '.');
        }

        return $ids;
    }

    /**
     * Remove the archived rows from the database after verifying the archive. Only ids in the archive that
     * are still past their period are deleted. $approval is the owner's approval reference (required).
     *
     * @return int rows removed
     */
    public static function remove(string $name, string $approval, ?string $actor = null): int
    {
        if (trim($approval) === '') {
            throw new RuntimeException('Removing archived records needs the owner\'s approval reference.');
        }
        $m = self::manifest($name);
        if (!empty($m['removed_at'])) {
            throw new RuntimeException('The rows of this archive were already removed on ' . $m['removed_at'] . '.');
        }
        $ids = self::verify($name);
        $removed = 0;
        foreach (array_chunk($ids, 1000) as $chunk) {
            $q = self::expired($m['category']);
            if (!$q) {
                break;
            }
            $removed += $q->whereIn('id', $chunk)->delete();
        }
        $m['removed_at'] = now()->toIso8601String();
        $m['removal_approval'] = mb_substr(trim($approval), 0, 200);
        $m['rows_removed'] = $removed;
        file_put_contents(self::root() . '/' . $name . '/manifest.json', json_encode($m, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        Log::channel('audit')->info('data.archive_removed', ['archive' => $name, 'category' => $m['category'], 'rows' => $removed, 'approval' => $m['removal_approval'], 'actor' => $actor ?? 'system']);

        return $removed;
    }
}
