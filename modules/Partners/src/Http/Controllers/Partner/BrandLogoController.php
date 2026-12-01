<?php

declare(strict_types=1);

namespace Modules\Partners\Http\Controllers\Partner;

use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Modules\Identity\Models\User;
use Modules\Partners\Actions\UploadBrandLogo;
use Modules\Partners\Models\Partner;
use Modules\Partners\Models\PartnerBrand;
use Modules\Partners\Panels\Partner\Resources\BrandResource;
use Modules\Partners\Policies\PartnerBrandPolicy;
use Modules\Partners\Support\PartnerAccess;

/**
 * A brand's logo upload (S4.18, ADR-033, ADR-041): the edit page's native
 * multipart form posts here (no Livewire upload or JavaScript). Needs
 * partners.brands.manage at the tenant; a brand of another partner is 404.
 */
final class BrandLogoController
{
    public function store(Request $request, UploadBrandLogo $upload): RedirectResponse
    {
        $user = $request->user();
        $partner = Filament::getTenant();
        abort_unless($user instanceof User && $partner instanceof Partner, 404);
        abort_unless(PartnerAccess::allows($user, PartnerBrandPolicy::MANAGE, $partner), 403);
        $ulid = $request->route('brand');
        $brand = is_string($ulid) ? PartnerBrand::query()->where('partner_id', $partner->id)->where('ulid', $ulid)->first() : null;
        abort_unless($brand instanceof PartnerBrand, 404);
        $back = redirect()->to(BrandResource::getUrl('edit', ['record' => $brand], panel: 'partner', tenant: $partner));

        $file = $request->file('logo');
        if (! $file instanceof UploadedFile) {
            return $back->withErrors(['logo' => __('partners.brands.logo_errors.missing')]);
        }

        try {
            $upload->handle($user, $brand, $file);
        } catch (AuthorizationException) {
            abort(403);
        } catch (ValidationException $e) {
            return $back->withErrors($e->errors());
        }

        Notification::make()->success()->title(__('partners.brands.logo_uploaded'))->send();

        return $back;
    }
}
