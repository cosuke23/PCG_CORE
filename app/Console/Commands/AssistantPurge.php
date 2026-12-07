<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Retention of HR assistant conversations (TOR V5 1.10, docs/AI_ANALYTICS_AND_ASSISTANT.md):
 * deletes assistant_messages older than config('pcg.ai.assistant.retention_days'). Dry run by
 * default. Messages with an open report are kept until it is reviewed. Questions sent to HR
 * (assistant_escalations) keep their own copy of the question and are not touched. Not scheduled:
 * the Data Protection Officer runs it (or schedules it) once the retention period is confirmed.
 */
class AssistantPurge extends Command
{
    protected $signature = 'pcg:assistant-purge {--apply : Delete (without it nothing changes)}';

    protected $description = 'Delete HR assistant conversations older than the retention period (dry run by default)';

    public function handle(): int
    {
        if (!Schema::hasTable('assistant_messages')) {
            $this->error('assistant_messages does not exist: run php artisan migrate first.');

            return self::FAILURE;
        }
        $days = (int) config('pcg.ai.assistant.retention_days', 180);
        if ($days < 1) {
            $this->error('PCG_ASSISTANT_RETENTION_DAYS must be 1 or more.');

            return self::FAILURE;
        }
        $cutoff = now()->subDays($days);
        $held = Schema::hasTable('ai_feedback')
            ? DB::table('ai_feedback')->where('source', 'assistant')->where('status', 'open')->pluck('reference')->map(fn ($r) => (int) $r)->all()
            : [];
        $q = DB::table('assistant_messages')->where('created_at', '<', $cutoff)->when($held, fn ($q) => $q->whereNotIn('id', $held));
        $n = (clone $q)->count();
        $this->line("Retention {$days} days: {$n} conversation entries older than " . $cutoff->format('Y-m-d H:i') . ' (' . count($held) . ' kept for open reports).');
        if (!$this->option('apply')) {
            $this->info('Dry run: nothing deleted. Add --apply to delete them.');

            return self::SUCCESS;
        }
        $deleted = 0;
        do {
            $ids = (clone $q)->orderBy('id')->limit(500)->pluck('id')->all();
            if ($ids) {
                $deleted += DB::table('assistant_messages')->whereIn('id', $ids)->delete();
            }
        } while ($ids);
        Log::channel('audit')->info('assistant.purged', ['deleted' => $deleted, 'retention_days' => $days]);
        $this->info("Deleted {$deleted}.");

        return self::SUCCESS;
    }
}
