<?php

declare(strict_types=1);

namespace Modules\Members\Panels\Admin\Resources\DataRequestResource\Pages;

use Filament\Resources\Pages\ListRecords;
use Modules\Members\Panels\Admin\Resources\DataRequestResource;

final class ListDataRequests extends ListRecords
{
    protected static string $resource = DataRequestResource::class;
}
