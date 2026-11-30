<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;

/**
 * Emailed new password for members (owner request 2026-11-30): HR sends a member
 * a random password from the registration card, and the member must choose their
 * own at the next sign-in.
 *
 * up():   adds must_change_password (boolean, default false) to users where the
 *         column does not exist. Existing members keep false, so nobody already
 *         signed in is affected.
 * down(): removes the column only from the tables this migration changed (state file).
 */
return new class extends Migration
{
    private const TABLES = ['users'];

    private function stateFile(): string
    {
        return storage_path('app/migration-state/2026_11_30_000001_add_must_change_password_to_users.json');
    }

    public function up(): void
    {
        $added = [];
        foreach (self::TABLES as $table) {
            if (!Schema::hasTable($table) || Schema::hasColumn($table, 'must_change_password')) {
                continue;
            }
            Schema::table($table, function (Blueprint $t) {
                $t->boolean('must_change_password')->default(false);
            });
            $added[] = $table;
        }
        if ($added) {
            File::ensureDirectoryExists(dirname($this->stateFile()));
            File::put($this->stateFile(), json_encode(['added' => $added]));
        }
    }

    public function down(): void
    {
        if (!File::exists($this->stateFile())) {
            return;
        }
        $state = json_decode(File::get($this->stateFile()), true) ?: [];
        foreach ($state['added'] ?? [] as $table) {
            if (Schema::hasTable($table) && Schema::hasColumn($table, 'must_change_password')) {
                Schema::table($table, function (Blueprint $t) {
                    $t->dropColumn('must_change_password');
                });
            }
        }
        File::delete($this->stateFile());
    }
};
