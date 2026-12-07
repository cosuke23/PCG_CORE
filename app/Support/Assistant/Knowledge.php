<?php

namespace App\Support\Assistant;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

/**
 * What the HR assistant may quote (TOR V5 1.10): HR articles approved by a second person
 * (assistant_articles, status approved) and the built-in guides on using this system
 * (config/pcg_assistant.php). Searched with BM25 over title, other phrasings and text.
 * Draft and retired articles are never searched.
 */
class Knowledge
{
    public const MODEL = 'assistant-retrieval';
    public const VERSION = '1.0';

    private const STOP = ['a', 'an', 'the', 'is', 'are', 'am', 'was', 'be', 'to', 'of', 'in', 'on', 'for', 'and', 'or', 'i', 'me', 'my', 'we', 'you',
        'your', 'it', 'do', 'does', 'did', 'can', 'could', 'how', 'what', 'when', 'where', 'who', 'why', 'which', 'with', 'at', 'by', 'from',
        'this', 'that', 'there', 'please', 'po', 'ang', 'ng', 'sa', 'mga', 'ko', 'ako', 'paano', 'ano', 'ba', 'na', 'si', 'ni', 'kay', 'yung',
        'naman', 'lang', 'ito', 'iyan', 'about', 'get', 'have', 'has', 'will', 'would', 'should', 'need', 'want', 'know', 'tell'];

    public static function ready(): bool
    {
        return Schema::hasTable('assistant_articles');
    }

    /** @return string[] */
    public static function tokens(string $text): array
    {
        preg_match_all('/[a-z0-9]+/', mb_strtolower($text), $m);
        $out = [];
        foreach ($m[0] as $w) {
            if (strlen($w) < 2 || in_array($w, self::STOP, true)) {
                continue;
            }
            $out[] = self::stem($w);
        }

        return $out;
    }

    private static function stem(string $w): string
    {
        foreach (['ing', 'ies', 'ed', 'es', 's'] as $suffix) {
            if (strlen($w) - strlen($suffix) >= 3 && str_ends_with($w, $suffix) && !str_ends_with($w, 'ss')) {
                $w = $suffix === 'ies' ? substr($w, 0, -3) . 'y' : substr($w, 0, -strlen($suffix));
                break;
            }
        }

        // file / filing / filed -> fil, leave / leaves -> leav
        return strlen($w) > 3 && str_ends_with($w, 'e') ? substr($w, 0, -1) : $w;
    }

    /**
     * Everything that may be quoted for this audience.
     *
     * @return array<int, array{id:string, type:string, title:string, body:string, hints:string, source:string, section:?string, effective:string, link:?array}>
     */
    public static function documents(string $audience): array
    {
        $docs = [];
        $cfg = config('pcg_assistant');
        foreach ($cfg['guides'] as $key => $g) {   // how the member pages work: useful to HR too
            $docs[] = ['id' => 'guide:' . $key, 'type' => 'guide', 'title' => $g['title'], 'body' => $g['body'], 'hints' => $g['hints'],
                'source' => $cfg['source'], 'section' => $g['section'], 'effective' => $cfg['effective_date'],
                'link' => $g['route'] && Route::has($g['route']) ? [$g['link'], route($g['route'])] : null];
        }
        if (self::ready()) {
            $rows = DB::table('assistant_articles')->where('status', 'approved')
                ->whereIn('audience', $audience === 'members' ? ['members', 'all'] : ['admins', 'all', 'members'])->get();
            foreach ($rows as $a) {
                $docs[] = ['id' => 'article:' . $a->id, 'type' => 'article', 'title' => $a->title, 'body' => $a->body, 'hints' => (string) $a->question_hints,
                    'source' => $a->source_document, 'section' => $a->section, 'effective' => (string) $a->effective_date, 'link' => null];
            }
        }

        return $docs;
    }

    /**
     * Best matches, highest score first.
     *
     * @return array<int, array{doc: array, score: float, matched: int}>
     */
    public static function search(string $question, string $audience, int $take = 3): array
    {
        $q = array_values(array_unique(self::tokens($question)));
        if (!$q) {
            return [];
        }
        $docs = self::documents($audience);
        $n = count($docs);
        if (!$n) {
            return [];
        }
        $tf = $len = [];
        $df = array_fill_keys($q, 0);
        foreach ($docs as $i => $d) {
            // title and other phrasings count twice: they say what the article answers
            $toks = array_merge(self::tokens($d['title']), self::tokens($d['title']), self::tokens($d['hints']), self::tokens($d['hints']), self::tokens($d['body']));
            $len[$i] = count($toks);
            $tf[$i] = array_count_values($toks);
            foreach ($q as $t) {
                if (isset($tf[$i][$t])) {
                    $df[$t]++;
                }
            }
        }
        $avg = array_sum($len) / $n ?: 1;
        $k1 = 1.2;
        $b = 0.75;
        $out = [];
        foreach ($docs as $i => $d) {
            $score = 0.0;
            $matched = 0;
            foreach ($q as $t) {
                $f = $tf[$i][$t] ?? 0;
                if (!$f) {
                    continue;
                }
                $matched++;
                $idf = log(1 + ($n - $df[$t] + 0.5) / ($df[$t] + 0.5));
                $score += $idf * ($f * ($k1 + 1)) / ($f + $k1 * (1 - $b + $b * $len[$i] / $avg));
            }
            if ($score > 0) {
                $out[] = ['doc' => $d, 'score' => round($score, 3), 'matched' => $matched, 'terms' => count($q)];
            }
        }
        usort($out, fn ($x, $y) => $y['score'] <=> $x['score']);

        return array_slice($out, 0, $take);
    }

    /** True when the best match is good enough to answer from. */
    public static function confident(?array $hit): bool
    {
        if (!$hit) {
            return false;
        }
        $needed = $hit['terms'] >= 3 ? 2 : 1;

        return $hit['score'] >= (float) config('pcg.ai.assistant.min_score', 2.0) && $hit['matched'] >= $needed;
    }
}
