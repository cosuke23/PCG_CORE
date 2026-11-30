<?php

namespace App\Console\Commands;

use App\Support\RankSync;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Bring the rank on members' accounts and SOIs in line with the personnel master,
 * for promotions recorded before the promotion page copied it (2026-11-30).
 * Dry run by default; --apply changes the rows and writes the audit log.
 */
class RankSyncCommand extends Command
{
    protected $signature = 'pcg:rank-sync {--apply : Copy the personnel master rank (without it nothing is changed)}';

    protected $description = 'Copy each person\'s current rank from the personnel master to their account and SOI (dry run by default)';

    public function handle(): int
    {
        $rows = RankSync::differences();
        if ($rows->isEmpty()) {
            $this->info('Every account and SOI already shows the personnel master rank.');
            return self::SUCCESS;
        }
        $this->table(['Serial', 'Name', 'Personnel master', 'Account', 'SOI'],
            $rows->map(fn ($r) => [$r->serial_number, $r->name, $r->master, $r->account ?? '-', $r->soi ?? '-'])->all());

        if (!$this->option('apply')) {
            $this->line("Dry run: nothing was changed. Run again with --apply to copy the personnel master rank to these {$rows->count()} people.");
            return self::SUCCESS;
        }
        foreach ($rows as $r) {
            $changed = RankSync::apply($r->serial_number, $r->master);
            Log::channel('audit')->info('pcg:rank-sync applied', ['serial_number' => $r->serial_number, 'rank' => $r->master, 'rows' => $changed]);
        }
        $this->info("Copied the personnel master rank for {$rows->count()} people.");
        return self::SUCCESS;
    }
}
