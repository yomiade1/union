<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Notification;
use Modules\Core\Actions\UpdateSetting;
use Modules\Identity\Enums\UserStatus;
use Modules\Members\Jobs\RemindListReupload;
use Modules\Members\Notifications\MemberListReuploadDue;

beforeEach(function () {
    Notification::fake();
    $this->tree = $this->organisationTree();
    $this->admin = $this->orgUser($this->tree['union'], ['members.lists.manage']);
});

it('reminds after reupload_months and not before', function () {
    $list = $this->memberList($this->tree['union'], [['1', 'Okafor']]);

    $list->forceFill(['effective_at' => now()->subMonths(6)->addDay()])->save();
    (new RemindListReupload)->handle();
    Notification::assertNothingSent();
    expect($list->refresh()->reminded_at)->toBeNull();

    $list->forceFill(['effective_at' => now()->subMonths(6)->subDay()])->save();
    (new RemindListReupload)->handle();
    Notification::assertSentTo($this->admin, MemberListReuploadDue::class, fn (MemberListReuploadDue $n): bool => $n->listId === $list->id);
    expect($list->refresh()->reminded_at)->not->toBeNull();
});

it('reminds once per period', function () {
    $list = $this->memberList($this->tree['union'], [['1', 'Okafor']]);
    $list->forceFill(['effective_at' => now()->subMonths(13)])->save();

    (new RemindListReupload)->handle();
    (new RemindListReupload)->handle();
    Notification::assertSentToTimes($this->admin, MemberListReuploadDue::class, 1);

    $this->travel(6)->months();
    $this->travel(1)->day();
    (new RemindListReupload)->handle();
    Notification::assertSentToTimes($this->admin, MemberListReuploadDue::class, 2);
});

it('can be turned off at the union with 0', function () {
    app(UpdateSetting::class)->handle('system', 'members.lists.reupload_months', 0, $this->tree['union']);
    $list = $this->memberList($this->tree['council'], [['1', 'Okafor']]);
    $list->forceFill(['effective_at' => now()->subYears(2)])->save();
    $other = $this->memberList($this->tree['other_union'], [['1', 'Okafor']]);
    $other->forceFill(['effective_at' => now()->subYears(2)])->save();
    $otherAdmin = $this->orgUser($this->tree['other_union'], ['members.lists.manage']);

    (new RemindListReupload)->handle();

    Notification::assertNotSentTo($this->admin, MemberListReuploadDue::class);
    Notification::assertSentTo($otherAdmin, MemberListReuploadDue::class);
});

it('tells only active people who may manage lists there', function () {
    $viewer = $this->orgUser($this->tree['union'], ['members.members.view']);
    $suspended = $this->orgUser($this->tree['union'], ['members.lists.manage']);
    $suspended->forceFill(['status' => UserStatus::Suspended])->save();
    $branchAdmin = $this->orgUser($this->tree['branch'], ['members.lists.manage']);
    $list = $this->memberList($this->tree['council'], [['1', 'Okafor']]);
    $list->forceFill(['effective_at' => now()->subYear()])->save();

    (new RemindListReupload)->handle();

    Notification::assertSentTo($this->admin, MemberListReuploadDue::class);
    Notification::assertNotSentTo([$viewer, $suspended, $branchAdmin], MemberListReuploadDue::class);
});

it('tells a council admin about their council list, not a sibling council\'s', function () {
    $sibling = $this->app->make(Modules\Orgs\Actions\CreateOrganisation::class)->handle('system', new Modules\Orgs\Data\OrganisationData(
        type: Modules\Orgs\Enums\OrganisationType::Council, name: 'Ogun State Council', parent: $this->tree['union'], state: 'OG',
    ));
    $sibling->forceFill(['status' => Modules\Orgs\Enums\OrganisationStatus::Active])->save();
    $councilAdmin = $this->orgUser($this->tree['council'], ['members.lists.manage']);
    $siblingAdmin = $this->orgUser($sibling, ['members.lists.manage']);
    $list = $this->memberList($this->tree['council'], [['1', 'Okafor']]);
    $list->forceFill(['effective_at' => now()->subYear()])->save();

    (new RemindListReupload)->handle();

    Notification::assertSentTo([$councilAdmin, $this->admin], MemberListReuploadDue::class);
    Notification::assertNotSentTo($siblingAdmin, MemberListReuploadDue::class);
});

it('names the organisation and the list date in the mail', function () {
    $list = $this->memberList($this->tree['union'], [['1', 'Okafor']]);
    $list->forceFill(['effective_at' => now()->subYear()])->save();

    $mail = (new MemberListReuploadDue($list->id))->toMail($this->admin);

    expect($mail->introLines[0])->toContain('Medical and Health Workers Union')
        ->and($mail->introLines[0])->toContain($list->effective_at->format('j M Y'));
});

it('does not remind for lists that are not in use', function () {
    $list = $this->memberList($this->tree['union'], [['1', 'Okafor']], 'replaced');
    $list->forceFill(['effective_at' => now()->subYear()])->save();

    (new RemindListReupload)->handle();

    Notification::assertNothingSent();
});
