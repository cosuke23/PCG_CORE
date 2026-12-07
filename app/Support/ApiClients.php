<?php

namespace App\Support;

use App\Models\OrgUnit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * API clients for other PCG systems (owner request 2026-12-07, docs/API.md).
 * Tokens are random, shown once, stored only as SHA-256. Read-only scopes.
 */
class ApiClients
{
    public const SCOPES = [
        'org.read' => 'Organization units',
        'personnel.read' => 'Personnel: serial number, name, rank, status, unit, assignment, promotion and position history',
        'positions.read' => 'Positions, holders and the unit complement',
        'attendance.write' => 'Send NUP attendance punches from a registered time clock (no reading)',
    ];

    public static function ready(): bool
    {
        return Schema::hasTable('api_clients');
    }

    /** @return array{0:int,1:string} [client id, plain token shown once] */
    public static function create(array $data, ?int $adminId): array
    {
        $token = 'pcgk_' . Str::random(48);
        $id = DB::table('api_clients')->insertGetId([
            'name' => $data['name'],
            'token_hash' => hash('sha256', $token),
            'token_prefix' => substr($token, 0, 12),
            'scopes' => json_encode(array_values(array_intersect(array_keys(self::SCOPES), $data['scopes']))),
            'org_unit_id' => $data['org_unit_id'] ?? null,
            'allowed_ips' => self::normalizeIps($data['allowed_ips'] ?? null),
            'expires_on' => $data['expires_on'] ?? null,
            'purpose' => $data['purpose'] ?? null,
            'created_by' => $adminId,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return [$id, $token];
    }

    public static function normalizeIps(?string $ips): ?string
    {
        $list = collect(preg_split('/[\s,]+/', (string) $ips))->map(fn ($ip) => trim($ip))->filter()->unique()->values();

        return $list->isEmpty() ? null : $list->implode(',');
    }

    /** The active client for a bearer token, or null. */
    public static function forToken(?string $token): ?object
    {
        if (!$token || !str_starts_with($token, 'pcgk_') || !self::ready()) {
            return null;
        }
        $c = DB::table('api_clients')->where('token_hash', hash('sha256', $token))->first();
        if (!$c || $c->revoked_at || ($c->expires_on && $c->expires_on < now('Asia/Manila')->toDateString())) {
            return null;
        }
        $c->scope_list = json_decode($c->scopes, true) ?: [];

        return $c;
    }

    public static function ipAllowed(object $client, ?string $ip): bool
    {
        if (!$client->allowed_ips) {
            return true;
        }

        return in_array((string) $ip, explode(',', $client->allowed_ips), true);
    }

    /** Unit ids the client may read, or null for all units. */
    public static function unitIds(object $client): ?array
    {
        if (!$client->org_unit_id) {
            return null;
        }
        $unit = OrgUnit::find($client->org_unit_id);

        return $unit ? $unit->subtreeIds() : [];
    }

    public static function touch(object $client): void
    {
        // at most once a minute, so busy clients do not write on every call
        if (!$client->last_used_at || now()->diffInSeconds($client->last_used_at, true) >= 60) {
            DB::table('api_clients')->where('id', $client->id)->update(['last_used_at' => now()]);
        }
    }
}
