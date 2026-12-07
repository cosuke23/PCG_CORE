<?php

namespace App\Http\Controllers;

use App\Support\AdminAudit;
use App\Support\AdminPermissions;
use App\Support\SupportTickets;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Support tickets (docs/SUPPORT_AND_TRAINING.md) for three audiences, told apart by the route name:
 * members (support.*), unit checkers (unit.support.*) and admins (admin.support.*). Everyone sees their
 * own tickets; admins with support.manage see every ticket, change status, assign and write internal notes.
 */
class SupportController extends Controller
{
    private function ctx(Request $request): array
    {
        abort_unless(SupportTickets::ready(), 503, 'Support tickets are not set up yet: run php artisan migrate.');
        if ($request->routeIs('unit.support.*')) {
            return ['audience' => 'unit', 'prefix' => 'unit.support', 'layout' => 'layouts.unit', 'manager' => false,
                'who' => ['type' => 'unit', 'id' => (int) session('unit_user_id'), 'name' => (string) (session('unit_full_name') ?: session('unit_email') ?: 'Unit checker')]];
        }
        if ($request->routeIs('admin.support.*')) {
            return ['audience' => 'admin', 'prefix' => 'admin.support', 'layout' => 'layouts.admin', 'manager' => AdminPermissions::can('support.manage'),
                'who' => ['type' => 'admin', 'id' => session('admin_user_id') ? (int) session('admin_user_id') : null, 'name' => (string) (session('admin_name') ?: session('admin_email') ?: 'Administrator')]];
        }
        $u = $request->user();

        return ['audience' => 'member', 'prefix' => 'support', 'layout' => 'layouts.personnel', 'manager' => false,
            'who' => ['type' => 'member', 'id' => (int) $u->id, 'name' => trim(($u->rank ?? '') . ' ' . $u->name)]];
    }

    private function own($q, array $who)
    {
        return $q->where('requester_type', $who['type'])->where(fn ($w) => $who['id'] === null ? $w->whereNull('requester_id') : $w->where('requester_id', $who['id']));
    }

    private function ticket(array $c, int $id): object
    {
        $q = DB::table('support_tickets')->where('id', $id);
        if (!$c['manager']) {
            $this->own($q, $c['who']);
        }
        $t = $q->first();
        abort_unless($t, 404);

        return $t;
    }

    private function audit(array $c, string $action, object|int $t, array $extra = []): void
    {
        if ($c['audience'] === 'admin') {
            AdminAudit::record($action, 'support_ticket:' . (is_object($t) ? $t->id : $t), $extra);
        } else {
            SupportTickets::log($action, $t, $extra);
        }
    }

    public function index(Request $request)
    {
        $c = $this->ctx($request);
        $filters = $request->validate([
            'status' => 'nullable|in:active,all,' . implode(',', array_keys(SupportTickets::STATUSES)),
            'severity' => 'nullable|in:' . implode(',', array_keys(SupportTickets::sla())),
            'scope' => 'nullable|in:queue,mine',
        ]);
        $queue = $c['manager'] && ($filters['scope'] ?? 'queue') === 'queue';
        $q = DB::table('support_tickets');
        if (!$queue) {
            $this->own($q, $c['who']);
        }
        $status = $filters['status'] ?? 'active';
        if ($status === 'active') {
            $q->whereNotIn('status', ['resolved', 'closed']);
        } elseif ($status !== 'all') {
            $q->where('status', $status);
        }
        if (!empty($filters['severity'])) {
            $q->where('severity', $filters['severity']);
        }
        $list = $q->orderByRaw("case severity when 'critical' then 0 when 'high' then 1 when 'normal' then 2 else 3 end")->orderBy('id')->limit(300)->get();
        $counts = ($queue ? DB::table('support_tickets') : $this->own(DB::table('support_tickets'), $c['who']))
            ->whereNotIn('status', ['resolved', 'closed'])->selectRaw('severity, count(*) as n')->groupBy('severity')->pluck('n', 'severity');

        return view('support.index', $c + ['list' => $list, 'queue' => $queue, 'status' => $status, 'severity' => $filters['severity'] ?? null, 'counts' => $counts]);
    }

    public function store(Request $request)
    {
        $c = $this->ctx($request);
        $data = $request->validate([
            'category' => 'required|in:' . implode(',', array_keys(SupportTickets::CATEGORIES)),
            'severity' => 'required|in:' . implode(',', array_keys(SupportTickets::sla())),
            'subject' => 'required|string|max:200',
            'description' => 'required|string|max:5000',
            'page_url' => 'nullable|string|max:500',
        ]);
        $open = $this->own(DB::table('support_tickets'), $c['who'])->whereNotIn('status', ['resolved', 'closed'])->count();
        if ($open >= (int) config('pcg.support.max_open_per_person', 10)) {
            return back()->withInput()->with('error', 'You already have ' . $open . ' tickets waiting. Add to one of them instead of filing a new one.');
        }
        $id = SupportTickets::create($c['who'], $data);
        $this->audit($c, 'support.ticket_filed', $id, ['severity' => $data['severity'], 'category' => $data['category']]);

        return redirect()->route($c['prefix'] . '.show', $id)->with('success', 'Ticket ' . SupportTickets::find($id)->reference . ' filed. Support will answer here.');
    }

