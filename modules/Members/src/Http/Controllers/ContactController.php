<?php

declare(strict_types=1);

namespace Modules\Members\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Contact us (S3.11): the brand's phone, WhatsApp and email, each only when it is
 * set. A pushed screen that goes back to the member page the person came from.
 * The help centre and contact form replace it in M9.
 */
final class ContactController
{
    public const string HELP_KEY = 'members.contact';

    public function __invoke(Request $request): View
    {
        $phone = self::text(brand('support_phone'));
        $whatsapp = self::text(brand('whatsapp_number'));
        $email = self::text(brand('support_email'));

        return view('members::contact', [
            'back' => self::back($request),
            'phone' => $phone,
            'whatsapp' => $whatsapp === null ? null : 'https://wa.me/'.preg_replace('/\D+/', '', $whatsapp),
            'whatsappDisplay' => $whatsapp,
            'email' => $email,
        ]);
    }

    /**
     * The previous member page on this host, or Me.
     */
    private static function back(Request $request): string
    {
        $previous = url()->previous();
        $parts = parse_url($previous);
        $path = is_array($parts) ? ($parts['path'] ?? '') : '';
        $sameHost = is_array($parts) && ($parts['host'] ?? null) === $request->getHost();

        return $sameHost && str_starts_with($path, '/app') && $path !== '/app/contact'
            ? url($path)
            : url('/app/me');
    }

    private static function text(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }
}
