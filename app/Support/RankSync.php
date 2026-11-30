<?php

namespace App\Support;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The personnel master (personnel.rank_id) is the rank of record; promotions change
 * it. The member's account (users.rank) and SOI step 1 (reinlist_basic_info.rank)
 * keep the rank as text, shown on most member, checker and admin pages. This copies
 * the master's rank code there (owner request 2026-11-30: after a promotion the
 * other pages still showed the old rank).
 */
class RankSync
{
    /** Tables and the column that holds the rank code, matched by serial_number. */
    private const TARGETS = ['users' => 'rank', 'reinlist_basic_info' => 'rank'];

    /** Copy one serial's rank code to the account and the SOI. Returns rows changed per table. */
    public static function apply(string $serial, string $code): array
    {
        $changed = [];
        foreach (self::TARGETS as $table => $column) {
            if (!Schema::hasTable($table) || !Schema::hasColumn($table, $column)) {
                continue;
            }
            $values = [$column => $code];
            if (Schema::hasColumn($table, 'updated_at')) {
                $values['updated_at'] = now();
            }
            $changed[$table] = DB::table($table)->where('serial_number', $serial)
                ->where(fn ($q) => $q->whereNull($column)->orWhere($column, '!=', $code))
                ->update($values);
        }

        return $changed;
    }

    /**
     * Serials whose account or SOI rank differs from the personnel master.
     *
     * @return Collection<int, object{serial_number: string, name: string, master: string, account: ?string, soi: ?string}>
     */
    public static function differences(): Collection
    {
        if (!Schema::hasTable('personnel') || !Schema::hasTable('ranks')) {
            return collect();
        }
        $master = DB::table('personnel')->join('ranks', 'ranks.id', '=', 'personnel.rank_id')
            ->whereNotNull('personnel.serial_number')
            ->get(['personnel.serial_number', 'personnel.full_name', 'personnel.first_name', 'personnel.last_name', 'ranks.code']);
        $serials = $master->pluck('serial_number')->all();
        $read = fn (string $table) => Schema::hasTable($table)
            ? DB::table($table)->whereIn('serial_number', $serials)->pluck('rank', 'serial_number')
            : collect();
        $accounts = $read('users');
        $soi = $read('reinlist_basic_info');

        return $master->map(fn ($p) => (object) [
            'serial_number' => $p->serial_number,
            'name' => trim((string) $p->full_name) !== '' ? trim($p->full_name) : trim($p->first_name . ' ' . $p->last_name),
            'master' => $p->code,
            'account' => $accounts->get($p->serial_number),
            'soi' => $soi->get($p->serial_number),
        ])->filter(fn ($r) => ($accounts->has($r->serial_number) && strcasecmp((string) $r->account, $r->master) !== 0)
            || ($soi->has($r->serial_number) && strcasecmp((string) $r->soi, $r->master) !== 0))->values();
    }
}
