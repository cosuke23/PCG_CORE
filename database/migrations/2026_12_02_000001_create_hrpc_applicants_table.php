<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;

/**
 * HRPC applicants (functional units, 2026-12-02).
 *
 * Reason: migration 2026_12_01_000001 meant to create "applicants", but pcg_core
 * already has a legacy table of that name (id and timestamps, used by the face
 * verification check), so it was left as it was and HRPC had nowhere to keep
 * applicants. This adds a separate table and never touches the legacy one.
 *
 * up():   creates hrpc_applicants if missing (additive).
 * down(): drops it only if this migration created it (state file).
 */
return new class extends Migration
{
    private function stateFile(): string
    {
        return storage_path('app/migration-state/2026_12_02_000001_create_hrpc_applicants_table.json');
    }

    public function up(): void
    {
        if (Schema::hasTable('hrpc_applicants')) {
            return;
        }
        Schema::create('hrpc_applicants', function (Blueprint $t) {
            $t->id();
            $t->string('last_name', 100);
            $t->string('first_name', 100);
            $t->string('middle_name', 100)->nullable();
            $t->string('suffix', 20)->nullable();
            $t->date('birth_date')->nullable();
            $t->string('email', 190)->nullable()->index();
            $t->string('contact_number', 50)->nullable();
            $t->string('match_key', 250)->index();                       // normalized name + birth date, no duplicate people
            $t->unsignedBigInteger('personnel_id')->nullable()->index(); // linked only after a recorded appointment
            $t->dateTime('linked_at')->nullable();
            $t->unsignedBigInteger('linked_case_id')->nullable();
            $t->timestamps();
        });
        File::ensureDirectoryExists(dirname($this->stateFile()));
        File::put($this->stateFile(), json_encode(['created' => ['hrpc_applicants']]));
    }

    public function down(): void
    {
        if (!File::exists($this->stateFile())) {
            return;
        }
        Schema::dropIfExists('hrpc_applicants');
        File::delete($this->stateFile());
    }
};
