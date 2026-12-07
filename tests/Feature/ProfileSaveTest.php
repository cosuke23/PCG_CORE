<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * SOI save steps delete a member's rows and re-insert them. A failure in
 * the insert must not leave the member with their records deleted.
 */
class ProfileSaveTest extends TestCase
{
    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email');
            $table->string('password');
            $table->string('serial_number')->nullable();
            $table->string('status')->nullable();
            $table->rememberToken();
            $table->timestamps();
        });

        Schema::create('reinlist_personal_info', function (Blueprint $table) {
            $table->id();
            $table->string('personnel_id');
            $table->string('serial_number');
        });

        $this->user = User::forceCreate([
            'name' => 'Member',
            'email' => 'member@example.test',
            'password' => Hash::make('secret-password'),
            'serial_number' => 'SN-1',
            'status' => 'Approved',
        ]);

        DB::table('reinlist_personal_info')->insert(['personnel_id' => 'MEPCOM-SN-1', 'serial_number' => 'SN-1']);
    }

    private function createDependentsTable(bool $withTimestamps): void
    {
        Schema::create('reinlist_dependents', function (Blueprint $table) use ($withTimestamps) {
            $table->id();
            $table->string('personnel_id')->nullable();
            $table->string('serial_number');
            $table->string('name');
            $table->string('relationship');
            $table->date('birthdate');
            if ($withTimestamps) {
                $table->timestamps();
            }
        });

        DB::table('reinlist_dependents')->insert([
            'serial_number' => 'SN-1', 'name' => 'Existing Child', 'relationship' => 'Son', 'birthdate' => '2015-01-01',
        ]);
    }

    private function saveDependents()
    {
        return $this->actingAs($this->user)->postJson('/temp-save/step3', [
            'dependents' => [['name' => 'New Child', 'relationship' => 'Daughter', 'bday' => '2018-05-05']],
        ]);
    }

    public function test_step3_replaces_dependents()
    {
        $this->createDependentsTable(true);

        $this->saveDependents()->assertOk();

        $this->assertSame(['New Child'], DB::table('reinlist_dependents')->pluck('name')->all());
    }

    public function test_step3_keeps_existing_dependents_when_insert_fails()
    {
        // No timestamp columns -> the insert fails after the delete has run.
        $this->createDependentsTable(false);

        $this->saveDependents()->assertStatus(500);

        $this->assertSame(['Existing Child'], DB::table('reinlist_dependents')->pluck('name')->all());
    }

    private function addEmergencyColumns(): void
    {
        (require base_path('database/migrations/2026_12_07_000001_add_emergency_contact_to_reinlist_personal_info.php'))->up();
    }

    public function test_step2_saves_the_emergency_contact()
    {
        $this->addEmergencyColumns();

        $this->actingAs($this->user)->postJson('/temp-save/step2', [
            'emergency_contact_name' => 'Ana Santos',
            'emergency_contact_relationship' => 'Spouse',
            'emergency_contact_number' => '09171234567',
            'emergency_contact_address' => 'Taguig City',
        ])->assertOk();

        $row = DB::table('reinlist_personal_info')->where('serial_number', 'SN-1')->first();
        $this->assertSame('Ana Santos', $row->emergency_contact_name);
        $this->assertSame('Spouse', $row->emergency_contact_relationship);
        $this->assertSame('09171234567', $row->emergency_contact_number);
        $this->assertSame('Taguig City', $row->emergency_contact_address);
    }

    public function test_step2_rejects_an_overlong_emergency_contact()
    {
        $this->addEmergencyColumns();

        $this->actingAs($this->user)->postJson('/temp-save/step2', ['emergency_contact_number' => str_repeat('9', 51)])
            ->assertStatus(422);
    }

    public function test_step2_still_saves_before_the_migration_runs()
    {
        $this->actingAs($this->user)->postJson('/temp-save/step2', ['emergency_contact_name' => 'Ana Santos'])->assertOk();
    }

    public function test_emergency_contact_migration_is_reversible()
    {
        $migration = require base_path('database/migrations/2026_12_07_000001_add_emergency_contact_to_reinlist_personal_info.php');
        $migration->up();
        $this->assertTrue(Schema::hasColumn('reinlist_personal_info', 'emergency_contact_number'));
        $migration->down();
        $this->assertFalse(Schema::hasColumn('reinlist_personal_info', 'emergency_contact_number'));
        $this->assertTrue(Schema::hasColumn('reinlist_personal_info', 'serial_number'));
    }
}