    public function show(Request $request, int $ticket)
    {
        $c = $this->ctx($request);
        $t = $this->ticket($c, $ticket);
        $events = DB::table('support_ticket_events')->where('ticket_id', $t->id)->when(!$c['manager'], fn ($q) => $q->where('internal', false))->orderBy('id')->get();
        $staff = $c['manager']
            ? DB::table('admin_users')->where('is_active', true)->whereIn('role', AdminPermissions::MATRIX['support.manage'])->orderBy('name')->get(['id', 'name'])
            : collect();

        return view('support.show', $c + ['t' => $t, 'events' => $events, 'sla' => SupportTickets::slaState($t), 'staff' => $staff,
            'assignee' => $t->assigned_to ? DB::table('admin_users')->where('id', $t->assigned_to)->value('name') : null]);
    }

    public function reply(Request $request, int $ticket)
    {
        $c = $this->ctx($request);
        $t = $this->ticket($c, $ticket);
        $mine = $t->requester_type === $c['who']['type'] && (int) $t->requester_id === (int) $c['who']['id'];
        $data = $request->validate(['body' => 'nullable|required_unless:action,close|string|max:5000', 'internal' => 'nullable|boolean', 'action' => 'nullable|in:reply,close']);
        if ($t->status === 'closed' && !$c['manager']) {
            return back()->with('error', 'This ticket is closed. File a new ticket if the problem came back.');
        }
        if (($data['action'] ?? 'reply') === 'close') {
            abort_unless($mine && $t->status === 'resolved', 403);
            SupportTickets::setStatus($t, 'closed', $c['who'], true, 'Closed by the person who filed it.');
            $this->audit($c, 'support.ticket_closed', $t);

            return back()->with('success', 'Ticket closed. Thank you.');
        }
        if ($c['manager'] && !$mine) {
            SupportTickets::supportReply($t, $c['who'], $data['body'], (bool) ($data['internal'] ?? false));
            $this->audit($c, !empty($data['internal']) ? 'support.ticket_noted' : 'support.ticket_replied', $t);
        } else {
            SupportTickets::requesterReply($t, $c['who'], $data['body']);
            $this->audit($c, 'support.ticket_replied', $t, ['reopened' => $t->status === 'resolved']);
        }

        return back()->with('success', !empty($data['internal']) ? 'Internal note added.' : 'Sent.');
    }

    public function status(Request $request, int $ticket)
    {
        $c = $this->ctx($request);
        abort_unless($c['manager'], 403);
        $t = $this->ticket($c, $ticket);
        $data = $request->validate(['status' => 'required|in:' . implode(',', array_keys(SupportTickets::STATUSES)), 'note' => 'nullable|string|max:2000']);
        if (!in_array($data['status'], SupportTickets::NEXT[$t->status] ?? [], true)) {
            return back()->with('error', 'A ticket that is "' . SupportTickets::STATUSES[$t->status] . '" cannot go to "' . SupportTickets::STATUSES[$data['status']] . '".');
        }
        if ($data['status'] === 'resolved' && empty($data['note'])) {
            return back()->withErrors(['note' => 'Say what was done to resolve it: the person who filed it reads this.']);
        }
        SupportTickets::setStatus($t, $data['status'], $c['who'], false, $data['note'] ?? null);
        $this->audit($c, 'support.ticket_status', $t, ['from' => $t->status, 'to' => $data['status']]);

        return back()->with('success', 'Status changed to "' . SupportTickets::STATUSES[$data['status']] . '".');
    }

    public function assign(Request $request, int $ticket)
    {
        $c = $this->ctx($request);
        abort_unless($c['manager'], 403);
        $t = $this->ticket($c, $ticket);
        $data = $request->validate(['assigned_to' => 'nullable|integer|exists:admin_users,id']);
        SupportTickets::assign($t, $data['assigned_to'] ?? null, $c['who']);
        $this->audit($c, 'support.ticket_assigned', $t, ['assigned_to' => $data['assigned_to'] ?? null]);

        return back()->with('success', 'Assignment saved.');
    }

    public function report(Request $request)
    {
        $c = $this->ctx($request);
        abort_unless($c['manager'], 403);
        $data = $request->validate(['from' => 'nullable|date', 'to' => 'nullable|date|after_or_equal:from', 'format' => 'nullable|in:csv']);
        $tz = 'Asia/Manila';
        $from = Carbon::parse($data['from'] ?? now($tz)->subDays(30)->toDateString(), $tz)->startOfDay();
        $to = Carbon::parse($data['to'] ?? now($tz)->toDateString(), $tz)->endOfDay();
        $r = SupportTickets::report($from->copy()->utc(), $to->copy()->utc());
        AdminAudit::record('support.report_viewed', null, ['from' => $from->toDateString(), 'to' => $to->toDateString(), 'csv' => isset($data['format'])]);

        if (($data['format'] ?? null) === 'csv') {
            $name = 'support-sla-' . $from->format('Ymd') . '-' . $to->format('Ymd') . '.csv';

            return response()->streamDownload(function () use ($r) {
                $out = fopen('php://output', 'w');
                fputcsv($out, ['Reference', 'Filed (Manila)', 'Category', 'Severity', 'Status', 'Response due', 'Responded', 'Response SLA', 'Resolution due', 'Resolved', 'Resolution SLA', 'Reopened']);
                $fmt = fn ($v) => $v ? Carbon::parse($v)->timezone('Asia/Manila')->format('Y-m-d H:i') : '';
                foreach ($r['tickets'] as $t) {
                    $s = SupportTickets::slaState($t);
                    // subject, description and names are left out: they may hold personal data
                    fputcsv($out, [$t->reference, $fmt($t->created_at), $t->category, $t->severity, $t->status, $fmt($t->response_due_at), $fmt($t->responded_at), $s['response'],
                        $fmt($t->resolution_due_at), $fmt($t->resolved_at), $s['resolution'], $t->reopened_count]);
                }
                fclose($out);
            }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
        }

        return view('support.report', $c + ['r' => $r, 'from' => $from, 'to' => $to]);
    }
}
