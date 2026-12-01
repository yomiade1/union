<?php

declare(strict_types=1);

use Database\Seeders\RolesSeeder;
use Livewire\Livewire;
use Modules\Core\Audit\AuditEntry;
use Modules\Identity\Models\User;
use Modules\Members\Enums\DataRequestStatus;
use Modules\Members\Enums\DataRequestType;
use Modules\Members\Models\DataRequest;
use Modules\Members\Panels\Admin\Resources\DataRequestResource;
use Modules\Members\Panels\Admin\Resources\DataRequestResource\Pages\ListDataRequests;
use Modules\Members\Panels\Admin\Resources\DataRequestResource\Pages\ViewDataRequest;

beforeEach(function () {
    $this->fakeSms();
    $this->memberUser = $this->member(['phone_e164' => '+2348034127756']);
});

function dataRequest(Tests\TestCase $test, array $attributes = []): DataRequest
{
    $user = (fn () => $this->memberUser)->call($test);

    return DataRequest::factory()->create(['user_id' => $user->id, ...$attributes]);
}

it('needs members.data_requests.manage, which Compliance has', function () {
    $request = dataRequest($this);
    $this->asStaff(['core.audit.view']);
    $this->get(DataRequestResource::getUrl('index'))->assertForbidden();
    $this->get(DataRequestResource::getUrl('view', ['record' => $request]))->assertForbidden();

    $this->seed(RolesSeeder::class);
    $compliance = $this->staff();
    $compliance->assignRole('Compliance');
    $this->actingAs($compliance);
    $this->get(DataRequestResource::getUrl('index'))->assertOk()
        ->assertSee('Data requests')
        ->assertSee('data-help="members.admin.data_requests"', false);
});

it('masks the phone in the list and marks overdue requests', function () {
    dataRequest($this, ['type' => DataRequestType::Correct, 'due_at' => now()->subDay()]);
    dataRequest($this, ['type' => DataRequestType::Export, 'status' => DataRequestStatus::Completed, 'due_at' => now()->subDay(), 'completed_at' => now()]);
    $this->asStaff(['members.data_requests.manage']);

    $response = $this->get(DataRequestResource::getUrl('index'))->assertOk()
        ->assertSee('+234803****756')
        ->assertDontSee('+2348034127756')
        ->assertDontSee('0803 412 7756');
    expect(substr_count((string) $response->getContent(), 'Overdue'))->toBe(1);
});

it('completes a correction with a note, audits and texts the member', function () {
    $request = dataRequest($this, ['type' => DataRequestType::Correct, 'details' => 'Surname is Okafor']);
    $staff = $this->asStaff(['members.data_requests.manage']);

    $this->get(DataRequestResource::getUrl('view', ['record' => $request]))->assertOk()->assertSee('Surname is Okafor');

    Livewire::test(ViewDataRequest::class, ['record' => $request->ulid])
        ->callAction('progress')->assertHasNoActionErrors();
    expect($request->refresh()->status)->toBe(DataRequestStatus::InProgress)
        ->and($request->handled_by)->toBe($staff->id);

    Livewire::test(ViewDataRequest::class, ['record' => $request->ulid])
        ->callAction('complete', data: ['note' => ''])->assertHasActionErrors(['note' => 'required']);
    Livewire::test(ViewDataRequest::class, ['record' => $request->ulid])
        ->callAction('complete', data: ['note' => 'Fixed your surname.'])->assertHasNoActionErrors();

    $request->refresh();
    expect($request->status)->toBe(DataRequestStatus::Completed)
        ->and($request->note)->toBe('Fixed your surname.')
        ->and($request->completed_at)->not->toBeNull();
    $audit = AuditEntry::query()->where('action', 'members.data_request.completed')->sole();
    expect($audit->meta)->toEqual(['type' => 'correct']);
    $this->fakeSms()->assertSentTo('+2348034127756', fn ($m) => str_contains($m->text, 'we\'ve answered your data request'));
});

it('refuses a correction with a note', function () {
    $request = dataRequest($this, ['type' => DataRequestType::Correct, 'details' => 'Change my union']);
    $this->asStaff(['members.data_requests.manage']);

    Livewire::test(ViewDataRequest::class, ['record' => $request->ulid])
        ->callAction('refuse', data: ['note' => ''])->assertHasActionErrors(['note' => 'required']);
    Livewire::test(ViewDataRequest::class, ['record' => $request->ulid])
        ->callAction('refuse', data: ['note' => 'Your union must change this.'])->assertHasNoActionErrors();

    expect($request->refresh()->status)->toBe(DataRequestStatus::Refused)
        ->and(AuditEntry::query()->where('action', 'members.data_request.refused')->sole()->meta)->toEqual(['type' => 'correct']);
    $this->fakeSms()->assertSentTo('+2348034127756');
});

it('has no actions for export rows', function () {
    $request = dataRequest($this, ['type' => DataRequestType::Export]);
    $this->asStaff(['members.data_requests.manage']);

    Livewire::test(ViewDataRequest::class, ['record' => $request->ulid])
        ->assertActionHidden('progress')
        ->assertActionHidden('complete')
        ->assertActionHidden('refuse');
});

it('lists 25 requests in fewer than 10 queries', function () {
    foreach (range(1, 25) as $i) {
        $user = User::factory()->create();
        DataRequest::factory()->create(['user_id' => $user->id, 'handled_by' => $this->staff()->id]);
    }
    $this->asStaff(['members.data_requests.manage']);
    Livewire::test(ListDataRequests::class)->assertOk();

    $this->assertQueryCountBelow(10, fn () => Livewire::test(ListDataRequests::class)->assertOk()->assertCanSeeTableRecords(DataRequest::query()->get()));
});
