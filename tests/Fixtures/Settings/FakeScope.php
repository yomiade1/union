<?php

declare(strict_types=1);

namespace Tests\Fixtures\Settings;

use App\Support\Settings\PlatformScope;
use App\Support\Settings\SettingScope;

/**
 * A stand-in for an organisation (union, branch) until organisations arrive in M2.
 */
final readonly class FakeScope implements SettingScope
{
    public function __construct(
        private string $type,
        private int $id,
        private ?SettingScope $parent = new PlatformScope,
    ) {}

    public function settingScopeType(): string
    {
        return $this->type;
    }

    public function settingScopeId(): ?int
    {
        return $this->id;
    }

    public function settingParent(): ?SettingScope
    {
        return $this->parent;
    }
}
