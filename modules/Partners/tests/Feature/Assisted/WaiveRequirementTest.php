<?php

declare(strict_types=1);

use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Modules\Core\Audit\AuditEntry;
use Modules\Partners\Actions\SyncPartnerRequirements;
use Modules\Partners\Actions\WaiveRequirement;
use Modules\Partners\Enums\RequirementStatus;
use Modules\Partners\Models\Partner;
use Modules\Partners\Models\PartnerRequirement;
use Modules\Partners\Panels\Admin\Resources\PartnerResource\Pages\ViewPartner;

beforeEach(function () {
    $this->requirementSet([
        ['key' => 'menu_photos', 'type' => 'question', 'waivable' => true, 'label' => ['en' => 'Photos of your menu']],
        ['key' => 'food_hygiene', 'type' => 'question', 'waivable' => false, 'label' => ['en' => 'Food hygiene answer']],
    ]);
    $this->shop = $this->partner(['trading_name' => 'Mama Put Kitchen']);
    app(SyncPartnerRequirements::class)->handle($this->shop);
    $this->waiver = $this->staff(['core.admin.access', 'partners.partners.view', 'partners.requirements.waive']);
});

function waiveRow(Partner $partner, string $key): PartnerRequirement
{
    return PartnerRequirement::query()->where('partner_id', $partner->id)->where('requirement_key', $key)->sole();
}

it('waives a waivable task with a note that the partner sees', function () {
    app(WaiveRequirement::class)->handle($this->waiver, waiveRow($this->shop, 'menu_photos'), '  We visited the shop and saw the menu.  ');

    $row = waiveRow($this->shop, 'menu_photos');
    expect($row->status)->toBe(RequirementStatus::Waived)
        ->and($row->note)->toBe('We visited the shop and saw the menu.')
        ->and($row->completed_by_user_id)->toBe($this->waiver->id);

    $this->app['auth']->forgetGuards();
    $this->asPartnerUser($this->shop);
    $this->get('/partner/'.$this->shop->ulid)->assertOk()
        ->assertSee('Not needed: We visited the shop and saw the menu.');
});

it('refuses a task that cannot be waived, and a note too short or too long', function () {
    expect(fn () => app(WaiveRequirement::class)->handle($this->waiver, waiveRow($this->shop, 'food_hygiene'), 'Seen in person.'))
        ->toThrow(fn (ValidationException $e) => expect($e->errors()['requirement'][0])->toBe('This task cannot be waived.'))
        ->and(fn () => app(WaiveRequirement::class)->handle($this->waiver, waiveRow($this->shop, 'menu_photos'), 'ok'))
        ->toThrow(fn (ValidationException $e) => expect($e->errors()['note'][0])->toBe('Write a note of 5 to 500 characters'))
        ->and(fn () => app(WaiveRequirement::class)->handle($this->waiver, waiveRow($this->shop, 'menu_photos'), str_repeat('a', 501)))
        ->toThrow(ValidationException::class)
        ->and(waiveRow($this->shop, 'menu_photos')->status)->toBe(RequirementStatus::Missing);
});

it('needs partners.requirements.waive', function () {
    $manager = $this->staff(['core.admin.access', 'partners.partners.manage', 'partners.partners.view']);

    expect(fn () => app(WaiveRequirement::class)->handle($manager, waiveRow($this->shop, 'menu_photos'), 'Seen in person.'))
        ->toThrow(AuthorizationException::class)
        ->and(fn () => app(WaiveRequirement::class)->handle($this->partnerUser($this->shop), waiveRow($this->shop, 'menu_photos'), 'Seen in person.'))
        ->toThrow(AuthorizationException::class);
});

it('audits the waiver without the note', function () {
    app(WaiveRequirement::class)->handle($this->waiver, waiveRow($this->shop, 'menu_photos'), 'We visited the shop and saw the menu.');

    $entry = AuditEntry::query()->where('action', 'partners.requirement.waived')->sole();
    expect($entry->actor_id)->toBe($this->waiver->id)
        ->and($entry->meta)->toEqual(['partner' => $this->shop->ulid, 'requirement' => 'menu_photos']);
    expect(json_encode($entry->toArray()))->not->toContain('visited the shop');
});

it('waives from the partner page, only on waivable tasks', function () {
    $this->actingAs($this->waiver);
    Filament::setCurrentPanel(Filament::getPanel('admin'));

    $page = Livewire::test(ViewPartner::class, ['record' => $this->shop->ulid])
        ->assertSee('Photos of your menu');
    expect(substr_count((string) $page->html(), 'wire:click="mountAction(\'waive\''))->toBe(1)
        ->and((string) $page->html())->toContain('menu_photos');

    $page->callAction('waive', data: ['note' => 'We visited the shop and saw the menu.'], arguments: ['key' => 'menu_photos'])
        ->assertHasNoActionErrors();
    expect(waiveRow($this->shop, 'menu_photos')->status)->toBe(RequirementStatus::Waived);

    Livewire::test(ViewPartner::class, ['record' => $this->shop->ulid])
        ->callAction('waive', data: ['note' => 'Trying anyway.'], arguments: ['key' => 'food_hygiene'])
        ->assertHasActionErrors(['note']);
    expect(waiveRow($this->shop, 'food_hygiene')->status)->toBe(RequirementStatus::Missing);
});
