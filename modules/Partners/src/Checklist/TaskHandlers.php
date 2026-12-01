<?php

declare(strict_types=1);

namespace Modules\Partners\Checklist;

use Modules\Partners\Enums\RequirementType;

/**
 * The task handler for each requirement type (S4.10). A singleton: handlers are
 * registered by service providers (S4.11 onwards); every requirement type has
 * one. A type with no handler fails closed: its task shows "Not available yet.
 * Contact us to finish this." and a needed one blocks Send for review.
 */
final class TaskHandlers
{
    /** @var array<string, TaskHandler> */
    private array $handlers = [];

    public function register(RequirementType $type, TaskHandler $handler): void
    {
        $this->handlers[$type->value] = $handler;
    }

    public function for(RequirementType $type): ?TaskHandler
    {
        return $this->handlers[$type->value] ?? null;
    }
}
