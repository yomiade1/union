<?php

declare(strict_types=1);

namespace Modules\Core\Panels\Admin\Resources\SystemErrorsResource\Pages;

use App\Support\Filament\KeepsRecordOutOfSnapshot;
use Filament\Resources\Pages\ViewRecord;
use Modules\Core\Panels\Admin\Resources\SystemErrorsResource;

final class ViewSystemError extends ViewRecord
{
    use KeepsRecordOutOfSnapshot;

    protected static string $resource = SystemErrorsResource::class;

    protected function getHeaderActions(): array
    {
        return [SystemErrorsResource::resolveAction()];
    }
}
