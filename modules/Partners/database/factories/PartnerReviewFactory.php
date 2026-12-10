<?php

declare(strict_types=1);

namespace Modules\Partners\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Carbon;
use Modules\Partners\Models\Partner;
use Modules\Partners\Models\PartnerReview;

/**
 * For test data only: an open round 1 due in two days. Real rounds are opened by OpenReviewRound.
 *
 * @extends Factory<PartnerReview>
 */
final class PartnerReviewFactory extends Factory
{
    protected $model = PartnerReview::class;

    public function definition(): array
    {
        return [
            'partner_id' => Partner::factory(),
            'round' => 1,
            'status' => 'open',
            'sla_due_at' => Carbon::now()->addDays(2),
            'checklist' => [],
        ];
    }
}
