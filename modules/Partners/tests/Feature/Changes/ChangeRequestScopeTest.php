<?php

declare(strict_types=1);

use Modules\Partners\Models\ChangeRequest;
use Modules\Partners\Models\Partner;

it('keeps change requests inside their partner', function () {
    $n = 0;
    $this->assertCannotSeeAcrossPartners(ChangeRequest::class, function (Partner $partner) use (&$n): ChangeRequest {
        $n++;
        $request = new ChangeRequest;
        $request->forceFill([
            'partner_id' => $partner->id,
            'subject_type' => $partner->getMorphClass(),
            'subject_id' => $partner->id * 1000 + $n,
            'fields' => ['legal_name' => ['before' => 'Old Name Limited', 'after' => 'New Name Limited']],
        ])->save();

        return $request;
    });
});
