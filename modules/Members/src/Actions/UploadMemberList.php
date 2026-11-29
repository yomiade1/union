<?php

declare(strict_types=1);

namespace Modules\Members\Actions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Http\UploadedFile;
use InvalidArgumentException;
use Modules\Core\Audit\Audit;
use Modules\Core\Media\Media;
use Modules\Core\Media\MediaPurpose;
use Modules\Core\Media\StorePrivateFile;
use Modules\Identity\Models\User;
use Modules\Members\Audit\MembersAuditAction;
use Modules\Members\Enums\MemberListStatus;
use Modules\Members\Lists\ListFormat;
use Modules\Members\Models\MemberList;
use Modules\Members\Policies\MemberListPolicy;
use Modules\Orgs\Models\Organisation;
use Modules\Orgs\Support\OrgAccess;
use RuntimeException;
use Throwable;

/**
 * Stores an uploaded member list (UNI-03, ADR-031, ADR-033): the file goes to the
 * private disk owned by a new `uploaded` list, with no expiry until it is
 * processed. The type is sniffed from the contents, never taken from the name.
 * The client file name is kept for the union's own screens only. Needs
 * members.lists.manage at the organisation.
 */
final readonly class UploadMemberList
{
    public const int FILE_NAME_MAX = 150;

    public function __construct(private ConnectionInterface $db, private Audit $audit, private StorePrivateFile $store) {}

    /**
     * @throws AuthorizationException
     */
    public function handle(User $actor, Organisation $org, UploadedFile $file, bool $hasHeader): MemberList
    {
        if (! OrgAccess::allows($actor, MemberListPolicy::MANAGE, $org)) {
            throw new AuthorizationException(__('core.errors.not_allowed'));
        }

        $format = ListFormat::fromMime(ListFormat::sniff((string) $file->getRealPath()));
        if ($format === null) {
            throw new InvalidArgumentException('The file is not a member list format.');
        }

        $contents = $file->get();
        if (! is_string($contents)) {
            throw new RuntimeException('The uploaded file cannot be read.');
        }

        $media = null;

        try {
            return $this->db->transaction(function () use ($actor, $org, $file, $hasHeader, $format, $contents, &$media): MemberList {
                $list = new MemberList;
                $list->forceFill([
                    'organisation_id' => $org->id,
                    'uploaded_by' => $actor->id,
                    'file_name' => self::fileName($file->getClientOriginalName(), $format),
                    'format' => $format,
                    'has_header' => $hasHeader,
                    'status' => MemberListStatus::Uploaded,
                ])->save();

                $media = $this->store->handle($contents, $format->mime(), $format->extension(), MediaPurpose::MEMBER_LIST, $list);
                $list->forceFill(['media_id' => $media->id])->save();

                $this->audit->by($actor)->record(MembersAuditAction::LIST_UPLOADED, $list, meta: [
                    'list' => $list->ulid,
                    'format' => $format->value,
                ]);

                return $list;
            });
        } catch (Throwable $e) {
            if ($media instanceof Media) {
                $media->deleteFile();
            }

            throw $e;
        }
    }

    /**
     * The client's file name, trimmed, without control characters, at most 150 characters.
     */
    public static function fileName(string $name, ListFormat $format): string
    {
        $name = (string) preg_replace('/[^\P{C}]+/u', '', mb_convert_encoding($name, 'UTF-8', 'UTF-8'));
        $name = trim((string) preg_replace('/\s+/u', ' ', $name));

        return $name === '' ? 'list.'.$format->extension() : mb_substr($name, 0, self::FILE_NAME_MAX);
    }
}
