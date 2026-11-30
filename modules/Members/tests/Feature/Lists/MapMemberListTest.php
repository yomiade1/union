<?php

declare(strict_types=1);

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Modules\Members\Actions\MapMemberList as MapMemberListAction;
use Modules\Members\Actions\UploadMemberList;
use Modules\Members\Enums\MemberListStatus;
use Modules\Members\Jobs\ProcessMemberList;
use Modules\Members\Lists\ListMapping;
use Modules\Members\Models\MemberList;
use Modules\Members\Panels\Union\Resources\MemberListResource\Pages\ListMemberLists;
use Modules\Members\Panels\Union\Resources\MemberListResource\Pages\MapMemberList;

beforeEach(function () {
    Storage::fake('local');
    Queue::fake();
    $this->tree = $this->organisationTree();
    $this->admin = $this->asUnionAdmin($this->tree['union'], ['members.lists.manage']);
});

function mappableList(Modules\Identity\Models\User $admin, Modules\Orgs\Models\Organisation $org, string $csv, bool $hasHeader = true): MemberList
{
    return app(UploadMemberList::class)->handle($admin, $org, UploadedFile::fake()->createWithContent('list.csv', $csv), $hasHeader);
}

it('shows the first rows, escaped, with guessed columns', function () {
    $list = mappableList($this->admin, $this->tree['union'], "IPPIS No,Surname,Other names,Phone\n48121,<b>Okafor</b>,Chidi,0803\n");

    $this->get(MapMemberList::getUrl(['record' => $list], tenant: $this->tree['union']))->assertOk()
        ->assertSee('&lt;b&gt;Okafor&lt;/b&gt;', false)
        ->assertDontSee('<b>Okafor</b>', false)
        ->assertSee('data-help="members.union.lists.map"', false)
        ->assertSee('Staff number');

    Livewire::test(MapMemberList::class, ['record' => $list->ulid])
        ->assertSet('data.staff_no', '0')
        ->assertSet('data.surname', '1')
        ->assertSet('data.first_name', '2')
        ->assertSet('data.branch', null)
        ->assertSet('data.retired_value', 'retired');
});

it('names columns by number when there is no header row', function () {
    $list = mappableList($this->admin, $this->tree['union'], "48121,Okafor\n", hasHeader: false);

    $this->get(MapMemberList::getUrl(['record' => $list], tenant: $this->tree['union']))->assertOk()
        ->assertSee('Column 1')
        ->assertSee('Column 2')
        ->assertSee('48121');
});

it('needs the staff number and surname', function () {
    $list = mappableList($this->admin, $this->tree['union'], "A,B\n1,2\n");

    Livewire::test(MapMemberList::class, ['record' => $list->ulid])
        ->set('data.staff_no', null)
        ->set('data.surname', null)
        ->call('process')
        ->assertHasErrors(['data.staff_no' => 'required', 'data.surname' => 'required']);

    Queue::assertNothingPushed();
});

it('refuses the same column twice', function () {
    $list = mappableList($this->admin, $this->tree['union'], "Staff no,Surname\n1,2\n");

    Livewire::test(MapMemberList::class, ['record' => $list->ulid])
        ->set('data.staff_no', '0')
        ->set('data.surname', '0')
        ->call('process')
        ->assertHasErrors(['data.surname'])
        ->assertSee('Each column can be used once');

    Queue::assertNothingPushed();
});

it('saves the mapping and starts processing', function () {
    $list = mappableList($this->admin, $this->tree['union'], "Staff no,Surname,Status\n1,2,retired\n");

    Livewire::test(MapMemberList::class, ['record' => $list->ulid])
        ->set('data.status', '2')
        ->set('data.retired_value', 'Retired ')
        ->call('process')
        ->assertHasNoErrors()
        ->assertRedirect(ListMemberLists::getUrl(tenant: $this->tree['union']));

    $list->refresh();
    expect($list->status)->toBe(MemberListStatus::Processing)
        ->and($list->mapping)->toEqual(['staff_no' => 0, 'surname' => 1, 'first_name' => null, 'branch' => null, 'status' => 2, 'retired_value' => 'Retired']);
    Queue::assertPushedOn('bulk', ProcessMemberList::class, fn (ProcessMemberList $job): bool => $job->listId === $list->id);
});

it('cannot map a list that is already processing', function () {
    $list = mappableList($this->admin, $this->tree['union'], "Staff no,Surname\n1,2\n");
    $mapping = new ListMapping(staffNo: 0, surname: 1);
    app(MapMemberListAction::class)->handle($this->admin, $list, $mapping);

    expect(fn () => app(MapMemberListAction::class)->handle($this->admin, $list->refresh(), $mapping))->toThrow(LogicException::class);
    Queue::assertPushed(ProcessMemberList::class, 1);

    $this->get(MapMemberList::getUrl(['record' => $list], tenant: $this->tree['union']))
        ->assertRedirect(ListMemberLists::getUrl(tenant: $this->tree['union']));
});

it('refuses a branch admin', function () {
    $list = mappableList($this->admin, $this->tree['branch'], "Staff no,Surname\n1,2\n");
    $this->asUnionAdmin($this->tree['branch'], ['members.members.view', 'members.approvals.manage']);

    $this->get(MapMemberList::getUrl(['record' => $list], tenant: $this->tree['branch']))->assertForbidden();
    $this->get(ListMemberLists::getUrl(tenant: $this->tree['branch']))->assertForbidden();
    $this->get('/union/'.$this->tree['branch']->ulid.'/members/lists/upload')->assertForbidden();
    expect(fn () => app(MapMemberListAction::class)->handle(auth()->user(), $list, new ListMapping(staffNo: 0, surname: 1)))
        ->toThrow(Illuminate\Auth\Access\AuthorizationException::class);
});

it('gives 404 for another union\'s list, on the map page and on its action', function () {
    $otherAdmin = $this->orgUser($this->tree['other_union'], ['members.lists.manage']);
    $theirs = mappableList($otherAdmin, $this->tree['other_union'], "Staff no,Surname\n1,2\n");

    $this->get(MapMemberList::getUrl(['record' => $theirs], tenant: $this->tree['union']))->assertNotFound();
    expect(fn () => app(MapMemberListAction::class)->handle($this->admin, $theirs, new ListMapping(staffNo: 0, surname: 1)))
        ->toThrow(Illuminate\Auth\Access\AuthorizationException::class);
    expect($theirs->refresh()->status)->toBe(MemberListStatus::Uploaded);
    Queue::assertNotPushed(ProcessMemberList::class);
});
