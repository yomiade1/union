<?php

declare(strict_types=1);

namespace Modules\Partners\Support;

use Modules\Partners\Models\Partner;

/**
 * Which partner's rows the current request may see (ADR-037). A scoped
 * singleton: the partner portal sets it to its tenant, PartnerScope reads it.
 * Starts as none.
 */
final class PartnerContext
{
    private PartnerContextMode $mode = PartnerContextMode::None;

    private ?int $partnerId = null;

    public function none(): void
    {
        $this->mode = PartnerContextMode::None;
        $this->partnerId = null;
    }

    public function partner(Partner $partner): void
    {
        $this->mode = PartnerContextMode::Partner;
        $this->partnerId = $partner->id;
    }

    public function denied(): void
    {
        $this->mode = PartnerContextMode::Denied;
        $this->partnerId = null;
    }

    public function mode(): PartnerContextMode
    {
        return $this->mode;
    }

    public function partnerId(): ?int
    {
        return $this->partnerId;
    }
}
