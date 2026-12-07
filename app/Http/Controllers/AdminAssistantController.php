<?php

namespace App\Http\Controllers;

use App\Services\OrgScope;
use App\Support\AdminAudit;
use App\Support\Assistant\Assistant;
use App\Support\Assistant\Generator;
use App\Support\Assistant\Knowledge;
use App\Support\Insights\Forecast;
use App\Support\MemberNotifications;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * HR side of the assistant (TOR V5 1.10) and AI oversight (TOR V5 1.9 / 1.10):
 *  - knowledge articles: drafted by HR with their source, approved by a different person, then fixed
 *    (a change is a new article that replaces the old one); retired with a reason;
 *  - "Try a question" to test answers before members rely on them;
 *  - questions members sent to HR (scoped by OrgScope through the member's serial number);
 *  - oversight: reported outputs, the model disclosure and answer quality.
 */
class AdminAssistantController extends Controller
{
    public function __construct(private OrgScope $scope)
    {
    }

    private function ready(): void
    {
        abort_unless(Knowledge::ready() && Assistant::ready(), 503, 'The HR assistant is not set up yet: run php artisan migrate.');
    }

    private function article(int $id): object
    {
        $this->ready();
        $a = DB::table('assistant_articles')->find($id);
        abort_unless($a, 404);

        return $a;
    }

    private function me(): ?int
    {
        return session('admin_user_id') ? (int) session('admin_user_id') : null;
    }

    // ------------------------------------------------------------------ articles

    public function articles()
    {
        $this->ready();
        $list = DB::table('assistant_articles')->orderByRaw("case status when 'draft' then 0 when 'approved' then 1 else 2 end")->orderByDesc('id')->get();

        return view('admin.assistant.articles', ['list' => $list, 'guides' => config('pcg_assistant.guides'), 'me' => $this->me()]);
    }

    public function create(Request $request)
    {
        $this->ready();
        $replaces = $request->integer('replaces') ? DB::table('assistant_articles')->where('id', $request->integer('replaces'))->where('status', 'approved')->first() : null;

        return view('admin.assistant.create', ['replaces' => $replaces]);
    }

    public function store(Request $request)
    {
        $this->ready();
        $data = $request->validate([
            'title' => 'required|string|max:200',
            'question_hints' => 'nullable|string|max:2000',
            'body' => 'required|string|max:6000',
            'source_document' => 'required|string|max:255',
            'section' => 'nullable|string|max:100',
            'effective_date' => 'required|date',
            'audience' => 'required|in:members,admins,all',
            'replaces_id' => 'nullable|integer',
        ]);
        if (!empty($data['replaces_id']) && !DB::table('assistant_articles')->where('id', $data['replaces_id'])->where('status', 'approved')->exists()) {
            return back()->withInput()->with('error', 'Only an approved article can be replaced.');
        }
        $id = DB::table('assistant_articles')->insertGetId($data + ['status' => 'draft', 'drafted_by' => $this->me(), 'created_at' => now(), 'updated_at' => now()]);
        AdminAudit::record('assistant.article_drafted', 'assistant_article:' . $id);

        return redirect()->route('admin.assistant.show', $id)->with('success', 'Draft saved. Another HR officer must check it against the source and approve it before the assistant uses it.');
    }

    public function show(int $article)
    {
        $a = $this->article($article);
        $names = DB::table('admin_users')->whereIn('id', array_filter([$a->drafted_by, $a->approved_by, $a->retired_by]) ?: [0])->pluck('name', 'id');

        return view('admin.assistant.show', ['a' => $a, 'names' => $names, 'me' => $this->me(),
            'replaces' => $a->replaces_id ? DB::table('assistant_articles')->find($a->replaces_id) : null]);
    }

    public function approve(int $article)
    {
        $a = $this->article($article);
        if ($a->status !== 'draft') {
            return back()->with('error', 'Only a draft can be approved.');
        }
        if (!$this->me() || (int) $a->drafted_by === $this->me()) {
            return back()->with('error', 'The person who drafted an article cannot approve it. Ask another HR officer with an admin account.');
        }
        DB::transaction(function () use ($a) {
            DB::table('assistant_articles')->where('id', $a->id)->update(['status' => 'approved', 'approved_by' => $this->me(), 'approved_at' => now(), 'updated_at' => now()]);
            if ($a->replaces_id) {
                DB::table('assistant_articles')->where('id', $a->replaces_id)->where('status', 'approved')->update([
                    'status' => 'retired', 'retired_by' => $this->me(), 'retired_at' => now(), 'retire_reason' => 'Replaced by article ' . $a->id, 'updated_at' => now(),
                ]);
            }
        });
        AdminAudit::record('assistant.article_approved', 'assistant_article:' . $a->id, ['replaces' => $a->replaces_id]);

        return back()->with('success', 'Approved. The assistant now answers from this article.');
    }

    public function retire(Request $request, int $article)
    {
        $a = $this->article($article);
        $data = $request->validate(['reason' => 'required|string|max:500']);
        if ($a->status === 'retired') {
            return back()->with('error', 'Already retired.');
        }
        DB::table('assistant_articles')->where('id', $a->id)->update(['status' => 'retired', 'retired_by' => $this->me(), 'retired_at' => now(), 'retire_reason' => $data['reason'], 'updated_at' => now()]);
        AdminAudit::record('assistant.article_retired', 'assistant_article:' . $a->id);

        return back()->with('success', 'Retired. The assistant no longer uses it.');
    }

    // ------------------------------------------------------------------ trying it out

    public function tryForm()
    {
        $this->ready();

        return view('admin.assistant.try', ['result' => null, 'question' => '', 'audience' => 'members', 'hits' => []]);
    }

    public function tryAsk(Request $request)
    {
        $this->ready();
        $data = $request->validate(['question' => 'required|string|max:500', 'audience' => 'required|in:members,admins']);
        $result = Assistant::answer($data['question'], null, $data['audience']);
        Assistant::log($data['question'], $result, null, $this->me());
        AdminAudit::record('assistant.tried', null, ['kind' => $result['kind']]);

        return view('admin.assistant.try', ['result' => $result, 'question' => $data['question'], 'audience' => $data['audience'],
            'hits' => Knowledge::search($data['question'], $data['audience'], 5), 'minScore' => (float) config('pcg.ai.assistant.min_score')]);
    }

    // ------------------------------------------------------------------ questions sent to HR

    private function escalationQuery()
    {
        $q = DB::table('assistant_escalations');
        if ($this->scope->unitIds() !== null) {
            $q->whereIn('serial_number', $this->scope->personnelQuery()->pluck('serial_number')->all() ?: ['-']);
        }

        return $q;
    }

    public function escalations()
    {
        $this->ready();
        $list = $this->escalationQuery()->orderByRaw("case status when 'open' then 0 else 1 end")->orderByDesc('id')->limit(200)->get();
        $users = DB::table('users')->whereIn('id', $list->pluck('user_id')->unique()->all() ?: [0])->get(['id', 'name', 'rank', 'serial_number', 'mother_unit'])->keyBy('id');

        return view('admin.assistant.escalations', ['list' => $list, 'users' => $users]);
    }

    public function reply(Request $request, int $escalation)
    {
        $this->ready();
        $e = $this->escalationQuery()->where('id', $escalation)->first();
        abort_unless($e, 404);
        $data = $request->validate(['reply' => 'required|string|max:3000']);
        DB::table('assistant_escalations')->where('id', $e->id)->update(['status' => 'answered', 'reply' => $data['reply'], 'answered_by' => $this->me(), 'answered_at' => now(), 'updated_at' => now()]);
        MemberNotifications::send((int) $e->user_id, 'assistant', 'HR answered your question', mb_substr($data['reply'], 0, 180), route('assistant'));
        AdminAudit::record('assistant.escalation_answered', 'assistant_escalation:' . $e->id);

        return back()->with('success', 'Answer sent. The member sees it on the HR assistant page and in notifications.');
    }

    // ------------------------------------------------------------------ oversight

    public function oversight()
    {
        $this->ready();
        $feedback = Schema::hasTable('ai_feedback') ? DB::table('ai_feedback')->orderByRaw("case status when 'open' then 0 else 1 end")->orderByDesc('id')->limit(200)->get() : collect();
        $since = now()->subDays(30);
        $kinds = DB::table('assistant_messages')->where('created_at', '>=', $since)->selectRaw('kind, count(*) as n')->groupBy('kind')->pluck('n', 'kind');
        $unknown = DB::table('assistant_messages')->where('kind', 'unknown')->where('created_at', '>=', $since)->orderByDesc('id')->limit(20)->pluck('question');
        $messages = DB::table('assistant_messages')->whereIn('id', $feedback->where('source', 'assistant')->pluck('reference')->map(fn ($r) => (int) $r)->all() ?: [0])->get()->keyBy('id');
        AdminAudit::record('ai.oversight_viewed');

        return view('admin.assistant.oversight', [
            'feedback' => $feedback, 'messages' => $messages, 'kinds' => $kinds, 'unknown' => $unknown, 'generator' => Generator::status(),
            'models' => [
                ['name' => Forecast::MODEL, 'version' => Forecast::VERSION, 'purpose' => 'Trend and 80% prediction interval on monthly counts (insights page)', 'method' => 'Ordinary least squares, written in PHP in this system'],
                ['name' => Knowledge::MODEL, 'version' => Knowledge::VERSION, 'purpose' => 'Finds the approved article or system guide that answers a question', 'method' => 'BM25 keyword ranking, written in PHP in this system'],
            ],
            'retention' => (int) config('pcg.ai.assistant.retention_days', 180),
            'oldest' => DB::table('assistant_messages')->min('created_at'),
        ]);
    }

    public function review(Request $request, int $feedback)
    {
        abort_unless(Schema::hasTable('ai_feedback'), 503);
        $f = DB::table('ai_feedback')->find($feedback);
        abort_unless($f, 404);
        $data = $request->validate(['review_note' => 'required|string|max:1000']);
        DB::table('ai_feedback')->where('id', $f->id)->update(['status' => 'reviewed', 'reviewed_by' => $this->me(), 'review_note' => $data['review_note'], 'reviewed_at' => now(), 'updated_at' => now()]);
        AdminAudit::record('ai.output_reviewed', 'ai_feedback:' . $f->id);

        return back()->with('success', 'Marked as reviewed.');
    }
}
