<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Support ticketing for the SLA and HRMIS user training records (TOR V5 deliverables,
 * owner request 2026-12-10, docs/SUPPORT_AND_TRAINING.md).
 *
 * support_tickets              problems and requests from members, unit checkers and admins, with SLA due times
 * support_ticket_events        everything that happened to a ticket (replies, internal notes, status changes); append-only
 * system_trainings             HRMIS training sessions (the training program)
 * system_training_attendance   who attended each session
 *
 * up():   creates the tables where they do not exist.
 * down(): drops them only while they are empty (refuses otherwise).
 */
return new class extends Migration
{
    private const TABLES = ['system_training_attendance', 'system_trainings', 'support_ticket_events', 'support_tickets'];

    public function up(): void
    {
        if (!Schema::hasTable('support_tickets')) {
            Schema::create('support_tickets', function (Blueprint $t) {
                $t->id();
                $t->string('reference', 20)->nullable()->unique();    // HD-2026-00001
                $t->string('requester_type', 10);                     // member | unit | admin
                $t->unsignedBigInteger('requester_id')->nullable();   // users.id | unit_users.id | admin_users.id
                $t->string('requester_name', 150);
                $t->string('category', 20);                           // App\Support\SupportTickets::CATEGORIES
                $t->string('severity', 10);                           // critical | high | normal | low
                $t->string('subject', 200);
                $t->text('description');
                $t->string('page_url', 500)->nullable();
                $t->string('status', 15)->default('open');            // open | acknowledged | in_progress | resolved | closed
                $t->unsignedBigInteger('assigned_to')->nullable();    // admin_users.id
                $t->dateTime('response_due_at')->nullable();
                $t->dateTime('resolution_due_at')->nullable();
                $t->dateTime('responded_at')->nullable();             // first acknowledgement or reply by support
                $t->dateTime('resolved_at')->nullable();
                $t->dateTime('closed_at')->nullable();
                $t->unsignedInteger('reopened_count')->default(0);
                $t->timestamps();
                $t->index(['requester_type', 'requester_id']);
                $t->index(['status', 'severity']);
            });
        }
        if (!Schema::hasTable('support_ticket_events')) {
            Schema::create('support_ticket_events', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('ticket_id');
                $t->string('actor_type', 10);                         // member | unit | admin | system
                $t->unsignedBigInteger('actor_id')->nullable();
                $t->string('actor_name', 150);
                $t->string('kind', 15);                               // created | reply | note | status | assigned
                $t->text('body')->nullable();
                $t->string('from_status', 15)->nullable();
                $t->string('to_status', 15)->nullable();
                $t->boolean('internal')->default(false);              // notes only support staff see
                $t->dateTime('created_at')->nullable();
                $t->index('ticket_id');
            });
        }
        if (!Schema::hasTable('system_trainings')) {
            Schema::create('system_trainings', function (Blueprint $t) {
                $t->id();
                $t->string('title', 200);
                $t->string('audience', 30);                           // App\Support\SystemTraining::AUDIENCES
                $t->date('session_date');
                $t->string('start_time', 5)->nullable();
                $t->string('end_time', 5)->nullable();
                $t->string('venue', 200)->nullable();
                $t->string('trainer', 200)->nullable();
                $t->text('agenda')->nullable();
                $t->unsignedBigInteger('org_unit_id')->nullable();   // unit that holds it (OrgScope)
                $t->string('status', 10)->default('planned');        // planned | held | cancelled
                $t->string('cancel_reason', 500)->nullable();
                $t->unsignedBigInteger('created_by')->nullable();
                $t->timestamps();
                $t->index(['session_date', 'status']);
                $t->index('org_unit_id');
            });
        }
        if (!Schema::hasTable('system_training_attendance')) {
            Schema::create('system_training_attendance', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('training_id');
                $t->string('serial_number', 50)->nullable();
                $t->string('participant_name', 150);
                $t->string('rank', 30)->nullable();
                $t->string('unit', 100)->nullable();
                $t->string('role', 50)->nullable();                   // what they use the HRMIS as
                $t->boolean('attended')->default(false);
                $t->string('remarks', 255)->nullable();
                $t->unsignedBigInteger('recorded_by')->nullable();
                $t->timestamps();
                $t->index('training_id');
                $t->unique(['training_id', 'serial_number']);
            });
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $table) {
            if (Schema::hasTable($table) && DB::table($table)->exists()) {
                throw new RuntimeException("Refusing to drop {$table}: it holds records. Back up and decide with the owner first.");
            }
        }
        foreach (self::TABLES as $table) {
            Schema::dropIfExists($table);
        }
    }
};
