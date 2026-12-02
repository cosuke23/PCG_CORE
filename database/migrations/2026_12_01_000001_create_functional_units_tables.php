<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;

/**
 * Functional service units HRPC, CMC, PMC, GAD and RBAS (owner request 2026-12-01).
 *
 * up():   creates the tables below when they do not exist. No existing table is
 *         changed. Reference rows (units, source register, inactive policy rules)
 *         are written by `php artisan pcg:units-provision`, not here.
 * down(): drops only the tables this migration created (state file).
 *
 *   functional_units         the five units; parent office and jurisdiction are editable text/links
 *   functional_unit_members  staff of a unit (admin_users) with their unit roles and optional record scope
 *   policy_sources           source register (issuer, document, date, section, URL, status)
 *   policy_rules             versioned, inactive-by-default rules with source, effective date and owner
 *   recruitment_cycles       HRPC recruitment cycles
 *   applicants               one record per applicant person (repeat applications link here)
 *   unit_cases               every case of every unit (one row per application, dossier, case…)
 *   unit_case_events         append-only history of each case
 *   unit_case_attachments    encrypted attachments (AES-256-GCM, SecureFiles)
 *   unit_case_items          GAD plan / report lines
 *   unit_case_beneficiaries  RBAS beneficiaries (declared vs verified)
 *   unit_handoffs            documented handoffs between units (minimum data, acknowledgment)
 *   unit_notifications       in-app notifications (no sensitive details)
 */
