<?php

namespace App\Http\Controllers;

use App\Models\OrgUnit;
use App\Services\OrgScope;
use App\Support\AdminAudit;
use App\Support\Assistant\Generator;
use App\Support\Insights\Forecast;
use App\Support\Insights\Insights;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * AI-assisted workforce analytics (TOR V5 1.9, docs/AI_ANALYTICS_AND_ASSISTANT.md): aggregated cards
 * inside the viewer's OrgScope, each with its period, sources, assumptions, uncertainty and limits,
 * and a way to report a questionable output. Advisory only.
 */
class InsightsController extends Controller
{
    public function __construct(private OrgScope $scope)
    {
    }

    public function index(Request $request)
    {
        $unit = $request->validate(['unit' => 'nullable|integer'])['unit'] ?? null;
        abort_if($unit && !$this->scope->canUseUnit((int) $unit), 404);
        $unitIds = $this->scope->unitIds();
        $label = $this->scope->scopeUnit()?->code ?? 'all';
        if ($unit) {
            $u = OrgUnit::findOrFail($unit);
            $unitIds = $u->subtreeIds();
            $label = $u->code . ' and the units under it';
        }
        $cards = (new Insights($unitIds, $label))->cards();
        AdminAudit::record('insights.viewed', null, ['unit' => $unit, 'cards' => count($cards)]);

        return view('admin.insights.index', [
            'cards' => $cards, 'unit' => $unit,
            'units' => OrgUnit::flatTree()->filter(fn ($u) => $u->is_active && $this->scope->canUseUnit($u->id))->values(),
            'model' => ['name' => Forecast::MODEL, 'version' => Forecast::VERSION], 'generator' => Generator::status(),
            'minCell' => Insights::minCell(),
        ]);
    }

    public function report(Request $request)
    {
        abort_unless(Schema::hasTable('ai_feedback'), 503, 'Run php artisan migrate first.');
        $data = $request->validate(['reference' => 'required|string|max:100', 'reason' => 'required|string|max:1000']);
        $id = DB::table('ai_feedback')->insertGetId([
            'source' => 'insights', 'reference' => $data['reference'], 'reporter' => 'admin: ' . (session('admin_user_id') ?? session('admin_email', 'env')),
            'reason' => $data['reason'], 'status' => 'open', 'created_at' => now(), 'updated_at' => now(),
        ]);
        AdminAudit::record('ai.output_reported', 'ai_feedback:' . $id, ['source' => 'insights', 'reference' => $data['reference']]);

        return back()->with('success', 'Thank you. The report was sent to the reviewers of the AI outputs.');
    }
}
