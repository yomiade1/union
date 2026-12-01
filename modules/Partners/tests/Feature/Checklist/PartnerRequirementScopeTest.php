<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Modules\Partners\Models\Partner;
use Modules\Partners\Models\PartnerRequirement;

it('keeps partner requirements inside their partner', function () {
    $n = 0;
    $this->assertCannotSeeAcrossPartners(PartnerRequirement::class, function (Partner $partner) use (&$n): PartnerRequirement {
        $n++;
        $row = new PartnerRequirement;
        $row->forceFill(['partner_id' => $partner->id, 'requirement_key' => "scope_{$n}"])->save();

        return $row;
    });
});

it('stores the value encrypted', function () {
    $partner = $this->partner();
    $row = new PartnerRequirement;
    $row->forceFill(['partner_id' => $partner->id, 'requirement_key' => 'supply_capacity', 'value' => ['answer' => '500 cartons a month']])->save();

    $raw = (string) DB::table('partner_requirements')->where('id', $row->id)->value('value');
    expect($raw)->not->toContain('500 cartons')
        ->and($row->refresh()->value)->toBe(['answer' => '500 cartons a month']);
});
