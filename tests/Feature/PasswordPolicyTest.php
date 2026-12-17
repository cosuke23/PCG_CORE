<?php

namespace Tests\Feature;

use App\Support\PasswordPolicy;
use Illuminate\Support\Facades\Validator;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** One password rule everywhere (TOR V5 IV.G-3, 45-day readiness item 3). */
class PasswordPolicyTest extends TestCase
{
    private function passes(string $password, array $personal = []): bool
    {
        return Validator::make(
            ['password' => $password, 'password_confirmation' => $password],
            ['password' => PasswordPolicy::rules($personal)]
        )->passes();
    }

    public static function refused(): array
    {
        return [
            'too short' => ['abc12345'],
            'eleven characters' => ['harbor12345'],
            'no number' => ['harbor-lantern-tide'],
            'no letter' => ['123456789012345'],
            'common' => ['password1234'],
            'common with case and ends' => ['Password2026!'],
            'common inside digits' => ['2026Welcome!!!'],
            'pcg word' => ['coastguard2026'],
            'keyboard run' => ['qwertyuiop12'],
            'number run' => ['abcdefghijkl1'],
        ];
    }

    #[DataProvider('refused')]
    public function test_weak_passwords_are_refused(string $password)
    {
        $this->assertFalse($this->passes($password));
    }

    public function test_a_long_uncommon_password_is_accepted()
    {
        $this->assertTrue($this->passes('harbor-lantern-2026'));
        $this->assertTrue($this->passes('Tide7Beacon!Anchor'));
    }

    public function test_the_account_s_own_details_are_refused()
    {
        $me = ['Juan Dela Cruz', 'jdcruz@example.test', 'S-123456'];
        $this->assertFalse($this->passes('Delacruz-2026x', $me));
        $this->assertFalse($this->passes('juan-is-my-name-1', $me));
        $this->assertFalse($this->passes('jdcruz2026beacon', $me));
        $this->assertFalse($this->passes('beacon-s123456-x', $me));
        $this->assertTrue($this->passes('harbor-lantern-2026', $me));
    }

    public function test_confirmation_must_match()
    {
        $v = Validator::make(['password' => 'harbor-lantern-2026', 'password_confirmation' => 'other-lantern-2026'], ['password' => PasswordPolicy::rules()]);
        $this->assertTrue($v->fails());
    }

    public function test_breach_check_is_off_unless_switched_on()
    {
        $this->assertFalse((bool) config('pcg.password.breach_check'));
        $this->assertSame(12, PasswordPolicy::minLength());
        config(['pcg.password.min_length' => 8]);
        $this->assertSame(12, PasswordPolicy::minLength(), 'never below 12');
    }

    public function test_the_list_is_shipped_and_every_password_form_uses_the_policy()
    {
        $this->assertFileExists(database_path('data/common-passwords.txt'));
        foreach (['app/Http/Controllers/Auth/RegisterController.php', 'app/Http/Controllers/ChoosePasswordController.php', 'app/Console/Commands/CreateAdmin.php'] as $file) {
            $this->assertStringContainsString('PasswordPolicy::', file_get_contents(base_path($file)), $file);
        }
        $this->assertStringNotContainsString('min:8', file_get_contents(base_path('app/Http/Controllers/Auth/RegisterController.php')));
    }
}
