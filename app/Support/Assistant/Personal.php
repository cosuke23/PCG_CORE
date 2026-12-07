<?php

namespace App\Support\Assistant;

use App\Support\DocumentReview;
use App\Support\DutyRoster;
use App\Support\LeaveCredits;
use App\Support\LeaveTypes;
use App\Support\Review201;
use App\Support\SoiLock;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

/**
 * Answers about the member's OWN records (TOR V5 1.10 "personalized queries"). Every lookup takes
 * the signed-in user object; nothing here accepts a serial number, name or id from the question,
 * so another person's record cannot be reached however the question is worded.
 * Shows status only; never submits, changes or decides anything.
 */
class Personal
{
    private const FIRST_PERSON = '/\b(my|mine|i|i\'m|im|am i|me|ko|ako|akin|aking)\b/';

    /** @return string|null the intent, or null when the question is not about the member's own records */
    public static function intent(string $q): ?string
    {
        $q = mb_strtolower($q);
        $mine = (bool) preg_match(self::FIRST_PERSON, $q) || str_contains($q, 'status');
        if (!$mine) {
            return null;
        }
        $how = (bool) preg_match('/^\s*(how (do|can|to|should|does)|paano|where|saan)\b/', $q);

        return match (true) {
            (bool) preg_match('/\b(leave|credits?)\b/', $q) && (bool) preg_match('/\b(balance|credits?|left|remaining|how many|ilan|natitira)\b/', $q) && !$how => 'leave_balance',
            (bool) preg_match('/\bleave\b/', $q) && (bool) preg_match('/\b(status|approved|decided|pending|declined|request|requests|application)\b/', $q) && !$how => 'leave_status',
            (bool) preg_match('/\b201\b/', $q) && !$how => 'files_201',
            (bool) preg_match('/\b(documents?|clearances?|nbi|requirements?)\b/', $q) && !$how => 'documents',
            (bool) preg_match('/\b(soi|statement of information)\b/', $q) && (bool) preg_match('/\b(status|submitted|submit|locked|done)\b/', $q) => 'soi',
            (bool) preg_match('/\b(ete|end of (my )?(term|enlistment)|enlistment|re-?enlist\w*)\b/', $q) => 'ete',
            (bool) preg_match('/\bdut(y|ies)\b/', $q) && !$how => 'duties',
            default => null,
        };
    }

    /** @return array{text: string, sources: array, links: array} */
    public static function answer(string $intent, object $user): array
    {
        return match ($intent) {
            'leave_balance' => self::leaveBalance($user),
            'leave_status' => self::leaveStatus($user),
            'documents' => self::documents($user),
            'files_201' => self::files201($user),
            'soi' => self::soi($user),
            'ete' => self::ete($user),
            'duties' => self::duties($user),
        };
    }

    private static function link(string $route, string $label): array
    {
        return Route::has($route) ? [[$label, route($route)]] : [];
    }

    private static function d($v): string
    {
        return $v ? Carbon::parse($v)->format('F j, Y') : '—';
    }

    private static function leaveBalance(object $user): array
    {
        if (!Schema::hasTable('leave_credit_entries')) {
            return ['text' => 'Leave credits are not set up in the HRMIS yet.', 'sources' => ['record' => 'leave_credit_entries'], 'links' => []];
        }
        $lines = [];
        foreach (LeaveCredits::balances((int) $user->id) as $pool => $b) {
            if (!in_array($pool, ['annual', 'rnr'], true)) {
                continue;   // solo parent and VAWC stay on the Leave page, not in a chat transcript
            }
            $lines[] = $b['set']
                ? $b['label'] . ': ' . LeaveCredits::fmt($b['available']) . ' available' . ($b['held'] ? ' (' . LeaveCredits::fmt($b['held']) . ' held by requests waiting for a decision)' : '')
                : $b['label'] . ': not set up yet. Your unit sets your opening balance.';
        }

        return ['text' => "From your leave record today:\n" . implode("\n", $lines) . "\nOther kinds of leave are on the Leave page.",
            'sources' => ['record' => 'leave_credit_entries, leave_requests'], 'links' => self::link('leave.index', 'Open Leave')];
    }

