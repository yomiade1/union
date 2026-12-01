<?php

declare(strict_types=1);

namespace Tests\Concerns;

use App\Support\Modules\ModuleRegistry;
use App\Support\Security\Honeypot;
use Database\Seeders\RolesSeeder;
use Modules\Core\Taxonomy\SyncTerms;

/**
 * The partner application form (S4.05): terms and partner roles in place, and
 * a complete form as a person who took 10 seconds would send it.
 */
trait PartnerApplications
{
    protected function readyForPartnerApplications(): void
    {
        app(SyncTerms::class)->handle(app(ModuleRegistry::class));
        $this->seed(RolesSeeder::class);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    protected function partnerApplication(array $overrides = []): array
    {
        return [
            ...app(Honeypot::class)->fields(now()->subSeconds(10)),
            'business_name' => 'GreenCross Pharmacy',
            'type' => 'local_business',
            'category' => 'pharmacy',
            'state' => 'LA',
            'locations' => '2',
            'contact_name' => 'Ngozi Okafor',
            'phone' => '0803 412 7756',
            'email' => 'Ngozi@GreenCross.example',
            'password' => 'pharmacy-2026-ok',
            ...$overrides,
        ];
    }
}
