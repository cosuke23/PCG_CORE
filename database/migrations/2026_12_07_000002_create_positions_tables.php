<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Positions and vacancies (TOR V5 1.3 "Position occupancy and vacancy monitoring" and 1.7
 * "Manpower complement and vacancies", owner request 2026-12-07).
 *
 * positions:        one row per authorized billet of a unit (title, rank, source reference),
 *                   entered by HR from the approved table of organization; never invented.
 *                   Billets are deactivated, never deleted.
 * position_holders: who held a billet and when (end_date NULL = holds it now). Rows are closed,
 *                   never edited or deleted, like personnel_assignments.
 *
 * up():   creates both tables where they do not exist.
 * down(): drops them only while they are empty (refuses otherwise).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('positions')) {
            Schema::create('positions', function (Blueprint $table) {
                $table->id();
                $table->foreignId('org_unit_id')->constrained('org_units')->restrictOnDelete();
                $table->string('title', 150);
                $table->string('classification', 20)->nullable();   // officer | non_officer | NULL = either
                $table->foreignId('rank_id')->nullable()->constrained('ranks')->restrictOnDelete();
                $table->string('source_reference', 255)->nullable(); // table of organization / order that authorizes it
                $table->boolean('is_active')->default(true);
                $table->text('remarks')->nullable();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();
                $table->index(['org_unit_id', 'is_active']);
            });
        }

        if (!Schema::hasTable('position_holders')) {
            Schema::create('position_holders', function (Blueprint $table) {
                $table->id();
                $table->foreignId('position_id')->constrained('positions')->restrictOnDelete();
                $table->foreignId('personnel_id')->constrained('personnel')->restrictOnDelete();
                $table->date('start_date');
                $table->date('end_date')->nullable();               // NULL = holds it now
                $table->string('order_reference', 255)->nullable();
                $table->string('end_reason', 255)->nullable();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->unsignedBigInteger('ended_by')->nullable();
                $table->timestamps();
                $table->index(['position_id', 'end_date']);
                $table->index(['personnel_id', 'end_date']);
            });
        }
    }

    public function down(): void
    {
        foreach (['position_holders', 'positions'] as $t) {
            if (Schema::hasTable($t) && DB::table($t)->exists()) {
                throw new RuntimeException("{$t} contains records; not dropping it. Export or remove them deliberately first.");
            }
        }
        Schema::dropIfExists('position_holders');
        Schema::dropIfExists('positions');
    }
};
