<?php

declare(strict_types=1);

namespace Modules\Identity\Panels\Admin\Resources\RoleResource\Pages;

use App\Support\Filament\KeepsRecordOutOfSnapshot;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Modules\Identity\Actions\SaveRole;
use Modules\Identity\Enums\RoleContext;
use Modules\Identity\Panels\Admin\Reauth;
use Modules\Identity\Panels\Admin\Resources\RoleResource;
use Modules\Identity\Panels\Admin\Resources\StaffResource;
use Spatie\Permission\Models\Role;

final class EditRole extends EditRecord
{
    use KeepsRecordOutOfSnapshot;

    protected static string $resource = RoleResource::class;

    public function getTitle(): string
    {
        return __('identity.roles.edit');
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        $record = $this->getRecord();
        $permissions = $record instanceof Role ? array_values(array_filter($record->permissions()->pluck('name')->all(), is_string(...))) : [];

        $context = $record instanceof Role ? RoleContext::of($record) : RoleContext::Platform;

        return ['name' => $data['name'] ?? '', 'context' => $context->value, ...RoleResource::permissionState($permissions)];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        if (! Reauth::confirm($data)) {
            $this->halt();
        }
        abort_unless($record instanceof Role, 404);

        return app(SaveRole::class)->handle(StaffResource::actor(), $record, (string) $data['name'], RoleResource::permissionsFrom($data));
    }
}
