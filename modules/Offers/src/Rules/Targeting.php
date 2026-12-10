<?php

declare(strict_types=1);

namespace Modules\Offers\Rules;

use Modules\Offers\Exceptions\InvalidOffer;
use Modules\Offers\Support\Audience;
use Modules\Orgs\Support\NigerianStates;

/**
 * Who sees a deal (S5.11, OFR-03): union ulids, branch (organisation) ulids
 * and state codes. An empty list is everyone; each list that is not empty must
 * hold the member's union, one of their organisations (own or above), or
 * their state.
 */
final readonly class Targeting
{
    public const array KEYS = ['unions', 'branches', 'states'];

    /**
     * @param  list<string>  $unions
     * @param  list<string>  $branches
     * @param  list<string>  $states
     */
    private function __construct(public array $unions, public array $branches, public array $states) {}

    /**
     * @param  array<array-key, mixed>  $input
     *
     * @throws InvalidOffer
     */
    public static function fromArray(array $input): self
    {
        $lists = [];
        foreach (self::KEYS as $key) {
            $values = $input[$key] ?? [];
            if (! is_array($values) || count($values) > 500) {
                throw new InvalidOffer('targeting.'.$key, 'shape');
            }
            $clean = [];
            foreach ($values as $value) {
                $ok = is_string($value) && ($key === 'states'
                    ? in_array($value, NigerianStates::CODES, true)
                    : preg_match('/^[0-9a-hjkmnp-tv-z]{26}$/', $value) === 1);
                if (! $ok) {
                    throw new InvalidOffer('targeting.'.$key, 'value');
                }
                $clean[$value] = true;
            }
            $lists[$key] = array_keys($clean);
        }

        return new self($lists['unions'], $lists['branches'], $lists['states']);
    }

    /**
     * @return array{unions: list<string>, branches: list<string>, states: list<string>}
     */
    public function toArray(): array
    {
        return ['unions' => $this->unions, 'branches' => $this->branches, 'states' => $this->states];
    }

    public function matches(Audience $audience): bool
    {
        return ($this->unions === [] || in_array($audience->unionUlid, $this->unions, true))
            && ($this->branches === [] || array_intersect($audience->organisationUlids, $this->branches) !== [])
            && ($this->states === [] || in_array($audience->state, $this->states, true));
    }
}
