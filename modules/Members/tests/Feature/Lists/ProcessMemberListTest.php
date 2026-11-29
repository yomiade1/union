<?php

declare(strict_types=1);

use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Modules\Core\Actions\UpdateSetting;
use Modules\Core\Media\Media;
use Modules\Members\Actions\MapMemberList;
use Modules\Members\Actions\UploadMemberList;
use Modules\Members\Enums\ListProblem;
use Modules\Members\Enums\MemberListStatus;
use Modules\Members\Jobs\ProcessMemberList;
use Modules\Members\Lists\ListMapping;
use Modules\Members\Models\MemberList;
use Modules\Members\Models\MemberListRow;
use Modules\Members\Notifications\MemberListProcessed;
use Modules\Members\Support\StaffNumber;

beforeEach(function () {
    Storage::fake('local');
    Queue::fake();
    Notification::fake();
    $this->tree = $this->organisationTree();
    $this->admin = $this->orgUser($this->tree['union'], ['members.lists.manage']);
});

/**
 * Uploads, maps (staff no, surname, first name, branch, status) and processes a list.
 */
function processList(Modules\Identity\Models\User $admin, Modules\Orgs\Models\Organisation $org, string $csv, ?ListMapping $mapping = null, bool $hasHeader = true): MemberList
{
    $list = app(UploadMemberList::class)->handle($admin, $org, UploadedFile::fake()->createWithContent('list.csv', $csv), $hasHeader);
    app(MapMemberList::class)->handle($admin, $list, $mapping ?? new ListMapping(staffNo: 0, surname: 1, firstName: 2, branch: 3, status: 4));
    (new ProcessMemberList($list->id))->handle();

    return $list->refresh();
}

it('stores hashed staff numbers, normalised names and the encrypted row', function () {
    $list = processList($this->admin, $this->tree['branch'], "Staff no,Surname,First name,Branch,Status\n0048121,Ọlábísí,Adé  Bola,LASUTH  Branch,active\nPSN-77,Okafor,,,Retired\n");

    expect($list->status)->toBe(MemberListStatus::Ready)
        ->and($list->row_count)->toBe(2)
        ->and($list->valid_count)->toBe(2)
        ->and($list->error_count)->toBe(0)
        ->and($list->errors)->toBe([])
        ->and($list->processed_at)->not->toBeNull();

    $rows = MemberListRow::query()->orderBy('row_number')->get();
    expect($rows)->toHaveCount(2)
        ->and($rows[0]->row_number)->toBe(2)
        ->and($rows[0]->organisation_id)->toBe($this->tree['branch']->id)
        ->and($rows[0]->staff_no_hash)->toBe(StaffNumber::hash('48121', $this->tree['union']))
        ->and($rows[0]->surname_norm)->toBe('olabisi')
        ->and($rows[0]->first_name_norm)->toBe('ade bola')
        ->and($rows[0]->branch_ref)->toBe('lasuth branch')
        ->and($rows[0]->retired)->toBeFalse()
        ->and($rows[0]->raw)->toBe(['staff_no' => '0048121', 'surname' => 'Ọlábísí', 'first_name' => 'Adé  Bola', 'branch' => 'LASUTH  Branch', 'status' => 'active'])
        ->and($rows[1]->staff_no_hash)->toBe(StaffNumber::hash('PSN77', $this->tree['union']))
        ->and($rows[1]->first_name_norm)->toBeNull()
        ->and($rows[1]->branch_ref)->toBeNull()
        ->and($rows[1]->retired)->toBeTrue();

    $stored = json_encode(DB::table('member_list_rows')->get()->all());
    expect($stored)->not->toContain('48121')
        ->and($stored)->not->toContain('PSN')
        ->and(json_encode(DB::table('member_lists')->get()->all()))->not->toContain('48121');
});

