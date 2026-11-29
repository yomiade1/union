<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Storage;
use Modules\Members\Models\MemberList;
use Modules\Members\Models\MemberListRow;
use Modules\Members\Panels\Union\Resources\MemberListResource\Pages\ListMemberLists;
use Modules\Orgs\Models\Organisation;
use Modules\Orgs\Support\OrgContext;

beforeEach(function () {
    Storage::fake('local');
});

it('keeps lists inside their organisation tree', function () {
    $this->assertCannotSeeAcrossScope(MemberList::class, fn (Organisation $org) => MemberList::factory()->create(['organisation_id' => $org->id]));
});

it('keeps list rows inside their organisation tree', function () {
    $this->assertCannotSeeAcrossScope(MemberListRow::class, function (Organisation $org) {
        $list = MemberList::factory()->create(['organisation_id' => $org->id]);

        return MemberListRow::factory()->create(['member_list_id' => $list->id, 'organisation_id' => $org->id]);
    });
});

it('lists newest first with the uploader in few queries', function () {
    $tree = $this->organisationTree();
    $admin = $this->asUnionAdmin($tree['union'], ['members.lists.manage']);
    foreach (range(1, 20) as $n) {
        $uploader = $n % 2 === 0 ? $admin : $this->orgUser($tree['union'], ['members.lists.manage'], ['name' => "Uploader {$n}"]);
        MemberList::factory()->create([
            'organisation_id' => $tree['union']->id,
            'uploaded_by' => $uploader->id,
            'file_name' => "list-{$n}.csv",
            'created_at' => now()->subMinutes(100 - $n),
        ]);
    }
    MemberList::factory()->create(['organisation_id' => $tree['other_union']->id, 'file_name' => 'other-union.csv']);

    app(OrgContext::class)->tree($tree['union']);
    // Warm the permission and translation caches, so only the table's own queries are counted.
    Livewire\Livewire::test(ListMemberLists::class);

    $this->assertQueryCountBelow(10, function () {
        Livewire\Livewire::test(ListMemberLists::class)
            ->assertSeeInOrder(['list-20.csv', 'list-19.csv', 'list-11.csv'])
            ->assertSee('Uploader 19')
            ->assertDontSee('other-union.csv');
    });

    $this->get(ListMemberLists::getUrl(tenant: $tree['union']))->assertOk()
        ->assertSee('Member lists')
        ->assertSee('Upload a member list')
        ->assertSee('data-help="members.union.lists"', false);
});
