<?php

declare(strict_types=1);

use Livewire\Livewire;
use Modules\Core\Audit\AuditEntry;
use Modules\Partners\Actions\SaveBusinessField;
use Modules\Partners\Actions\SyncPartnerRequirements;
use Modules\Partners\Enums\PartnerField;
use Modules\Partners\Enums\RequirementStatus;
use Modules\Partners\Models\Partner;
use Modules\Partners\Models\PartnerRequirement;
use Modules\Partners\Panels\Partner\Pages\Task;
use Modules\Partners\Support\PartnerRoles;

function fieldTaskPartner(array $attributes = [], string $status = 'draft'): Partner
{
    $partner = test()->partner($attributes, $status);
    app(SyncPartnerRequirements::class)->handle($partner);

    return $partner;
}

function fieldRowStatus(Partner $partner, string $key): RequirementStatus
{
    return PartnerRequirement::query()->where('partner_id', $partner->id)->where('requirement_key', $key)->sole()->status;
}

function taskUrl(Partner $partner, string $key): string
{
    return '/partner/'.$partner->ulid.'/tasks/'.$key;
}

it('saves a field as soon as the person leaves it and says it is saved', function () {
    $partner = fieldTaskPartner();
    $this->asPartnerUser($partner);

    $html = $this->get(taskUrl($partner, 'business_details'))->assertOk()
        ->assertSee('Business details')
        ->assertSee('We filled these in from your CAC number. Check they are right.')
        ->assertSee('About 3 minutes')
        ->assertSee('Back to your checklist')
        ->assertSee('data-help="partners.portal.task"', false)
        ->getContent();
    expect($html)->toContain('wire:model.live.blur="data.legal_name"');

    Livewire::test(Task::class, ['key' => 'business_details'])
        ->set('data.legal_name', 'GreenCross Pharmacy Limited')
        ->assertHasNoErrors()
        ->assertSee('Saved');

    expect($partner->refresh()->legal_name)->toBe('GreenCross Pharmacy Limited');
});

it('shows the saved values in a fresh session, as on another device', function () {
    $partner = fieldTaskPartner();
    $this->asPartnerUser($partner);
    Livewire::test(Task::class, ['key' => 'business_details'])->set('data.legal_name', 'GreenCross Pharmacy Limited');

    $this->app['auth']->forgetGuards();
    $this->asPartnerUser($partner, PartnerRoles::MANAGER);

    Livewire::test(Task::class, ['key' => 'business_details'])
        ->assertSet('data.legal_name', 'GreenCross Pharmacy Limited');
});

it('marks the task sent when every required field is filled, and to do again when one is cleared', function () {
    $partner = fieldTaskPartner(['trading_name' => 'GreenCross']);
    $this->asPartnerUser($partner);

    $page = Livewire::test(Task::class, ['key' => 'business_details'])->set('data.legal_name', 'GreenCross Pharmacy Limited');
    expect(fieldRowStatus($partner, 'business_details'))->toBe(RequirementStatus::Submitted);

    $page->set('data.legal_name', '');
    expect(fieldRowStatus($partner, 'business_details'))->toBe(RequirementStatus::Missing)
        ->and($partner->refresh()->legal_name)->toBeNull();

    Livewire::test(Task::class, ['key' => 'owner'])
        ->set('data.owner_name', 'Ngozi Eze')
        ->set('data.owner_role', 'director');
    expect(fieldRowStatus($partner, 'owner'))->toBe(RequirementStatus::Submitted)
        ->and($partner->refresh()->owner_role)->toBe('director');
});

it('saves every field with the Save button', function () {
    $partner = fieldTaskPartner();
    $this->asPartnerUser($partner);

    Livewire::test(Task::class, ['key' => 'business_details'])
        ->fillForm(['legal_name' => 'GreenCross Pharmacy Limited', 'website' => 'https://greencross.example'], 'form')
        ->call('save')
        ->assertHasNoErrors();

    expect($partner->refresh()->legal_name)->toBe('GreenCross Pharmacy Limited')
        ->and($partner->website)->toBe('https://greencross.example')
        ->and(fieldRowStatus($partner, 'business_details'))->toBe(RequirementStatus::Submitted);
});

