<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Notification;
use Modules\Identity\Enums\UserStatus;
use Modules\Members\Notifications\UnionSuggested;

it('sends UnionSuggested to reviewers with the name and state only', function () {
    Notification::fake();
    $reviewer = $this->staff(['core.admin.access', 'orgs.applications.review']);
    $other = $this->staff(['core.admin.access']);
    $inactive = $this->staff(['core.admin.access', 'orgs.applications.review'], ['status' => UserStatus::Suspended]);
    $member = $this->asMember($this->member(['name' => 'Amina Okafor']));

    $this->from('/app/join/union')->post('/app/join/union/missing', ['missing_name' => 'Lagos Bakers Union', 'missing_state' => 'LA'])
        ->assertRedirect(route('members.join.union'))
        ->assertSessionHas('toast', 'Thanks. We\'ll get in touch with them.');

    Notification::assertSentTo($reviewer, UnionSuggested::class, function (UnionSuggested $notification) use ($reviewer, $member): bool {
        $data = json_encode([$notification->toArray($reviewer), $notification->toMail($reviewer)->render()->toHtml()]);

        return $notification->union === 'Lagos Bakers Union'
            && $notification->state === 'LA'
            && str_contains((string) $data, 'Lagos Bakers Union')
            && str_contains((string) $data, 'Lagos')
            && ! str_contains((string) $data, 'Amina')
            && ! str_contains((string) $data, (string) $member->phone_e164)
            && ! str_contains((string) $data, '0803');
    });
    Notification::assertNotSentTo($other, UnionSuggested::class);
    Notification::assertNotSentTo($inactive, UnionSuggested::class);
    Notification::assertNotSentTo($member, UnionSuggested::class);
});

it('accepts a suggestion with no state', function () {
    Notification::fake();
    $reviewer = $this->staff(['core.admin.access', 'orgs.applications.review']);
    $this->asMember();

    $this->post('/app/join/union/missing', ['missing_name' => 'Lagos Bakers Union'])->assertSessionHasNoErrors();

    Notification::assertSentTo($reviewer, UnionSuggested::class, fn (UnionSuggested $n): bool => $n->state === null);
});

it('validates the union name and state', function (array $input, string $field, string $message) {
    Notification::fake();
    $this->asMember();

    $this->from('/app/join/union')->post('/app/join/union/missing', $input)
        ->assertRedirect(route('members.join.union'))
        ->assertSessionHasErrors([$field => $message]);

    Notification::assertNothingSent();
})->with([
    'missing' => [[], 'missing_name', 'Enter the name of your union'],
    'too short' => [['missing_name' => 'A'], 'missing_name', 'Enter the name of your union'],
    'too long' => [['missing_name' => str_repeat('a', 151)], 'missing_name', 'Union name must be 150 characters or fewer'],
    'unknown state' => [['missing_name' => 'Lagos Bakers Union', 'missing_state' => 'XX'], 'missing_state', 'Choose a state from the list'],
]);

it('answers the sixth post in an hour with 429', function () {
    Notification::fake();
    $this->asMember();

    foreach (range(1, 5) as $i) {
        $this->post('/app/join/union/missing', ['missing_name' => 'Lagos Bakers Union'])->assertRedirect();
    }

    $this->post('/app/join/union/missing', ['missing_name' => 'Lagos Bakers Union'])->assertStatus(429);
});
