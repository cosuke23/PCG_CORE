<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * PNPKI document signing (TOR V5 1.12, owner request 2026-12-08, docs/DIGITAL_SIGNATURES.md).
 *
 * signing_certificates  public PNPKI certificates of the people who sign (never a private key)
 * signing_documents     a document going round its signatories, with a public check code
 * signing_versions      every version of the file: the original, then one per signature
 *                       (each must start with the exact bytes of the one before)
 * signing_steps         the signatories in order and what the server found in each signature
 *
 * Nothing is edited or deleted: a document is cancelled with a reason, a certificate is
 * deactivated with a reason.
 *
 * up():   creates the four tables where they do not exist.
 * down(): drops them only while they are empty (refuses otherwise).
 */
return new class extends Migration
{
    private const TABLES = ['signing_steps', 'signing_versions', 'signing_documents', 'signing_certificates'];

    public function up(): void
    {
        if (!Schema::hasTable('signing_certificates')) {
            Schema::create('signing_certificates', function (Blueprint $t) {
                $t->id();
                $t->string('name', 150);                           // as the HRMIS shows the signatory
                $t->string('position_title', 150)->nullable();
                $t->unsignedBigInteger('personnel_id')->nullable()->index();
                $t->unsignedBigInteger('admin_user_id')->nullable()->index();
                $t->text('certificate_pem');
                $t->char('fingerprint_sha256', 95)->unique();       // AA:BB:... or plain hex, as openssl gives it
                $t->string('subject', 500);
                $t->string('issuer', 255);
                $t->string('serial', 80);
                $t->dateTime('valid_from')->nullable();
                $t->dateTime('valid_to')->nullable();
                $t->boolean('chain_trusted')->default(false);       // at registration
                $t->boolean('is_active')->default(true);
                $t->unsignedBigInteger('registered_by')->nullable();
                $t->dateTime('deactivated_at')->nullable();
                $t->unsignedBigInteger('deactivated_by')->nullable();
                $t->string('deactivation_reason', 500)->nullable();
                $t->timestamps();
            });
        }
        if (!Schema::hasTable('signing_documents')) {
            Schema::create('signing_documents', function (Blueprint $t) {
                $t->id();
                $t->string('code', 20)->unique();                   // public check code XXXX-XXXX-XXXX
                $t->string('title', 200);
                $t->string('reference', 100)->nullable();           // e.g. Special Order number
                $t->unsignedBigInteger('org_unit_id')->nullable()->index();
                $t->char('original_sha256', 64);
                $t->unsignedInteger('current_version')->default(1);
                $t->string('status', 20)->default('in_progress');   // in_progress | completed | cancelled
                $t->unsignedBigInteger('created_by')->nullable();
                $t->dateTime('completed_at')->nullable();
                $t->dateTime('cancelled_at')->nullable();
                $t->unsignedBigInteger('cancelled_by')->nullable();
                $t->string('cancel_reason', 500)->nullable();
                $t->timestamps();
                $t->index('status');
            });
        }
        if (!Schema::hasTable('signing_versions')) {
            Schema::create('signing_versions', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('document_id')->index();
                $t->unsignedInteger('version_no');
                $t->string('file_path', 255);                       // logical path inside the signed-documents area
                $t->char('sha256', 64)->index();
                $t->unsignedBigInteger('size');
                $t->unsignedBigInteger('step_id')->nullable();      // the signature this version added
                $t->unsignedBigInteger('uploaded_by')->nullable();
                $t->dateTime('created_at')->nullable();
                $t->unique(['document_id', 'version_no']);
            });
        }
        if (!Schema::hasTable('signing_steps')) {
            Schema::create('signing_steps', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('document_id')->index();
                $t->unsignedInteger('position');
                $t->unsignedBigInteger('certificate_id')->index();
                $t->string('role_label', 150)->nullable();          // e.g. "Recommending approval"
                $t->string('status', 20)->default('waiting');       // waiting | signed
                $t->unsignedBigInteger('signed_version_id')->nullable();
                $t->dateTime('signed_at')->nullable();              // the time inside the signature
                $t->text('signature_summary')->nullable();          // JSON: what the verifier found (no file content)
                $t->timestamps();
                $t->unique(['document_id', 'position']);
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
