<?php

declare(strict_types=1);

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Modules\Core\Media\Media;
use Modules\Core\Tabular\TableFormat;
use Modules\Members\Enums\MemberListStatus;
use Modules\Members\Jobs\ProcessMemberList;
use Modules\Members\Models\MemberList;
use Modules\Members\Models\MemberListRow;
use Modules\Members\Panels\Union\Resources\MemberListResource\Pages\MapMemberList;
use Modules\Members\Panels\Union\Resources\MemberListResource\Pages\UploadMemberList;
use Modules\Members\Support\StaffNumber;
use Tests\Support\Xlsx;

beforeEach(function () {
    Storage::fake('local');
    Queue::fake();
    Notification::fake();
    $this->tree = $this->organisationTree();
    $this->admin = $this->asUnionAdmin($this->tree['union'], ['members.lists.manage']);
    $this->path = tempnam(sys_get_temp_dir(), 'xlsx');
});

afterEach(function () {
    @unlink($this->path);
});

function xlsxUploadUrl(Modules\Orgs\Models\Organisation $org): string
{
    return route('filament.union.members.lists.upload', ['tenant' => $org]);
}

it('uploads, maps and processes an xlsx list end to end', function () {
    Xlsx::workbook($this->path, [
        Xlsx::row(1, Xlsx::cell('A1', 's', '0'), Xlsx::cell('B1', 's', '1'), Xlsx::cell('C1', 's', '2'))
        .Xlsx::row(2, Xlsx::cell('A2', '', '48121'), Xlsx::cell('B2', 's', '3'), Xlsx::cell('C2', 's', '4'))
        .Xlsx::row(3, Xlsx::cell('A3', '', '4.8122E+4'), Xlsx::inline('B3', 'Bello'))
        .Xlsx::row(4, Xlsx::inline('B4', 'Eze')),
    ], ['IPPIS No', 'Surname', 'Other names', 'Okafor', 'Chidi']);

    $this->get(UploadMemberList::getUrl(tenant: $this->tree['union']))
        ->assertOk()->assertSee('accept=".csv,text/csv,.xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet"', false)
        ->assertSee('A CSV or Excel (.xlsx) file');

    $response = $this->post(xlsxUploadUrl($this->tree['union']), [
        'file' => new UploadedFile($this->path, 'March members.xlsx', null, null, true),
        'has_header' => '1',
    ]);

    $list = MemberList::query()->sole();
    $response->assertRedirect(MapMemberList::getUrl(['record' => $list], tenant: $this->tree['union']));
    expect($list->format)->toBe(TableFormat::Xlsx)
        ->and($list->file_name)->toBe('March members.xlsx')
        ->and(Media::query()->sole()->path)->toEndWith('.xlsx');

    $this->get(MapMemberList::getUrl(['record' => $list], tenant: $this->tree['union']))->assertOk()
        ->assertSee('Okafor')->assertSee('Chidi');

    Livewire::test(MapMemberList::class, ['record' => $list->ulid])
        ->assertSet('data.staff_no', '0')
        ->assertSet('data.surname', '1')
        ->assertSet('data.first_name', '2')
        ->call('process');

    (new ProcessMemberList($list->id))->handle();

    $list->refresh();
    expect($list->status)->toBe(MemberListStatus::Ready)
        ->and($list->row_count)->toBe(3)
        ->and($list->valid_count)->toBe(2)
        ->and($list->errors)->toBe([['row' => 4, 'problem' => 'staff_no_missing']]);

    expect(MemberListRow::query()->orderBy('row_number')->pluck('staff_no_hash')->all())->toBe([
        StaffNumber::hash('48121', $this->tree['union']),
        StaffNumber::hash('48122', $this->tree['union']),
    ]);
});

it('reads a CSV renamed .xlsx as CSV', function () {
    file_put_contents($this->path, "Staff no,Surname\n48121,Okafor\n");

    $this->post(xlsxUploadUrl($this->tree['union']), [
        'file' => new UploadedFile($this->path, 'members.xlsx', null, null, true),
        'has_header' => '1',
    ])->assertRedirect();

    expect(MemberList::query()->sole()->format)->toBe(TableFormat::Csv);
});

it('refuses a zip that is not a workbook', function () {
    Xlsx::zip($this->path, ['readme.txt' => 'hello']);

    $this->post(xlsxUploadUrl($this->tree['union']), [
        'file' => new UploadedFile($this->path, 'members.xlsx', null, null, true),
    ])->assertRedirect(UploadMemberList::getUrl(tenant: $this->tree['union']))
        ->assertSessionHasErrors(['file' => 'The file must be a CSV or Excel (.xlsx) file']);

    expect(MemberList::query()->count())->toBe(0);
});

it('fails a workbook that declares a huge entry when it is processed', function () {
    Xlsx::workbook($this->path, [Xlsx::row(1, Xlsx::inline('A1', 'Staff no'), Xlsx::inline('B1', 'Surname'))]);
    Xlsx::declareSize($this->path, 200 * 1024 * 1024);

    $this->post(xlsxUploadUrl($this->tree['union']), [
        'file' => new UploadedFile($this->path, 'members.xlsx', null, null, true),
        'has_header' => '1',
    ])->assertRedirect();
    $list = MemberList::query()->sole();
    app(Modules\Members\Actions\MapMemberList::class)->handle($this->admin, $list, new Modules\Members\Lists\ListMapping(staffNo: 0, surname: 1));

    (new ProcessMemberList($list->id))->handle();

    expect($list->refresh()->status)->toBe(MemberListStatus::Failed)
        ->and($list->failure?->value)->toBe('unreadable');
});
