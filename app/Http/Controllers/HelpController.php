<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Written user manuals (TOR deliverable) shown inside the app from docs/manuals/*.md, the same files that are
 * handed over as documents. Each audience sees only its manuals: members at /help, unit checkers at /unit/help,
 * admins at /admin/help (by role; the super admin sees all). The files are part of the code, never user input;
 * raw HTML in them is stripped when rendered.
 */
class HelpController extends Controller
{
    public const MANUALS = [
        'member' => ['title' => 'Member manual', 'for' => 'Officers and non-officers', 'icon' => 'user'],
        'unit-checker' => ['title' => 'Unit and M1 checker manual', 'for' => 'Unit checkers and M1 checkers', 'icon' => 'clipboard-check'],
        'hr-admin' => ['title' => 'HR administrator manual', 'for' => 'HR admin, records reviewer, records approver', 'icon' => 'id-card'],
        'adjutant' => ['title' => 'Adjutant manual', 'for' => 'Adjutants', 'icon' => 'medal'],
        'functional-units' => ['title' => 'Functional units manual', 'for' => 'HRPC, CMC, PMC, GAD and RBAS staff', 'icon' => 'sitemap'],
        'reenlistment-and-auditor' => ['title' => 'Re-enlistment admin and auditor manual', 'for' => 'Re-enlistment admins and auditors', 'icon' => 'magnifying-glass'],
        'super-admin' => ['title' => 'Super administrator manual', 'for' => 'Super admins', 'icon' => 'user-shield'],
    ];

    private const BY_ROLE = [
        'hr_admin' => ['hr-admin'], 'records_reviewer' => ['hr-admin'], 'records_approver' => ['hr-admin'],
        'adjutant' => ['adjutant'], 'service_unit' => ['functional-units'], 'auditor' => ['reenlistment-and-auditor'],
        'reenlistment_admin' => ['reenlistment-and-auditor'], 'lms_admin' => ['hr-admin'],
    ];

    /** @return array{0: string, 1: string[], 2: string} audience, manual keys, route prefix */
    private function audience(Request $request): array
    {
        if ($request->routeIs('unit.help*')) {
            return ['unit', ['unit-checker'], 'unit.help', 'layouts.unit'];
        }
        if ($request->routeIs('admin.help*')) {
            $role = (string) session('admin_role');

            return ['admin', $role === 'super_admin' ? array_keys(self::MANUALS) : (self::BY_ROLE[$role] ?? ['hr-admin']), 'admin.help', 'layouts.admin'];
        }

        return ['member', ['member'], 'help', 'layouts.personnel'];
    }

    public static function path(string $key): string
    {
        return base_path('docs/manuals/' . $key . '.md');
    }

    public function index(Request $request)
    {
        [$audience, $keys, $prefix, $layout] = $this->audience($request);
        if (count($keys) === 1) {
            return $this->render($keys[0], $prefix, $layout, $keys);
        }

        return view('help.index', ['manuals' => array_intersect_key(self::MANUALS, array_flip($keys)), 'prefix' => $prefix, 'layout' => $layout,
            'available' => array_filter($keys, fn ($k) => is_file(self::path($k)))]);
    }

    public function show(Request $request, string $manual)
    {
        [$audience, $keys, $prefix, $layout] = $this->audience($request);
        abort_unless(in_array($manual, $keys, true), 404);

        return $this->render($manual, $prefix, $layout, $keys);
    }

    private function render(string $key, string $prefix, string $layout, array $keys)
    {
        $file = self::path($key);
        $html = is_file($file)
            ? Str::markdown((string) file_get_contents($file), ['html_input' => 'strip', 'allow_unsafe_links' => false])
            : null;

        [$intro, $sections] = $html === null ? [null, []] : self::sections($html);

        return view('help.show', ['meta' => self::MANUALS[$key], 'intro' => $intro, 'sections' => $sections, 'prefix' => $prefix, 'layout' => $layout,
            'several' => count($keys) > 1, 'updated' => is_file($file) ? date('F j, Y', filemtime($file)) : null]);
    }

    /**
     * Splits the rendered manual at each h2 so the page shows every section as a closed box (owner request
     * 2026-12-18: the manuals were too long to read). The "Contents" list is dropped: the boxes are the contents.
     *
     * @return array{0: string, 1: array<int, array{title: string, body: string}>} text before the first h2, sections
     */
    public static function sections(string $html): array
    {
        $parts = preg_split('/(?=<h2>)/', $html);
        $intro = array_shift($parts);
        $sections = [];
        foreach ($parts as $part) {
            if (! preg_match('/^<h2>(.*?)<\/h2>(.*)$/s', $part, $m) || strcasecmp(trim(strip_tags($m[1])), 'Contents') === 0) {
                continue;
            }
            $sections[] = ['title' => $m[1], 'body' => $m[2]];
        }

        return [$intro, $sections];
    }
}
