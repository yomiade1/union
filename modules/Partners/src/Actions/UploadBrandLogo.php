<?php

declare(strict_types=1);

namespace Modules\Partners\Actions;

use Carbon\CarbonImmutable;
use finfo;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Modules\Core\Audit\Audit;
use Modules\Core\Media\ImageProcessor;
use Modules\Core\Media\Media;
use Modules\Core\Media\MediaPurpose;
use Modules\Core\Media\StorePublicImage;
use Modules\Core\Media\UnreadableImage;
use Modules\Identity\Models\User;
use Modules\Partners\Audit\PartnersAuditAction;
use Modules\Partners\Checklist\Handlers\BrandTask;
use Modules\Partners\Models\Partner;
use Modules\Partners\Models\PartnerBrand;
use Modules\Partners\Scopes\PartnerScope;

/**
 * A brand's logo (S4.18, DESIGN §3, ADR-041): partners.brands.manage at the
 * partner (or staff with partners.partners.manage) while the partner is
 * editable or live. JPEG, PNG or WebP (sniffed, never the name; SVG refused) up
 * to partners.brands.logo_max_mb, at least 128 px on each side; cropped to the
 * centre square and stored as 256 and 128 px WebP on the public disk (one
 * public media row owned by the brand). The old logo expires now (the purge
 * removes its files). Audit partners.brand.logo_changed, then the brand task
 * is refreshed.
 */
final readonly class UploadBrandLogo
{
    /** Variant name => square size in px. */
    public const array SIZES = ['256' => 256, '128' => 128];

    public const int MIN_EDGE = 128;

    public function __construct(
        private ConnectionInterface $db,
        private Audit $audit,
        private ImageProcessor $images,
        private StorePublicImage $store,
        private BrandTask $task,
    ) {}

    /**
     * @throws AuthorizationException
     * @throws ValidationException `logo`
     */
    public function handle(User $actor, PartnerBrand $brand, UploadedFile $file): Media
    {
        $partner = Partner::query()->withoutGlobalScope(PartnerScope::class)->findOrFail($brand->partner_id);
        SaveBrand::authorise($actor, $partner);
        $maxMb = self::maxMb();
        $refuse = fn (string $reason): ValidationException => ValidationException::withMessages([
            'logo' => __('partners.brands.logo_errors.'.$reason, ['mb' => $maxMb, 'px' => self::MIN_EDGE]),
        ]);

        if (! $file->isValid() && in_array($file->getError(), [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
            throw $refuse('too_large');
        }
        $path = (string) $file->getRealPath();
        if (! $file->isValid() || $path === '' || ! is_file($path)) {
            throw $refuse('unreadable');
        }
        if ((int) $file->getSize() > $maxMb * 1024 * 1024) {
            throw $refuse('too_large');
        }
        if (! in_array((new finfo(FILEINFO_MIME_TYPE))->file($path), ImageProcessor::TYPES, true)) {
            throw $refuse('type');
        }

        try {
            $variants = [];
            foreach (self::SIZES as $name => $size) {
                $variants[(string) $name] = $this->images->square($path, $size, self::MIN_EDGE);
            }
        } catch (UnreadableImage $e) {
            throw $refuse(match ($e->reason) {
                UnreadableImage::NOT_IMAGE => 'type',
                UnreadableImage::TOO_SMALL => 'too_small',
                default => 'unreadable',
            });
        }

        $media = $this->db->transaction(function () use ($actor, $partner, $brand, $variants): Media {
            $media = $this->store->handle($variants, MediaPurpose::BRAND_LOGO, $brand);

            $old = $brand->logo_media_id === null ? null : Media::query()->find($brand->logo_media_id);
            $old?->expireAt(CarbonImmutable::now());
            $brand->forceFill(['logo_media_id' => $media->id])->save();

            $this->audit->by($actor)->record(PartnersAuditAction::BRAND_LOGO_CHANGED, $partner, meta: [
                'partner' => $partner->ulid,
                'brand' => $brand->ulid,
                'media' => $media->ulid,
            ]);

            return $media;
        });

        $this->task->refreshPartner($partner);

        return $media;
    }

    public static function maxMb(): int
    {
        $mb = setting('partners.brands.logo_max_mb');

        return is_int($mb) && $mb > 0 ? $mb : 2;
    }
}
