<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Modules\Core\Actions\UpdateSetting;
use Modules\Core\Audit\AuditEntry;
use Modules\Partners\Actions\PublishAgreement;
use Modules\Partners\Actions\SaveAgreementDraft;
use Modules\Partners\Agreements\Agreements;
use Modules\Partners\Data\AgreementData;
use Modules\Partners\Enums\AgreementType;
use Modules\Partners\Jobs\NotifyAgreementUpdate;
use Modules\Partners\Models\Agreement;
use Modules\Partners\Models\AgreementAcceptance;
use Modules\Partners\Models\Partner;
use Modules\Partners\Panels\Admin\Resources\AgreementResource;
use Modules\Partners\Panels\Admin\Resources\AgreementResource\Pages\CreateAgreement;
use Modules\Partners\Panels\Admin\Resources\AgreementResource\Pages\EditAgreement;
use Modules\Partners\Panels\Admin\Resources\AgreementResource\Pages\ViewAgreement;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-01-07 09:00:00', 'Africa/Lagos'));
});

function agreementSummary(string $extra = ''): string
{
    return 'You offer members the deals you publish. We send members to you and never charge members to use their card.'.$extra;
}

/**
 * @param  array<string, mixed>  $overrides
 */
function agreementData(array $overrides = []): AgreementData
{
    return new AgreementData(...$overrides + [
        'type' => AgreementType::Partner,
        'version' => '1.0',
        'summary' => ['en' => agreementSummary()],
        'body' => ['en' => "## 1. Deals\nYou honour the deals you publish.\n\n## 2. Leaving\nEither side can leave with 30 days' notice."],
        'changes' => [],
        'effectiveAt' => CarbonImmutable::parse('2027-01-08 00:00:00', 'Africa/Lagos'),
        'requiresResign' => true,
    ]);
}

function agreementsManager(): Modules\Identity\Models\User
{
    return test()->asStaff(['partners.agreements.manage']);
}

function agreementRefusal(Closure $call, string $key): string
{
    try {
        $call();
    } catch (ValidationException $e) {
        return (string) ($e->errors()[$key][0] ?? 'no '.$key.' error: '.json_encode($e->errors()));
    }

    return 'not refused';
}

/**
 * A signature of $agreement by $partner, written straight to the table.
 */
function agreementSigned(Agreement $agreement, Partner $partner): AgreementAcceptance
{
    $acceptance = new AgreementAcceptance;
    $acceptance->forceFill([
        'agreement_id' => $agreement->id,
        'acceptor_type' => $partner->getMorphClass(),
        'acceptor_id' => $partner->id,
        'user_id' => test()->partnerUser($partner)->id,
        'signed_name' => 'Adebayo Okafor',
        'locale' => 'en',
        'summary_hash' => hash('sha256', 'summary'),
    ])->save();

    return $acceptance;
}

it('saves a draft and edits it, with audit entries', function () {
    $staff = agreementsManager();

    $draft = app(SaveAgreementDraft::class)->handle($staff, null, agreementData());
    expect($draft->type)->toBe(AgreementType::Partner)
        ->and($draft->version)->toBe('1.0')
        ->and($draft->summary['en'])->toBe(agreementSummary())
        ->and($draft->published_at)->toBeNull()
        ->and($draft->created_by)->toBe($staff->id);

    $edited = app(SaveAgreementDraft::class)->handle($staff, $draft, agreementData(['version' => '1.1', 'summary' => ['en' => agreementSummary(' Edited.'), 'yo' => agreementSummary(' Yoruba.')]]));
    expect($edited->id)->toBe($draft->id)
        ->and($edited->version)->toBe('1.1')
        ->and($edited->summary['yo'])->toBe(agreementSummary(' Yoruba.'));

    $entries = AuditEntry::query()->where('action', 'partners.agreement.saved')->orderBy('id')->get();
    expect($entries)->toHaveCount(2)
        ->and($entries[1]->meta)->toEqual(['agreement' => $draft->ulid, 'version' => '1.1']);
});

it('refuses a short summary, a missing body, a bad version and a version used twice', function () {
    $staff = agreementsManager();
    app(SaveAgreementDraft::class)->handle($staff, null, agreementData());

    expect(agreementRefusal(fn () => app(SaveAgreementDraft::class)->handle($staff, null, agreementData(['version' => '2.0', 'summary' => ['en' => 'Too short.']])), 'summary.en'))
        ->toBe('Write a summary of 50 to 3,000 characters')
        ->and(agreementRefusal(fn () => app(SaveAgreementDraft::class)->handle($staff, null, agreementData(['version' => '2.0', 'body' => ['en' => '  ']])), 'body.en'))
        ->toBe('Write the full terms (up to 100,000 characters)')
        ->and(agreementRefusal(fn () => app(SaveAgreementDraft::class)->handle($staff, null, agreementData(['version' => 'v 2'])), 'version'))
        ->toBe('Use letters, numbers, dots and dashes (up to 20)')
        ->and(agreementRefusal(fn () => app(SaveAgreementDraft::class)->handle($staff, null, agreementData()), 'version'))
        ->toBe('This version already exists for this agreement');
});

