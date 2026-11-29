<?php

declare(strict_types=1);

use Modules\Orgs\Enums\OrganisationType;

it('lists the allowed parents of each type', function (OrganisationType $type, array $parents) {
    expect($type->allowedParents())->toBe($parents);
})->with([
    'federation' => [OrganisationType::Federation, [null]],
    'union' => [OrganisationType::Union, [null, OrganisationType::Federation]],
    'council' => [OrganisationType::Council, [OrganisationType::Union, OrganisationType::Council]],
    'branch' => [OrganisationType::Branch, [OrganisationType::Union, OrganisationType::Council]],
]);

it('says whether a parent can hold a type', function () {
    expect(OrganisationType::Union->canHaveParent(null))->toBeTrue()
        ->and(OrganisationType::Union->canHaveParent(OrganisationType::Branch))->toBeFalse()
        ->and(OrganisationType::Branch->canHaveParent(null))->toBeFalse()
        ->and(OrganisationType::Council->canHaveParent(OrganisationType::Council))->toBeTrue()
        ->and(OrganisationType::Federation->canHaveParent(OrganisationType::Federation))->toBeFalse();
});
