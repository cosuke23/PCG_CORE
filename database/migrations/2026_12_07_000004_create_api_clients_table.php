<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * API clients for other PCG systems (TOR V5 1.11 "System integration", owner request 2026-12-07).
 *
 * One row per connected system. Only the SHA-256 of its token is stored (the token is
 * shown once when the client is created). Clients are revoked, never deleted.
 *
 * up():   creates the table where it does not exist.
 * down(): drops it only while it is empty (refuses otherwise).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('api_clients')) {
            return;
        }
        Schema::create('api_clients', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150);
            $table->string('token_hash', 64)->unique();      // sha256 of the token
            $table->string('token_prefix', 16);              // first characters, to recognise the token
            $table->text('scopes');                          // JSON list, see App\Support\ApiClients::SCOPES
            $table->foreignId('org_unit_id')->nullable()->constrained('org_units')->restrictOnDelete(); // NULL = all units
            $table->text('allowed_ips')->nullable();         // comma-separated; NULL = any address
            $table->date('expires_on')->nullable();
            $table->dateTime('last_used_at')->nullable();
            $table->string('purpose', 500)->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->dateTime('revoked_at')->nullable();
            $table->unsignedBigInteger('revoked_by')->nullable();
            $table->string('revoke_reason', 500)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('api_clients') && DB::table('api_clients')->exists()) {
            throw new RuntimeException('api_clients contains records; not dropping it. Revoke the clients and remove them deliberately first.');
        }
        Schema::dropIfExists('api_clients');
    }
};
