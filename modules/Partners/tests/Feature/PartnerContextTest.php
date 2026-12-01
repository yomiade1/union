<?php

declare(strict_types=1);

use Filament\Facades\Filament;
use Illuminate\Http\Request;
use Modules\Partners\Http\Middleware\ApplyTenantPartnerContext;
use Modules\Partners\Models\PartnerLocation;
use Modules\Partners\Support\PartnerContext;
use Modules\Partners\Support\PartnerContextMode;

it('limits partner rows to the tenant inside the panel', function () {
    $partner = $this->partner();
    $other = $this->partner(['trading_name' => 'Mama Put Kitchen']);
    $mine = PartnerLocation::factory()->count(2)->create(['partner_id' => $partner->id]);
    PartnerLocation::factory()->create(['partner_id' => $other->id]);
    $user = $this->asPartnerUser($partner);
    $seen = null;
    $rows = null;

    $request = Request::create('/partner/'.$partner->ulid);
    $request->setUserResolver(fn () => $user);
    app(ApplyTenantPartnerContext::class)->handle($request, function () use (&$seen, &$rows) {
        $seen = app(PartnerContext::class)->partnerId();
        $rows = PartnerLocation::query()->orderBy('id')->pluck('id')->all();

        return response('ok');
    });

    expect($seen)->toBe($partner->id)
        ->and($rows)->toBe($mine->pluck('id')->sort()->values()->all());
});

it('clears the context after the request', function () {
    $partner = $this->partner();
    $user = $this->asPartnerUser($partner);
    $request = Request::create('/partner/'.$partner->ulid);
    $request->setUserResolver(fn () => $user);

    app(ApplyTenantPartnerContext::class)->handle($request, fn () => response('ok'));
    expect(app(PartnerContext::class)->mode())->toBe(PartnerContextMode::Partner);

    app(ApplyTenantPartnerContext::class)->terminate($request, response('ok'));
    expect(app(PartnerContext::class)->mode())->toBe(PartnerContextMode::None);

    Filament::setTenant(null);
    $this->get('/partner/'.$partner->ulid)->assertOk();
    expect(app(PartnerContext::class)->mode())->toBe(PartnerContextMode::None);
});
