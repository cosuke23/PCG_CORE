<?php

namespace App\Support;

use Closure;
use Illuminate\Validation\Rules\Password;

/**
 * One password rule for every password a person chooses (TOR V5 IV.G-3, 45-day
 * readiness item 3): member registration, the choose-password pages for admins,
 * unit checkers and members, and pcg:create-admin.
 *
 *  - at least config('pcg.password.min_length') characters (12), letters and numbers;
 *  - not a common password (database/data/common-passwords.txt, checked here on the
 *    server, ignoring case and digits/symbols added at either end: "Password2026!" is
 *    refused because "password" is on the list);
 *  - not built on the person's own name, email or serial number;
 *  - optionally (PCG_PASSWORD_BREACH_CHECK=true) not in a known data breach, which
 *    sends the first 5 characters of the password's SHA-1 hash to the Have I Been
 *    Pwned service (k-anonymity). Off by default: nothing leaves the server unless the
 *    owner switches it on.
 *
 * Temporary passwords (TemporaryPassword::generate) are random and not checked here.
 */
class PasswordPolicy
{
    public const HINT = 'At least 12 characters, with letters and numbers. Not a common password and not your name, email or serial number.';

    /** @param array<int, string|null> $personal name, email, serial number of the account */
    public static function rules(array $personal = []): array
    {
        $rule = Password::min(self::minLength())->letters()->numbers();
        if (config('pcg.password.breach_check')) {
            $rule = $rule->uncompromised();
        }
        return ['required', 'string', 'max:128', 'confirmed', $rule, self::notCommon(), self::notPersonal($personal)];
    }

    /** The same rules without the "type it again" field (console prompts). */
    public static function rulesWithoutConfirmation(array $personal = []): array
    {
        return array_values(array_filter(self::rules($personal), fn ($r) => $r !== 'confirmed'));
    }

    public static function minLength(): int
    {
        return max(12, (int) config('pcg.password.min_length', 12));
    }

    public static function notCommon(): Closure
    {
        return function (string $attribute, $value, Closure $fail) {
            if (is_string($value) && self::isCommon($value)) {
                $fail('This password is too common. Choose one that is harder to guess.');
            }
        };
    }

    public static function notPersonal(array $personal): Closure
    {
        return function (string $attribute, $value, Closure $fail) use ($personal) {
            if (is_string($value) && self::usesPersonal($value, $personal)) {
                $fail('Do not use your name, email or serial number in your password.');
            }
        };
    }

    public static function isCommon(string $password): bool
    {
        $lower = mb_strtolower(trim($password));
        $core = preg_replace('/^[^a-z]+|[^a-z]+$/u', '', $lower);   // "Password2026!" -> "password"
        $list = self::commonList();
        if (isset($list[$lower]) || ($core !== '' && isset($list[$core]))) {
            return true;
        }
        // one character repeated, or a straight keyboard/number run
        foreach (array_unique([$lower, $core]) as $candidate) {
            if (strlen($candidate) >= 6 && (preg_match('/^(.)\1+$/u', $candidate)
                || str_contains('abcdefghijklmnopqrstuvwxyz01234567890', $candidate)
                || str_contains('qwertyuiopasdfghjklzxcvbnm1234567890', $candidate))) {
                return true;
            }
        }
        return false;
    }

    public static function usesPersonal(string $password, array $personal): bool
    {
        $squash = fn (string $s) => preg_replace('/[^a-z0-9]/', '', mb_strtolower($s));
        $pw = $squash($password);
        foreach ($personal as $value) {
            $value = (string) $value;
            if ($value === '') {
                continue;
            }
            $parts = str_contains($value, '@')
                ? [explode('@', $value)[0]]                                  // email: the part before @
                : array_merge([$value], preg_split('/[\s,.\-]+/', $value));  // name: whole and each word; serial
            foreach ($parts as $part) {
                $part = $squash((string) $part);
                if (strlen($part) >= 4 && str_contains($pw, $part)) {
                    return true;
                }
            }
        }
        return false;
    }

    /** @return array<string, true> */
    private static function commonList(): array
    {
        static $list = null;
        if ($list === null) {
            $list = [];
            $file = database_path('data/common-passwords.txt');
            foreach (is_readable($file) ? file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) : [] as $line) {
                if ($line !== '' && $line[0] !== '#') {
                    $list[strtolower(trim($line))] = true;
                }
            }
        }
        return $list;
    }
}
