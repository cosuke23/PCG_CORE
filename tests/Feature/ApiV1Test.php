<?php

namespace Tests\Feature;

use App\Models\OrgUnit;
use App\Models\Personnel;
use App\Models\PersonnelAssignment;
use App\Models\Rank;
use App\Support\ApiClients;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** Read-only API v1 for other PCG systems (TOR V5 1.11, owner request 2026-12-07). */
class ApiV1Test extends TestCase
{
    use RefreshDatabase;

    private OrgUnit $mepcom;
    private OrgUnit $mssc;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);
        if (!Schema::hasTable('users')) {
            Schema::create('users', function (Blueprint $t) {
                $t->id(); $t->string('name'); $t->string('email'); $t->string('password');
                $t->string('rank')->nullable(); $t->string('serial_number')->nullable(); $t->string('registration_type')->nullable();
                $t->string('mother_unit')->nullable(); $t->string('status')->nullable(); $t->timestamps();
            });
        }
        $this->mepcom = OrgUnit::where('code', 'MEPCOM')->first();
        $this->mssc = OrgUnit::where('code', 'MSSC')->first();
    }

    private function person(string $serial, OrgUnit $unit, string $name): Personnel
    {
        $p = Personnel::create(['serial_number' => $serial, 'full_name' => $name, 'rank_id' => Rank::where('code', 'PO2')->value('id'),
            'classification' => 'non_officer', 'date_of_birth' => '1990-04-05', 'email' => 'secret@example.test', 'contact_number' => '09170000000']);
        PersonnelAssignment::create(['personnel_id' => $p->id, 'org_unit_id' => $unit->id, 'start_date' => '2020-01-01']);

        return $p;
    }

    private function token(array $scopes, ?OrgUnit $unit = null, array $extra = []): string
    {
        return ApiClients::create(['name' => 'Asset system', 'scopes' => $scopes, 'org_unit_id' => $unit?->id] + $extra, null)[1];
    }

    public function test_a_token_with_the_scope_reads_personnel_without_contact_details()
    {
        $this->person('A-1', $this->mepcom, 'Ana One');
        $t = $this->token(['personnel.read']);

        $r = $this->withToken($t)->getJson('/api/v1/personnel')->assertOk()
            ->assertJsonPath('data.0.serial_number', 'A-1')->assertJsonPath('data.0.unit.code', 'MEPCOM')->assertJsonPath('meta.total', 1);
        $body = $r->getContent();
        $this->assertStringNotContainsString('1990-04-05', $body);
        $this->assertStringNotContainsString('secret@example.test', $body);
        $this->assertStringNotContainsString('09170000000', $body);

        $this->withToken($t)->getJson('/api/v1/personnel/A-1')->assertOk()->assertJsonPath('data.assignments.0.unit_code', 'MEPCOM');
        $this->assertTrue(DB::table('admin_audit_logs')->where('action', 'api.read')->where('admin_email', 'api: Asset system')->exists());
    }

    public function test_missing_wrong_revoked_or_expired_tokens_are_refused()
    {
        $this->getJson('/api/v1/personnel')->assertStatus(401);
        $this->withToken('pcgk_nope')->getJson('/api/v1/personnel')->assertStatus(401);
        $refused = DB::table('admin_audit_logs')->where('action', 'api.refused')->where('admin_email', 'api: unknown')->get();
        $this->assertCount(2, $refused);
        $this->assertStringNotContainsString('pcgk_nope', $refused->pluck('details')->implode(' '));

        $t = $this->token(['personnel.read']);
        DB::table('api_clients')->update(['revoked_at' => now()]);
        $this->withToken($t)->getJson('/api/v1/personnel')->assertStatus(401);

        $t2 = $this->token(['personnel.read'], null, ['expires_on' => now()->subDay()->toDateString()]);
        $this->withToken($t2)->getJson('/api/v1/personnel')->assertStatus(401);
    }

    public function test_scope_and_address_are_enforced()
    {
        $t = $this->token(['org.read']);
        $this->withToken($t)->getJson('/api/v1/personnel')->assertStatus(403)->assertJsonPath('error', 'insufficient_scope');
        $this->withToken($t)->getJson('/api/v1/org-units')->assertOk();

        $t2 = $this->token(['org.read'], null, ['allowed_ips' => '10.9.9.9']);
        $this->withToken($t2)->getJson('/api/v1/org-units')->assertStatus(403)->assertJsonPath('error', 'address_not_allowed');
    }

    public function test_a_unit_limited_client_sees_only_its_units()
    {
        $this->person('A-1', $this->mepcom, 'Ana Ours');
        $this->person('B-1', $this->mssc, 'Ben Theirs');
        $t = $this->token(['personnel.read', 'org.read'], $this->mepcom);

        $this->withToken($t)->getJson('/api/v1/personnel')->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.serial_number', 'A-1');
        $this->withToken($t)->getJson('/api/v1/personnel/B-1')->assertNotFound();
        $this->withToken($t)->getJson('/api/v1/personnel?unit=MSSC')->assertNotFound();
        $codes = collect($this->withToken($t)->getJson('/api/v1/org-units')->json('data'))->pluck('code');
        $this->assertContains('MEPCOM', $codes);
        $this->assertNotContains('MSSC', $codes);
    }

    public function test_positions_and_complement()
    {
        $p = $this->person('A-1', $this->mepcom, 'Ana One');
        $pos = DB::table('positions')->insertGetId(['org_unit_id' => $this->mepcom->id, 'title' => 'Ops', 'source_reference' => 'T/O', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        \App\Support\Positions::fill($pos, $p->id, '2021-01-01', null, null);
        $t = $this->token(['positions.read']);

        $this->withToken($t)->getJson('/api/v1/positions')->assertOk()->assertJsonPath('data.0.holder.serial_number', 'A-1');
        $this->withToken($t)->getJson('/api/v1/complement')->assertOk()->assertJsonPath('totals.authorized', 1);
    }

    public function test_super_admin_creates_and_revokes_a_client_and_the_token_is_shown_once()
    {
        $s = ['admin_logged_in' => true, 'admin_role' => 'super_admin'];
        $this->withSession($s)->post('/admin/api-clients', ['name' => 'Medical', 'scopes' => ['personnel.read']])->assertSessionHasErrors('purpose');
        $r = $this->withSession($s)->post('/admin/api-clients', ['name' => 'Medical', 'purpose' => 'Clinic records', 'scopes' => ['personnel.read']]);
        $token = session('api_token')['token'];
        $this->assertStringStartsWith('pcgk_', $token);
        $row = DB::table('api_clients')->first();
        $this->assertSame(hash('sha256', $token), $row->token_hash);
        $this->assertStringNotContainsString($token, (string) DB::table('admin_audit_logs')->pluck('details')->implode(' '));

        $this->withSession($s)->post("/admin/api-clients/{$row->id}/revoke", ['revoke_reason' => 'Replaced'])->assertRedirect();
        $this->withToken($token)->getJson('/api/v1/personnel')->assertStatus(401);

        $this->withSession(['admin_logged_in' => true, 'admin_role' => 'hr_admin'])->get('/admin/api-clients')->assertForbidden();
    }

    public function test_the_openapi_document_lists_every_v1_route()
    {
        $spec = file_get_contents(base_path('docs/api/openapi.yaml'));
        foreach (app('router')->getRoutes() as $route) {
            if (str_starts_with($route->uri(), 'api/v1/')) {
                $path = '/' . substr($route->uri(), strlen('api/v1/'));
                $this->assertStringContainsString("\n  {$path}:", $spec, $route->uri());
            }
        }
    }
}
