<?php

namespace App\Support;

use App\Models\Personnel;
use App\Models\Promotion;
use App\Models\Rank;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The one way the rank of record changes: a promotion with an effective date
 * (and normally the order reference). Used by the Personnel page and by CMC's
 * "Record Promotion Order". Earlier ranks stay in the rank history (promotions);
 * nothing is overwritten. No eligibility rule is applied here: deciding a
 * promotion is the authorized board's and approving authority's job.
 */
class Promotions
{
    /**
     * @throws ValidationException when the rank is unchanged or the date is not after the last promotion
     */
    public static function record(int $personnelId, int $toRankId, string $effectiveDate, ?string $orderReference, ?string $remarks, ?int $adminId): Promotion
    {
        return DB::transaction(function () use ($personnelId, $toRankId, $effectiveDate, $orderReference, $remarks, $adminId) {
            $person = Personnel::whereKey($personnelId)->lockForUpdate()->firstOrFail();
            if ((int) $person->rank_id === $toRankId) {
                throw ValidationException::withMessages(['to_rank_id' => 'That is already the current rank.']);
            }
            $last = Promotion::where('personnel_id', $person->id)->max('effective_date');
            if ($last && Carbon::parse($effectiveDate)->lte(Carbon::parse($last))) {
                throw ValidationException::withMessages(['effective_date' => 'Must be after the last recorded promotion (' . Carbon::parse($last)->format('d M Y') . ').']);
            }

            $rank = Rank::findOrFail($toRankId);
            $promotion = Promotion::create([
                'personnel_id' => $person->id, 'from_rank_id' => $person->rank_id, 'to_rank_id' => $rank->id,
                'effective_date' => $effectiveDate, 'order_reference' => $orderReference, 'remarks' => $remarks, 'created_by' => $adminId,
            ]);
            $person->update(['rank_id' => $rank->id, 'rank_date' => $effectiveDate, 'classification' => $rank->classification, 'updated_by' => $adminId]);
            // the account and the SOI show the new rank too
            if ($person->serial_number) {
                RankSync::apply($person->serial_number, $rank->code);
            }

            return $promotion;
        });
    }
}
