<?php

declare(strict_types=1);

/*
 * Livewire options this app sets. Livewire (installed with the admin panel)
 * merges its own defaults for everything else.
 */
return [

    /*
     * CSP-safe mode: Alpine expressions are parsed without eval, so the policy
     * never needs 'unsafe-eval' (ADR-014). Keep inline expressions simple;
     * put logic in Alpine.data() components (docs/CONVENTIONS.md §3).
     */
    'csp_safe' => true,

];
