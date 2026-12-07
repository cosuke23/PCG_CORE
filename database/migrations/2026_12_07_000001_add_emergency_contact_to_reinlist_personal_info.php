<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;

/**
 * Emergency contact in the SOI (TOR V5 1.1 "Contact information and emergency contacts",
 * owner request 2026-12-07): the person to notify, their relationship, number and address,
 * entered by the member in SOI step 2.
 *
 * up():   adds four nullable columns to reinlist_personal_info, each only where it does not
 *         exist. Existing rows keep NULL; nothing else changes.
 * down(): removes only the columns this migration added (state file).
 */
return new class extends Migration
{
    private const COLUMNS = [
        'emergency_contact_name' => 150,
        'emergency_contact_relationship' => 50,
        'emergency_contact_number' => 50,
        'emergency_contact_address' => 255,
    ];

    private function stateFile(): string
    {
        return storage_path('app/migration-state/2026_12_07_000001_add_emergency_contact_to_reinlist_personal_info.json');
    }

    public function up(): void
    {
        if (!Schema::hasTable('reinlist_personal_info')) {
            return;
        }
        $added = [];
        foreach (self::COLUMNS as $name => $length) {
            if (Schema::hasColumn('reinlist_personal_info', $name)) {
                continue;
            }
            Schema::table('reinlist_personal_info', function (Blueprint $t) use ($name, $length) {
                $t->string($name, $length)->nullable();
            });
            $added[] = $name;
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
        foreach ($state['added'] ?? [] as $name) {
            if (Schema::hasTable('reinlist_personal_info') && Schema::hasColumn('reinlist_personal_info', $name)) {
                Schema::table('reinlist_personal_info', function (Blueprint $t) use ($name) {
                    $t->dropColumn($name);
                });
            }
        }
        File::delete($this->stateFile());
    }
};
