<?php

namespace App\Console\Commands;

use App\Support\Archiver;
use Illuminate\Console\Command;
use Throwable;

/**
 * Retention archiving (docs/PRIVACY_RECORD.md "Retention and archiving"):
 *   pcg:archive                         what is past its period (read-only)
 *   pcg:archive copy CATEGORY --apply   encrypted copy of those rows; the database is not changed
 *   pcg:archive list | verify NAME      archives made so far; decrypt and check one
 *   pcg:archive remove NAME --approval="..." --apply   delete the archived rows (back up first; owner's approval)
 */
class ArchiveCommand extends Command
{
    protected $signature = 'pcg:archive {action=status : status|copy|list|verify|remove} {target? : category (copy) or archive name (verify, remove)} {--approval= : owner approval reference (remove)} {--apply : do it (copy, remove); without it nothing changes}';

    protected $description = 'Archive records past their retention period into encrypted files; removal is separate and needs approval';

    public function handle(): int
    {
        try {
            return match ($this->argument('action')) {
                'status' => $this->status(),
                'copy' => $this->copy(),
                'list' => $this->listArchives(),
                'verify' => $this->verify(),
                'remove' => $this->remove(),
                default => $this->fail('Unknown action. Use status, copy, list, verify or remove.'),
            };
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
    }

    private function status(): int
    {
        $this->table(['Category', 'Records', 'Kept for', 'Past the period (before)', 'Count'],
            array_map(fn ($r) => [$r['category'], $r['label'], $r['days'] . ' days', $r['cutoff'], $r['count'] ?? 'n/a'], Archiver::summary()));
        $this->line('Read-only. Copy one category with: php artisan pcg:archive copy CATEGORY --apply');

        return self::SUCCESS;
    }

    private function copy(): int
    {
        $cat = (string) $this->argument('target');
        if (!isset(Archiver::categories()[$cat])) {
            $this->error('Name a category: ' . implode(', ', array_keys(Archiver::categories())));

            return self::FAILURE;
        }
        $q = Archiver::expired($cat);
        $n = $q ? $q->count() : 0;
        if (!$this->option('apply')) {
            $this->line('Dry run: ' . $n . ' record(s) of "' . $cat . '" would be copied to an encrypted archive. Nothing changed. Add --apply.');

            return self::SUCCESS;
        }
        $m = Archiver::archive($cat, 'console');
        if (!$m) {
            $this->line('Nothing is past the period for "' . $cat . '".');

            return self::SUCCESS;
        }
        Archiver::verify($m['archive']);
        $this->info('Archived ' . $m['rows'] . ' record(s) into ' . $m['archive'] . ' (' . count($m['parts']) . ' encrypted part(s)), verified. The database was not changed.');
        $this->line('To remove them from the database after a backup and with the owner\'s approval:');
        $this->line('php artisan pcg:archive remove ' . $m['archive'] . ' --approval="REFERENCE" --apply');

        return self::SUCCESS;
    }

    private function listArchives(): int
    {
        $rows = array_map(fn ($m) => [$m['archive'], $m['category'], $m['rows'], substr((string) $m['created_at'], 0, 10), $m['removed_at'] ? 'removed ' . substr($m['removed_at'], 0, 10) . ' (' . ($m['rows_removed'] ?? '?') . ')' : 'kept in the database'], Archiver::list());
        $this->table(['Archive', 'Category', 'Rows', 'Made', 'Database rows'], $rows);

        return self::SUCCESS;
    }

    private function verify(): int
    {
        $name = (string) $this->argument('target');
        $ids = Archiver::verify($name);
        $this->info('Archive ' . $name . ' is complete: ' . count($ids) . ' row(s), every part decrypts and matches its checksum.');

        return self::SUCCESS;
    }

    private function remove(): int
    {
        $name = (string) $this->argument('target');
        $m = Archiver::manifest($name);
        $approval = (string) $this->option('approval');
        if (!$this->option('apply')) {
            $ids = Archiver::verify($name);
            $this->line('Dry run: up to ' . count($ids) . ' row(s) of ' . $m['table'] . ' archived in ' . $name . ' would be deleted (only those still past the period). Nothing changed.');
            $this->line('Back up first, then add --approval="REFERENCE" --apply.');

            return self::SUCCESS;
        }
        if (trim($approval) === '') {
            $this->error('Removing records needs the owner\'s approval reference: --approval="..."');

            return self::FAILURE;
        }
        $n = Archiver::remove($name, $approval, 'console');
        $this->info('Removed ' . $n . ' row(s) of ' . $m['table'] . '. They stay in the encrypted archive ' . $name . '.');

        return self::SUCCESS;
    }
}
