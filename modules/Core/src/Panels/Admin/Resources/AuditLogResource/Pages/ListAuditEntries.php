<?php

declare(strict_types=1);

namespace Modules\Core\Panels\Admin\Resources\AuditLogResource\Pages;

use Filament\Resources\Pages\ListRecords;
use Modules\Core\Panels\Admin\Resources\AuditLogResource;

final class ListAuditEntries extends ListRecords
{
    protected static string $resource = AuditLogResource::class;
}
