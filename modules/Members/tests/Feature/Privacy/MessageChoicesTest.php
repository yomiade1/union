<?php

declare(strict_types=1);

use Modules\Members\Actions\RecordConsent;
use Modules\Members\Enums\ConsentPurpose;
use Modules\Members\Enums\ConsentSource;
use Modules\Members\Models\Consent;

beforeEach(function () {
    $this->member = $this->asJoinedMember();
    $this->user = $this->member->user()->firstOrFail();
});

it('shows the current choices, the banner and the help key', function () {
    app(RecordConsent::class)->handle($this->user, ConsentPurpose::UnionNews, true, ConsentSource::Joining, null);

    $response = $this->get('/app/me/messages')->assertOk()
        ->assertSee('Choose what we send you')
        ->assertSeeInOrder(['New deals and group buys', 'News from your union', 'Programmes you can apply for'])
        ->assertSee('We always send messages about your payments and account.')
        ->assertSee('data-help="members.me.messages"', false)
        ->assertSee('href="'.url('/app/me').'"', false);

    $html = (string) $response->getContent();
    expect(preg_match('/<input[^>]*id="union_news"[^>]*>/', $html, $news))->toBe(1)
        ->and($news[0])->toContain('checked')
        ->and(preg_match('/<input[^>]*id="deals"[^>]*>/', $html, $deals))->toBe(1)
        ->and($deals[0])->not->toContain('checked');
});

it('records a withdrawal row when a box is unticked', function () {
    app(RecordConsent::class)->handle($this->user, ConsentPurpose::Deals, true, ConsentSource::Joining, null);

    $this->post('/app/me/messages', [])->assertRedirect('/app/me/messages')
        ->assertSessionHas('toast', 'Saved. We\'ll send you only what you ticked.');

    $latest = Consent::query()->where('user_id', $this->user->id)->where('purpose', 'deals')->orderByDesc('id')->first();
    expect($latest->granted)->toBeFalse()
        ->and($latest->source)->toBe(ConsentSource::Settings)
        ->and(Consent::query()->where('user_id', $this->user->id)->count())->toBe(2);
});

it('records a grant when a box is ticked, with source settings', function () {
    $this->post('/app/me/messages', ['programmes' => '1'])->assertRedirect('/app/me/messages');

    $row = Consent::query()->where('user_id', $this->user->id)->sole();
    expect($row->purpose)->toBe(ConsentPurpose::Programmes)
        ->and($row->granted)->toBeTrue()
        ->and($row->source)->toBe(ConsentSource::Settings);
});

it('writes no row when nothing changed', function () {
    app(RecordConsent::class)->handle($this->user, ConsentPurpose::Deals, true, ConsentSource::Joining, null);

    $this->post('/app/me/messages', ['deals' => '1'])->assertRedirect('/app/me/messages');

    expect(Consent::query()->where('user_id', $this->user->id)->count())->toBe(1);
});

it('shows the row on Me', function () {
    $this->get('/app/me')->assertOk()
        ->assertSee('data-me="messages"', false)
        ->assertSee('Deals, union news, programmes')
        ->assertSeeInOrder(['Choose what we send you', 'Security and devices', 'Your data', 'Language']);
});