    private static function leaveStatus(object $user): array
    {
        $rows = Schema::hasTable('leave_requests')
            ? DB::table('leave_requests')->where('user_id', $user->id)->orderByDesc('id')->limit(3)->get(['leave_type', 'start_date', 'end_date', 'days', 'status', 'reviewed_at'])
            : collect();
        if ($rows->isEmpty()) {
            return ['text' => 'You have no leave requests in the HRMIS.', 'sources' => ['record' => 'leave_requests'], 'links' => self::link('leave.index', 'File leave')];
        }
        $lines = $rows->map(fn ($r) => LeaveTypes::label($r->leave_type) . ', ' . self::d($r->start_date) . ' to ' . self::d($r->end_date)
            . ' (' . rtrim(rtrim((string) $r->days, '0'), '.') . ' days): ' . ucfirst(strtolower((string) $r->status)));

        return ['text' => "Your latest leave requests:\n" . $lines->implode("\n"), 'sources' => ['record' => 'leave_requests'], 'links' => self::link('leave.index', 'Open Leave')];
    }

    private static function documents(object $user): array
    {
        $row = DocumentReview::rowFor($user);
        if (!$row) {
            return ['text' => 'You have not uploaded your required documents yet.', 'sources' => ['record' => 'personnel_data'], 'links' => self::link('upload.documents', 'Open Required documents')];
        }
        $returned = DocumentReview::returned((string) $user->serial_number);
        $text = match (true) {
            DocumentReview::awaitingReview($row) => 'Your required documents are waiting for your unit checker\'s review. The page stays locked until then.',
            (bool) $returned => 'Your unit checker returned ' . count($returned) . ' item(s). Open the page to see the comments and upload them again.',
            default => 'Your required documents were reviewed. Accepted documents stay locked; empty boxes and expired clearances can be filled.',
        };

        return ['text' => $text, 'sources' => ['record' => 'personnel_data, rejected_documents'], 'links' => self::link('upload.documents', 'Open Required documents')];
    }

    private static function files201(object $user): array
    {
        $row = Review201::rowFor($user);
        if (!$row) {
            return ['text' => 'You have not uploaded your 201 file yet.', 'sources' => ['record' => 'personnel_201_files'], 'links' => self::link('upload.201', 'Open 201 files')];
        }
        $returned = Review201::returned((string) $user->serial_number);
        $text = match (true) {
            Review201::awaitingReview($row) => 'Your 201 file is waiting for review. It stays locked until then.',
            (bool) $returned => count($returned) . ' section(s) of your 201 file were returned. Open the page to see the comments.',
            default => 'Your 201 file was reviewed. Only empty sections can be filled.',
        };

        return ['text' => $text, 'sources' => ['record' => 'personnel_201_files, rejected_documents'], 'links' => self::link('upload.201', 'Open 201 files')];
    }

    private static function soi(object $user): array
    {
        $at = SoiLock::submittedAt($user);

        return ['text' => $at
            ? 'You submitted your SOI on ' . $at->format('F j, Y') . '. It is read-only now; your Adjutant or HR Unit Admin can reopen it if something must change.'
            : 'Your SOI is not submitted yet. Finish the six steps and answer Yes on the last one to submit it.',
            'sources' => ['record' => 'users.soi_submitted_at'], 'links' => self::link('profile', 'Open the SOI')];
    }

    private static function ete(object $user): array
    {
        if (($user->registration_type ?? '') !== 'non_officer') {
            return ['text' => 'An end of term of enlistment (ETE) applies to non-officers; your account is not registered as a non-officer.', 'sources' => ['record' => 'users.registration_type'], 'links' => []];
        }
        if (empty($user->ete)) {
            return ['text' => 'No ETE date is recorded on your account. Ask HR to check it.', 'sources' => ['record' => 'users.ete'], 'links' => []];
        }
        $days = (int) floor(Carbon::today('Asia/Manila')->diffInDays(Carbon::parse($user->ete), false));

        return ['text' => 'Your ETE on record is ' . self::d($user->ete) . ($days >= 0 ? " ({$days} days from today)." : '.') . ' For re-enlistment requirements, ask your HR office.',
            'sources' => ['record' => 'users.ete'], 'links' => []];
    }

    private static function duties(object $user): array
    {
        $list = DutyRoster::ready() ? DutyRoster::upcomingFor((int) $user->id)->take(5) : collect();
        if ($list->isEmpty()) {
            return ['text' => 'You have no upcoming duties on the roster.', 'sources' => ['record' => 'duty_assignments'], 'links' => self::link('duties', 'Open My duties')];
        }
        $lines = $list->map(fn ($d) => self::d($d->duty_date) . ', ' . (DutyRoster::SHIFTS[$d->shift] ?? $d->shift) . ': ' . $d->post);

        return ['text' => "Your next duties:\n" . $lines->implode("\n"), 'sources' => ['record' => 'duty_assignments'], 'links' => self::link('duties', 'Open My duties')];
    }
}
