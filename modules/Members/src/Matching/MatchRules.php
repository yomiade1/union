<?php

declare(strict_types=1);

namespace Modules\Members\Matching;

use Modules\Members\Enums\MatchOutcome;
use Modules\Members\Models\Member;
use Modules\Orgs\Models\Organisation;

/**
 * The matching rules in force at an organisation (CONFIGURATION §7): read with
 * setting($key, $org) at the member's own organisation, so a council or branch
 * value wins unless a level above locked it.
 */
final readonly class MatchRules
{
    public const string AUTO_LIST_MATCH = 'list_match';

    public const string AUTO_NEVER = 'never';

    public const string FIELD_SURNAME = 'surname';

    public const string FIELD_FIRST_NAME = 'first_name';

    public const string FIELD_BRANCH = 'branch';

    public const string SURNAME_EXACT = 'exact';

    public const string SURNAME_CLOSE = 'close';

    /**
     * @param  list<string>  $fields  surname, first_name, branch (the staff number is always matched)
     */
    public function __construct(
        public bool $autoApprove,
        public array $fields,
        public bool $closeSurname,
        public MatchOutcome $onMismatch,
        public MatchOutcome $notOnList,
        public bool $retiredAccess,
    ) {}

    public static function at(Organisation $org): self
    {
        $fields = setting('members.matching.fields', $org);

        return new self(
            autoApprove: setting('members.verification.auto_approve', $org) !== self::AUTO_NEVER,
            fields: is_array($fields) ? array_values(array_filter($fields, is_string(...))) : [self::FIELD_SURNAME],
            closeSurname: setting('members.matching.surname', $org) === self::SURNAME_CLOSE,
            onMismatch: self::outcome(setting('members.matching.on_mismatch', $org)),
            notOnList: self::outcome(setting('members.matching.not_on_list', $org)),
            retiredAccess: Member::retiredAccess($org),
        );
    }

    public function uses(string $field): bool
    {
        return in_array($field, $this->fields, true);
    }

    private static function outcome(mixed $value): MatchOutcome
    {
        return $value === MatchOutcome::Reject->value ? MatchOutcome::Reject : MatchOutcome::Review;
    }
}
