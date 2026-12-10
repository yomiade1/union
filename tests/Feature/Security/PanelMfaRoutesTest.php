<?php

declare(strict_types=1);

use Filament\Facades\Filament;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as Router;

/**
 * Filament adds the "authenticator required" middleware to its own pages only. Every signed-in route of the three
 * panels (module routes included: uploads, downloads, plain forms) must carry it, or a person without an
 * authenticator app could use them with a password alone (M4 close review).
 */
it('puts the authenticator middleware on every signed-in route of every panel', function (string $panelId) {
    $panel = Filament::getPanel($panelId);
    $mfa = $panel->getMultiFactorAuthenticationRequiredMiddleware();
    $open = ['auth.login', 'auth.logout', 'auth.multi-factor-authentication.set-up-required', 'tenant'];

    $checked = 0;
    $missing = [];
    foreach (Router::getRoutes()->getRoutes() as $route) {
        /** @var Route $route */
        $name = (string) $route->getName();
        if (! str_starts_with($name, "filament.{$panelId}.") || in_array(substr($name, strlen("filament.{$panelId}.")), $open, true)) {
            continue;
        }
        $checked++;
        if (! in_array($mfa, $route->gatherMiddleware(), true)) {
            $missing[] = $name;
        }
    }

    expect($checked)->toBeGreaterThan(3)->and($missing)->toBe([]);
})->with(['admin', 'union', 'partner']);

/**
 * A cashier's phone-code session skips the authenticator (S5.09, ADR-048), so the partner panel must also carry
 * LimitPhoneSessions on every signed-in route: such a session reaches only the cashier routes.
 */
it('puts the phone-session limit on every signed-in partner route', function () {
    $open = ['auth.login', 'auth.logout', 'auth.multi-factor-authentication.set-up-required'];
    $missing = [];
    foreach (Router::getRoutes()->getRoutes() as $route) {
        /** @var Route $route */
        $name = (string) $route->getName();
        if (! str_starts_with($name, 'filament.partner.') || in_array(substr($name, strlen('filament.partner.')), $open, true)) {
            continue;
        }
        if (! in_array(Modules\Partners\Http\Middleware\LimitPhoneSessions::class, $route->gatherMiddleware(), true)) {
            $missing[] = $name;
        }
    }

    expect($missing)->toBe([]);
});
