<?php

declare(strict_types=1);

namespace Modules\Members\Jobs;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Modules\Core\Media\Media;
use Modules\Core\Tabular\UnreadableTable;
use Modules\Members\Enums\ListProblem;
use Modules\Members\Enums\MemberListStatus;
use Modules\Members\Lists\ListMapping;
use Modules\Members\Models\MemberList;
use Modules\Members\Models\MemberListRow;
use Modules\Members\Notifications\MemberListProcessed;
use Modules\Members\Support\PersonName;
use Modules\Members\Support\StaffNumber;
use Modules\Orgs\Models\Organisation;
use Throwable;

/**
 * Reads a mapped member list into member_list_rows (UNI-03, ADR-031): the staff
 * number only as a keyed hash per union, normalised names and branch, a retired
 * flag, the mapped cells encrypted. Problems are kept as row numbers and problem
 * names (the first 50); a staff number seen on an earlier row is a duplicate and
 * the first row is kept. Too many rows or an unreadable file fails the list and
 * keeps no rows. The file then expires members.lists.file_keep_days after processing. Cell
 * values never reach logs, errors or the audit log.
 */
final class ProcessMemberList implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public const int BATCH = 500;

    public const int STAFF_NO_MAX = 30;

    public int $tries = 1;

    public int $timeout = 900;

    public function __construct(public readonly int $listId)
    {
        $this->onQueue('bulk');
    }

    public function uniqueId(): string
    {
        return (string) $this->listId;
    }

    public function handle(): void
    {
        $list = MemberList::query()->find($this->listId);
        if ($list === null || $list->status !== MemberListStatus::Processing) {
            return;
        }

        try {
            $this->process($list);
        } catch (Throwable $e) {
            // Only the class: messages of database errors carry the row's values.
            Log::warning('members.list.failed', ['list' => $list->ulid, 'error' => $e::class]);
            $this->markFailed($list, ListProblem::Unreadable);
        }

        $list->refresh();
        $media = $list->media;
        if ($media instanceof Media) {
            $media->expireAt(($list->processed_at ?? CarbonImmutable::now())->addDays(self::fileKeepDays()));
        }

        $uploader = $list->uploader;
        if ($uploader !== null) {
            $uploader->notify(new MemberListProcessed($list->id, $list->status === MemberListStatus::Ready));
        }
    }

    private function process(MemberList $list): void
    {
        $mapping = $list->listMapping();
        $media = $list->media;
        $union = $list->organisation?->union();
        if ($mapping === null || ! $media instanceof Media || ! $union instanceof Organisation) {
            throw new UnreadableTable('The list has no mapping, file or union.');
        }

        $path = Storage::disk($media->disk)->path($media->path);
        $max = self::maxRows();
        $now = CarbonImmutable::now();

        MemberListRow::query()->where('member_list_id', $list->id)->delete();

        $rowCount = 0;
        $valid = 0;
        $errorCount = 0;
        $errors = [];
        $seen = [];
        $batch = [];
        $skipHeader = $list->has_header;

        foreach ($list->format->reader()->rows($path) as $number => $cells) {
            if ($skipHeader) {
                $skipHeader = false;

                continue;
            }

            if (++$rowCount > $max) {
                $this->markFailed($list, ListProblem::TooManyRows);

                return;
            }

            $mapped = $mapping->cells($cells);
            [$row, $problem] = $this->row($list, $union, $mapping, $mapped, $number, $seen, $now);

            if ($problem !== null) {
                $errorCount++;
                if (count($errors) < MemberList::MAX_ERRORS) {
                    $errors[] = ['row' => $number, 'problem' => $problem->value];
                }

                continue;
            }

            $valid++;
            $batch[] = $row;
            if (count($batch) >= self::BATCH) {
                DB::table('member_list_rows')->insert($batch);
                $batch = [];
            }
        }

        if ($batch !== []) {
            DB::table('member_list_rows')->insert($batch);
        }

        $list->forceFill([
            'status' => MemberListStatus::Ready,
            'row_count' => $rowCount,
            'valid_count' => $valid,
            'error_count' => $errorCount,
            'errors' => $errors,
            'failure' => null,
            'processed_at' => $now,
        ])->save();
    }

    /**
     * @param  array<string, string>  $mapped
     * @param  array<string, true>  $seen  normalised staff numbers of earlier valid rows
     * @return array{0: array<string, mixed>|null, 1: ListProblem|null}
     */
    private function row(MemberList $list, Organisation $union, ListMapping $mapping, array $mapped, int $number, array &$seen, CarbonImmutable $now): array
    {
        $staffNo = StaffNumber::normalise($mapped['staff_no'] ?? '');
        if ($staffNo === '') {
            return [null, ListProblem::StaffNoMissing];
        }
        if (strlen($staffNo) > self::STAFF_NO_MAX || preg_match('/^[A-Z0-9]+$/', $staffNo) !== 1) {
            return [null, ListProblem::StaffNoInvalid];
        }

        $surname = mb_substr(PersonName::normalise($mapped['surname'] ?? ''), 0, 80);
        if ($surname === '') {
            return [null, ListProblem::SurnameMissing];
        }

        if (isset($seen[$staffNo])) {
            return [null, ListProblem::StaffNoDuplicate];
        }
        $seen[$staffNo] = true;

        $firstName = mb_substr(PersonName::normalise($mapped['first_name'] ?? ''), 0, 120);
        $branch = mb_substr(PersonName::normalise($mapped['branch'] ?? ''), 0, 120);
        $status = mb_strtolower(trim($mapped['status'] ?? ''));

        return [[
            'member_list_id' => $list->id,
            'organisation_id' => $list->organisation_id,
            'row_number' => $number,
            'staff_no_hash' => StaffNumber::hash($staffNo, $union),
            'surname_norm' => $surname,
            'first_name_norm' => $firstName === '' ? null : $firstName,
            'branch_ref' => $branch === '' ? null : $branch,
            'retired' => $mapping->status !== null && $status !== '' && $status === mb_strtolower($mapping->retiredValue),
            // Bulk inserts skip casts: the same format as the model's encrypted:array cast.
            'raw' => Crypt::encryptString((string) json_encode($mapped)),
            'created_at' => $now,
            'updated_at' => $now,
        ], null];
    }

    private function markFailed(MemberList $list, ListProblem $problem): void
    {
        MemberListRow::query()->where('member_list_id', $list->id)->delete();

        $list->forceFill([
            'status' => MemberListStatus::Failed,
            'failure' => $problem,
            'valid_count' => 0,
            'processed_at' => CarbonImmutable::now(),
        ])->save();
    }

    private static function fileKeepDays(): int
    {
        $days = setting('members.lists.file_keep_days');

        return is_int($days) && $days > 0 ? $days : 30;
    }

    private static function maxRows(): int
    {
        $max = setting('members.lists.max_rows');

        return is_int($max) && $max > 0 ? $max : 200000;
    }
}
