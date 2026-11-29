<?php

declare(strict_types=1);

use App\Support\Security\Honeypot;
use Illuminate\Support\Facades\Notification;
use Modules\Orgs\Models\OrganisationApplication;
use Modules\Orgs\Notifications\UnionApplicationAcknowledged;
use Modules\Orgs\Notifications\UnionApplicationReceived;

beforeEach(function () {
    Notification::fake();
});

/**
 * A complete application with the honeypot fields of a person who took 10 seconds.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function unionApplication(array $overrides = []): array
{
    $honeypot = app(Honeypot::class)->fields(now()->subSeconds(10));

    return [
        ...$honeypot,
        'name' => 'Amalgamated Transport Workers Union',
        'short_name' => 'ATWU',
        'state' => 'LA',
        'members_estimate' => '12000',
        'contact_name' => 'Bola Adeyemi',
        'contact_title' => 'General secretary',
        'contact_email' => 'Bola@Example.com',
        'contact_phone' => '0803 412 7756',
        'message' => 'We have branches in every state.',
        'can_act' => '1',
        ...$overrides,
    ];
}

it('renders the form with its help key and no brand name typed', function () {
    $this->get('/unions/apply')->assertOk()
        ->assertSee('data-help="orgs.apply.form"', false)
        ->assertSee('Bring '.brand('name').' to your union')
        ->assertSee('within 5 working days')
        ->assertSee('name="website"', false)
        ->assertSee('name="started"', false)
        ->assertSee('<select', false)
        ->assertSee('Send application');

    expect(file_get_contents(base_path('modules/Orgs/resources/views/apply/form.blade.php')))
        ->not->toContain((string) brand('name'));
});

it('stores a valid application and emails reviewers and the contact', function () {
    $reviewer = $this->staff(['core.admin.access', 'orgs.applications.review']);
    $other = $this->staff(['core.admin.access']);

    $this->post('/unions/apply', unionApplication())->assertRedirect('/unions/apply/sent');
    $this->get('/unions/apply/sent')->assertOk()
        ->assertSee("Thanks. We've got your application. We'll reply by email within 5 working days.");

    $application = OrganisationApplication::query()->sole();
    expect($application->details['name'])->toBe('Amalgamated Transport Workers Union')
        ->and($application->details['members_estimate'])->toBe(12000)
        ->and($application->contact_email)->toBe('bola@example.com')
        ->and($application->contact_phone_e164)->toBe('+2348034127756')
        ->and($application->status->value)->toBe('submitted');

    Notification::assertSentTo($reviewer, UnionApplicationReceived::class);
    Notification::assertNotSentTo($other, UnionApplicationReceived::class);
    Notification::assertSentOnDemand(UnionApplicationAcknowledged::class,
        fn ($notification, array $channels, object $notifiable): bool => $notifiable->routes['mail'] === 'bola@example.com');
});

it('shows the error summary for missing fields', function () {
    $this->followingRedirects()
        ->from('/unions/apply')
        ->post('/unions/apply', unionApplication(['name' => '', 'contact_email' => '', 'can_act' => null]))
        ->assertOk()
        ->assertSee('data-error-summary', false)
        ->assertSee('href="#name"', false)
        ->assertSee('href="#contact_email"', false)
        ->assertSee('href="#can_act"', false);

    expect(OrganisationApplication::query()->count())->toBe(0);
});

it('shows the sent page and stores nothing when the honeypot is filled or the form was sent too fast', function (array $overrides) {
    $this->post('/unions/apply', unionApplication($overrides))->assertRedirect('/unions/apply/sent');

    expect(OrganisationApplication::query()->count())->toBe(0);
    Notification::assertNothingSent();
})->with([
    'honeypot filled' => [['website' => 'https://spam.example']],
    'sent too fast' => fn () => app(Honeypot::class)->fields(now()),
    'start time tampered' => [['started' => 'not-encrypted']],
]);

it('answers the sixth post in an hour with 429', function () {
    foreach (range(1, 5) as $i) {
        $this->post('/unions/apply', unionApplication(['website' => 'x']))->assertRedirect('/unions/apply/sent');
    }

    $this->post('/unions/apply', unionApplication())->assertStatus(429)
        ->assertSee('You\'ve tried too many times', false);
});
