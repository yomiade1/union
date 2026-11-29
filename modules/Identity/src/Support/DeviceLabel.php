<?php

declare(strict_types=1);

namespace Modules\Identity\Support;

use Modules\Identity\Enums\DeviceKind;

/**
 * Reads the kind of device, and the model name for Android phones, from the
 * User-Agent header. The header can say anything: this is a label for people,
 * never a security check.
 */
final class DeviceLabel
{
    /** Model names that browsers send to hide the real one. */
    private const array HIDDEN_MODELS = ['K', 'wv'];

    private const int MAX_LABEL = 60;

    /**
     * @return array{kind: DeviceKind, label: ?string}
     */
    public static function parse(string $ua): array
    {
        $kind = match (true) {
            str_contains($ua, 'Android') => DeviceKind::Android,
            str_contains($ua, 'iPad') => DeviceKind::Ipad,
            str_contains($ua, 'iPhone') => DeviceKind::Iphone,
            str_contains($ua, 'Windows') => DeviceKind::Windows,
            str_contains($ua, 'Macintosh') => DeviceKind::Mac,
            str_contains($ua, 'Linux') => DeviceKind::Linux,
            default => DeviceKind::Other,
        };

        return ['kind' => $kind, 'label' => $kind === DeviceKind::Android ? self::androidModel($ua) : null];
    }

    private static function androidModel(string $ua): ?string
    {
        if (preg_match('/;\s*([^;()]+?)\s+Build\//', $ua, $matches) !== 1
            && preg_match('/Android\s[\d.]+;\s*([^;()]+?)\s*\)/', $ua, $matches) !== 1) {
            return null;
        }

        $model = trim($matches[1]);

        return $model === '' || in_array($model, self::HIDDEN_MODELS, true) ? null : mb_substr($model, 0, self::MAX_LABEL);
    }
}
