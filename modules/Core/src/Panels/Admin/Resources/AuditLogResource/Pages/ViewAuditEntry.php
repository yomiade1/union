<?php

declare(strict_types=1);

namespace Modules\Core\Panels\Admin\Resources\AuditLogResource\Pages;

use App\Support\Filament\KeepsRecordOutOfSnapshot;
use Filament\Resources\Pages\ViewRecord;
use Modules\Core\Panels\Admin\Resources\AuditLogResource;

final class ViewAuditEntry extends ViewRecord
{
    use KeepsRecordOutOfSnapshot;

    protected static string $resource = AuditLogResource::class;
}
