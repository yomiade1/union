<?php

declare(strict_types=1);

namespace Modules\Members\Support;

use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Support\HtmlString;

/**
 * The member card's QR code as inline SVG (ADR-034): it holds the card number only
 * (random, says nothing about the person). No XML prolog, no style attribute and no
 * script, so it fits the CSP; `.qr` sizes it.
 */
final class CardQr
{
    public const int SIZE = 240;

    public static function svg(string $cardNo): HtmlString
    {
        $svg = (new Writer(new ImageRenderer(new RendererStyle(self::SIZE, 1), new SvgImageBackEnd)))->writeString($cardNo);
        $svg = (string) preg_replace('/^<\?xml[^>]*\?>\s*/', '', $svg);
        $svg = (string) preg_replace(
            '/^<svg ([^>]*?) width="\d+" height="\d+"/',
            '<svg class="qr" role="img" aria-label="'.e(__('members.card.qr_label')).'" $1',
            $svg,
        );

        return new HtmlString($svg);
    }
}
