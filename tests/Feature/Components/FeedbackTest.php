<?php

declare(strict_types=1);

it('draws banners with an icon, and alerts only for danger', function () {
    $this->blade('<x-ui.banner variant="danger">Your payment did not go through.</x-ui.banner>')
        ->assertSee('role="alert" class="banner banner-danger"', false)
        ->assertSee('#i-alert', false);
    $this->blade('<x-ui.banner variant="success">Code accepted.</x-ui.banner>')
        ->assertSee('#i-check-circle', false)
        ->assertDontSee('role="alert"', false);
});

it('lets non-critical banners be closed, never danger ones', function () {
    $this->blade('<x-ui.banner variant="info" :dismissible="true">Hi</x-ui.banner>')
        ->assertSee('x-data="dismissible"', false)
        ->assertSee('aria-label="Close this message"', false);
    $this->blade('<x-ui.banner variant="danger" :dismissible="true">Stop</x-ui.banner>')
        ->assertDontSee('dismissible', false);
});

it('renders trust notes, empty states and skeletons', function () {
    $this->blade('<x-ui.trust-note icon="shield">Your union checks every member.</x-ui.trust-note>')
        ->assertSee('class="trust"', false)->assertSee('#i-shield', false);
    $this->blade('<x-ui.empty-state icon="bookmark">No saved deals.<x-slot:action><a href="/deals">Browse deals</a></x-slot:action></x-ui.empty-state>')
        ->assertSee('class="empty"', false)->assertSee('Browse deals');
    $html = (string) $this->blade('<x-ui.skeleton :lines="2" />');
    expect(substr_count($html, 'class="skel'))->toBe(2)->and($html)->toContain('role="status"')->toContain('Loading');
});

it('describes progress for screen readers and in words', function () {
    $this->blade('<x-ui.progress :value="312" :max="400" label="Joined" />')
        ->assertSee('role="progressbar"', false)
        ->assertSee('aria-valuenow="312"', false)
        ->assertSee('aria-valuemax="400"', false)
        ->assertSee('--p:78%', false)
        ->assertSee('312 of 400');
});

it('renders a sheet as a labelled dialog with a close button', function () {
    $this->blade('<x-ui.sheet id="report" title="Tell us what happened">Body</x-ui.sheet>')
        ->assertSee('<dialog id="report" aria-labelledby="report-title" class="sheet" x-data="sheet" x-on:close="closed">', false)
        ->assertSee('<h2 class="h2" id="report-title">Tell us what happened</h2>', false)
        ->assertSee('aria-label="Close"', false);
});

it('renders a polite toast region and the offline bar', function () {
    $this->blade('<x-ui.toast message="Saved" />')
        ->assertSee('role="status" aria-live="polite"', false)
        ->assertSee('Saved');
    $this->blade('<x-ui.offline-bar />')
        ->assertSee('data-offline-bar hidden', false)
        ->assertSee("You're offline. Some things may be out of date.");
});
