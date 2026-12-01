<?php

declare(strict_types=1);

namespace Modules\Partners\Actions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Validation\ValidationException;
use LogicException;
use Modules\Core\Audit\Audit;
use Modules\Core\Translation\Catalogue;
use Modules\Identity\Models\User;
use Modules\Partners\Audit\PartnersAuditAction;
use Modules\Partners\Data\AgreementData;
use Modules\Partners\Models\Agreement;

/**
 * Adds or changes a draft agreement version (S4.22, ADR-042): platform
 * partners.agreements.manage; published versions are never changed. Version
 * 1 to 20 letters, numbers, dots and dashes, once per type. The summary in
 * English (and any other language given) is 50 to 3,000 characters, the full
 * terms up to 100,000 with English needed, "what changed" up to 3,000 each,
 * with English needed when the type already has a published version. Only the
 * five languages are kept, blank ones dropped. Audit
 * partners.agreement.saved (agreement, version).
 */
final readonly class SaveAgreementDraft
{
    public const string PERMISSION = 'partners.agreements.manage';

    public const array SUMMARY = [50, 3000];

    public const int BODY_MAX = 100000;

    public const int CHANGES_MAX = 3000;

    public const int VERSION_MAX = 20;

    public function __construct(private ConnectionInterface $db, private Audit $audit) {}

    /**
     * @throws AuthorizationException
     * @throws LogicException when the version is published
     * @throws ValidationException version, summary.{locale}, body.{locale}, changes.{locale} or effective_at
     */
    public function handle(User $actor, ?Agreement $agreement, AgreementData $data): Agreement
    {
        self::authorise($actor);
        if ($agreement?->isPublished() === true) {
            throw new LogicException('A published agreement version cannot be changed.');
        }

        return $this->db->transaction(function () use ($actor, $agreement, $data): Agreement {
            $values = self::clean($agreement, $data);
            $record = $agreement ?? new Agreement;
            $record->forceFill($values + ($agreement === null ? ['created_by' => $actor->id] : []))->save();

            $this->audit->by($actor)->record(PartnersAuditAction::AGREEMENT_SAVED, $record, meta: [
                'agreement' => $record->ulid,
                'version' => $record->version,
            ]);

            return $record;
        });
    }

    /**
     * @throws AuthorizationException
     */
    public static function authorise(User $actor): void
    {
        if (! $actor->can(self::PERMISSION)) {
            throw new AuthorizationException(__('core.errors.not_allowed'));
        }
    }

    /**
     * The languages agreements can be written in, English first.
     *
     * @return list<string>
     */
    public static function locales(): array
    {
        return array_values(array_unique(['en', ...Catalogue::locales()]));
    }

    /**
     * Whether the type has a published version other than $agreement.
     */
    public static function hasPublished(Agreement|string $type, ?Agreement $agreement): bool
    {
        $type = $type instanceof Agreement ? $type->type->value : $type;

        return Agreement::query()->where('type', $type)->whereNotNull('published_at')
            ->when($agreement?->id !== null, fn ($q) => $q->whereKeyNot($agreement?->id))->exists();
    }

    /**
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    private static function clean(?Agreement $agreement, AgreementData $data): array
    {
        $errors = [];
        $version = trim($data->version);
        if (preg_match('/^[A-Za-z0-9.-]{1,'.self::VERSION_MAX.'}$/', $version) !== 1) {
            $errors['version'] = __('partners.agreements.errors.version');
        } elseif (Agreement::query()->where('type', $data->type->value)->where('version', $version)
            ->when($agreement !== null, fn ($q) => $q->whereKeyNot($agreement?->id))->exists()) {
            $errors['version'] = __('partners.agreements.errors.version_taken');
        }

        $summary = self::texts($data->summary);
        $body = self::texts($data->body);
        $changes = self::texts($data->changes);
        foreach (self::locales() as $locale) {
            $text = $summary[$locale] ?? '';
            if (($locale === 'en' || $text !== '') && (mb_strlen($text) < self::SUMMARY[0] || mb_strlen($text) > self::SUMMARY[1])) {
                $errors['summary.'.$locale] = __('partners.agreements.errors.summary');
            }
            $text = $body[$locale] ?? '';
            if (($locale === 'en' && $text === '') || mb_strlen($text) > self::BODY_MAX) {
                $errors['body.'.$locale] = __('partners.agreements.errors.body');
            }
            $text = $changes[$locale] ?? '';
            if (mb_strlen($text) > self::CHANGES_MAX) {
                $errors['changes.'.$locale] = __('partners.agreements.errors.changes');
            }
        }
        if (($changes['en'] ?? '') === '' && self::hasPublished($data->type->value, $agreement)) {
            $errors['changes.en'] = __('partners.agreements.errors.changes');
        }
        if ($data->effectiveAt === null) {
            $errors['effective_at'] = __('partners.agreements.errors.effective_at');
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return [
            'type' => $data->type,
            'version' => $version,
            'summary' => $summary,
            'body' => $body,
            'changes' => $changes,
            // In the app's time zone: the datetime cast writes the wall time without its offset.
            'effective_at' => $data->effectiveAt?->setTimezone((string) config('app.timezone')),
            'requires_resign' => $data->requiresResign,
        ];
    }

    /**
     * The texts of the platform's languages, trimmed, without blank ones.
     *
     * @param  array<array-key, mixed>  $texts
     * @return array<string, string>
     */
    private static function texts(array $texts): array
    {
        $out = [];
        foreach (self::locales() as $locale) {
            $text = $texts[$locale] ?? null;
            $text = is_string($text) ? trim(str_replace("\r\n", "\n", $text)) : '';
            if ($text !== '') {
                $out[$locale] = $text;
            }
        }

        return $out;
    }
}
