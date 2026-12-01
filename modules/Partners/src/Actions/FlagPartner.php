<?php

declare(strict_types=1);

namespace Modules\Partners\Actions;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Partners\Enums\PartnerFlag;
use Modules\Partners\Models\Partner;

/**
 * Adds a risk flag to a partner for review (M5): {flag, at, detail}, once per
 * flag (a second call with the same flag changes nothing). The detail keeps
 * only ulids, numbers (scores, counts), true or false and short lower-case
 * words (statuses, keys); anything else, such as a name, is dropped.
 */
final class FlagPartner
{
    private const string WORD = '/^[a-z0-9_.]{1,40}$/';

    /**
     * @param  array<string, mixed>  $detail
     */
    public function handle(Partner $partner, PartnerFlag $flag, array $detail = []): void
    {
        DB::transaction(function () use ($partner, $flag, $detail): void {
            $locked = Partner::query()->withoutGlobalScopes()->whereKey($partner->id)->lockForUpdate()->firstOrFail(['id', 'flags']);
            $flags = $locked->flags;
            foreach ($flags as $item) {
                if ($item['flag'] === $flag->value) {
                    $partner->setAttribute('flags', $flags)->syncOriginalAttribute('flags');

                    return;
                }
            }

            $flags[] = ['flag' => $flag->value, 'at' => now()->toIso8601String(), 'detail' => self::clean($detail)];
            $locked->forceFill(['flags' => $flags])->save();
            $partner->setAttribute('flags', $flags)->syncOriginalAttribute('flags');
        });
    }

    /**
     * @param  array<array-key, mixed>  $detail
     * @return array<array-key, mixed>
     */
    private static function clean(array $detail): array
    {
        $clean = [];
        foreach ($detail as $key => $value) {
            if (is_array($value)) {
                $value = self::clean($value);
                $clean[$key] = array_is_list($detail[$key]) ? array_values($value) : $value;

                continue;
            }
            if (is_int($value) || is_float($value) || is_bool($value)
                || (is_string($value) && (Str::isUlid($value) || preg_match(self::WORD, $value) === 1))) {
                $clean[$key] = $value;
            }
        }

        return $clean;
    }
}
