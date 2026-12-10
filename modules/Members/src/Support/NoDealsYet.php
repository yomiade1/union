<?php

declare(strict_types=1);

namespace Modules\Members\Support;

use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Http\Request;
use Illuminate\Support\HtmlString;
use Modules\Identity\Models\User;
use Modules\Members\Contracts\DealsSurface;
use Symfony\Component\HttpFoundation\Response;

/**
 * The M3 placeholders (S5.10, ADR-044): "Deals are coming" on the Deals tab and
 * an empty "Codes ready to show" on the Card tab; nothing on Home or Me.
 */
final class NoDealsYet implements DealsSurface
{
    public function tab(Request $request): Response
    {
        return response()->view('members::tabs.deals');
    }

    public function homeSection(User $user): ?Htmlable
    {
        return null;
    }

    public function cardCodes(User $user): Htmlable
    {
        return new HtmlString(view('members::card.partials.ready-empty')->render());
    }

    public function offlineCardCodes(User $user): ?Htmlable
    {
        return null;
    }

    public function meRows(User $user): array
    {
        return [];
    }
}
