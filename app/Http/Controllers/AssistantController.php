<?php

namespace App\Http\Controllers;

use App\Support\Assistant\Assistant;
use App\Support\Assistant\Generator;
use App\Support\Assistant\Knowledge;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;

/**
 * The member's HR assistant (TOR V5 1.10, docs/AI_ANALYTICS_AND_ASSISTANT.md). Questions and answers
 * are kept for the retention period; a member sees only their own. "Ask HR" sends a question the
 * assistant could not answer to an HR officer; "Report" flags a wrong or harmful answer.
 */
class AssistantController extends Controller
{
    private function ready(): void
    {
        abort_unless(Assistant::ready(), 503, 'The HR assistant is not set up yet: run php artisan migrate.');
    }

    private function own(Request $request, int $id): object
    {
        $this->ready();
        $m = DB::table('assistant_messages')->where('id', $id)->where('user_id', $request->user()->id)->first();
        abort_unless($m, 404);

        return $m;
    }

    /** Title, source, section and effective date of what an answer quoted (from the stored ids). */
    public static function sourceDetails(object $message): array
    {
        $ids = json_decode((string) $message->sources, true) ?: [];
        $out = [];
        $guides = config('pcg_assistant.guides');
        foreach ($ids as $id) {
            if (str_starts_with((string) $id, 'guide:') && isset($guides[substr($id, 6)])) {
                $g = $guides[substr($id, 6)];
                $out[] = ['title' => $g['title'], 'source' => config('pcg_assistant.source'), 'section' => $g['section'], 'effective' => config('pcg_assistant.effective_date'),
                    'link' => $g['route'] && Route::has($g['route']) ? [$g['link'], route($g['route'])] : null];
            } elseif (str_starts_with((string) $id, 'article:') && Knowledge::ready()) {
                $a = DB::table('assistant_articles')->find((int) substr($id, 8));
                if ($a) {
                    $out[] = ['title' => $a->title, 'source' => $a->source_document, 'section' => $a->section, 'effective' => (string) $a->effective_date,
                        'link' => null, 'retired' => $a->status === 'retired'];
                }
            } elseif ($message->kind === 'personal') {
                $out[] = ['title' => 'Your HRMIS record', 'source' => (string) $id, 'section' => null, 'effective' => substr((string) $message->created_at, 0, 16), 'link' => null];
            }
        }

        return $out;
    }

    public function index(Request $request)
    {
        $this->ready();
        $user = $request->user();
        $messages = DB::table('assistant_messages')->where('user_id', $user->id)->orderByDesc('id')->limit(10)->get()->reverse()->values();
        $escalated = DB::table('assistant_escalations')->where('user_id', $user->id)->pluck('message_id')->filter()->flip();
        $escalations = DB::table('assistant_escalations')->where('user_id', $user->id)->orderByDesc('id')->limit(10)->get();
        $reported = DB::table('ai_feedback')->where('source', 'assistant')->where('reporter', 'member: ' . $user->id)->pluck('reference')->flip();

        return view('applicant.assistant', [
            'messages' => $messages, 'escalated' => $escalated, 'escalations' => $escalations, 'reported' => $reported,
            'last' => session('assistant_last'), 'generator' => Generator::status(),
            'retention' => (int) config('pcg.ai.assistant.retention_days', 180), 'hrContact' => config('pcg.ai.assistant.hr_contact'),
            'suggestions' => ['How many leave credits do I have?', 'What is the status of my leave request?', 'How do I file leave?', 'Are my documents reviewed?', 'Is my SOI submitted?', 'How do I request a certificate?'],
        ]);
    }

    public function ask(Request $request)
    {
        $this->ready();
        $data = $request->validate(['question' => 'required|string|max:500']);
        $user = $request->user();
        $answer = Assistant::answer($data['question'], $user, 'members');
        $id = Assistant::log($data['question'], $answer, (int) $user->id, null);
        Log::channel('audit')->info('assistant.asked', ['message_id' => $id, 'kind' => $answer['kind'], 'intent' => $answer['intent'], 'generated' => $answer['generated']]);

        return redirect()->to(route('assistant') . '#m' . $id)->with('assistant_last', ['id' => $id, 'links' => $answer['links'], 'related' => $answer['related']]);
    }

    public function escalate(Request $request, int $message)
    {
        $m = $this->own($request, $message);
        $data = $request->validate(['note' => 'nullable|string|max:1000']);
        $user = $request->user();
        if (!DB::table('assistant_escalations')->where('message_id', $m->id)->exists()) {
            $id = DB::table('assistant_escalations')->insertGetId([
                'message_id' => $m->id, 'user_id' => $user->id, 'serial_number' => $user->serial_number, 'question' => $m->question,
                'note' => $data['note'] ?? null, 'status' => 'open', 'created_at' => now(), 'updated_at' => now(),
            ]);
            Log::channel('audit')->info('assistant.escalated', ['escalation_id' => $id]);
        }

        return redirect()->to(route('assistant') . '#m' . $m->id)->with('success', 'Your question was sent to HR. Their answer will appear here and in your notifications.');
    }

    public function report(Request $request, int $message)
    {
        $m = $this->own($request, $message);
        $data = $request->validate(['reason' => 'required|string|max:1000']);
        $id = DB::table('ai_feedback')->insertGetId([
            'source' => 'assistant', 'reference' => (string) $m->id, 'reporter' => 'member: ' . $request->user()->id,
            'reason' => $data['reason'], 'status' => 'open', 'created_at' => now(), 'updated_at' => now(),
        ]);
        Log::channel('audit')->info('ai.output_reported', ['feedback_id' => $id, 'source' => 'assistant']);

        return redirect()->to(route('assistant') . '#m' . $m->id)->with('success', 'Thank you. The answer was reported for review.');
    }
}
