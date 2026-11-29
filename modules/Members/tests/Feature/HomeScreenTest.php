<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Modules\Members\Models\Member;
use Modules\Members\Models\MemberVerification;

function homeMember(Tests\TestCase $test, string $status = 'verified', ?string $name = 'Amina Okafor'): Member
{
    $member = (fn (): Member => $this->joinedMember($status))->call($test);
    $user = $member->user()->firstOrFail();
    $user->forceFill(['name' => $name])->save();
    (fn () => $this->asMember($user))->call($test);

    return $member;
}

afterEach(function () {
    CarbonImmutable::setTestNow();
});

it('greets the member by first name with their union and branch', function () {
    homeMember($this);

    $this->get('/app')->assertOk()
        ->assertSee('<h1 class="h1" tabindex="-1">Hello, Amina</h1>', false)
        ->assertDontSee('Hello, Amina Okafor')
        ->assertSee('Medical and Health Workers Union · LASUTH Branch')
        ->assertSee('data-help="members.home"', false);
});

it('shows the savings record with zero figures as ₦0', function () {
    homeMember($this);

    $this->get('/app')->assertOk()
        ->assertSee('class="book"', false)
        ->assertSee('You saved this month')
        ->assertSee('<span class="hl">₦0</span>', false)
        ->assertSee('₦0 saved since you joined')
        ->assertSee('Wallet balance')
        ->assertSee('See history')
        ->assertSee('href="'.route('members.wallet').'"', false)
        ->assertDontSee('Your savings show here once you start using deals.');
});

it('shows six month labels ending this month in Lagos time', function () {
    // 23:30 UTC on 30 Nov is already 1 Dec in Lagos.
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-30 23:30:00', 'UTC'));
    homeMember($this);

    $html = (string) $this->get('/app')->assertOk()->getContent();
    preg_match('/<table class="sr">(.*?)<\/table>/s', $html, $table);
    preg_match_all('/<tr><td>([^<]+)<\/td>/', $table[1] ?? '', $months);

    expect($months[1])->toBe(['Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec']);
});

it('has the chart table for screen readers and no inline style', function () {
    homeMember($this);

    $html = (string) $this->get('/app')->assertOk()->getContent();
    preg_match('/<section class="book".*?<\/section>/s', $html, $book);

    expect($book[0] ?? '')->toContain('<svg class="bars"')
        ->toContain('aria-hidden="true"')
        ->toContain('<caption>Money saved by month</caption>')
        ->not->toContain('style=');
});

it('shows the standing card for each standing', function (string $status, string $text, string $link, string $route) {
    homeMember($this, $status);

    $this->get('/app')->assertOk()
        ->assertSee($text)
        ->assertSee($link)
        ->assertSee('href="'.route($route).'"', false)
        ->assertSee('You saved this month');
})->with([
    'pending' => ['pending', 'Your union is checking your details.', 'See where it is', 'members.join.pending'],
    'rejected' => ['rejected', 'Your union could not confirm you.', 'See what you can do', 'members.join.rejected'],
    'lapsed' => ['lapsed', 'Your card has stopped.', "Confirm you're still a member", 'members.join.prove'],
]);

it('shows no standing card for a confirmed member', function () {
    homeMember($this);

    $this->get('/app')->assertOk()
        ->assertDontSee('Your union is checking')
        ->assertDontSee('Your card has stopped.');
});

it('says when the union is checking the member again', function () {
    $member = homeMember($this);
    MemberVerification::factory()->create([
        'member_id' => $member->id, 'organisation_id' => $member->organisation_id,
        'method' => 'recheck', 'result' => 'review', 'reason' => 'recheck_due',
    ]);

    $this->get('/app')->assertOk()
        ->assertSee('Your union is checking your membership again. Your card still works.');
});

it('shows month labels in Hausa', function () {
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-15 12:00:00', 'Africa/Lagos'));
    $user = $this->joinedMember()->user()->firstOrFail();
    $user->forceFill(['locale' => 'ha'])->save();
    $this->asMember($user);
    $expected = array_map(
        fn (int $back): string => CarbonImmutable::now('Africa/Lagos')->startOfMonth()->subMonths($back)->locale('ha')->translatedFormat('M'),
        [5, 4, 3, 2, 1, 0],
    );

    $html = (string) $this->get('/app')->assertOk()->getContent();
    preg_match('/<table class="sr">(.*?)<\/table>/s', $html, $table);
    preg_match_all('/<tr><td>([^<]+)<\/td>/', $table[1] ?? '', $months);

    expect($expected)->not->toBe(['Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov'])
        ->and($months[1])->toBe($expected);
});

it('runs at most 8 queries for a confirmed member', function () {
    homeMember($this);

    // The first request fills the settings and translation caches.
    $this->get('/app')->assertOk();

    $this->assertQueryCountBelow(8, fn () => $this->get('/app')->assertOk());
});
