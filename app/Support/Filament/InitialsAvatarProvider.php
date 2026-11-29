<?php

declare(strict_types=1);

namespace App\Support\Filament;

use Filament\AvatarProviders\Contracts\AvatarProvider;
use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Model;

/**
 * Avatars drawn as initials in an inline SVG. The default provider loads images
 * from a third-party site, which the CSP blocks and which would leak names.
 */
final class InitialsAvatarProvider implements AvatarProvider
{
    public function get(Model $record): string
    {
        $name = Filament::getNameForDefaultAvatar($record);
        $initials = '';
        foreach (preg_split('/\s+/u', trim($name)) ?: [] as $word) {
            $initials .= mb_strtoupper(mb_substr($word, 0, 1));
        }
        $initials = htmlspecialchars(mb_substr($initials, 0, 2), ENT_QUOTES | ENT_XML1);

        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64"><rect width="64" height="64" fill="#14213D"/>'
            .'<text x="50%" y="50%" dy=".35em" text-anchor="middle" font-family="system-ui, sans-serif" font-size="26" fill="#FFFFFF">'
            .$initials.'</text></svg>';

        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }
}
