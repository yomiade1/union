<?php

declare(strict_types=1);

namespace Modules\Core\Panels\Admin\Resources\SystemErrorsResource\Pages;

use Filament\Resources\Pages\ListRecords;
use Modules\Core\Panels\Admin\Resources\SystemErrorsResource;

final class ListSystemErrors extends ListRecords
{
    protected static string $resource = SystemErrorsResource::class;
}
