<?php

declare(strict_types=1);

namespace Modules\Partners\Actions;

use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use LogicException;
use Modules\Core\Audit\Audit;
use Modules\Core\Media\Media;
use Modules\Core\Media\MediaPurpose;
use Modules\Core\Media\StorePrivateFile;
use Modules\Identity\Enums\UserType;
use Modules\Identity\Models\User;
use Modules\Partners\Audit\PartnersAuditAction;
use Modules\Partners\Enums\RequirementStatus;
use Modules\Partners\Enums\RequirementType;
use Modules\Partners\Exceptions\DocumentRefused;
use Modules\Partners\Models\Partner;
use Modules\Partners\Models\PartnerRequirement;
use Modules\Partners\Requirements\RequirementResolver;
use Modules\Partners\Requirements\ResolvedRequirement;
use Modules\Partners\Scopes\PartnerScope;
use Modules\Partners\Support\DocumentFile;
use Modules\Partners\Support\PartnerAccess;

/**
 * Uploads the file for a document task, or for a check task that fell back to
 * an upload (S4.12, ADR-041). Someone with partners.business.manage at the
 * partner (or staff with partners.partners.manage, for assisted onboarding in
 * S4.24), while the partner is editable or live (live partners replace expiring
 * documents). Formats and size come from the requirement's rules, capped by
 * partners.documents.max_mb; an expiry date is needed when the requirement
 * expires. The file is stored privately with the task row as owner; the file
 * it replaces is kept for partners.documents.replaced_keep_days. The client
 * file name is never stored, shown or logged.
 */
final readonly class UploadPartnerDocument
{
    public const string STAFF_PERMISSION = 'partners.partners.manage';

    public const int MAX_EXPIRY_YEARS = 10;

    public function __construct(
        private ConnectionInterface $db,
        private Audit $audit,
        private StorePrivateFile $store,
        private SetRequirementStatus $status,
        private RequirementResolver $resolver,
    ) {}

    /**
     * @throws AuthorizationException
     * @throws DocumentRefused
     * @throws InvalidArgumentException when the task takes no upload
     * @throws LogicException when the partner cannot change its documents now
     * @throws ValidationException
     */
    public function handle(User $actor, PartnerRequirement $row, UploadedFile $file, ?CarbonImmutable $expiresOn): Media
    {
        $partner = Partner::query()->withoutGlobalScope(PartnerScope::class)->findOrFail($row->partner_id);
        $staff = $actor->type === UserType::Staff;
        if (! ($staff ? $actor->can(self::STAFF_PERMISSION) : PartnerAccess::allows($actor, SaveBusinessField::PERMISSION, $partner))) {
            throw new AuthorizationException(__('core.errors.not_allowed'));
        }
        if (! $partner->isEditable() && ! $partner->isLive()) {
            throw new LogicException('The partner cannot change its documents now.');
        }

        $requirement = $this->requirement($partner, $row);
        [$formats, $maxMb] = self::limits($requirement, $row);

        $expires = null;
        if ($requirement->expires) {
            if ($expiresOn === null || ! $expiresOn->startOfDay()->isAfter(CarbonImmutable::today())) {
                throw ValidationException::withMessages(['expires_on' => __('partners.documents.errors.expires_on')]);
            }
            if ($expiresOn->startOfDay()->isAfter(CarbonImmutable::today()->addYears(self::MAX_EXPIRY_YEARS))) {
                throw ValidationException::withMessages(['expires_on' => __('partners.documents.errors.expires_far')]);
            }
            $expires = $expiresOn->startOfDay();
        }

        $document = DocumentFile::fromUpload($file, $formats, $maxMb);

        return $this->db->transaction(function () use ($actor, $partner, $row, $document, $expires): Media {
            $media = $this->store->handle(
                $document->contents,
                $document->mime,
                $document->extension,
                MediaPurpose::PARTNER_DOCUMENT,
                owner: $row,
                width: $document->width,
                height: $document->height,
            );

            $previous = $row->media_id === null ? null : Media::query()->find($row->media_id);
            $previous?->expireAt(CarbonImmutable::now()->addDays(self::keepDays()));

            $row->forceFill([
                'media_id' => $media->id,
                'expires_at' => $expires,
                'reminded_days' => null,
                'note' => null,
            ]);
            $this->status->handle($row, RequirementStatus::Submitted, $actor);

            $this->audit->by($actor)->record(PartnersAuditAction::DOCUMENT_UPLOADED, $partner, meta: [
                'partner' => $partner->ulid,
                'requirement' => $row->requirement_key,
                'media' => $media->ulid,
                'type' => $document->extension === 'pdf' ? 'pdf' : 'image',
            ]);

            return $media;
        });
    }

    /**
     * The formats and the size limit in MB for a task: a check task in fallback uses its fallback rules.
     *
     * @return array{0: list<string>, 1: int}
     */
    public static function limits(ResolvedRequirement $requirement, PartnerRequirement $row): array
    {
        $fallback = $requirement->type === RequirementType::Check;
        $formats = $requirement->rules[$fallback ? 'fallback_formats' : 'formats'] ?? [];
        $mb = $requirement->rules[$fallback ? 'fallback_max_mb' : 'max_mb'] ?? null;
        $setting = setting('partners.documents.max_mb');
        $cap = is_int($setting) && $setting > 0 ? $setting : 10;

        return [
            is_array($formats) ? array_values(array_map('strval', $formats)) : [],
            min(is_int($mb) && $mb > 0 ? $mb : $cap, $cap),
        ];
    }

    public static function keepDays(): int
    {
        $days = setting('partners.documents.replaced_keep_days');

        return is_int($days) && $days > 0 ? $days : 90;
    }

    /**
     * The resolved requirement behind the row: a document task, or a check task switched to an upload.
     */
    private function requirement(Partner $partner, PartnerRequirement $row): ResolvedRequirement
    {
        foreach ($this->resolver->for($partner) as $requirement) {
            if ($requirement->key !== $row->requirement_key || ! $row->applies) {
                continue;
            }
            if ($requirement->type === RequirementType::Document || ($requirement->type === RequirementType::Check && $row->fallback)) {
                return $requirement;
            }
        }

        throw new InvalidArgumentException("The task [{$row->requirement_key}] takes no upload.");
    }
}
