<?php

declare(strict_types=1);

namespace Modules\Members\Panels\Union\Resources\MemberListResource\Pages;

use Filament\Facades\Filament;
use Filament\Resources\Pages\Page;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;
use Modules\Members\Http\Controllers\Union\MemberListUploadController;
use Modules\Members\Panels\Union\Resources\MemberListResource;

/**
 * The upload form (UNI-03): a native multipart form posted to the
 * `members.lists.upload` route, so it works under the CSP and without
 * JavaScript (ADR-023, ADR-033). Errors come back through the session.
 */
final class UploadMemberList extends Page
{
    /** Marks the screen for the help system (rendered by SharedPanelSetup). */
    public const string HELP_KEY = 'members.union.lists.upload';

    protected static string $resource = MemberListResource::class;

    protected string $view = 'members::panels.union.upload-list';

    public static function canAccess(array $parameters = []): bool
    {
        return MemberListResource::mayManage();
    }

    public function mount(): void
    {
        abort_unless(self::canAccess(), 403);
    }

    public function getTitle(): string
    {
        return __('members.lists.upload_title');
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $bag = session('errors');
        $errors = $bag instanceof ViewErrorBag ? $bag->getBag('default') : new MessageBag;

        return [
            'action' => route('filament.union.members.lists.upload', ['tenant' => Filament::getTenant()]),
            'uploadErrors' => $errors,
            'hasHeader' => old('has_header', $errors->isEmpty() ? '1' : null) === '1',
            'maxMb' => MemberListUploadController::maxMb(),
        ];
    }
}