it('counts problems by row number without cell values', function () {
    $list = processList($this->admin, $this->tree['union'], implode("\n", [
        'Staff no,Surname',
        ',Okafor',
        'AB#12,Bello',
        '48121,',
        str_repeat('9', 31).',Long',
        '55001,Eze',
        '055001,Eze Again',
        '55002,Obi',
    ]), new ListMapping(staffNo: 0, surname: 1));

    expect($list->status)->toBe(MemberListStatus::Ready)
        ->and($list->row_count)->toBe(7)
        ->and($list->valid_count)->toBe(2)
        ->and($list->error_count)->toBe(5)
        ->and($list->errors)->toBe([
            ['row' => 2, 'problem' => ListProblem::StaffNoMissing->value],
            ['row' => 3, 'problem' => ListProblem::StaffNoInvalid->value],
            ['row' => 4, 'problem' => ListProblem::SurnameMissing->value],
            ['row' => 5, 'problem' => ListProblem::StaffNoInvalid->value],
            ['row' => 7, 'problem' => ListProblem::StaffNoDuplicate->value],
        ]);

    expect(MemberListRow::query()->orderBy('row_number')->pluck('surname_norm')->all())->toBe(['eze', 'obi'])
        ->and(json_encode($list->errors))->not->toContain('Okafor')
        ->and(json_encode($list->errors))->not->toContain('AB#12');
});

it('keeps at most 50 problems', function () {
    $csv = "Staff no,Surname\n".str_repeat(",Nobody\n", 60);

    $list = processList($this->admin, $this->tree['union'], $csv, new ListMapping(staffNo: 0, surname: 1));

    expect($list->error_count)->toBe(60)
        ->and($list->errors)->toHaveCount(50);
});

it('reads a file without a header row from the first line', function () {
    $list = processList($this->admin, $this->tree['union'], "48121,Okafor\n48122,Bello\n", new ListMapping(staffNo: 0, surname: 1), hasHeader: false);

    expect($list->valid_count)->toBe(2)
        ->and(MemberListRow::query()->orderBy('row_number')->pluck('row_number')->all())->toBe([1, 2]);
});

it('marks rows retired by the status value, ignoring case', function () {
    $list = processList($this->admin, $this->tree['union'], "Staff,Surname,Status\n1,A,PENSIONER\n2,B,pensioner\n3,C,active\n",
        new ListMapping(staffNo: 0, surname: 1, status: 2, retiredValue: 'Pensioner'));

    expect(MemberListRow::query()->orderBy('row_number')->pluck('retired')->all())->toBe([true, true, false])
        ->and($list->valid_count)->toBe(3);
});

it('fails a list with too many rows and keeps none', function () {
    app(UpdateSetting::class)->handle('system', 'members.lists.max_rows', 1000);
    $csv = "Staff no,Surname\n";
    foreach (range(1, 1001) as $n) {
        $csv .= "{$n},Name\n";
    }

    $list = processList($this->admin, $this->tree['union'], $csv, new ListMapping(staffNo: 0, surname: 1));

    expect($list->status)->toBe(MemberListStatus::Failed)
        ->and($list->failure)->toBe(ListProblem::TooManyRows)
        ->and(MemberListRow::query()->count())->toBe(0);
});

it('fails an unreadable file', function () {
    $png = "\x89PNG\r\n\x1A\n\x00\x00\x00\rIHDR\x00\x00";
    $list = app(UploadMemberList::class)->handle($this->admin, $this->tree['union'], UploadedFile::fake()->createWithContent('list.csv', "a,b\n1,2\n"), true);
    app(MapMemberList::class)->handle($this->admin, $list, new ListMapping(staffNo: 0, surname: 1));
    $media = Media::query()->sole();
    Storage::disk('local')->put($media->path, $png);
    Log::spy();

    (new ProcessMemberList($list->id))->handle();

    $list->refresh();
    expect($list->status)->toBe(MemberListStatus::Failed)
        ->and($list->failure)->toBe(ListProblem::Unreadable)
        ->and(MemberListRow::query()->count())->toBe(0);
    Notification::assertSentTo($this->admin, MemberListProcessed::class, fn (MemberListProcessed $n): bool => $n->listId === $list->id);
});

