<?php

declare(strict_types=1);

namespace Modules\Members\Contracts;

use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Http\Request;
use Modules\Identity\Models\User;
use Modules\Members\Support\MenuRow;
use Symfony\Component\HttpFoundation\Response;

/**
 * Where the member app shows deals without knowing the Offers module (S5.10,
 * ADR-044): the Deals tab, a section on Home, the codes ready to show on the
 * Card tab (online and in the saved card page), and rows on Me. Bound to
 * NoDealsYet (the M3 placeholders); Offers binds its own.
 */
interface DealsSurface
{
    /**
     * The Deals tab (/app/deals).
     */
    public function tab(Request $request): Response;

    /**
     * A section under the savings record on Home, or null.
     */
    public function homeSection(User $user): ?Htmlable;

    /**
     * "Codes ready to show" on the Card tab, or null.
     */
    public function cardCodes(User $user): ?Htmlable;

    /**
     * The codes kept in the saved card page for use without data, or null.
     */
    public function offlineCardCodes(User $user): ?Htmlable;

    /**
     * Rows for the Me screen's account list.
     *
     * @return list<MenuRow>
     */
    public function meRows(User $user): array;
}
