<?php

declare(strict_types=1);

namespace Modules\Identity\Panels\Admin;

use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Modules\Identity\Models\User;
use Modules\Identity\Support\Reauthentication;

/**
 * The "enter your password" field for sensitive actions in the admin panel
 * (docs/SECURITY.md §2). Not needed again within identity.reauth.minutes.
 */
final class Reauth
{
    public const string FIELD = 'reauth_password';

    public static function field(): TextInput
    {
        return TextInput::make(self::FIELD)
            ->label(__('identity.reauth.label'))
            ->helperText(__('identity.reauth.help'))
            ->password()
            ->revealable(false)
            ->autocomplete('current-password')
            ->dehydrated()
            ->required(fn (): bool => ! app(Reauthentication::class)->isRecent())
            ->visible(fn (): bool => ! app(Reauthentication::class)->isRecent());
    }

    /**
     * True when the password was entered recently or is right now. Tells the user otherwise.
     *
     * @param  array<string, mixed>  $data
     */
    public static function confirm(array $data): bool
    {
        $reauthentication = app(Reauthentication::class);
        if ($reauthentication->isRecent()) {
            return true;
        }

        $user = auth()->user();
        $password = $data[self::FIELD] ?? null;
        if ($user instanceof User && is_string($password) && $reauthentication->confirm($user, $password)) {
            return true;
        }

        Notification::make()->danger()->title(__('identity.reauth.wrong'))->send();

        return false;
    }
}
