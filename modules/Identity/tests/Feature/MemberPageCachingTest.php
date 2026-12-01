<?php

declare(strict_types=1);

/*
 * Member pages hold personal data: browsers must not keep them (on disk or in the
 * back-forward cache), so Back after sign-out or an idle PIN lock shows nothing.
 */

it('tells browsers not to store member pages', function (string $path) {
    // Home needs a member record (S3.11).
    $path === '/app' ? $this->asJoinedMember() : $this->asMember();

    $response = $this->get($path)->assertOk();

    expect($response->headers->get('Cache-Control'))->toContain('no-store')->toContain('private');
})->with(['/app', '/app/me', '/app/me/security']);

it('tells browsers not to store the unlock page', function () {
    $member = $this->asMember();
    $member->forceFill(['app_pin_hash' => Illuminate\Support\Facades\Hash::make('4831')])->save();

    $response = $this->get('/app/unlock')->assertOk();

    expect($response->headers->get('Cache-Control'))->toContain('no-store');
});

it('keeps the app icon cacheable', function () {
    expect($this->get('/app-icon.svg')->headers->get('Cache-Control'))->not->toContain('no-store');
});
