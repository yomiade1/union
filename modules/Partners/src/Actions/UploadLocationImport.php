<?php

declare(strict_types=1);

namespace Modules\Partners\Actions;

use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Modules\Core\Media\Media;
use Modules\Core\Media\MediaPurpose;
use Modules\Core\Media\StorePrivateFile;
use Modules\Core\Tabular\TableFormat;
use Modules\Core\Tabular\UnreadableTable;
use Modules\Identity\Models\User;
use Modules\Partners\Enums\LocationImportStatus;
use Modules\Partners\Models\LocationImport;
use Modules\Partners\Models\Partner;
use Throwable;

/**
 * Stores a location import file (S4.21, ADR-033): partners.locations.manage
 * at the partner while it is editable or live (SaveLocation::authorise). A
 * CSV or XLSX file (sniffed from the contents, never the name) up to
 * partners.locations.import_max_mb with 1 to partners.locations.import_max_rows
 * rows after the header; kept on the private disk for KEEP_HOURS, owned by a
 * new `uploaded` import. The client's file name is not kept.
 */
final readonly class UploadLocationImport
{
    public const int KEEP_HOURS = 24;

    public function __construct(private ConnectionInterface $db, private StorePrivateFile $store) {}

    /**
     * @throws AuthorizationException
     * @throws ValidationException `file` (or `locations` while the partner is in review)
     */
    public function handle(User $actor, Partner $partner, UploadedFile $file, bool $hasHeader): LocationImport
    {
        SaveLocation::authorise($actor, $partner);
        $maxMb = self::maxMb();
        $maxRows = self::maxRows();
        $refuse = fn (string $reason): ValidationException => ValidationException::withMessages([
            'file' => __('partners.locations.import.errors.'.$reason, ['mb' => $maxMb, 'max' => $maxRows]),
        ]);

        if (! $file->isValid() && in_array($file->getError(), [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
            throw $refuse('too_large');
        }
        $path = (string) $file->getRealPath();
        if (! $file->isValid() || $path === '' || ! is_file($path)) {
            throw $refuse('file_required');
        }
        if ((int) $file->getSize() > $maxMb * 1024 * 1024) {
            throw $refuse('too_large');
        }
        if ((int) $file->getSize() === 0) {
            throw $refuse('empty');
        }
        $format = TableFormat::detect($path);
        if ($format === null) {
            throw $refuse('not_table');
        }

        $rows = 0;

        try {
            foreach ($format->reader()->rows($path) as $_) {
                $rows++;
                if ($rows > $maxRows + ($hasHeader ? 1 : 0)) {
                    throw $refuse('too_many');
                }
            }
        } catch (UnreadableTable) {
            throw $refuse('unreadable');
        }
        $rows = max(0, $rows - ($hasHeader ? 1 : 0));
        if ($rows === 0) {
            throw $refuse('empty');
        }

        $contents = (string) file_get_contents($path);
        $media = null;

        try {
            return $this->db->transaction(function () use ($actor, $partner, $format, $hasHeader, $rows, $contents, &$media): LocationImport {
                $import = new LocationImport;
                $import->forceFill([
                    'partner_id' => $partner->id,
                    'format' => $format,
                    'has_header' => $hasHeader,
                    'status' => LocationImportStatus::Uploaded,
                    'row_count' => $rows,
                    'created_by_user_id' => $actor->id,
                ])->save();

                $media = $this->store->handle($contents, $format->mime(), $format->extension(), MediaPurpose::LOCATION_IMPORT, $import,
                    CarbonImmutable::now()->addHours(self::KEEP_HOURS));
                $import->forceFill(['media_id' => $media->id])->save();

                return $import;
            });
        } catch (Throwable $e) {
            if ($media instanceof Media) {
                $media->deleteFile();
            }

            throw $e;
        }
    }

    /**
     * partners.locations.import_max_mb, but never more than PHP accepts, so the hint tells the truth.
     */
    public static function maxMb(): int
    {
        $mb = setting('partners.locations.import_max_mb');
        $mb = is_int($mb) && $mb > 0 ? $mb : 5;
        $php = (int) floor(UploadedFile::getMaxFilesize() / 1048576);

        return max(1, min($mb, $php));
    }

    public static function maxRows(): int
    {
        $rows = setting('partners.locations.import_max_rows');

        return is_int($rows) && $rows > 0 ? $rows : 2000;
    }
}
