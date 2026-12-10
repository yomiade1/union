<?php

declare(strict_types=1);

namespace Modules\Offers\Actions;

use Modules\Identity\Models\User;
use Modules\Offers\Models\Offer;

/**
 * Rejects a deal in review (S5.14): it cannot be sent again; the partner copies it to try again.
 */
final readonly class RejectOffer
{
    public function __construct(private ReturnOffer $return) {}

    public function handle(User $staff, Offer $offer, string $note): void
    {
        $this->return->handle($staff, $offer, $note, reject: true);
    }
}
