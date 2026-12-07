<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Personnel;
use App\Support\ApiClients;
use App\Support\Attendance;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * POST /api/v1/attendance/punches (scope attendance.write, docs/NUP_ATTENDANCE.md).
 * {"device": "MEPCOM-HQ-1", "punches": [{"user": "17", "time": "2026-12-08 07:58:12", "direction": "in"}]}
 * "user" is the user number on the time clock (or "serial_number"); "time" is Philippine time
 * as the clock shows it (or ISO 8601 with an offset). Up to 500 punches a call. Sending the
 * same punch again is harmless: it is reported as a duplicate and kept once.
 */
class AttendancePushController extends Controller
{
    public function store(Request $request)
    {
        abort_unless(Attendance::ready(), 503, 'Attendance is not set up on this server.');
        $client = $request->attributes->get('api_client');
        $data = $request->validate([
            'device' => 'required|string|max:40',
            'punches' => 'required|array|min:1|max:500',
            'punches.*.user' => 'nullable|string|max:40',
            'punches.*.serial_number' => 'nullable|string|max:100',
            'punches.*.time' => 'required|string|max:40',
            'punches.*.direction' => 'nullable|string|max:20',
        ]);
        $device = DB::table('attendance_devices')->where('code', strtoupper($data['device']))->where('is_active', true)->first();
        if (!$device || (int) $device->api_client_id !== (int) $client->id) {
            return response()->json(['error' => 'unknown_device', 'message' => 'No active time clock with this code is set to send through this API client.'], 422);
        }

        $raw = [];
        foreach ($data['punches'] as $i => $p) {
            $raw[] = ['line' => $i, 'id' => $p['user'] ?? $p['serial_number'] ?? '', 'time' => $p['time'], 'direction' => $p['direction'] ?? null];
        }
        // a client limited to a unit may only send for people currently assigned in it
        $units = ApiClients::unitIds($client);
        $inScope = $units === null ? fn () => true
            : fn ($pid) => Personnel::whereKey($pid)->whereHas('openAssignment', fn ($a) => $a->whereIn('org_unit_id', $units ?: [0]))->exists();
        $result = Attendance::check($raw, $inScope);
        $saved = Attendance::save($result['rows'], 'api', (int) $device->id, null);
        DB::table('attendance_devices')->where('id', $device->id)->update(['last_seen_at' => now()]);

        return response()->json([
            'accepted' => $saved,
            'duplicates' => $result['duplicates'] + ($result['ok'] - $saved),
            'rejected' => collect($result['rows'])->filter(fn ($r) => $r['state'] === 'error')
                ->map(fn ($r) => ['index' => $r['line'], 'error' => $r['error']])->values(),
        ], $result['errors'] && !$saved && !$result['duplicates'] ? 422 : 200);
    }
}
