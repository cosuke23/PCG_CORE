<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\MemberDevices;
use App\Support\MemberNotifications;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Member notifications (App\Support\MemberNotifications): the list page (opening
 * it marks everything read) and the session-less poll the Android app uses.
 */
class NotificationController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $items = MemberNotifications::latest((int) $user->id);
        $unread = $items->whereNull('read_at')->count();
        MemberNotifications::markAllRead((int) $user->id);
        return view('notifications.index', ['items' => $items, 'unread' => $unread]);
    }

    /**
     * GET /api/app/notifications?after=<last id seen>
     * with "Authorization: Bearer <user id>.<device id>.<token>" (app 1.0.4+): the
     * token is per device (MemberNotifications::deviceToken) and stops working when
     * that device is signed out at /security. Old 1.0.3 apps send ?u=&t= instead,
     * accepted only while pcg.android_app.legacy_notify_query is on.
     * The newest 10 notifications after `after` (titles and portal paths only).
     */
    public function poll(Request $request)
    {
        $data = $request->validate(['after' => 'nullable|integer|min:0']);
        $user = $this->pollUser($request);
        if (!$user) {
            return response()->json(['error' => 'unauthorized'], 401)->header('Cache-Control', 'no-store');
        }
        $after = (int) ($data['after'] ?? 0);
        $items = MemberNotifications::ready()
            ? DB::table('member_notifications')->where('user_id', $user->id)->where('id', '>', $after)
                ->orderByDesc('id')->limit(10)->get(['id', 'title', 'body', 'url'])
            : collect();
        return response()->json([
            'unread' => MemberNotifications::unread((int) $user->id),
            'items' => $items->values(),
        ])->header('Cache-Control', 'no-store');
    }

    private function pollUser(Request $request): ?User
    {
        $bearer = (string) $request->bearerToken();
        if ($bearer !== '') {
            if (!preg_match('/^(\d{1,18})\.(\d{1,18})\.([0-9a-f]{64})$/', $bearer, $m)) {
                return null;
            }
            $user = $this->approvedUser((int) $m[1]);
            if (!$user || !MemberDevices::ready() || !hash_equals(MemberNotifications::deviceToken($user, (int) $m[2]), $m[3])) {
                return null;
            }
            $device = DB::table('member_devices')->where('id', (int) $m[2])->first(['user_id', 'signed_out_at', 'last_seen_at']);
            // a device signed out at /security, or no longer listed there (30 days unseen), is revoked
            if (!$device || (int) $device->user_id !== (int) $user->id || $device->signed_out_at !== null
                || !$device->last_seen_at || now()->subDays(30)->gt($device->last_seen_at)) {
                return null;
            }
            return $user;
        }
        if (!MemberNotifications::legacyQueryAllowed()) {
            return null;
        }
        $u = $request->query('u');
        $t = (string) $request->query('t', '');
        if (!is_string($u) || !ctype_digit($u) || strlen($t) !== 64) {
            return null;
        }
        $user = $this->approvedUser((int) $u);
        return $user && MemberNotifications::checkToken($user, $t) ? $user : null;
    }

    private function approvedUser(int $id): ?User
    {
        $user = $id > 0 ? User::query()->whereKey($id)->first(['id', 'password', 'status']) : null;
        return $user && strtolower(trim((string) $user->status)) === 'approved' ? $user : null;
    }
}
