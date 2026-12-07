<?php

namespace App\Support;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Support ticketing for the SLA (docs/SUPPORT_AND_TRAINING.md). Members, unit checkers and admins file
 * tickets and see their own; support staff (capability support.manage) see all of them and move them
 * through open -> acknowledged -> in_progress -> resolved -> closed. Response and resolution due times
 * come from config('pcg.support.sla') when the ticket is filed (proposals until the SLA sets them).
 * Every reply, note and status change is a row in support_ticket_events; nothing is edited or deleted.
 */
class SupportTickets
{
    public const CATEGORIES = [
        'access' => 'Signing in or account access',
        'error' => 'An error or a page that does not work',
        'data' => 'Wrong or missing data',
        'request' => 'Request (new account, change, report)',
        'question' => 'How do I...?',
        'other' => 'Something else',
    ];

    public const STATUSES = [
        'open' => 'Waiting for support',
        'acknowledged' => 'Seen by support',
        'in_progress' => 'Being worked on',
        'resolved' => 'Resolved',
        'closed' => 'Closed',
    ];

    /** Which status may follow which, for support staff. */
    public const NEXT = [
        'open' => ['acknowledged', 'in_progress', 'resolved'],
        'acknowledged' => ['in_progress', 'resolved'],
        'in_progress' => ['resolved'],
        'resolved' => ['closed', 'in_progress'],
        'closed' => ['in_progress'],
    ];

    public static function ready(): bool
    {
        return Schema::hasTable('support_tickets') && Schema::hasTable('support_ticket_events');
    }

    /** @return array<string, array{label:string, response_hours:int, resolution_hours:int}> */
    public static function sla(): array
    {
        return (array) config('pcg.support.sla');
    }

    public static function severities(): array
    {
        return array_map(fn ($s) => $s['label'], self::sla());
    }

    /**
     * @param  array{type:string, id:?int, name:string}  $who
     * @param  array{category:string, severity:string, subject:string, description:string, page_url?:?string}  $data
     */
    public static function create(array $who, array $data): int
    {
        $now = now();
        $sla = self::sla()[$data['severity']];
        $id = DB::transaction(function () use ($who, $data, $now, $sla) {
            $id = DB::table('support_tickets')->insertGetId([
                'requester_type' => $who['type'], 'requester_id' => $who['id'], 'requester_name' => mb_substr($who['name'], 0, 150),
                'category' => $data['category'], 'severity' => $data['severity'], 'subject' => $data['subject'], 'description' => $data['description'],
                'page_url' => $data['page_url'] ?? null, 'status' => 'open',
                'response_due_at' => $now->copy()->addHours((int) $sla['response_hours']),
                'resolution_due_at' => $now->copy()->addHours((int) $sla['resolution_hours']),
                'created_at' => $now, 'updated_at' => $now,
            ]);
            DB::table('support_tickets')->where('id', $id)->update(['reference' => 'HD-' . $now->format('Y') . '-' . str_pad((string) $id, 5, '0', STR_PAD_LEFT)]);
            self::event($id, $who, 'created', null, null, 'open');

            return $id;
        });
        if (in_array($data['severity'], (array) config('pcg.support.alert_severities', []), true)) {
            $t = self::find($id);
            Monitor::alert('support-ticket:' . $id, 'Support ticket ' . $t->reference . ' (' . $data['severity'] . ')', [
                'A ' . $data['severity'] . ' support ticket was filed: ' . $t->reference . '.',
                'Category: ' . (self::CATEGORIES[$data['category']] ?? $data['category']) . '.',
                'Response due ' . Carbon::parse($t->response_due_at)->timezone('Asia/Manila')->format('M j, Y g:i A') . ' (Manila).',
                'Open it in the console: Support tickets.',
            ], 0);
        }

        return $id;
    }

    public static function find(int $id): ?object
    {
        return DB::table('support_tickets')->find($id);
    }

    public static function event(int $ticketId, array $who, string $kind, ?string $body = null, ?string $from = null, ?string $to = null, bool $internal = false): void
    {
        DB::table('support_ticket_events')->insert([
            'ticket_id' => $ticketId, 'actor_type' => $who['type'], 'actor_id' => $who['id'], 'actor_name' => mb_substr($who['name'], 0, 150),
            'kind' => $kind, 'body' => $body, 'from_status' => $from, 'to_status' => $to, 'internal' => $internal, 'created_at' => now(),
        ]);
    }

    /** The requester writes again; a reply on a resolved ticket reopens it. */
    public static function requesterReply(object $t, array $who, string $body): void
    {
        DB::transaction(function () use ($t, $who, $body) {
            self::event($t->id, $who, 'reply', $body);
            if ($t->status === 'resolved') {
                self::setStatus($t, 'in_progress', $who, true);
            } else {
                DB::table('support_tickets')->where('id', $t->id)->update(['updated_at' => now()]);
            }
        });
    }

