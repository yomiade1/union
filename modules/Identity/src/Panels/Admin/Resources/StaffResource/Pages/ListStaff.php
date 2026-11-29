<?php

declare(strict_types=1);

namespace Modules\Identity\Panels\Admin\Resources\StaffResource\Pages;

use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Validation\ValidationException;
use Modules\Identity\Actions\InviteStaff;
use Modules\Identity\Models\User;
use Modules\Identity\Panels\Admin\Reauth;
use Modules\Identity\Panels\Admin\Resources\StaffResource;

final class ListStaff extends ListRecords
{
    protected static string $resource = StaffResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('invite')
                ->label(__('identity.staff.invite'))
                ->modalSubmitActionLabel(__('identity.staff.invite_send'))
                ->visible(fn (): bool => auth()->user()?->can('create', User::class) === true)
                ->schema([
                    TextInput::make('name')->label(__('identity.staff.name'))->required()->maxLength(255),
                    TextInput::make('email')->label(__('identity.staff.email'))->email()->required()->maxLength(255),
                    Reauth::field(),
                ])
                ->action(function (array $data, Action $action): void {
                    if (! Reauth::confirm($data)) {
                        $action->halt();
                    }

                    try {
                        app(InviteStaff::class)->handle(StaffResource::actor(), (string) $data['name'], (string) $data['email']);
                    } catch (ValidationException $e) {
                        Notification::make()->danger()->title(collect($e->errors())->flatten()->first())->send();
                        $action->halt();
                    }

                    Notification::make()->success()->title(__('identity.staff.invited', ['email' => $data['email']]))->send();
                }),
        ];
    }
}