it('refuses a website that is not a secure web address', function () {
    $partner = fieldTaskPartner();
    $this->asPartnerUser($partner);

    Livewire::test(Task::class, ['key' => 'business_details'])
        ->set('data.website', 'greencross dot com')
        ->assertHasErrors(['data.website'])
        ->assertSee('Enter a web address that starts with https://');

    expect($partner->refresh()->website)->toBeNull();
});

it('is read-only once the partner has been sent for review', function () {
    $partner = fieldTaskPartner(['legal_name' => 'GreenCross Pharmacy Limited'], 'submitted');
    $user = $this->asPartnerUser($partner);

    $this->get(taskUrl($partner, 'business_details'))->assertOk()
        ->assertSee('Your application has been sent, so you cannot change this now.')
        ->assertDontSee('wire:model.live.blur', false);

    expect(fn () => app(SaveBusinessField::class)->handle($user, $partner, PartnerField::LegalName, 'Other Limited'))
        ->toThrow(LogicException::class);
    expect($partner->refresh()->legal_name)->toBe('GreenCross Pharmacy Limited');
});

it('refuses a Cashier, and 404s a task of another partner or one that does not apply', function () {
    $partner = fieldTaskPartner();
    $other = fieldTaskPartner(['type' => 'regulated']);

    $this->asPartnerUser($partner, PartnerRoles::CASHIER);
    $this->get(taskUrl($partner, 'business_details'))->assertForbidden();

    $this->app['auth']->forgetGuards();
    $this->asPartnerUser($partner);
    $this->get(taskUrl($partner, 'licence'))->assertNotFound();
    $this->get(taskUrl($partner, 'nothing_here'))->assertNotFound();
    $this->get(taskUrl($other, 'business_details'))->assertNotFound();
});

it('audits the field names it saved, never the values', function () {
    $partner = fieldTaskPartner();
    $this->asPartnerUser($partner);

    Livewire::test(Task::class, ['key' => 'business_details'])->set('data.legal_name', 'GreenCross Pharmacy Limited');

    $entry = AuditEntry::query()->where('action', 'partners.partner.updated')->sole();
    expect($entry->after)->toBe(['fields' => ['legal_name']])
        ->and(json_encode([$entry->before, $entry->after, $entry->meta]))->not->toContain('GreenCross Pharmacy Limited');
});

it('shows the CAC and tax number read-only with links to their own tasks', function () {
    $this->requirementSet([[
        'key' => 'registration', 'type' => 'field', 'group' => 'business',
        'rules' => ['fields' => [['field' => 'cac_no', 'required' => true], ['field' => 'tin', 'required' => false]]],
    ]]);
    $partner = fieldTaskPartner(['cac_no' => 'RC1234567']);
    $this->asPartnerUser($partner);

    $this->get(taskUrl($partner, 'registration'))->assertOk()
        ->assertSee('RC1234567')
        ->assertSee('Change on the CAC task')
        ->assertSee('Change on the tax number task')
        ->assertDontSee('wire:model.live.blur="data.cac_no"', false);
});

it('re-runs the duplicate and restricted-word checks when the trading or legal name changes, without blocking', function () {
    test()->partner(['trading_name' => 'GreenCross Pharmacy', 'state' => 'LA'], 'live');
    $partner = fieldTaskPartner(['trading_name' => 'Adebayo Stores', 'state' => 'LA']);
    $user = $this->partnerUser($partner);
    expect($partner->refresh()->flags)->toBe([]);

    app(SaveBusinessField::class)->handle($user, $partner, PartnerField::TradingName, 'GreenCross Pharmacy Ltd');
    app(SaveBusinessField::class)->handle($user, $partner, PartnerField::LegalName, 'Lucky Bet Kiosk Limited');

    $flags = collect($partner->refresh()->flags)->keyBy('flag');
    expect($partner->trading_name)->toBe('GreenCross Pharmacy Ltd')
        ->and($flags->keys()->sort()->values()->all())->toBe(['duplicate_name', 'restricted_words'])
        ->and($flags['duplicate_name']['detail']['partners'])->not->toContain($partner->ulid)
        ->and($flags['duplicate_name']['detail']['partners'])->toHaveCount(1);
});

it('does not flag a partner as a duplicate of itself when its own name is saved', function () {
    $partner = fieldTaskPartner(['trading_name' => 'Adebayo Stores', 'state' => 'LA']);

    app(SaveBusinessField::class)->handle($this->partnerUser($partner), $partner, PartnerField::LegalName, 'Adebayo Stores');

    expect($partner->refresh()->flags)->toBe([]);
});
