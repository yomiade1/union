<?php

declare(strict_types=1);

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Modules\Core\Audit\AuditEntry;
use Modules\Core\Media\Media;
use Modules\Core\Media\MediaPurpose;
use Modules\Core\Media\StorePrivateFile;
use Modules\Members\Actions\ActivateMemberList;
use Modules\Members\Enums\MemberListStatus;
use Modules\Members\Jobs\RematchAfterListChange;
use Modules\Members\Models\MemberList;
use Modules\Members\Models\MemberListRow;

beforeEach(function () {
    Storage::fake('local');
    Queue::fake();
    $this->tree = $this->organisationTree();
    $this->admin = $this->orgUser($this->tree['union'], ['members.lists.manage']);
});

function listWithFile(MemberList $list): Media
{
    $media = app(StorePrivateFile::class)->handle("a,b\n", 'text/csv', 'csv', MediaPurpose::MEMBER_LIST, $list);
    $list->forceFill(['media_id' => $media->id])->save();

    return $media;
}

it('activates a ready list and audits it', function () {
    $list = $this->memberList($this->tree['union'], [['48121', 'Okafor'], ['48122', 'Bello']], 'ready');

    app(ActivateMemberList::class)->handle($this->admin, $list);

    $list->refresh();
    expect($list->status)->toBe(MemberListStatus::Active)
        ->and($list->effective_at)->not->toBeNull();

    $entry = AuditEntry::query()->where('action', 'members.list.activated')->sole();
    expect($entry->meta)->toEqual(['list' => $list->ulid, 'rows' => 2, 'old' => null])
        ->and($entry->actor_id)->toBe($this->admin->id);
});

it('replaces the old list, deletes its rows and expires its file now', function () {
    $old = $this->memberList($this->tree['union'], [['1', 'Okafor'], ['2', 'Bello']]);
    $oldMedia = listWithFile($old);
    $oldMedia->forceFill(['expires_at' => now()->addDays(20)])->save();
    $new = $this->memberList($this->tree['union'], [['3', 'Adamu']], 'ready');

    $this->freezeSecond();
    app(ActivateMemberList::class)->handle($this->admin, $new);

    expect($old->refresh()->status)->toBe(MemberListStatus::Replaced)
        ->and(MemberListRow::query()->where('member_list_id', $old->id)->count())->toBe(0)
        ->and(MemberListRow::query()->where('member_list_id', $new->id)->count())->toBe(1)
        ->and($oldMedia->refresh()->expires_at?->equalTo(now()))->toBeTrue()
        ->and($new->refresh()->status)->toBe(MemberListStatus::Active);

    expect(AuditEntry::query()->where('action', 'members.list.activated')->sole()->meta['old'])->toBe($old->ulid);
});

it('keeps a file expiry that is already sooner', function () {
    $old = $this->memberList($this->tree['union'], [['1', 'Okafor']]);
    $oldMedia = listWithFile($old);
    $oldMedia->forceFill(['expires_at' => now()->subDay()])->save();
    $sooner = $oldMedia->refresh()->expires_at;

    app(ActivateMemberList::class)->handle($this->admin, $this->memberList($this->tree['union'], [['3', 'Adamu']], 'ready'));

    expect($oldMedia->refresh()->expires_at?->equalTo($sooner))->toBeTrue();
});

it('allows only one active list per organisation in the database', function () {
    $this->memberList($this->tree['union'], [['1', 'Okafor']]);

    expect(fn () => DB::transaction(fn () => $this->memberList($this->tree['union'], [['2', 'Bello']])))
        ->toThrow(QueryException::class);
});

it('lets a council and its union each have an active list', function () {
    $councilAdmin = $this->orgUser($this->tree['council'], ['members.lists.manage']);
    $this->memberList($this->tree['union'], [['1', 'Okafor']]);
    $council = $this->memberList($this->tree['council'], [['2', 'Bello']], 'ready');

    app(ActivateMemberList::class)->handle($councilAdmin, $council);

    expect(MemberList::query()->where('status', 'active')->count())->toBe(2);
});

it('refuses a list that is not ready', function (string $status) {
    $list = $this->memberList($this->tree['union'], [['1', 'Okafor']], $status);

    expect(fn () => app(ActivateMemberList::class)->handle($this->admin, $list))->toThrow(LogicException::class);
    expect($list->refresh()->status->value)->toBe($status);
})->with(['uploaded', 'processing', 'failed', 'discarded', 'replaced']);

it('refuses a branch admin', function () {
    $branchAdmin = $this->orgUser($this->tree['union'], ['members.members.view', 'members.approvals.manage']);
    $list = $this->memberList($this->tree['union'], [['1', 'Okafor']], 'ready');

    expect(fn () => app(ActivateMemberList::class)->handle($branchAdmin, $list))->toThrow(AuthorizationException::class);
    expect($list->refresh()->status)->toBe(MemberListStatus::Ready);
});

it('starts the re-match after the change is committed', function () {
    $list = $this->memberList($this->tree['union'], [['1', 'Okafor']], 'ready');

    app(ActivateMemberList::class)->handle($this->admin, $list);

    Queue::assertPushedOn('bulk', RematchAfterListChange::class, fn (RematchAfterListChange $job): bool => $job->listId === $list->id && $job->afterCommit === true);
});
