<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * AI analytics and the HR assistant (TOR V5 1.9 and 1.10, owner request 2026-12-09,
 * docs/AI_ANALYTICS_AND_ASSISTANT.md).
 *
 * assistant_articles     HR policy answers, FAQs and procedures the assistant may quote; drafted by HR,
 *                        approved by another person, retired with a reason (never edited once approved)
 * assistant_messages     questions asked and how they were answered (kept for the retention period)
 * assistant_escalations  questions the assistant could not answer, sent to an HR officer
 * ai_feedback            "report this output" from the insights page and the assistant
 *
 * up():   creates the tables where they do not exist.
 * down(): drops them only while they are empty (refuses otherwise).
 */
return new class extends Migration
{
    private const TABLES = ['ai_feedback', 'assistant_escalations', 'assistant_messages', 'assistant_articles'];

    public function up(): void
    {
        if (!Schema::hasTable('assistant_articles')) {
            Schema::create('assistant_articles', function (Blueprint $t) {
                $t->id();
                $t->string('title', 200);
                $t->text('question_hints')->nullable();             // other ways people ask it, one per line
                $t->text('body');
                $t->string('source_document', 255);                 // e.g. the circular or SOP and its number
                $t->string('section', 100)->nullable();
                $t->date('effective_date');
                $t->string('audience', 20)->default('members');     // members | admins | all
                $t->string('status', 20)->default('draft');         // draft | approved | retired
                $t->unsignedBigInteger('drafted_by')->nullable();
                $t->unsignedBigInteger('approved_by')->nullable();
                $t->dateTime('approved_at')->nullable();
                $t->unsignedBigInteger('retired_by')->nullable();
                $t->dateTime('retired_at')->nullable();
                $t->string('retire_reason', 500)->nullable();
                $t->unsignedBigInteger('replaces_id')->nullable();  // the article this version replaces
                $t->timestamps();
                $t->index('status');
            });
        }
        if (!Schema::hasTable('assistant_messages')) {
            Schema::create('assistant_messages', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('user_id')->nullable()->index();        // member
                $t->unsignedBigInteger('admin_user_id')->nullable()->index();  // HR trying it out
                $t->string('question', 500);
                $t->string('kind', 20);                             // personal | article | guide | unknown | refused
                $t->string('intent', 40)->nullable();
                $t->text('answer');                                 // what was shown (kept for audit and review)
                $t->text('sources')->nullable();                    // JSON: article ids / guide keys / records used
                $t->boolean('generated')->default(false);           // wording from the PCG-hosted model
                $t->dateTime('created_at')->nullable()->index();
            });
        }
        if (!Schema::hasTable('assistant_escalations')) {
            Schema::create('assistant_escalations', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('message_id')->nullable();
                $t->unsignedBigInteger('user_id')->index();
                $t->string('serial_number', 100)->nullable()->index();
                $t->string('question', 500);
                $t->string('note', 1000)->nullable();               // what the member added
                $t->string('status', 20)->default('open');          // open | answered
                $t->text('reply')->nullable();
                $t->unsignedBigInteger('answered_by')->nullable();
                $t->dateTime('answered_at')->nullable();
                $t->timestamps();
                $t->index('status');
            });
        }
        if (!Schema::hasTable('ai_feedback')) {
            Schema::create('ai_feedback', function (Blueprint $t) {
                $t->id();
                $t->string('source', 20);                           // insights | assistant
                $t->string('reference', 100)->nullable();           // insight key or assistant message id
                $t->string('reporter', 120);                        // "admin: <id>" or "member: <id>"
                $t->string('reason', 1000);
                $t->string('status', 20)->default('open');          // open | reviewed
                $t->unsignedBigInteger('reviewed_by')->nullable();
                $t->string('review_note', 1000)->nullable();
                $t->dateTime('reviewed_at')->nullable();
                $t->timestamps();
                $t->index('status');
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
