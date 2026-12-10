<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Blade;
use Modules\Offers\Http\Controllers\Partner\PreviewController;
use Modules\Offers\View\DealView;
use Modules\Partners\Support\PartnerRoles;

/**
 * The part of a preview page inside [data-preview].
 */
function previewPart(string $html): string
{
    preg_match('/<div data-preview>(.*?)<\/div>\s*<\/main>/s', $html, $m);

    return trim(preg_replace('/\s+/', ' ', $m[1] ?? '') ?? '');
}

function squash(string $html): string
{
    return trim(preg_replace('/\s+/', ' ', $html) ?? '');
}

it('renders the same row and ticket as the member components', function () {
    $partner = $this->livePartner();
    $this->asPartnerUser($partner);
    $offer = $this->offer($partner, ['estimate_spend_kobo' => 680000, 'exclusions' => ['en' => 'Baby formula'], 'limits' => ['per_member' => ['count' => 2, 'period' => 'day']]], 'draft');
    $deal = DealView::for($offer);

    $row = previewPart((string) $this->get(PreviewController::url($partner, $offer, 'row'))->assertOk()->getContent());
    $page = previewPart((string) $this->get(PreviewController::url($partner, $offer))->assertOk()->getContent());

    expect($row)->toBe(squash(Blade::render('<ul class="list"><x-offers::deal-row :deal="$deal" /></ul>', ['deal' => $deal])))
        ->and($page)->toBe(squash(Blade::render('<div class="stack s-lg"><x-offers::deal-ticket :deal="$deal" /><x-offers::deal-details :deal="$deal" /><x-offers::deal-where :deal="$deal" /></div>', ['deal' => $deal])))
        ->and($page)->toContain('About ₦1,020 saved on a ₦6,800 bill')->toContain('Baby formula')->toContain('2 times a day');
});

it('may be framed by our own pages only', function () {
    $partner = $this->livePartner();
    $this->asPartnerUser($partner);
    $offer = $this->offer($partner, [], 'draft');

    $response = $this->get(PreviewController::url($partner, $offer));
    expect($response->headers->get('Content-Security-Policy'))->toContain("frame-ancestors 'self'")
        ->and($response->headers->get('X-Frame-Options'))->toBe('SAMEORIGIN');
    expect($this->get('/partner/'.$partner->ulid)->headers->get('X-Frame-Options'))->toBe('DENY');
});

it('gives 404 for another partner\'s deal and 403 to a cashier', function () {
    $partner = $this->livePartner();
    $this->asPartnerUser($partner);
    $theirs = $this->offer($this->livePartner(), [], 'draft');
    $this->get(PreviewController::url($partner, $theirs))->assertNotFound();

    $mine = $this->offer($partner, [], 'draft');
    $this->actingAs($this->partnerUser($partner, PartnerRoles::CASHIER));
    $this->get(PreviewController::url($partner, $mine))->assertForbidden();
});
