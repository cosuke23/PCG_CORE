<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Retirement and separation records (TOR V5 1.2 "Retirement and separation records",
 * owner request 2026-12-07). One row per separation of a person: type, effective date,
 * the order that authorizes it, and the unit they left. A record made by mistake is
 * reversed (reversed_at, reason), never edited or deleted.
 *
 * up():   creates personnel_separations where it does not exist.
 * down(): drops it only while it is empty (refuses otherwise).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('personnel_separations')) {
            return;
        }
        Schema::create('personnel_separations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('personnel_id')->constrained('personnel')->restrictOnDelete();
            $table->string('type', 30);                          // App\Support\Separations::TYPES
            $table->date('effective_date');
            $table->string('order_reference', 255);
            $table->unsignedBigInteger('org_unit_id')->nullable(); // unit left (keeps the record in that unit's scope)
            $table->text('remarks')->nullable();
            $table->unsignedBigInteger('recorded_by')->nullable();
            $table->dateTime('reversed_at')->nullable();
            $table->unsignedBigInteger('reversed_by')->nullable();
            $table->string('reverse_reason', 500)->nullable();
            $table->timestamps();
            $table->index(['personnel_id', 'reversed_at']);
            $table->index(['effective_date', 'type']);
            $table->index('org_unit_id');
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('personnel_separations') && DB::table('personnel_separations')->exists()) {
            throw new RuntimeException('personnel_separations contains records; not dropping it. Export or remove them deliberately first.');
        }
        Schema::dropIfExists('personnel_separations');
    }
};
