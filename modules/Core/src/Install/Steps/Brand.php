<?php

declare(strict_types=1);

namespace Modules\Core\Install\Steps;

use App\Support\Settings\InvalidSettingValue;
use Illuminate\Contracts\Validation\Factory as ValidationFactory;
use Illuminate\Database\ConnectionResolverInterface;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\Core\Actions\UpdateSetting;
use Modules\Core\Settings\Schema;

/**
 * Step 4: the platform's name, short name, code, support email and default
 * language. Nothing is filled in for the owner, except a code suggested from
 * the name. Saved as settings by the `installer` actor; all can be changed
 * later in Settings → Brand.
 */
final readonly class Brand
{
    /** Form field => setting key. */
    public const array FIELDS = [
        'name' => 'brand.name',
        'short_name' => 'brand.short_name',
        'code' => 'brand.code',
        'support_email' => 'brand.support_email',
        'locale' => 'core.default_locale',
    ];

    public function __construct(
        private UpdateSetting $update,
        private ValidationFactory $validation,
        private ConnectionResolverInterface $db,
    ) {}

    /**
     * @param  array{name: string, short_name: string, code: string, support_email: string, locale: string}  $input
     *
     * @throws ValidationException
     */
    public function save(array $input): void
    {
        $input = array_map(trim(...), $input);

        $this->validation->make($input, [
            'name' => ['required', 'string', 'max:40'],
            'short_name' => ['required', 'string', 'max:12'],
            'code' => ['required', 'string', 'regex:/^[A-Z]{2,4}$/'],
            'support_email' => ['required', 'string', 'email', 'max:254'],
            'locale' => ['required', Rule::in(Schema::LOCALES)],
        ], [
            'code.regex' => __('core.install.brand.code_rule'),
        ], [
            'name' => __('core.install.brand.name'),
            'short_name' => __('core.install.brand.short_name'),
            'code' => __('core.install.brand.code'),
            'support_email' => __('core.install.brand.support_email'),
            'locale' => __('core.install.brand.locale'),
        ])->validate();

        try {
            $this->db->connection()->transaction(function () use ($input): void {
                foreach (self::FIELDS as $field => $key) {
                    $this->update->handle('installer', $key, $input[$field]);
                }
            });
        } catch (InvalidSettingValue $e) {
            $field = array_search($e->key, self::FIELDS, true);
            throw ValidationException::withMessages([is_string($field) ? $field : 'form' => $e->messages]);
        }
    }

    /**
     * Two to four capital letters from the name: the first letter of each word,
     * or the first letters of a one-word name. Empty when the name has no letters.
     */
    public static function suggestCode(string $name): string
    {
        $words = preg_split('/[^A-Z]+/', Str::upper(Str::ascii($name)), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        if ($words === []) {
            return '';
        }

        $initials = implode('', array_map(fn (string $word): string => $word[0], $words));
        if (strlen($initials) >= 2) {
            return substr($initials, 0, 4);
        }

        $letters = implode('', $words);

        return strlen($letters) >= 2 ? substr($letters, 0, 3) : '';
    }
}
