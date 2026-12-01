<?php

declare(strict_types=1);

namespace Modules\Partners\Http\Controllers\Partner;

use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Modules\Identity\Models\User;
use Modules\Partners\Actions\SignPartnerAgreement;
use Modules\Partners\Models\Agreement;
use Modules\Partners\Models\Partner;
use Modules\Partners\Panels\Partner\Pages\AgreementPage;

/**
 * The Agreement page's signing form (S4.23, PTR-06): a native post, so it
 * works without JavaScript and the address and browser are read from the
 * request that signs. SignPartnerAgreement decides who may sign (403 for
 * everyone else); refusals go back to the form with the typed name.
 */
final class AgreementController
{
    public function sign(Request $request, SignPartnerAgreement $sign): RedirectResponse
    {
        $user = $request->user();
        $partner = Filament::getTenant();
        abort_unless($user instanceof User && $partner instanceof Partner, 404);
        $back = redirect()->to(AgreementPage::getUrl(panel: 'partner', tenant: $partner));

        $ulid = $request->input('agreement');
        $agreement = is_string($ulid) ? Agreement::query()->where('ulid', $ulid)->first() : null;
        abort_unless($agreement instanceof Agreement, 404);
        $name = $request->input('signed_name');

        try {
            $sign->handle($user, $partner, $agreement, is_string($name) ? $name : '', $request->boolean('agreed'),
                (string) $request->ip(), $request->userAgent(), app()->getLocale());
        } catch (AuthorizationException) {
            abort(403);
        } catch (ValidationException $e) {
            return $back->withErrors($e->errors())->withInput($request->only('signed_name', 'agreement'));
        }

        Notification::make()->success()->title(__('partners.agreement.signed_notice'))->send();

        return $back;
    }
}
