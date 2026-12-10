<?php

declare(strict_types=1);

namespace Modules\Offers\Http\Controllers\Partner;

use App\Http\Middleware\SecurityHeaders;
use Filament\Facades\Filament;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Modules\Identity\Models\User;
use Modules\Offers\Models\Offer;
use Modules\Offers\Policies\OfferPolicy;
use Modules\Offers\View\DealView;
use Modules\Partners\Models\Partner;
use Modules\Partners\Scopes\PartnerScope;
use Modules\Partners\Support\PartnerAccess;

/**
 * The member preview of a deal (S5.13, PTR-05) at
 * /partner/{ulid}/deals/{offer}/preview?view=page|row: the member components
 * with a "Preview" banner, framed only by our own pages (the builder).
 * offers.deals.manage at the tenant; another partner's deal is 404.
 */
final class PreviewController
{
    public const string HELP_KEY = 'offers.portal.preview';

    public function __invoke(Request $request): Response
    {
        $user = $request->user();
        $tenant = Filament::getTenant();
        abort_unless($user instanceof User && $tenant instanceof Partner && PartnerAccess::allows($user, OfferPolicy::MANAGE, $tenant), 403);
        $record = Offer::query()->withoutGlobalScope(PartnerScope::class)->where('ulid', (string) $request->route('offer'))->where('partner_id', $tenant->id)->first();
        abort_unless($record instanceof Offer, 404);

        $request->attributes->set(SecurityHeaders::FRAME_SELF, true);

        return response()->view('offers::preview', [
            'deal' => DealView::for($record),
            'view' => $request->query('view') === 'row' ? 'row' : 'page',
        ])->header('Cache-Control', 'no-store, private');
    }

    public static function url(Partner $partner, Offer $offer, string $view = 'page'): string
    {
        return route('filament.partner.offers.preview', ['tenant' => $partner->ulid, 'offer' => $offer->ulid, 'view' => $view, 'v' => $offer->updated_at?->getTimestamp()]);
    }
}
