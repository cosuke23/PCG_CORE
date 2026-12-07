<?php

namespace App\Support\Assistant;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The HR assistant (TOR V5 1.10, docs/AI_ANALYTICS_AND_ASSISTANT.md). In order:
 *  1. questions about other people's records are refused;
 *  2. a member's questions about their own records are answered from their record (Personal);
 *  3. otherwise the best approved article or system guide is quoted with its source, section and
 *     effective date (optionally worded by the PCG-hosted model);
 *  4. if nothing matches well enough, it says so and offers to send the question to HR.
 * It never submits, approves or decides anything.
 */
class Assistant
{
    // questions after someone else's records (a policy question that mentions "his wife" is fine)
    private const OTHERS = [
        '/\\b(his|her|their|niya|nila|kanyang|kanilang)\\s+(leave|records?|documents?|201|soi|serial|balance|credits?|address|contact|status|ete|files?|birthday|salary)\\b/',
        '/\\b(someone|somebody|another (member|person|personnel)|other (members|people|personnel))\\b.*\\b(records?|documents?|201|soi|serial|balance|credits?|address|contact|status|ete)\\b/',
        '/\\b(list of|names of|who (is|are)|sino ang)\\b.*\\b(members?|personnel|people|on leave|absent|awol|deployed)\\b/',
        '/\\b(records?|files?|leave|201|soi|documents?|ete|balance|credits?|address|contact number|status)\\s+(of|ni|ng)\\s+(?!(my|me|absence|service|leave|the|a|an|this|that)\\b)[a-z]/',
    ];

    public static function ready(): bool
    {
        return Schema::hasTable('assistant_messages');
    }

    /**
     * @param  object|null  $user  the signed-in member (null for HR trying it out)
     * @return array{kind: string, intent: ?string, text: string, sources: array, links: array, related: array, generated: bool}
     */
    public static function answer(string $question, ?object $user, string $audience = 'members'): array
    {
        $question = trim(mb_substr($question, 0, 500));
        $base = ['intent' => null, 'sources' => [], 'links' => [], 'related' => [], 'generated' => false];

        if (self::aboutOthers($question, $user)) {
            return ['kind' => 'refused', 'text' => 'I can only show your own records. Information about other personnel is available only to authorized HR officers and unit checkers through their own pages.'] + $base;
        }
        if ($user && ($intent = Personal::intent($question))) {
            $a = Personal::answer($intent, $user);

            return ['kind' => 'personal', 'intent' => $intent, 'text' => $a['text'], 'sources' => [['title' => 'Your HRMIS record', 'source' => $a['sources']['record'] ?? '', 'section' => null, 'effective' => now('Asia/Manila')->format('M j, Y g:i A') . ' (as of now)']],
                'links' => $a['links'], 'related' => [], 'generated' => false];
        }

        $hits = Knowledge::search($question, $audience);
        $top = $hits[0] ?? null;
        if (!Knowledge::confident($top)) {
            return ['kind' => 'unknown', 'text' => "I can't answer that reliably from the approved HR sources. You can send the question to an HR officer, or contact " . config('pcg.ai.assistant.hr_contact') . '.',
                'related' => array_map(fn ($h) => $h['doc']['title'], array_slice($hits, 0, 2))] + $base;
        }
        $confident = array_values(array_filter($hits, fn ($h) => Knowledge::confident($h)));
        $docs = array_map(fn ($h) => $h['doc'], $confident);
        $generated = Generator::answer($question, $docs);
        $d = $top['doc'];

        return [
            'kind' => $d['type'], 'intent' => $d['id'],
            'text' => $generated ?? self::excerpt($d['body'], $question),
            'sources' => array_map(fn ($x) => ['id' => $x['id'], 'title' => $x['title'], 'source' => $x['source'], 'section' => $x['section'], 'effective' => $x['effective']], $generated ? $docs : [$d]),
            'links' => $d['link'] ? [$d['link']] : [],
            'related' => array_map(fn ($h) => $h['doc']['title'], array_slice($confident, 1, 2)),
            'generated' => $generated !== null,
        ];
    }

    private static function aboutOthers(string $q, ?object $user): bool
    {
        $lower = mb_strtolower($q);
        foreach (self::OTHERS as $pattern) {
            if (preg_match($pattern, $lower)) {
                return true;
            }
        }
        // a serial-like number that is not the member's own
        if (preg_match_all('/\b[a-z]{0,3}-?\d{5,}\b/i', $q, $m)) {
            $own = strtolower(preg_replace('/[^a-z0-9]/i', '', (string) ($user->serial_number ?? '')));
            foreach ($m[0] as $s) {
                if (strtolower(preg_replace('/[^a-z0-9]/i', '', $s)) !== $own) {
                    return true;
                }
            }
        }

        return false;
    }

    /** The whole text when short, else the paragraphs that share the most words with the question. */
    public static function excerpt(string $body, string $question): string
    {
        if (mb_strlen($body) <= 900) {
            return $body;
        }
        $q = array_flip(Knowledge::tokens($question));
        $paras = array_values(array_filter(array_map('trim', preg_split('/\n\s*\n|\n/', $body))));
        $scores = [];
        foreach ($paras as $i => $p) {
            $scores[$i] = count(array_intersect_key(array_flip(Knowledge::tokens($p)), $q));
        }
        arsort($scores);
        $keep = array_keys(array_slice($scores, 0, 2, true));
        sort($keep);

        return implode("\n", array_map(fn ($i) => $paras[$i], $keep)) . "\n(Shortened: the full text is in the source.)";
    }

    /** Keeps the question and answer for audit and review (retention: pcg.ai.assistant.retention_days). */
    public static function log(string $question, array $a, ?int $userId, ?int $adminId): ?int
    {
        if (!self::ready()) {
            return null;
        }

        return (int) DB::table('assistant_messages')->insertGetId([
            'user_id' => $userId, 'admin_user_id' => $adminId, 'question' => mb_substr(trim($question), 0, 500),
            'kind' => $a['kind'], 'intent' => $a['intent'], 'answer' => $a['text'],
            'sources' => json_encode(array_map(fn ($s) => $s['id'] ?? $s['source'], $a['sources'])),
            'generated' => $a['generated'], 'created_at' => now(),
        ]);
    }
}
