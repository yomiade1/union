<?php

declare(strict_types=1);

arch()->preset()->php();
arch()->preset()->security();
arch('strict types')->expect(['App', 'Modules'])->toUseStrictTypes();
arch('no env outside config')->expect('env')->not->toBeUsedIn(['App', 'Modules']);
arch('no debug calls')->expect(['dd', 'dump', 'ray', 'var_dump', 'die'])->not->toBeUsed();
arch('no raw DB expressions in modules')->expect('Illuminate\Support\Facades\DB::raw')->not->toBeUsedIn(['Modules']);
arch('no float rounding in money')->expect('App\Support\Money')->not->toUse(['floatval', 'round', 'floor', 'ceil']);
