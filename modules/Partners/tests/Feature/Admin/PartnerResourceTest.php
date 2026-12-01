<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Url;
use Livewire\Livewire;
use Modules\Identity\Models\User;
use Modules\Partners\Actions\FlagPartner;
use Modules\Partners\Actions\RunCheck;
use Modules\Partners\Actions\SignPartnerAgreement;
use Modules\Partners\Actions\SyncPartnerRequirements;
use Modules\Partners\Actions\UploadPartnerDocument;
use Modules\Partners\Checks\CheckInput;
use Modules\Partners\Enums\CheckType;
use Modules\Partners\Enums\PartnerFlag;
use Modules\Partners\Models\Partner;
use Modules\Partners\Models\PartnerRequirement;
use Modules\Partners\Panels\Admin\Resources\PartnerResource;
use Modules\Partners\Panels\Admin\Resources\PartnerResource\Pages\ListPartners;
use Modules\Partners\Support\PartnerRoles;
use Tests\Concerns\PartnerAgreements;

uses(PartnerAgreements::class);

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-01-07 09:00:00', 'Africa/Lagos'));
    Notification::fake();
    Storage::fake('local');
    $this->checks = $this->fakeChecks();
});

function asPartnerStaff(array $permissions = ['partners.partners.view']): User
{
    $user = test()->staff(['core.admin.access', ...$permissions]);
    test()->actingAs($user);
    Filament::setCurrentPanel(Filament::getPanel('admin'));

    return $user;
}

it('lists partners for partners.partners.view, and refuses everyone else', function () {
    $this->partner(['trading_name' => 'GreenCross Pharmacy']);

    asPartnerStaff([]);
    $this->get(PartnerResource::getUrl('index'))->assertForbidden();

    $this->app['auth']->forgetGuards();
    asPartnerStaff();
    $this->get(PartnerResource::getUrl('index'))->assertOk()
        ->assertSee('data-help="partners.admin.partners"', false)
        ->assertSee('GreenCross Pharmacy');
});

it('filters by status, type, state and assisted, and searches by trading name without putting it in the URL', function () {
    asPartnerStaff();
    $draft = $this->partner(['trading_name' => 'GreenCross Pharmacy', 'state' => 'LA']);
    $sent = $this->partner(['trading_name' => 'Kano Grains', 'state' => 'KN', 'type' => 'chain', 'submitted_at' => now(), 'review_due_at' => now()->addDays(2)], 'submitted');
    $assisted = $this->partner(['trading_name' => 'Mama Put Kitchen', 'assisted' => true]);

    Livewire::test(ListPartners::class)
        ->assertCanSeeTableRecords([$draft, $sent, $assisted])
        ->filterTable('status', 'submitted')->assertCanSeeTableRecords([$sent])->assertCanNotSeeTableRecords([$draft, $assisted])
        ->resetTableFilters()
        ->filterTable('state', 'KN')->assertCanSeeTableRecords([$sent])->assertCanNotSeeTableRecords([$draft])
        ->resetTableFilters()
        ->filterTable('type', 'chain')->assertCanSeeTableRecords([$sent])->assertCanNotSeeTableRecords([$draft])
        ->resetTableFilters()
        ->filterTable('assisted', true)->assertCanSeeTableRecords([$assisted])->assertCanNotSeeTableRecords([$draft, $sent])
        ->resetTableFilters()
        ->searchTable('green')->assertCanSeeTableRecords([$draft])->assertCanNotSeeTableRecords([$sent, $assisted]);

    expect((new ReflectionProperty(ListPartners::class, 'tableSearch'))->getAttributes(Url::class))->toBe([]);
});

it('masks the contact email in the list and shows it in full on the partner page', function () {
    asPartnerStaff();
    $partner = $this->partner(['trading_name' => 'GreenCross Pharmacy', 'contact_email' => 'ngozi@greencross.example', 'contact_phone_e164' => '+2348066004321']);

    $this->get(PartnerResource::getUrl('index'))->assertOk()
        ->assertDontSee('ngozi@greencross.example')
        ->assertSee('n****@greencross.example');

    $this->get(PartnerResource::getUrl('view', ['record' => $partner]))->assertOk()
        ->assertSee('data-help="partners.admin.partner_view"', false)
        ->assertSee('ngozi@greencross.example')
        ->assertSee('0806 600 4321');
});

it('shows flags, the checklist, documents, checks, signatures and the team', function () {
    asPartnerStaff(['partners.partners.view', 'partners.checks.view']);
    $this->requirementSet([['key' => 'licence', 'type' => 'document', 'group' => 'proof', 'rules' => ['formats' => ['pdf'], 'max_mb' => 5], 'label' => ['en' => 'Pharmacy licence']]]);
    $partner = $this->agreementPartner(['tin' => '12345678-0001']);
    app(FlagPartner::class)->handle($partner, PartnerFlag::DuplicateName, ['score' => 0.8]);
    $owner = $this->partnerUser($partner, PartnerRoles::OWNER, ['name' => 'Ngozi Okafor', 'email' => 'ngozi@greencross.example']);
    $licence = PartnerRequirement::query()->where('partner_id', $partner->id)->where('requirement_key', 'licence')->sole();
    app(UploadPartnerDocument::class)->handle($owner, $licence, $this->documentUpload('pdf'), null);
    app(RunCheck::class)->handle($owner, $partner, CheckType::Cac, new CheckInput('RC1234567', name: 'GreenCross Pharmacy'));
    $agreement = $this->partnerAgreement('1.0');
    app(SignPartnerAgreement::class)->handle($owner, $partner, $agreement, 'Ngozi Okafor', true, '102.89.4.17', null, 'en');

    $this->get(PartnerResource::getUrl('view', ['record' => $partner]))->assertOk()
        ->assertSee('Name close to another partner')
        ->assertSee('Pharmacy licence')
        ->assertSee('/admin/partner-documents/'.$licence->ulid, false)
        ->assertSee('CAC registration')
        ->assertSee('GREENCROSS PHARMACY LIMITED')
        ->assertSee('Ngozi Okafor')
        ->assertSee('/admin/partner-agreements/', false)
        ->assertSee('Partner owner')
        ->assertSee('1234•••01')
        ->assertDontSee('12345678-0001')
        ->assertSee('The partner signs this themselves.');
});

it('hides check details from staff without partners.checks.view', function () {
    asPartnerStaff();
    $partner = $this->agreementPartner();
    $owner = $this->partnerUser($partner);
    app(RunCheck::class)->handle($owner, $partner, CheckType::Cac, new CheckInput('RC1234567', name: 'GreenCross Pharmacy'));

    $this->get(PartnerResource::getUrl('view', ['record' => $partner]))->assertOk()
        ->assertSee('CAC registration')
        ->assertDontSee('GREENCROSS PHARMACY LIMITED');
});

it('lists partners in a fixed number of queries', function () {
    asPartnerStaff();
    foreach (range(1, 8) as $i) {
        $partner = $this->partner(['trading_name' => "Shop {$i}"]);
        app(SyncPartnerRequirements::class)->handle($partner);
    }

    $partners = Partner::query()->get();
    Livewire::test(ListPartners::class); // loads the copy once, as any earlier page in the request would

    $this->assertQueryCountBelow(12, fn () => Livewire::test(ListPartners::class)->assertCanSeeTableRecords($partners));
});
