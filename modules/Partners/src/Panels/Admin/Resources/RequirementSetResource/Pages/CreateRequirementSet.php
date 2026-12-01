<?php

declare(strict_types=1);

namespace Modules\Partners\Panels\Admin\Resources\RequirementSetResource\Pages;

use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Modules\Partners\Panels\Admin\Resources\RequirementSetResource;

final class CreateRequirementSet extends CreateRecord
{
    protected static string $resource = RequirementSetResource::class;

    public function getTitle(): string
    {
        return __('partners.admin.requirements.create');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        return RequirementSetResource::save(null, $data);
    }
}
