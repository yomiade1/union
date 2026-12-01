<?php

declare(strict_types=1);

namespace Modules\Partners\Panels\Partner\Pages;

use BackedEnum;
use Filament\Facades\Filament;
use Filament\Pages\Page;
use Filament\Panel;
use Filament\Support\Icons\Heroicon;
use Modules\Identity\Models\User;
use Modules\Partners\Models\Partner;
use Modules\Partners\Support\PartnerAccess;

/**
 * The partner portal home for the current partner (PARTNERS §8). The setup
 * checklist fills it in S4.11; until then it says where the checklist will
 * show. Needs partners.portal.access there.
 */
final class Home extends Page
{
    /** Marks the screen for the help system (rendered by SharedPanelSetup). */
    public const string HELP_KEY = 'partners.portal.home';

    protected static ?string $slug = 'home';

    protected static ?int $navigationSort = 0;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedHome;

    protected string $view = 'partners::panels.partner.home';

    /**
     * Served at the tenant's root (/partner/{ulid}), named filament.partner.pages.home.
     */
    public static function getRoutePath(Panel $panel): string
    {
        return '/';
    }

    public static function canAccess(): bool
    {
        $user = auth()->user();
        $tenant = Filament::getTenant();

        return $user instanceof User && $tenant instanceof Partner && PartnerAccess::canEnter($user, $tenant);
    }

    public static function getNavigationLabel(): string
    {
        return __('partners.home.title');
    }

    public function getTitle(): string
    {
        return __('partners.home.title');
    }
}
