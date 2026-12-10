<?php

declare(strict_types=1);

namespace Modules\Offers\Actions;

use Carbon\CarbonImmutable;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;
use Modules\Identity\Models\User;
use Modules\Offers\Enums\OfferStatus;
use Modules\Offers\Events\OfferPublished;
use Modules\Offers\Models\Offer;
use Modules\Offers\Models\OfferVersion;

/**
 * Puts an approved deal out (S5.14, PARTNERS §11): keeps the member-facing
 * columns as the `current` version (the earlier current one becomes
 * `applied`) and bumps `version`; a start in the future makes it `scheduled`,
 * else `live` with went_live_at; approved_at and approved_by. OfferPublished
 * fires after the commit when it goes live.
 */
final readonly class PublishOffer
{
    /** The member-facing columns a version keeps. */
    public const array SNAPSHOT = ['title', 'summary', 'terms', 'exclusions', 'type', 'category_term_id', 'brand_id', 'discount_type',
        'discount_bps', 'discount_kobo', 'max_discount_kobo', 'min_spend_kobo', 'normal_price_kobo', 'starts_at', 'ends_at', 'schedule',
        'limits', 'targeting', 'all_locations', 'link_url'];

    public function __construct(private ConnectionInterface $db) {}

    public function handle(Offer $offer, User|string $by): void
    {
        $this->db->transaction(function () use ($offer, $by): void {
            $locked = Offer::query()->withoutGlobalScopes()->whereKey($offer->id)->lockForUpdate()->firstOrFail();
            $now = CarbonImmutable::now();
            $version = OfferVersion::query()->withoutGlobalScopes()->where('offer_id', $locked->id)->max('version');
            $next = max((int) $version, $locked->version - 1) + 1;
            OfferVersion::query()->withoutGlobalScopes()->where('offer_id', $locked->id)->where('status', 'current')->update(['status' => 'applied']);
            (new OfferVersion)->forceFill([
                'offer_id' => $locked->id,
                'partner_id' => $locked->partner_id,
                'version' => $next,
                'snapshot' => self::snapshot($locked),
                'status' => 'current',
                'created_by' => $by instanceof User ? $by->id : null,
                'decided_by' => $by instanceof User ? $by->id : null,
            ])->save();

            $live = $locked->starts_at === null || $locked->starts_at->lessThanOrEqualTo($now);
            $locked->forceFill([
                'status' => $live ? OfferStatus::Live : OfferStatus::Scheduled,
                'version' => $next,
                'approved_at' => $now,
                'approved_by' => $by instanceof User ? $by->id : null,
                'went_live_at' => $live ? $now : null,
                'review_note' => null,
            ])->save();
            if ($live) {
                DB::afterCommit(fn () => OfferPublished::dispatch($locked->id));
            }
        });
        $offer->refresh();
    }

    /**
     * The member-facing columns as stored, and the chosen shops.
     *
     * @return array<string, mixed>
     */
    public static function snapshot(Offer $offer): array
    {
        $raw = $offer->getAttributes();
        $snapshot = [];
        foreach (self::SNAPSHOT as $column) {
            $value = $raw[$column] ?? null;
            $snapshot[$column] = is_string($value) && in_array($column, ['title', 'summary', 'terms', 'exclusions', 'schedule', 'limits', 'targeting'], true)
                ? json_decode($value, true) : $value;
        }
        $snapshot['locations'] = DB::table('offer_locations')->where('offer_id', $offer->id)->orderBy('location_id')->pluck('location_id')->all();

        return $snapshot;
    }
}
