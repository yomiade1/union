<?php

declare(strict_types=1);

use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Modules\Core\Actions\UpdateSetting;
use Modules\Core\Audit\AuditEntry;
use Modules\Core\Media\Media;
use Modules\Members\Enums\MemberListStatus;
use Modules\Members\Models\MemberList;
use Modules\Members\Panels\Union\Resources\MemberListResource\Pages\MapMemberList;

beforeEach(function () {
    Storage::fake('local');
    Storage::fake('public');
    $this->tree = $this->organisationTree();
});

function uploadUrl(Modules\Orgs\Models\Organisation $org): string
{
    return route('filament.union.members.lists.upload', ['tenant' => $org->ulid]);
}

function csvUpload(string $name = 'Members 2026.csv', string $contents = "Staff no,Surname\n48121,Okafor\n"): UploadedFile
{
    return UploadedFile::fake()->createWithContent($name, $contents);
}

it('registers the upload route under the tenant', function () {
    expect(uploadUrl($this->tree['union']))->toEndWith('/union/'.$this->tree['union']->ulid.'/member-lists');
});

it('lets a union admin upload a CSV through the form', function () {
    $admin = $this->asUnionAdmin($this->tree['union'], ['members.lists.manage']);

    $response = $this->post(uploadUrl($this->tree['union']), ['file' => csvUpload("Members\x07 2026.csv"), 'has_header' => '1']);

    $list = MemberList::query()->sole();
    $response->assertRedirect(MapMemberList::getUrl(['record' => $list], tenant: $this->tree['union']));
    expect($list->status)->toBe(MemberListStatus::Uploaded)
        ->and($list->organisation_id)->toBe($this->tree['union']->id)
        ->and($list->uploaded_by)->toBe($admin->id)
        ->and($list->file_name)->toBe('Members 2026.csv')
        ->and($list->format->value)->toBe('csv')
        ->and($list->has_header)->toBeTrue();

    $media = Media::query()->sole();
    expect($list->media_id)->toBe($media->id)
        ->and($media->purpose)->toBe('member_list')
        ->and($media->owner_type)->toBe($list->getMorphClass())
        ->and($media->owner_id)->toBe($list->id)
        ->and($media->expires_at)->toBeNull()
        ->and($media->path)->not->toContain('Members');
    Storage::disk('local')->assertExists($media->path);
    expect(Storage::disk('public')->allFiles())->toBe([]);

    $entry = AuditEntry::query()->where('action', 'members.list.uploaded')->sole();
    expect($entry->meta)->toBe(['list' => $list->ulid, 'format' => 'csv']);
});

it('remembers that the file has no header row', function () {
    $this->asUnionAdmin($this->tree['union'], ['members.lists.manage']);

    $this->post(uploadUrl($this->tree['union']), ['file' => csvUpload()])->assertRedirect();

    expect(MemberList::query()->sole()->has_header)->toBeFalse();
});

it('refuses a file over the size limit', function () {
    app(UpdateSetting::class)->handle('system', 'members.lists.max_upload_mb', 1);
    $this->asUnionAdmin($this->tree['union'], ['members.lists.manage']);

    $this->from('/union/'.$this->tree['union']->ulid.'/members/lists/upload')
        ->post(uploadUrl($this->tree['union']), ['file' => csvUpload(contents: str_repeat("48121,Okafor\n", 90_000))])
        ->assertRedirect()
        ->assertSessionHasErrors(['file' => 'The file must be 1 MB or smaller']);

    expect(MemberList::query()->count())->toBe(0)
        ->and(Storage::disk('local')->allFiles())->toBe([]);
});

it('refuses an image renamed to .csv', function () {
    $this->asUnionAdmin($this->tree['union'], ['members.lists.manage']);
    $image = imagecreatetruecolor(20, 20);
    ob_start();
    imagepng($image);
    $png = (string) ob_get_clean();

    $this->post(uploadUrl($this->tree['union']), ['file' => csvUpload('members.csv', $png)])
        ->assertSessionHasErrors(['file' => 'The file must be a CSV or Excel (.xlsx) file']);

    expect(MemberList::query()->count())->toBe(0);
});

it('asks for a file', function () {
    $this->asUnionAdmin($this->tree['union'], ['members.lists.manage']);

    $this->post(uploadUrl($this->tree['union']), [])->assertSessionHasErrors(['file' => 'Choose a member list to upload']);
});

it('refuses a branch admin', function () {
    $this->asUnionAdmin($this->tree['branch'], ['members.members.view', 'members.approvals.manage']);

    $this->post(uploadUrl($this->tree['branch']), ['file' => csvUpload()])->assertForbidden();
    expect(MemberList::query()->count())->toBe(0);
});

it('sends a guest to the union sign-in page', function () {
    $this->post(uploadUrl($this->tree['union']), ['file' => csvUpload()])->assertRedirect('/union/login');
});

it('does not find another union\'s organisation', function () {
    $this->asUnionAdmin($this->tree['union'], ['members.lists.manage']);

    $this->post(uploadUrl($this->tree['other_union']), ['file' => csvUpload()])->assertNotFound();
    expect(MemberList::query()->withoutGlobalScopes()->count())->toBe(0);
});

it('refuses a post without the CSRF token', function () {
    $this->asUnionAdmin($this->tree['union'], ['members.lists.manage']);
    $this->app->instance(PreventRequestForgery::class, new class($this->app, $this->app->make('encrypter')) extends PreventRequestForgery
    {
        protected function runningUnitTests()
        {
            return false;
        }
    });

    $this->post(uploadUrl($this->tree['union']), ['file' => csvUpload()])->assertStatus(419);
    expect(MemberList::query()->count())->toBe(0);
});

it('never offers more than PHP accepts', function () {
    app(UpdateSetting::class)->handle('system', 'members.lists.max_upload_mb', 50);

    expect(Modules\Members\Http\Controllers\Union\MemberListUploadController::maxMb())
        ->toBe(max(1, min(50, (int) floor(UploadedFile::getMaxFilesize() / 1048576))));
});