it('creates, edits and views a draft through the admin pages', function () {
    agreementsManager();

    $this->get(AgreementResource::getUrl('index'))->assertOk()
        ->assertSee('Agreements')
        ->assertSee('data-help="partners.admin.agreements"', false);
    $this->get(AgreementResource::getUrl('create'))->assertOk()
        ->assertSee('data-help="partners.admin.agreement_edit"', false)
        ->assertSee('(optional)');

    Livewire::test(CreateAgreement::class)
        ->fillForm([
            'type' => 'partner',
            'version' => '1.0',
            'summary' => ['en' => agreementSummary()],
            'body' => ['en' => "## 1. Deals\nYou honour the deals you publish.\n\n- Show the deal at the till\n- Accept the member's card"],
            'effective_at' => '2027-01-08 09:00',
            'requires_resign' => true,
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $agreement = Agreement::query()->sole();
    expect($agreement->effective_at->equalTo(CarbonImmutable::parse('2027-01-08 09:00', 'Africa/Lagos')))->toBeTrue();

    Livewire::test(EditAgreement::class, ['record' => $agreement->ulid])
        ->assertFormSet(['version' => '1.0', 'summary.en' => agreementSummary()])
        ->fillForm(['version' => '1.0.1'])
        ->call('save')
        ->assertHasNoFormErrors();
    expect($agreement->refresh()->version)->toBe('1.0.1');

    $this->get(AgreementResource::getUrl('view', ['record' => $agreement]))->assertOk()
        ->assertSee('<h3>1. Deals</h3>', false)
        ->assertSee('<li>Show the deal at the till</li>', false)
        ->assertSee('Draft');
    $this->get(AgreementResource::getUrl('index'))->assertOk()->assertSee('1.0.1')->assertSee('Draft');
});

it('publishes from the view page and freezes the version for good', function () {
    $staff = agreementsManager();
    $agreement = app(SaveAgreementDraft::class)->handle($staff, null, agreementData());

    Livewire::test(ViewAgreement::class, ['record' => $agreement->ulid])
        ->assertActionVisible('publish')
        ->callAction('publish')
        ->assertNotified('Version 1.0 is published.');

    $agreement->refresh();
    expect($agreement->published_at)->not->toBeNull()
        ->and($agreement->published_by)->toBe($staff->id);
    $entry = AuditEntry::query()->where('action', 'partners.agreement.published')->sole();
    expect($entry->meta)->toEqual(['agreement' => $agreement->ulid, 'version' => '1.0']);

    // The edit page and the action refuse it now; the database refuses a raw change or delete.
    $this->get(AgreementResource::getUrl('edit', ['record' => $agreement]))->assertForbidden();
    expect(fn () => app(SaveAgreementDraft::class)->handle($staff, $agreement, agreementData()))->toThrow(LogicException::class)
        ->and(fn () => app(PublishAgreement::class)->handle($staff, $agreement))->toThrow(LogicException::class);
    expect(fn () => DB::transaction(fn () => DB::update("UPDATE agreements SET body = '{\"en\": \"Changed\"}'::jsonb WHERE id = ?", [$agreement->id])))
        ->toThrow(Illuminate\Database\QueryException::class, 'published')
        ->and(fn () => DB::transaction(fn () => DB::delete('DELETE FROM agreements WHERE id = ?', [$agreement->id])))
        ->toThrow(Illuminate\Database\QueryException::class, 'published');
    expect(Agreement::query()->sole()->body['en'])->toStartWith('## 1. Deals');

    // A draft can still be deleted by the database (no published_at).
    $draft = app(SaveAgreementDraft::class)->handle($staff, null, agreementData(['version' => '2.0', 'changes' => ['en' => 'Clearer words about leaving.'], 'effectiveAt' => CarbonImmutable::parse('2027-03-01', 'Africa/Lagos')]));
    expect(DB::delete('DELETE FROM agreements WHERE id = ?', [$draft->id]))->toBe(1);
});

it('asks for notice days only when partners signed an earlier version', function () {
    $staff = agreementsManager();
    Queue::fake();
    $first = app(SaveAgreementDraft::class)->handle($staff, null, agreementData(['effectiveAt' => CarbonImmutable::parse('2027-01-06', 'Africa/Lagos')]));

    // Nobody signed anything yet: any date from now on, but not in the past.
    expect(agreementRefusal(fn () => app(PublishAgreement::class)->handle($staff, $first), 'effective_at'))
        ->toBe('The start date cannot be in the past.');
    $first = app(SaveAgreementDraft::class)->handle($staff, $first, agreementData(['effectiveAt' => CarbonImmutable::now()->addHour()]));
    app(PublishAgreement::class)->handle($staff, $first);
    agreementSigned($first->refresh(), $this->partner());

    // Version 2 needs "what changed", and a start date at least 30 days ahead.
    expect(agreementRefusal(fn () => app(SaveAgreementDraft::class)->handle($staff, null, agreementData(['version' => '2.0'])), 'changes.en'))
        ->toBe('Say what changed (up to 3,000 characters)');
    $second = app(SaveAgreementDraft::class)->handle($staff, null, agreementData([
        'version' => '2.0', 'changes' => ['en' => 'Fees: none for the first 3 months.'], 'effectiveAt' => CarbonImmutable::now()->addDays(10),
    ]));
    expect(agreementRefusal(fn () => app(PublishAgreement::class)->handle($staff, $second), 'effective_at'))
        ->toBe('The new version must start at least 30 days from today, so partners have notice.');

    app(UpdateSetting::class)->handle('system', 'partners.agreements.notice_days', 7);
    app(PublishAgreement::class)->handle($staff, $second->refresh());
    expect($second->refresh()->published_at)->not->toBeNull();
    Queue::assertPushed(NotifyAgreementUpdate::class, fn (NotifyAgreementUpdate $job): bool => $job->agreementId === $second->id);
});

it('finds the current and upcoming versions by their start dates', function () {
    $staff = agreementsManager();
    Queue::fake();
    $make = function (string $version, CarbonImmutable $at) use ($staff): Agreement {
        $agreement = app(SaveAgreementDraft::class)->handle($staff, null, agreementData([
            'version' => $version, 'changes' => ['en' => 'Version '.$version.'.'], 'effectiveAt' => $at,
        ]));

        return app(PublishAgreement::class)->handle($staff, $agreement);
    };

    $agreements = app(Agreements::class);
    expect($agreements->current(AgreementType::Partner))->toBeNull()
        ->and($agreements->upcoming(AgreementType::Partner))->toBeNull();

    $one = $make('1.0', CarbonImmutable::now()->addMinute());
    $two = $make('2.0', CarbonImmutable::now()->addDays(40));
    $three = $make('3.0', CarbonImmutable::now()->addDays(60));
    app(SaveAgreementDraft::class)->handle($staff, null, agreementData(['version' => '4.0', 'changes' => ['en' => 'Draft.'], 'effectiveAt' => CarbonImmutable::now()->addDays(20)]));

    expect($agreements->current(AgreementType::Partner))->toBeNull()
        ->and($agreements->upcoming(AgreementType::Partner)?->id)->toBe($one->id);

    $this->travel(2)->minutes();
    expect($agreements->current(AgreementType::Partner)?->id)->toBe($one->id)
        ->and($agreements->upcoming(AgreementType::Partner)?->id)->toBe($two->id)
        ->and($agreements->current(AgreementType::Partner, CarbonImmutable::now()->addDays(45))?->id)->toBe($two->id)
        ->and($agreements->current(AgreementType::Union))->toBeNull();

    $partner = $this->partner();
    expect($agreements->signedBy($partner, $one))->toBeNull();
    $signed = agreementSigned($one, $partner);
    expect($agreements->signedBy($partner, $one)?->id)->toBe($signed->id)
        ->and($agreements->signedBy($partner, $two))->toBeNull();

    $this->travel(41)->days();
    $this->get(AgreementResource::getUrl('index'))->assertOk()
        ->assertSeeInOrder(['3.0', 'Published', '2.0', 'In force', '1.0', 'Replaced']);
    expect($three->published_at)->not->toBeNull();
});

it('refuses staff without partners.agreements.manage', function () {
    $staff = $this->asStaff(['partners.partners.manage']);
    $draft = app(SaveAgreementDraft::class)->handle(agreementsManager(), null, agreementData());
    $this->actingAs($staff);

    $this->get(AgreementResource::getUrl('index'))->assertForbidden();
    $this->get(AgreementResource::getUrl('create'))->assertForbidden();
    $this->get(AgreementResource::getUrl('view', ['record' => $draft]))->assertForbidden();
    expect(fn () => app(SaveAgreementDraft::class)->handle($staff, null, agreementData(['version' => '9.0'])))->toThrow(AuthorizationException::class)
        ->and(fn () => app(PublishAgreement::class)->handle($staff, $draft))->toThrow(AuthorizationException::class);
    expect($draft->refresh()->published_at)->toBeNull();
});