it('fails when the file is gone', function () {
    $list = app(UploadMemberList::class)->handle($this->admin, $this->tree['union'], UploadedFile::fake()->createWithContent('list.csv', "a,b\n1,2\n"), true);
    app(MapMemberList::class)->handle($this->admin, $list, new ListMapping(staffNo: 0, surname: 1));
    Storage::disk('local')->delete(Media::query()->sole()->path);

    (new ProcessMemberList($list->id))->handle();

    expect($list->refresh()->failure)->toBe(ListProblem::Unreadable);
});

it('tells the uploader', function () {
    $list = processList($this->admin, $this->tree['union'], "Staff no,Surname\n1,A\n", new ListMapping(staffNo: 0, surname: 1));

    Notification::assertSentTo($this->admin, MemberListProcessed::class, function (MemberListProcessed $notification) use ($list): bool {
        $mail = $notification->toMail($this->admin);

        return $notification->listId === $list->id
            && $notification->via($this->admin) === ['mail', 'database']
            && $mail->subject === 'Your member list is ready to check'
            && ! str_contains((string) json_encode($notification->toArray($this->admin)), 'list.csv');
    });
});

it('sets the file to expire 30 days after processing', function () {
    $this->freezeTime();

    processList($this->admin, $this->tree['union'], "Staff no,Surname\n1,A\n", new ListMapping(staffNo: 0, surname: 1));

    expect(Media::query()->sole()->expires_at?->equalTo(now()->addDays(30)->startOfSecond()))->toBeTrue();
});

it('keeps the file for members.lists.file_keep_days', function () {
    $this->freezeTime();
    app(UpdateSetting::class)->handle('system', 'members.lists.file_keep_days', 7);

    processList($this->admin, $this->tree['union'], "Staff no,Surname\n1,A\n", new ListMapping(staffNo: 0, surname: 1));

    expect(Media::query()->sole()->expires_at?->equalTo(now()->addDays(7)->startOfSecond()))->toBeTrue();
});

it('inserts rows 500 at a time', function () {
    $csv = "Staff no,Surname\n";
    foreach (range(1, 1200) as $n) {
        $csv .= "{$n},Name\n";
    }
    $list = app(UploadMemberList::class)->handle($this->admin, $this->tree['union'], UploadedFile::fake()->createWithContent('list.csv', $csv), true);
    app(MapMemberList::class)->handle($this->admin, $list, new ListMapping(staffNo: 0, surname: 1));
    $inserts = 0;
    DB::listen(function (QueryExecuted $query) use (&$inserts): void {
        if (str_starts_with($query->sql, 'insert into "member_list_rows"')) {
            $inserts++;
        }
    });

    (new ProcessMemberList($list->id))->handle();

    expect($inserts)->toBe(3)
        ->and(MemberListRow::query()->count())->toBe(1200)
        ->and($list->refresh()->valid_count)->toBe(1200);
});

it('never writes cell values to the log', function () {
    Log::spy();

    processList($this->admin, $this->tree['union'], "Staff no,Surname\n48121,Okafor\n", new ListMapping(staffNo: 0, surname: 1));

    Log::shouldNotHaveReceived('info', fn (string $message, array $context = []): bool => str_contains($message.json_encode($context), 'Okafor') || str_contains($message.json_encode($context), '48121'));
    Log::shouldNotHaveReceived('warning', fn (string $message, array $context = []): bool => str_contains($message.json_encode($context), 'Okafor'));
});

it('is unique per list on the bulk queue and tried once', function () {
    $job = new ProcessMemberList(42);

    expect($job->uniqueId())->toBe('42')
        ->and($job->queue)->toBe('bulk')
        ->and($job->tries)->toBe(1)
        ->and($job->timeout)->toBe(900)
        ->and($job)->toBeInstanceOf(Illuminate\Contracts\Queue\ShouldBeUnique::class);
});
