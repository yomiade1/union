<?php

declare(strict_types=1);

namespace Modules\Orgs\Support;

use Modules\Orgs\Models\Organisation;

/**
 * Which organisation rows the current request may see (ADR-028). A scoped
 * singleton: middleware sets it, OrgScope reads it. Starts as none.
 */
final class OrgContext
{
    private OrgContextMode $mode = OrgContextMode::None;

    private ?Organisation $root = null;

    public function none(): void
    {
        $this->mode = OrgContextMode::None;
        $this->root = null;
    }

    public function tree(Organisation $root): void
    {
        $this->mode = OrgContextMode::Tree;
        $this->root = $root;
    }

    public function denied(): void
    {
        $this->mode = OrgContextMode::Denied;
        $this->root = null;
    }

    public function mode(): OrgContextMode
    {
        return $this->mode;
    }

    public function root(): ?Organisation
    {
        return $this->root;
    }
}
