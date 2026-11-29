<?php

declare(strict_types=1);

namespace Modules\Identity\Panels\Admin\Resources\RoleResource\Pages;

use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Modules\Identity\Actions\SaveRole;
use Modules\Identity\Panels\Admin\Reauth;
use Modules\Identity\Panels\Admin\Resources\RoleResource;
use Modules\Identity\Panels\Admin\Resources\StaffResource;

final class CreateRole extends CreateRecord
{
    protected static string $resource = RoleResource::class;

    public function getTitle(): string
    {
        return __('identity.roles.create');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        if (! Reauth::confirm($data)) {
            $this->halt();
        }

        return app(SaveRole::class)->handle(StaffResource::actor(), null, (string) $data['name'], RoleResource::permissionsFrom($data), RoleResource::contextFrom($data));
    }
}
