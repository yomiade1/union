<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Storage;
use Modules\Core\Audit\AuditEntry;
use Modules\Core\Media\MediaPurpose;
use Modules\Core\Media\StorePrivateFile;
use Modules\Members\Actions\DiscardMemberList;
use Modules\Members\Enums\MemberListStatus;
use Modules\Members\Models\MemberListRow;

beforeEach(function () {
    Storage::fake('local');
    $this->tree = $this->organisationTree();
    $this->admin = $this->orgUser($this->tree['union'], ['members.lists.manage']);
});

it('deletes the rows, expires the file and audits', function (string $status) {
    $list = $this->memberList($this->tree['union'], [['1', 'Okafor'], ['2', 'Bello']], $status);
    $media = app(StorePrivateFile::class)->handle("a,b\n", 'text/csv', 'csv', MediaPurpose::MEMBER_LIST, $list);
    $list->forceFill(['media_id' => $media->id])->save();
    $this->freezeSecond();

    app(DiscardMemberList::class)->handle($this->admin, $list);

    expect($list->refresh()->status)->toBe(MemberListStatus::Discarded)
        ->and(MemberListRow::query()->where('member_list_id', $list->id)->count())->toBe(0)
        ->and($media->refresh()->expires_at?->equalTo(now()))->toBeTrue();

    expect(AuditEntry::query()->where('action', 'members.list.discarded')->sole()->meta)->toBe(['list' => $list->ulid, 'status' => $status]);
})->with(['ready', 'failed']);

it('cannot discard an active list', function () {
    $list = $this->memberList($this->tree['union'], [['1', 'Okafor']]);

    expect(fn () => app(DiscardMemberList::class)->handle($this->admin, $list))->toThrow(LogicException::class);
    expect($list->refresh()->status)->toBe(MemberListStatus::Active)
        ->and(MemberListRow::query()->where('member_list_id', $list->id)->count())->toBe(1);
});

it('refuses someone without members.lists.manage', function () {
    $viewer = $this->orgUser($this->tree['union'], ['members.members.view']);
    $list = $this->memberList($this->tree['union'], [['1', 'Okafor']], 'ready');

    expect(fn () => app(DiscardMemberList::class)->handle($viewer, $list))->toThrow(Illuminate\Auth\Access\AuthorizationException::class);
});
