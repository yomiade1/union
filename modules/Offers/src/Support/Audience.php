<?php

declare(strict_types=1);

namespace Modules\Offers\Support;

/**
 * Where a member sits, for deal targeting (S5.11): their organisation and its
 * union, every organisation from the top down to their own (ids and ulids),
 * the state and LGA, and whether they may use deals (a member still being
 * checked sees deals but cannot use them).
 */
final readonly class Audience
{
    /**
     * @param  list<int>  $organisationIds  own and every ancestor
     * @param  list<string>  $organisationUlids  own and every ancestor
     */
    public function __construct(
        public int $organisationId,
        public int $unionId,
        public string $unionUlid,
        public array $organisationIds,
        public array $organisationUlids,
        public ?string $state,
        public ?string $lga,
        public bool $canUse,
    ) {}
}
