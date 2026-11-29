<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;

it('has the pg_trgm extension after migrate', function () {
    expect(DB::table('pg_extension')->where('extname', 'pg_trgm')->exists())->toBeTrue()
        ->and((float) DB::selectOne('select word_similarity(?, ?) as s', ['teachrs', 'Allied Teachers Union'])->s)->toBeGreaterThan(0.3);
});