return new class extends Migration
{
    private function stateFile(): string
    {
        return storage_path('app/migration-state/2026_12_01_000001_create_functional_units_tables.json');
    }

    public function up(): void
    {
        $created = [];
        $make = function (string $table, Closure $def) use (&$created) {
            if (Schema::hasTable($table)) {
                return;
            }
            Schema::create($table, $def);
            $created[] = $table;
        };

        $make('functional_units', function (Blueprint $t) {
            $t->id();
            $t->string('code', 20)->unique();
            $t->string('name', 150);
            $t->string('official_name', 200)->nullable();
            $t->text('responsibility')->nullable();
            $t->unsignedBigInteger('parent_org_unit_id')->nullable();   // configurable organizational parent (org_units)
            $t->text('jurisdiction')->nullable();                       // configurable service jurisdiction (text)
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        $make('functional_unit_members', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('functional_unit_id')->index();
            $t->unsignedBigInteger('admin_user_id')->index();
            $t->string('roles', 200);                                   // comma list of unit roles
            $t->unsignedBigInteger('scope_org_unit_id')->nullable();    // limit to cases of personnel in this org subtree
            $t->boolean('is_active')->default(true);
            $t->string('created_by', 190)->nullable();
            $t->timestamps();
            $t->unique(['functional_unit_id', 'admin_user_id']);
        });

        $make('policy_sources', function (Blueprint $t) {
            $t->id();
            $t->string('code', 20)->unique();
            $t->string('issuer', 200);
            $t->string('title', 300);
            $t->string('doc_no', 150)->nullable();
            $t->date('doc_date')->nullable();
            $t->string('section', 300)->nullable();
            $t->string('url', 500)->nullable();
            $t->string('amendment_status', 200)->nullable();
            $t->string('verification', 30)->default('not_retrieved');  // not_retrieved | retrieved | verified
            $t->text('supports')->nullable();
            $t->text('notes')->nullable();
            $t->string('verified_by', 190)->nullable();
            $t->dateTime('verified_at')->nullable();
            $t->timestamps();
        });

        $make('policy_rules', function (Blueprint $t) {
            $t->id();
            $t->string('rule_key', 120)->index();
            $t->unsignedInteger('version')->default(1);
            $t->string('unit_code', 20)->index();
            $t->string('category', 20)->default('all');                // officer | non_officer | nup | all
            $t->string('title', 300);
            $t->text('body')->nullable();                               // the rule text / parameters (JSON or text)
            $t->string('status', 20)->default('inactive');             // inactive | active | retired
            $t->unsignedBigInteger('source_id')->nullable();
            $t->string('source_section', 300)->nullable();
            $t->date('effective_from')->nullable();
            $t->string('owner', 200)->nullable();                       // authorized owner of the rule
            $t->text('missing')->nullable();                            // why it is inactive
            $t->string('drafted_by', 190)->nullable();
            $t->string('activated_by', 190)->nullable();
            $t->dateTime('activated_at')->nullable();
            $t->timestamps();
            $t->unique(['rule_key', 'version']);
        });

        $make('recruitment_cycles', function (Blueprint $t) {
            $t->id();
            $t->string('code', 50)->unique();
            $t->string('name', 200);
            $t->string('category', 20);
            $t->string('scheme', 30);
            $t->date('opens_on')->nullable();
            $t->date('closes_on')->nullable();
            $t->string('status', 20)->default('planned');              // planned | open | closed
            $t->timestamps();
        });

        $make('applicants', function (Blueprint $t) {
            $t->id();
            $t->string('last_name', 100);
            $t->string('first_name', 100);
            $t->string('middle_name', 100)->nullable();
            $t->string('suffix', 20)->nullable();
            $t->date('birth_date')->nullable();
            $t->string('email', 190)->nullable()->index();
            $t->string('contact_number', 50)->nullable();
            $t->string('match_key', 250)->index();                     // normalized name + birth date, to avoid duplicate people
            $t->unsignedBigInteger('personnel_id')->nullable()->index(); // linked only after a recorded appointment
            $t->dateTime('linked_at')->nullable();
            $t->unsignedBigInteger('linked_case_id')->nullable();
            $t->timestamps();
        });

        $make('unit_cases', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('functional_unit_id')->index();
            $t->string('case_type', 40)->index();
            $t->string('reference_no', 40)->unique();
            $t->string('title', 250);
            $t->string('status', 40)->index();
            $t->string('previous_status', 40)->nullable();             // for "Resume" after On hold
            $t->string('category', 20)->nullable()->index();
            $t->string('scheme', 30)->nullable()->index();
            $t->unsignedBigInteger('cycle_id')->nullable()->index();
            $t->unsignedBigInteger('applicant_id')->nullable()->index();
            $t->unsignedBigInteger('personnel_id')->nullable()->index();
            $t->unsignedBigInteger('subject_org_unit_id')->nullable()->index(); // operational unit of the person (record scope)
            $t->boolean('restricted')->default(false)->index();
            $t->text('data')->nullable();                               // JSON of the type's form fields
            $t->unsignedBigInteger('assigned_to')->nullable()->index(); // admin_users.id
            $t->unsignedBigInteger('created_by')->nullable();
            $t->unsignedBigInteger('submitted_by')->nullable();
            $t->string('decision_reference', 200)->nullable();
            $t->date('decision_date')->nullable();
            $t->date('effective_date')->nullable();
            $t->text('policy_refs')->nullable();                        // JSON: rule key => version used for the decision
            $t->dateTime('due_at')->nullable();
            $t->boolean('legal_hold')->default(false);
            $t->date('retention_until')->nullable();
            $t->unsignedInteger('lock_version')->default(0);            // optimistic concurrency
            $t->timestamps();
        });

        $make('unit_case_events', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('case_id')->index();
            $t->string('code', 60);                                     // structured event code
            $t->string('description', 300);                             // readable description
            $t->string('from_status', 40)->nullable();
            $t->string('to_status', 40)->nullable();
            $t->text('reason')->nullable();
            $t->string('reference', 200)->nullable();
            $t->date('event_date')->nullable();
            $t->unsignedBigInteger('actor_id')->nullable();
            $t->string('actor_name', 190)->nullable();
            $t->dateTime('created_at');
        });

        $make('unit_case_attachments', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('case_id')->index();
            $t->string('label', 200);
            $t->boolean('sensitive')->default(false);
            $t->string('stored_name', 120);
            $t->string('mime', 100)->nullable();
            $t->unsignedInteger('size')->default(0);
            $t->unsignedBigInteger('uploaded_by')->nullable();
            $t->dateTime('created_at');
        });

        $make('unit_case_items', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('case_id')->index();
            $t->text('issue')->nullable();
            $t->text('objective')->nullable();
            $t->text('activity');
            $t->string('target', 300)->nullable();
            $t->string('indicator', 300)->nullable();
            $t->string('responsible_office', 200)->nullable();
            $t->date('schedule_from')->nullable();
            $t->date('schedule_to')->nullable();
            $t->decimal('budget', 14, 2)->default(0);
            $t->decimal('expenditure', 14, 2)->default(0);
            $t->unsignedInteger('participants_female')->default(0);
            $t->unsignedInteger('participants_male')->default(0);
            $t->unsignedInteger('participants_other')->default(0);    // other / not stated
            $t->text('accomplishment')->nullable();
            $t->timestamps();
        });

        $make('unit_case_beneficiaries', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('case_id')->index();
            $t->string('name', 200);
            $t->string('relationship', 100);
            $t->date('declared_on')->nullable();
            $t->string('status', 20)->default('declared');             // declared | verified | not_verified
            $t->string('verification_reference', 200)->nullable();     // the responsible authority's reference
            $t->string('verified_by', 190)->nullable();
            $t->dateTime('verified_at')->nullable();
            $t->timestamps();
        });

        $make('unit_handoffs', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('case_id')->index();                // originating case
            $t->string('from_unit', 20);
            $t->string('to_unit', 20)->index();
            $t->string('purpose', 60);                                  // hrpc_appointment | service_history | gad_submission | …
            $t->text('payload');                                        // JSON: the minimum data shared
            $t->string('status', 20)->default('sent');                 // sent | acknowledged | completed
            $t->text('response')->nullable();
            $t->unsignedBigInteger('sent_by')->nullable();
            $t->unsignedBigInteger('acknowledged_by')->nullable();
            $t->dateTime('acknowledged_at')->nullable();
            $t->unsignedBigInteger('completed_by')->nullable();
            $t->dateTime('completed_at')->nullable();
            $t->timestamps();
        });

        $make('unit_notifications', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('functional_unit_id')->index();
            $t->string('role', 30)->nullable();                         // for whom in the unit (null = everyone)
            $t->unsignedBigInteger('case_id')->nullable();
            $t->string('message', 250);                                 // never sensitive details
            $t->dateTime('created_at');
        });

        if ($created) {
            File::ensureDirectoryExists(dirname($this->stateFile()));
            File::put($this->stateFile(), json_encode(['created' => $created]));
        }
    }

    public function down(): void
    {
        if (!File::exists($this->stateFile())) {
            return;
        }
        $state = json_decode(File::get($this->stateFile()), true) ?: [];
        foreach (array_reverse($state['created'] ?? []) as $table) {
            Schema::dropIfExists($table);
        }
        File::delete($this->stateFile());
    }
};
