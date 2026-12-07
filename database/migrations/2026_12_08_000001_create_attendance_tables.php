<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * NUP attendance (TOR V5 1.6 "Attendance records and monitoring for the NUP ... integration
 * capability with existing attendance devices", owner request 2026-12-08, docs/NUP_ATTENDANCE.md).
 *
 * attendance_devices      registered time clocks (biometric terminals, kiosks) and their API client
 * attendance_enrollments  who is tracked (NUP), with the user number the time clock knows them by
 * attendance_punches      raw time-in/out punches; append-only: mistakes are voided with a reason,
 *                         never edited or deleted. punched_at is Asia/Manila wall-clock time, as
 *                         the time clock shows it (DATETIME, not TIMESTAMP).
 *
 * up():   creates the three tables where they do not exist.
 * down(): drops them only while they are empty (refuses otherwise).
 */
return new class extends Migration
{
    private const TABLES = ['attendance_punches', 'attendance_enrollments', 'attendance_devices'];

    public function up(): void
    {
        if (!Schema::hasTable('attendance_devices')) {
            Schema::create('attendance_devices', function (Blueprint $t) {
                $t->id();
                $t->string('code', 40)->unique();                 // what the device or file says it is, e.g. MEPCOM-HQ-1
                $t->string('name', 150);
                $t->string('location', 150)->nullable();
                $t->unsignedBigInteger('org_unit_id')->nullable()->index();
                $t->string('kind', 20)->default('biometric');     // biometric | kiosk | other
                $t->unsignedBigInteger('api_client_id')->nullable()->index(); // the only token allowed to push for it
                $t->boolean('is_active')->default(true);
                $t->dateTime('last_seen_at')->nullable();
                $t->unsignedBigInteger('created_by')->nullable();
                $t->timestamps();
            });
        }
        if (!Schema::hasTable('attendance_enrollments')) {
            Schema::create('attendance_enrollments', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('personnel_id')->unique();
                $t->string('device_user_id', 40)->nullable()->unique(); // user number on the time clocks
                $t->string('category', 20)->default('nup');
                $t->string('work_start', 5)->nullable();           // HH:MM; NULL = config('pcg.attendance')
                $t->string('work_end', 5)->nullable();
                $t->boolean('is_active')->default(true);
                $t->unsignedBigInteger('enrolled_by')->nullable();
                $t->dateTime('ended_at')->nullable();
                $t->unsignedBigInteger('ended_by')->nullable();
                $t->string('end_reason', 500)->nullable();
                $t->timestamps();
            });
        }
        if (!Schema::hasTable('attendance_punches')) {
            Schema::create('attendance_punches', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('personnel_id');
                $t->dateTime('punched_at');
                $t->string('direction', 5)->nullable();            // in | out | NULL (device did not say)
                $t->string('source', 10);                          // import | api | manual
                $t->unsignedBigInteger('device_id')->nullable()->index();
                $t->string('device_user_id', 40)->nullable();
                $t->char('fingerprint', 64)->unique();             // the same punch sent twice is kept once
                $t->string('note', 500)->nullable();               // reason for a manual punch
                $t->unsignedBigInteger('recorded_by')->nullable(); // admin id (import, manual)
                $t->dateTime('voided_at')->nullable();
                $t->unsignedBigInteger('voided_by')->nullable();
                $t->string('void_reason', 500)->nullable();
                $t->dateTime('created_at')->nullable();
                $t->index(['personnel_id', 'punched_at']);
                $t->index('punched_at');
            });
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $table) {
            if (Schema::hasTable($table) && DB::table($table)->exists()) {
                throw new RuntimeException("$table contains records; not dropping the attendance tables.");
            }
        }
        foreach (self::TABLES as $table) {
            Schema::dropIfExists($table);
        }
    }
};
