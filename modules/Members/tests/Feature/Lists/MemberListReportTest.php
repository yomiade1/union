<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Modules\Members\Enums\MemberListStatus;
use Modules\Members\Models\MemberList;
use Modules\Members\Panels\Union\Resources\MemberListResource\Pages\ViewMemberList;
use Modules\Orgs\Support\OrgContext;

beforeEach(function () {
    Storage::fake('local');
    Queue::fake();
    $this->tree = $this->organisationTree();
    $this->admin = $this->asUnionAdmin($this->tree['union'], ['members.lists.manage']);
});

function reportUrl(MemberList $list, Modules\Orgs\Models\Organisation $tenant): string
{
    return ViewMemberList::getUrl(['record' => $list], tenant: $tenant);
}

it('shows the counts and the problem rows without cell values', function () {
    $list = $this->memberList($this->tree['union'], [['48121', 'Okafor']], 'ready');
    $list->forceFill([
        'file_name' => 'march.csv',
        'uploaded_by' => $this->admin->id,
        'row_count' => 4,
        'valid_count' => 1,
        'error_count' => 3,
        'errors' => [
            ['row' => 3, 'problem' => 'staff_no_missing'],
            ['row' => 4, 'problem' => 'staff_no_duplicate'],
            ['row' => 5, 'problem' => 'surname_missing'],
        ],
    ])->save();

    $this->get(reportUrl($list, $this->tree['union']))->assertOk()
        ->assertSee('march.csv')
        ->assertSee('data-help="members.union.lists.report"', false)
        ->assertSeeInOrder(['Rows read', '4', 'Rows ready', '1', 'Problems', '3'])
        ->assertSee('Row 3: No staff number')
        ->assertSee('Row 4: This staff number is on an earlier row')
        ->assertSee('Row 5: No surname')
        ->assertDontSee('48121')
        ->assertSee('Use this list')
        ->assertSee('Discard');
});

it('shows why a list failed', function (string $failure, string $message) {
    $list = $this->memberList($this->tree['union'], [], 'failed');
    $list->forceFill(['failure' => $failure])->save();

    $this->get(reportUrl($list, $this->tree['union']))->assertOk()
        ->assertSee($message)
        ->assertDontSee('Use this list')
        ->assertSee('Discard');
})->with([
    ['too_many_rows', 'The file has more than 200,000 rows. Split it and upload each part.'],
    ['unreadable', 'We could not read this file. Save it as CSV (UTF-8) and try again.'],
]);

it('offers Use this list and Discard only on ready lists', function (string $status, bool $use, bool $discard) {
    $list = $this->memberList($this->tree['union'], [['1', 'Okafor']], $status);

    $page = Livewire::test(ViewMemberList::class, ['record' => $list->ulid]);
    $use ? $page->assertActionVisible('activate') : $page->assertActionHidden('activate');
    $discard ? $page->assertActionVisible('discard') : $page->assertActionHidden('discard');
})->with([
    ['ready', true, true],
    ['failed', false, true],
    ['active', false, false],
    ['replaced', false, false],
    ['discarded', false, false],
]);

it('uses the list after the confirmation and says what it replaces', function () {
    $old = $this->memberList($this->tree['union'], [['1', 'Okafor']]);
    $old->forceFill(['created_at' => now()->setDate(2026, 3, 2)])->save();
    $list = $this->memberList($this->tree['union'], [['2', 'Bello']], 'ready');

    Livewire::test(ViewMemberList::class, ['record' => $list->ulid])
        ->mountAction('activate')
        ->assertMountedActionModalSee('Use this list for Medical and Health Workers Union? It replaces the list you uploaded on 2 Mar 2026. People waiting for your list are checked again.')
        ->callMountedAction()
        ->assertHasNoActionErrors();

    expect($list->refresh()->status)->toBe(MemberListStatus::Active)
        ->and($old->refresh()->status)->toBe(MemberListStatus::Replaced);
});

it('asks without the replacement sentence when there is no list in use', function () {
    $list = $this->memberList($this->tree['union'], [['2', 'Bello']], 'ready');

    Livewire::test(ViewMemberList::class, ['record' => $list->ulid])
        ->mountAction('activate')
        ->assertMountedActionModalSee('Use this list for Medical and Health Workers Union?')
        ->assertMountedActionModalDontSee('It replaces the list');
});

it('discards after the confirmation', function () {
    $list = $this->memberList($this->tree['union'], [['2', 'Bello']], 'ready');

    Livewire::test(ViewMemberList::class, ['record' => $list->ulid])->callAction('discard');

    expect($list->refresh()->status)->toBe(MemberListStatus::Discarded);
});

it('shows how many people on an active list have joined', function () {
    $list = $this->memberList($this->tree['union'], [['1', 'Okafor'], ['2', 'Bello'], ['3', 'Eze']]);
    $list->forceFill(['matched' => 2, 'unmatched' => 1])->save();

    $this->get(reportUrl($list, $this->tree['union']))->assertOk()
        ->assertSee('2 of the 3 people on this list have joined');
});

it('is closed to people without members.lists.manage and to other unions', function () {
    $list = $this->memberList($this->tree['union'], [['1', 'Okafor']], 'ready');

    $this->asUnionAdmin($this->tree['union'], ['members.members.view']);
    $this->get(reportUrl($list, $this->tree['union']))->assertForbidden();

    $other = $this->memberList($this->tree['other_union'], [['1', 'Okafor']], 'ready');
    $this->asUnionAdmin($this->tree['union'], ['members.lists.manage']);
    $this->get(reportUrl($other, $this->tree['union']))->assertNotFound();
});

it('renders the report in few queries', function () {
    $list = $this->memberList($this->tree['union'], [['1', 'Okafor']], 'ready');
    $list->forceFill([
        'uploaded_by' => $this->admin->id,
        'errors' => array_map(fn (int $n): array => ['row' => $n, 'problem' => 'surname_missing'], range(2, 51)),
        'error_count' => 50,
    ])->save();
    app(OrgContext::class)->tree($this->tree['union']);
    Livewire::test(ViewMemberList::class, ['record' => $list->ulid]);

    $this->assertQueryCountBelow(12, function () use ($list) {
        Livewire::test(ViewMemberList::class, ['record' => $list->ulid])->assertSee('Row 51: No surname');
    });
});

it('opens from the list table', function () {
    $list = $this->memberList($this->tree['union'], [['1', 'Okafor']], 'ready');
    app(OrgContext::class)->tree($this->tree['union']);

    Livewire::test(Modules\Members\Panels\Union\Resources\MemberListResource\Pages\ListMemberLists::class)
        ->assertSee(reportUrl($list, $this->tree['union']), false);
});