    /** Support replies (or adds an internal note). The first visible reply counts as the response. */
    public static function supportReply(object $t, array $who, string $body, bool $internal): void
    {
        DB::transaction(function () use ($t, $who, $body, $internal) {
            self::event($t->id, $who, $internal ? 'note' : 'reply', $body, null, null, $internal);
            $u = ['updated_at' => now()];
            if (!$internal && !$t->responded_at) {
                $u['responded_at'] = now();
            }
            if (!$internal && $t->status === 'open') {
                $u['status'] = 'acknowledged';
                self::event($t->id, $who, 'status', null, 'open', 'acknowledged');
            }
            DB::table('support_tickets')->where('id', $t->id)->update($u);
        });
        if (!$internal) {
            self::notifyRequester($t, 'Support replied to ' . $t->reference, mb_substr($body, 0, 180));
        }
    }

    public static function setStatus(object $t, string $to, array $who, bool $reopen = false, ?string $note = null): void
    {
        $now = now();
        $u = ['status' => $to, 'updated_at' => $now];
        if (!$t->responded_at && $who['type'] === 'admin' && !$reopen) {
            $u['responded_at'] = $now;
        }
        if ($to === 'resolved') {
            $u['resolved_at'] = $now;
        }
        if ($to === 'closed') {
            $u['closed_at'] = $now;
        }
        if (in_array($t->status, ['resolved', 'closed'], true) && $to === 'in_progress') {
            $u['reopened_count'] = (int) $t->reopened_count + 1;
            $u['resolved_at'] = null;
            $u['closed_at'] = null;
        }
        DB::table('support_tickets')->where('id', $t->id)->update($u);
        self::event($t->id, $who, 'status', $note, $t->status, $to);
        if (!$reopen || $who['type'] === 'admin') {
            self::notifyRequester($t, $t->reference . ': ' . self::STATUSES[$to], $note ? mb_substr($note, 0, 180) : null);
        }
    }

    public static function assign(object $t, ?int $adminId, array $who): void
    {
        DB::table('support_tickets')->where('id', $t->id)->update(['assigned_to' => $adminId, 'updated_at' => now()]);
        $name = $adminId ? (DB::table('admin_users')->where('id', $adminId)->value('name') ?? 'Admin #' . $adminId) : 'nobody';
        self::event($t->id, $who, 'assigned', 'Assigned to ' . $name, null, null, true);
    }

    /** Members get a bell notification; checkers and admins see the ticket on their support page. */
    private static function notifyRequester(object $t, string $title, ?string $body): void
    {
        if ($t->requester_type === 'member' && $t->requester_id) {
            MemberNotifications::send((int) $t->requester_id, 'support', $title, $body, route('support.show', $t->id));
        }
    }

    /**
     * SLA state of one ticket: met, breached, due (not yet, still running) for response and resolution.
     *
     * @return array{response: string, resolution: string}
     */
    public static function slaState(object $t, ?Carbon $now = null): array
    {
        $now ??= now();
        $state = function ($done, $due) use ($now) {
            if (!$due) {
                return 'none';
            }
            $due = Carbon::parse($due);
            if ($done) {
                return Carbon::parse($done)->lte($due) ? 'met' : 'breached';
            }

            return $now->gt($due) ? 'breached' : 'running';
        };

        return [
            'response' => $state($t->responded_at, $t->response_due_at),
            'resolution' => $state($t->resolved_at ?? ($t->status === 'closed' ? $t->closed_at : null), $t->resolution_due_at),
        ];
    }

    /** SLA report for tickets filed in [from, to]: per severity counts, met and breached. */
    public static function report(Carbon $from, Carbon $to): array
    {
        $tickets = DB::table('support_tickets')->whereBetween('created_at', [$from, $to])->get();
        $rows = [];
        foreach (array_keys(self::sla()) as $sev) {
            $list = $tickets->where('severity', $sev);
            $states = $list->map(fn ($t) => self::slaState($t));
            $resolvedHours = $list->filter(fn ($t) => $t->resolved_at)->map(fn ($t) => Carbon::parse($t->created_at)->diffInMinutes(Carbon::parse($t->resolved_at)) / 60);
            $rows[$sev] = [
                'filed' => $list->count(),
                'open' => $list->whereNotIn('status', ['resolved', 'closed'])->count(),
                'response_met' => $states->where('response', 'met')->count(),
                'response_breached' => $states->where('response', 'breached')->count(),
                'resolution_met' => $states->where('resolution', 'met')->count(),
                'resolution_breached' => $states->where('resolution', 'breached')->count(),
                'avg_resolution_hours' => $resolvedHours->isEmpty() ? null : round($resolvedHours->avg(), 1),
            ];
        }

        return ['rows' => $rows, 'tickets' => $tickets, 'by_category' => $tickets->groupBy('category')->map->count()->sortDesc()];
    }

    public static function log(string $action, object|int $t, array $extra = []): void
    {
        Log::channel('audit')->info($action, ['ticket_id' => is_object($t) ? $t->id : $t] + $extra);
    }
}
