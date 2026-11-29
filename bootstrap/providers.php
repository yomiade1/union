<?php

declare(strict_types=1);

use App\Providers\AppServiceProvider;
use App\Providers\Filament\AdminPanelProvider;
use App\Providers\Filament\UnionPanelProvider;
use App\Providers\HorizonServiceProvider;
use App\Providers\ModulesServiceProvider;
use App\Providers\SecurityServiceProvider;

return [
    ModulesServiceProvider::class,
    AppServiceProvider::class,
    SecurityServiceProvider::class,
    AdminPanelProvider::class,
    UnionPanelProvider::class,
    HorizonServiceProvider::class,
];
