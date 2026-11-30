<?php

declare(strict_types=1);

namespace Modules\Members\Actions;

use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Database\ConnectionInterface;
use Modules\Core\Audit\Audit;
use Modules\Core\Media\MediaPurpose;
use Modules\Core\Media\StorePrivateFile;
use Modules\Identity\Models\Device;
use Modules\Identity\Models\User;
use Modules\Members\Audit\MembersAuditAction;
use Modules\Members\Enums\DataRequestStatus;
use Modules\Members\Enums\DataRequestType;
use Modules\Members\Models\Consent;
use Modules\Members\Models\DataRequest;
use Modules\Members\Models\Dependant;
use Modules\Members\Models\Member;
use Modules\Members\Models\MemberVerification;
use Modules\Members\Models\Referral;
use Modules\Members\Notifications\DataExportReady;
use Modules\Orgs\Scopes\OrgScope;

/**
 * Builds the "Download my data" file (S3.20, ADR-036): one pretty-printed UTF-8
 * JSON document of the requester's own data only (every query is keyed by
 * their user or member id). No photos, no addresses, no other person's details
 * beyond the names of family members they added. Stored privately until
 * members.privacy.export_keep_days, then the member is told by text.
 */
final readonly class BuildDataExport
{
    public function __construct(private ConnectionInterface $db, private Audit $audit, private StorePrivateFile $store) {}

    public function handle(DataRequest $request): void
    {
        if ($request->type !== DataRequestType::Export || ! $request->status->isOpen()) {
            return;
        }
        $user = User::query()->find($request->user_id);
        if (! $user instanceof User) {
            return;
        }

        $json = json_encode(self::document($user), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $days = self::keepDays();

        $this->db->transaction(function () use ($request, $json, $days): void {
            $media = $this->store->handle($json, 'application/json', 'json', MediaPurpose::DATA_EXPORT, $request,
                CarbonImmutable::now()->addDays($days));

            $request->forceFill([
                'status' => DataRequestStatus::Completed,
                'completed_at' => now(),
                'file_media_id' => $media->id,
            ])->save();

            $this->audit->by('system')->record(MembersAuditAction::DATA_REQUEST_COMPLETED, $request, meta: ['type' => $request->type->value]);
        });

        $user->notify(new DataExportReady($request->id, $days));
    }

    /**
     * @return array<string, mixed>
     */
    public static function document(User $user): array
    {
        $member = Member::query()->withoutGlobalScope(OrgScope::class)->with(['organisation', 'union'])->where('user_id', $user->id)->first();

        return [
            'account' => [
                'name' => $user->name,
                'phone' => $user->phone()?->national(),
                'language' => $user->locale,
                'theme' => $user->theme,
                'joined' => self::date(self::dateOf($user->getAttribute('created_at'))),
            ],
            'membership' => $member === null ? null : [
                'union' => $member->union?->name,
                'branch' => $member->organisation !== null && $member->organisation_id !== $member->union_id ? $member->organisation->name : null,
                'member_id' => $member->member_no,
                'card_number' => $member->card_no,
                'status' => $member->status->value,
                'confirmed' => self::date($member->verified_at),
                'next_check' => self::date($member->recheck_due_at),
                // The person's own number, in full: it is their data.
                'staff_number' => $member->staff_no,
                'surname' => $member->surname,
            ],
            'verifications' => $member === null ? [] : MemberVerification::query()->withoutGlobalScope(OrgScope::class)
                ->where('member_id', $member->id)->orderBy('id')->get()
                ->map(fn (MemberVerification $v): array => [
                    'method' => $v->method->value,
                    'result' => $v->result->value,
                    'reason' => $v->reason,
                    'sent' => self::date($v->created_at),
                    'decided' => self::date($v->decided_at),
                ])->all(),
            'consents' => Consent::query()->where('user_id', $user->id)->orderBy('id')->get()
                ->map(fn (Consent $c): array => [
                    'purpose' => $c->purpose->value,
                    'granted' => $c->granted,
                    'version' => $c->version,
                    'source' => $c->source->value,
                    'date' => self::date($c->created_at),
                ])->all(),
            'devices' => Device::query()->where('user_id', $user->id)->orderBy('id')->get()
                ->map(fn (Device $d): array => [
                    'label' => $d->displayName(),
                    'kind' => $d->kind->value,
                    'last_used' => self::date($d->last_seen_at),
                    'signed_out' => self::date($d->signed_out_at),
                ])->all(),
            'family' => $member === null ? [] : Dependant::query()->where('member_id', $member->id)->orderBy('id')->get()
                ->map(fn (Dependant $d): array => [
                    'name' => $d->name,
                    'relation' => $d->relation->value,
                    'status' => $d->status->value,
                ])->all(),
            'referrals' => [
                'invited' => $member === null ? [] : Referral::query()->where('referrer_member_id', $member->id)
                    ->selectRaw('status, count(*) as n')->groupBy('status')->orderBy('status')->toBase()->get()
                    ->mapWithKeys(fn (object $row): array => [(string) $row->status => (int) $row->n])->all(),
                'referred_by_someone' => Referral::query()->where('referred_user_id', $user->id)->value('status'),
            ],
            'data_requests' => DataRequest::query()->where('user_id', $user->id)->orderBy('id')->get()
                ->map(fn (DataRequest $r): array => [
                    'type' => $r->type->value,
                    'status' => $r->status->value,
                    'received' => self::date($r->created_at),
                    'due' => self::date($r->due_at),
                    'completed' => self::date($r->completed_at),
                ])->all(),
        ];
    }

    public static function keepDays(): int
    {
        $days = setting('members.privacy.export_keep_days');

        return is_int($days) && $days > 0 ? $days : 7;
    }

    private static function dateOf(mixed $value): ?DateTimeInterface
    {
        return $value instanceof DateTimeInterface ? $value : null;
    }

    private static function date(?DateTimeInterface $at): ?string
    {
        return $at === null ? null : CarbonImmutable::instance($at)->utc()->toIso8601ZuluString();
    }
}
