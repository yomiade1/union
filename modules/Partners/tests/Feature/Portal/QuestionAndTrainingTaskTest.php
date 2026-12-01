<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Modules\Partners\Actions\SyncPartnerRequirements;
use Modules\Partners\Enums\RequirementStatus;
use Modules\Partners\Models\Partner;
use Modules\Partners\Models\PartnerRequirement;
use Modules\Partners\Panels\Partner\Pages\Task;

function questionPartner(): Partner
{
    test()->requirementSet([
        ['key' => 'supply_notes', 'rules' => ['kind' => 'text', 'max' => 200], 'label' => ['en' => 'How do you deliver?']],
        ['key' => 'delivers', 'rules' => ['kind' => 'yes_no'], 'label' => ['en' => 'Do you deliver?']],
        ['key' => 'size', 'rules' => ['kind' => 'select', 'options' => ['Small', 'Medium', 'Large']], 'label' => ['en' => 'How big is your shop?']],
        ['key' => 'basics', 'type' => 'training', 'rules' => ['url' => 'https://help.example.test/partners/basics'], 'label' => ['en' => 'How deals work']],
    ]);
    $partner = test()->partner();
    app(SyncPartnerRequirements::class)->handle($partner);

    return $partner;
}

function questionRow(Partner $partner, string $key): PartnerRequirement
{
    return PartnerRequirement::query()->where('partner_id', $partner->id)->where('requirement_key', $key)->sole();
}

it('saves a written answer encrypted and marks the task sent', function () {
    $partner = questionPartner();
    $this->asPartnerUser($partner);

    Livewire::test(Task::class, ['key' => 'supply_notes'])
        ->assertSee('How do you deliver?')
        ->set('data.answer', 'Our own vans, twice a week.')
        ->assertHasNoErrors()
        ->assertSee('Saved');

    $row = questionRow($partner, 'supply_notes');
    $raw = (string) DB::table('partner_requirements')->where('id', $row->id)->value('value');
    expect($row->status)->toBe(RequirementStatus::Submitted)
        ->and($row->value)->toBe(['answer' => 'Our own vans, twice a week.'])
        ->and($raw)->not->toContain('vans');

    Livewire::test(Task::class, ['key' => 'supply_notes'])
        ->set('data.answer', str_repeat('a', 201))
        ->assertHasErrors(['data.answer']);
    expect(questionRow($partner, 'supply_notes')->value)->toBe(['answer' => 'Our own vans, twice a week.']);
});

it('saves yes or no and a choice from the list', function () {
    $partner = questionPartner();
    $this->asPartnerUser($partner);

    Livewire::test(Task::class, ['key' => 'delivers'])->set('data.answer', 'yes')->assertHasNoErrors();
    Livewire::test(Task::class, ['key' => 'size'])->set('data.answer', 'Medium')->assertHasNoErrors();
    Livewire::test(Task::class, ['key' => 'size'])->set('data.answer', 'Huge')->assertHasErrors(['data.answer']);

    expect(questionRow($partner, 'delivers')->value)->toBe(['answer' => 'yes'])
        ->and(questionRow($partner, 'delivers')->status)->toBe(RequirementStatus::Submitted)
        ->and(questionRow($partner, 'size')->value)->toBe(['answer' => 'Medium']);
});

it('passes a training task when the person ticks that they read it', function () {
    $partner = questionPartner();
    $this->asPartnerUser($partner);

    Livewire::test(Task::class, ['key' => 'basics'])
        ->set('data.read', true)
        ->assertHasNoErrors();

    expect(questionRow($partner, 'basics')->status)->toBe(RequirementStatus::Passed);
});

it('opens the training link in a new tab without passing on the page', function () {
    $partner = questionPartner();
    $this->asPartnerUser($partner);

    $html = (string) $this->get('/partner/'.$partner->ulid.'/tasks/basics')->assertOk()->assertSee('Read: How deals work')->getContent();

    expect($html)->toMatch('/<a[^>]+href="https:\/\/help\.example\.test\/partners\/basics"[^>]*target="_blank"[^>]*rel="noopener noreferrer"|<a[^>]+href="https:\/\/help\.example\.test\/partners\/basics"[^>]*rel="noopener noreferrer"[^>]*target="_blank"/');
});
