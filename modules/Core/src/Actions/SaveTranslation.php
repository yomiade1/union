<?php

declare(strict_types=1);

namespace Modules\Core\Actions;

use App\Support\Translation\BrandTranslator;
use App\Support\Translation\DatabaseOverrideLoader;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\ConnectionResolverInterface;
use Illuminate\Support\Carbon;
use Illuminate\Translation\Translator;
use Modules\Core\Audit\Audit;
use Modules\Core\Audit\AuditAction;
use Modules\Core\Translation\Catalogue;
use Modules\Core\Translation\InvalidTranslation;
use Modules\Identity\Models\User;

/**
 * Saves (or, with an empty value, removes) the wording for one key in one locale
 * (core.translations.manage). The key must exist in English and the value must use
 * the same placeholders. Audited; the cached overrides are forgotten after commit.
 */
final readonly class SaveTranslation
{
    public const array STATUSES = ['draft', 'reviewed'];

    public function __construct(
        private Catalogue $catalogue,
        private Translator $translator,
        private Audit $audit,
        private ConnectionResolverInterface $db,
    ) {}

    /**
     * @throws AuthorizationException
     * @throws InvalidTranslation
     */
    public function handle(User $actor, string $locale, string $key, ?string $value, string $status = 'draft'): void
    {
        if (! $actor->can('core.translations.manage')) {
            throw new AuthorizationException(__('core.errors.not_allowed'));
        }

        $this->check($locale, $key, $value, $status);
        $value = $value === null || trim($value) === '' ? null : $value;

        $this->db->connection()->transaction(function () use ($actor, $locale, $key, $value, $status): void {
            $this->write($actor, $locale, $key, $value, $status);
        });

        $this->forget($locale, $key);
    }

    /**
     * Checks one row without saving it.
     *
     * @throws InvalidTranslation
     */
    public function check(string $locale, string $key, ?string $value, string $status = 'draft'): void
    {
        if (! in_array($locale, Catalogue::locales(), true)) {
            throw InvalidTranslation::unknownLocale($locale);
        }
        if (! in_array($status, self::STATUSES, true)) {
            throw InvalidTranslation::unknownStatus($status);
        }

        $english = $this->catalogue->english()[$key] ?? null;
        if ($english === null) {
            throw InvalidTranslation::unknownKey($key);
        }
        if ($value !== null && trim($value) !== '' && ! Catalogue::placeholdersMatch($english, $value)) {
            throw InvalidTranslation::placeholders($key, Catalogue::placeholders($english));
        }
    }

    /**
     * Writes one checked row. Runs inside the caller's transaction.
     */
    public function write(User $actor, string $locale, string $key, ?string $value, string $status): void
    {
        $table = $this->db->connection()->table('translations');
        $row = $table->clone()->where('locale', $locale)->where('key', $key)->lockForUpdate()->first(['id', 'value', 'status']);
        $before = $row === null ? [] : ['value' => (string) $row->value, 'status' => (string) $row->status];

        if ($value === null) {
            if ($row === null) {
                return;
            }
            $table->clone()->where('id', $row->id)->delete();
            $id = (int) $row->id;
            $after = [];
        } else {
            $after = ['value' => $value, 'status' => $status];
            if ($before === $after) {
                return;
            }
            $now = Carbon::now();
            if ($row === null) {
                $id = (int) $table->clone()->insertGetId([
                    'locale' => $locale, 'key' => $key, 'value' => $value, 'status' => $status,
                    'updated_by' => $actor->id, 'created_at' => $now, 'updated_at' => $now,
                ]);
            } else {
                $id = (int) $row->id;
                $table->clone()->where('id', $id)->update(['value' => $value, 'status' => $status, 'updated_by' => $actor->id, 'updated_at' => $now]);
            }
        }

        $this->audit->by($actor)->recordFor(AuditAction::TRANSLATION_UPDATED, 'translation', (string) $id, $before, $after, ['key' => $key, 'locale' => $locale]);
    }

    public function forget(string $locale, string $key): void
    {
        [$group, $namespace] = DatabaseOverrideLoader::split($key);

        $loader = $this->translator->getLoader();
        if ($loader instanceof DatabaseOverrideLoader) {
            $loader->forget($locale, $group, $namespace);
        }
        if ($this->translator instanceof BrandTranslator) {
            $this->translator->forgetLoaded($locale, $group, $namespace ?? '*');
        }
    }
}
