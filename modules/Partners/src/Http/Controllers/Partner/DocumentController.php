<?php

declare(strict_types=1);

namespace Modules\Partners\Http\Controllers\Partner;

use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use LogicException;
use Modules\Core\Audit\Audit;
use Modules\Core\Media\Media;
use Modules\Core\Media\PrivateFileResponse;
use Modules\Identity\Models\User;
use Modules\Partners\Actions\SaveBusinessField;
use Modules\Partners\Actions\UploadPartnerDocument;
use Modules\Partners\Audit\PartnersAuditAction;
use Modules\Partners\Exceptions\DocumentRefused;
use Modules\Partners\Models\Partner;
use Modules\Partners\Models\PartnerRequirement;
use Modules\Partners\Panels\Partner\Pages\Task;
use Modules\Partners\Support\PartnerAccess;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Partner documents in the portal (S4.12, ADR-033, ADR-041): the document task
 * page's native multipart form posts here (no Livewire or JavaScript), and the
 * file on file downloads from here as an attachment through a 5-minute signed
 * URL. Both need partners.business.manage at the tenant; a task of another
 * partner, or one with no file, is 404.
 */
final class DocumentController
{
    public const int URL_MINUTES = 5;

    public function store(Request $request, UploadPartnerDocument $upload): RedirectResponse
    {
        [$user, $partner] = $this->context($request);
        abort_unless(PartnerAccess::allows($user, SaveBusinessField::PERMISSION, $partner), 403);
        $key = $request->route('key');
        $row = $this->row($partner, 'requirement_key', $key);
        $back = redirect()->to(Task::urlFor($partner, $row->requirement_key));

        $file = $request->file('file');
        if (! $file instanceof UploadedFile) {
            return $back->withErrors(['file' => __('partners.documents.errors.file')]);
        }
        $date = $request->input('expires_on');
        try {
            $expires = is_string($date) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) === 1 ? CarbonImmutable::createFromFormat('!Y-m-d', $date) : null;
        } catch (Throwable) {
            $expires = null;
        }

        try {
            $upload->handle($user, $row, $file, $expires instanceof CarbonImmutable ? $expires : null);
        } catch (AuthorizationException) {
            abort(403);
        } catch (InvalidArgumentException) {
            abort(404);
        } catch (LogicException) {
            return $back->withErrors(['file' => __('partners.task.read_only')]);
        } catch (DocumentRefused $e) {
            return $back->withErrors(['file' => $e->message()])->withInput($request->only('expires_on'));
        } catch (ValidationException $e) {
            return $back->withErrors($e->errors())->withInput($request->only('expires_on'));
        }

        Notification::make()->success()->title(__('partners.documents.uploaded'))->send();

        return $back;
    }

    public function show(Request $request, Audit $audit): StreamedResponse
    {
        [$user, $partner] = $this->context($request);
        abort_unless(PartnerAccess::allows($user, SaveBusinessField::PERMISSION, $partner), 404);
        $row = $this->row($partner, 'ulid', $request->route('requirement'));

        $media = $row->media_id === null ? null : Media::query()->find($row->media_id);
        abort_unless($media instanceof Media, 404);

        $audit->by($user)->record(PartnersAuditAction::DOCUMENT_DOWNLOADED, $partner, meta: [
            'partner' => $partner->ulid,
            'requirement' => $row->requirement_key,
            'media' => $media->ulid,
        ]);

        return PrivateFileResponse::make($media, self::downloadName($row, $media), inline: false);
    }

    /**
     * A 5-minute signed link to the task's file for the partner portal.
     */
    public static function url(Partner $partner, PartnerRequirement $row): string
    {
        return URL::temporarySignedRoute('filament.partner.partners.documents.show', now()->addMinutes(self::URL_MINUTES), [
            'tenant' => $partner->ulid,
            'requirement' => $row->ulid,
        ]);
    }

    /**
     * The download name: the task key and the stored file's extension (never the client's name).
     */
    public static function downloadName(PartnerRequirement $row, Media $media): string
    {
        return $row->requirement_key.'.'.pathinfo($media->path, PATHINFO_EXTENSION);
    }

    /**
     * @return array{0: User, 1: Partner}
     */
    private function context(Request $request): array
    {
        $user = $request->user();
        $partner = Filament::getTenant();
        abort_unless($user instanceof User && $partner instanceof Partner, 404);

        return [$user, $partner];
    }

    private function row(Partner $partner, string $column, mixed $value): PartnerRequirement
    {
        $row = is_string($value) ? PartnerRequirement::query()
            ->where('partner_id', $partner->id)
            ->where($column, $value)
            ->where('applies', true)
            ->first() : null;
        abort_unless($row instanceof PartnerRequirement, 404);

        return $row;
    }
}
