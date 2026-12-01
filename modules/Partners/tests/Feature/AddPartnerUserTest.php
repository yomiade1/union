<?php

declare(strict_types=1);

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Modules\Core\Audit\AuditEntry;
use Modules\Identity\Enums\UserType;
use Modules\Identity\Models\User;
use Modules\Partners\Actions\AddPartnerUser;
use Modules\Partners\Enums\PartnerUserStatus;
use Modules\Partners\Models\PartnerUser;
use Modules\Partners\Support\PartnerAccess;
use Modules\Partners\Support\PartnerRoles;

function partnerAccount(array $attributes = []): User
{
    return User::factory()->withMfa()->create(['type' => UserType::Partner, ...$attributes]);
}

beforeEach(function () {
    $this->seed(Database\Seeders\RolesSeeder::class);
});

it('adds a person with a partner role', function () {
    $partner = $this->partner();
    $person = partnerAccount();

    $row = app(AddPartnerUser::class)->handle('system', $partner, $person, PartnerRoles::find(PartnerRoles::MANAGER));

    expect($row->partner_id)->toBe($partner->id)
        ->and($row->status)->toBe(PartnerUserStatus::Active)
        ->and($row->all_locations)->toBeTrue()
        ->and(PartnerAccess::allows($person, 'partners.locations.manage', $partner))->toBeTrue()
        ->and(PartnerAccess::allows($person, 'partners.team.manage', $partner))->toBeFalse();
    $this->assertDatabaseMissing('model_has_roles', ['model_id' => $person->id]);
});

it('refuses an organisation or platform role', function () {
    $partner = $this->partner();
    $person = partnerAccount();

    foreach (['Union admin', 'Admin'] as $name) {
        expect(fn () => app(AddPartnerUser::class)->handle('system', $partner, $person, Spatie\Permission\Models\Role::findByName($name, 'web')))
            ->toThrow(InvalidArgumentException::class);
    }
    expect(PartnerUser::query()->count())->toBe(0);
});

it('refuses a member or union account with the email message', function () {
    $partner = $this->partner();
    $role = PartnerRoles::find(PartnerRoles::OWNER);

    foreach ([$this->member(), User::factory()->union()->create(), $this->staff()] as $person) {
        try {
            app(AddPartnerUser::class)->handle('system', $partner, $person, $role);
            $this->fail('expected a validation error');
        } catch (ValidationException $e) {
            expect($e->errors())->toBe(['email' => ['This email is already used by another kind of account.']]);
        }
    }
    expect(PartnerUser::query()->count())->toBe(0);
});

it('refuses an actor without the right', function () {
    $partner = $this->partner();
    $role = PartnerRoles::find(PartnerRoles::CASHIER);
    $manager = $this->partnerUser($partner, PartnerRoles::MANAGER);
    $elsewhere = $this->partnerUser($this->partner(['trading_name' => 'Mama Put Kitchen']));
    $staff = $this->staff(['partners.partners.view']);

    foreach ([$manager, $elsewhere, $staff, 'cron'] as $actor) {
        expect(fn () => app(AddPartnerUser::class)->handle($actor, $partner, partnerAccount(), $role))
            ->toThrow(AuthorizationException::class);
    }

    $owner = $this->partnerUser($partner);
    $boss = $this->staff(['partners.partners.manage']);
    app(AddPartnerUser::class)->handle($owner, $partner, $one = partnerAccount(), $role);
    app(AddPartnerUser::class)->handle($boss, $partner, $two = partnerAccount(), $role);
    expect(PartnerAccess::canEnter($one, $partner))->toBeTrue()
        ->and(PartnerAccess::canEnter($two, $partner))->toBeTrue()
        ->and(PartnerUser::query()->where('user_id', $one->id)->value('invited_by_user_id'))->toBe($owner->id);
});

it('reactivates a removed person with the new role', function () {
    $partner = $this->partner();
    $person = $this->partnerUser($partner, PartnerRoles::CASHIER);
    PartnerUser::query()->where('user_id', $person->id)->update(['status' => PartnerUserStatus::Removed->value]);
    PartnerAccess::forget($person);

    app(AddPartnerUser::class)->handle('system', $partner, $person, PartnerRoles::find(PartnerRoles::FINANCE));

    $rows = PartnerUser::query()->where('user_id', $person->id)->get();
    expect($rows)->toHaveCount(1)
        ->and($rows[0]->status)->toBe(PartnerUserStatus::Active)
        ->and(PartnerAccess::roleOf($person, $partner)?->name)->toBe(PartnerRoles::FINANCE)
        ->and(PartnerAccess::allows($person, 'partners.bank.manage', $partner))->toBeTrue();
});

it('audits the addition without the email', function () {
    $partner = $this->partner();
    $person = partnerAccount(['email' => 'ada.pharmacy@example.com']);

    app(AddPartnerUser::class)->handle('system', $partner, $person, PartnerRoles::find(PartnerRoles::OWNER));

    $entry = AuditEntry::query()->where('action', 'partners.partner_user.added')->sole();
    expect($entry->meta)->toEqual(['role' => 'Partner owner', 'user' => $person->ulid])
        ->and(json_encode([$entry->before, $entry->after, $entry->meta]))->not->toContain('ada.pharmacy');
});
