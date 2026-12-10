<?php

declare(strict_types=1);

namespace Tests;

use App\Support\Modules\ModuleLoader;
use App\Support\Modules\ModuleRegistry;
use App\Support\Permissions\PlatformPermission;
use App\Support\Phone\PhoneNumber;
use App\Support\Settings\SettingsRegistry;
use App\Support\Settings\SettingsRepository;
use Closure;
use Database\Seeders\RolesSeeder;
use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Modules\Core\Install\InstallState;
use Modules\Identity\Actions\SignInMember;
use Modules\Identity\Enums\RoleContext;
use Modules\Identity\Enums\UserType;
use Modules\Identity\Models\User;
use Modules\Identity\Support\Reauthentication;
use Modules\Members\Enums\MemberStatus;
use Modules\Members\Models\Member;
use Modules\Members\Models\MemberList;
use Modules\Members\Models\MemberListRow;
use Modules\Members\Support\PersonName;
use Modules\Members\Support\StaffNumber;
use Modules\Messaging\Sms\Drivers\FakeSmsDriver;
use Modules\Orgs\Actions\CreateOrganisation;
use Modules\Orgs\Data\OrganisationData;
use Modules\Orgs\Enums\OrganisationStatus;
use Modules\Orgs\Enums\OrganisationType;
use Modules\Orgs\Models\Organisation;
use Modules\Orgs\Models\OrgUser;
use Modules\Partners\Checklist\TaskHandler;
use Modules\Partners\Checklist\TaskHandlers;
use Modules\Partners\Checks\CheckManager;
use Modules\Partners\Checks\FakeCheckDriver;
use Modules\Partners\Database\Factories\PartnerFactory;
use Modules\Partners\Enums\RequirementStatus;
use Modules\Partners\Enums\RequirementType;
use Modules\Partners\Models\Partner;
use Modules\Partners\Models\PartnerBrand;
use Modules\Partners\Models\PartnerRequirement;
use Modules\Partners\Models\PartnerUser;
use Modules\Partners\Models\Requirement;
use Modules\Partners\Models\RequirementSet;
use Modules\Partners\Requirements\ResolvedRequirement;
use Modules\Partners\Support\PartnerRoles;
use Spatie\Permission\Models\Role;
use Tests\Concerns\OfferHelpers;
use Tests\Concerns\OrgScopeAssertions;
use Tests\Concerns\PartnerScopeAssertions;
use Tests\Concerns\ReviewHelpers;

abstract class TestCase extends BaseTestCase
{
    use OfferHelpers;
    use OrgScopeAssertions;
    use PartnerScopeAssertions;
    use ReviewHelpers;

    /** The tree joinedMember() uses when no organisation is given (made once per test). */
    private ?Organisation $joinBranch = null;

    private int $joinPhones = 0;

    protected function setUp(): void
    {
        parent::setUp();

        Model::shouldBeStrict();

        // Tests start from a set-up app; the installer tests call notInstalled().
        $this->app->instance(InstallState::class, InstallState::assumeInstalled());

        // Built assets are not needed to render pages, and a fresh clone has none until the build.
        $this->withoutVite();

        // No test talks to the network: drivers are tested with Http::fake().
        Http::preventStrayRequests();

        // Text messages go to a fake that records them (the default driver is fake too).
        $this->app->instance(FakeSmsDriver::class, $this->app->make(FakeSmsDriver::class));
    }

    /**
     * The fake text message driver every test uses.
     */
    protected function fakeSms(): FakeSmsDriver
    {
        return $this->app->make(FakeSmsDriver::class);
    }

    /**
     * Uses the real install state (core.installed_at), which starts empty.
     */
    protected function notInstalled(): void
    {
        $this->app->instance(InstallState::class, InstallState::fromSettings());
    }

    /**
     * Runs $fn and fails if it runs more than $max queries. The failure lists every query.
     */
    protected function assertQueryCountBelow(int $max, Closure $fn): void
    {
        $queries = [];
        $listening = true;
        DB::listen(function (QueryExecuted $query) use (&$queries, &$listening): void {
            if ($listening) {
                $queries[] = $query->sql;
            }
        });

        try {
            $fn();
        } finally {
            $listening = false;
        }

        $this->assertLessThanOrEqual(
            $max,
            count($queries),
            sprintf("Expected at most %d queries, ran %d:\n%s", $max, count($queries), implode("\n", $queries)),
        );
    }

    /**
     * An active staff user with an authenticator app set up and the given permissions
     * (synced from the manifests first).
     *
     * @param  list<string>  $permissions
     * @param  array<string, mixed>  $attributes
     */
    protected function staff(array $permissions = ['core.admin.access'], array $attributes = []): User
    {
        Artisan::call('permissions:sync');

        $user = User::factory()->withMfa()->create($attributes);
        $user->givePermissionTo($permissions);

        return $user;
    }

    /**
     * An active union account with an authenticator app, in org_user for $org, holding a
     * throwaway organisation role with the given permissions at $org (ADR-028).
     *
     * @param  list<string>  $permissions
     * @param  array<string, mixed>  $attributes
     */
    protected function orgUser(Organisation $org, array $permissions, array $attributes = []): User
    {
        Artisan::call('permissions:sync');

        $role = Role::findOrCreate('Test role '.Str::lower(Str::random(8)), 'web');
        $role->forceFill(['context' => RoleContext::Organisation->value])->save();
        $role->givePermissionTo($permissions);

        $user = User::factory()->union()->withMfa()->create($attributes);
        OrgUser::query()->withoutGlobalScopes()->create(['organisation_id' => $org->id, 'user_id' => $user->id]);
        PlatformPermission::asTeam($user, $org->id, fn () => $user->assignRole($role));

        return $user;
    }

    /**
     * Signs in as a union account holding orgs.portal.access and orgs.dashboard.view (plus $permissions)
     * at $org, and makes the union panel current with $org as the tenant.
     *
     * @param  list<string>  $permissions
     */
    protected function asUnionAdmin(Organisation $org, array $permissions = []): User
    {
        $user = $this->orgUser($org, array_values(array_unique(['orgs.portal.access', 'orgs.dashboard.view', ...$permissions])));
        $this->actingAs($user);
        Filament::setCurrentPanel(Filament::getPanel('union'));
        Filament::setTenant($org);

        return $user;
    }

    /**
     * An active member with a phone number (0803 412 7756 unless $attributes has another phone_e164).
     *
     * @param  array<string, mixed>  $attributes
     */
    protected function member(array $attributes = []): User
    {
        $e164 = $attributes['phone_e164'] ?? '+2348034127756';
        unset($attributes['phone_e164']);

        $user = User::factory()->member()->make(['email' => null, ...$attributes]);
        $user->setPhone(PhoneNumber::fromE164(is_string($e164) ? $e164 : '+2348034127756'));
        $user->save();

        return $user;
    }

    /**
     * Signs in as a member through SignInMember, so the session has a device row
     * and member-app routes let the member in. Makes an active member when none is given.
     */
    protected function asMember(?User $user = null): User
    {
        $user ??= $this->member();

        $request = Request::create('/sign-in/code', 'POST', server: ['REMOTE_ADDR' => '127.0.0.1', 'HTTP_USER_AGENT' => 'Mozilla/5.0 (Linux; Android 13; TECNO KI5k Build/TP1A)']);
        $request->setLaravelSession($this->app['session']->driver());
        $this->app->make(SignInMember::class)->handle($request, $user);

        return $user;
    }

    /**
     * Signs in as staff with the given permissions (and core.admin.access) and makes
     * the admin panel current, for panel page and Livewire tests.
     *
     * @param  list<string>  $permissions
     */
    protected function asStaff(array $permissions = []): User
    {
        $user = $this->staff(array_values(array_unique(['core.admin.access', ...$permissions])));
        $this->actingAs($user);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        return $user;
    }

    /**
     * Marks the password as entered just now, for actions that need re-authentication.
     */
    protected function reauthenticated(): void
    {
        session()->put(Reauthentication::SESSION_KEY, now()->unix());
    }

    /**
     * Reads setting definitions from the fixture modules in tests/Fixtures/modules/{$set} instead of the real modules.
     */
    protected function useSettingsModules(string $set): SettingsRegistry
    {
        $registry = new SettingsRegistry(new ModuleRegistry(
            new ModuleLoader(base_path("tests/Fixtures/modules/{$set}")),
            $this->app->make('db'),
        ));

        $this->app->instance(SettingsRegistry::class, $registry);
        $this->app->forgetInstance(SettingsRepository::class);

        return $registry;
    }

    /**
     * A partner made straight in the database (S4.02): type local_business,
     * category pharmacy, state LA, with a primary brand named after it.
     * $attributes may name `type` and `category` by slug.
     *
     * @param  array<string, mixed>  $attributes
     */
    protected function partner(array $attributes = [], string $status = 'draft'): Partner
    {
        $type = $attributes['type'] ?? 'local_business';
        $category = $attributes['category'] ?? 'pharmacy';
        unset($attributes['type'], $attributes['category']);
        assert(is_string($type) && is_string($category));

        $partner = Partner::factory()->create([
            'type_term_id' => PartnerFactory::term('partner_type', $type)->id,
            'category_term_id' => PartnerFactory::term('partner_category', $category)->id,
            'status' => $status,
            ...$attributes,
        ]);

        PartnerBrand::factory()->primary()->create([
            'partner_id' => $partner->id,
            'name' => $partner->trading_name,
            'slug' => Str::limit(Str::slug($partner->trading_name), 80, ''),
        ]);

        return $partner->refresh();
    }

    /**
     * An active partner account with an authenticator app, holding the partner role
     * $role (a name from PartnerRoles) at $partner through an active partner_user
     * row (S4.03). Seeds the default roles when the role is missing.
     *
     * @param  array<string, mixed>  $attributes
     */
    protected function partnerUser(Partner $partner, string $role = PartnerRoles::OWNER, array $attributes = []): User
    {
        if (! Role::query()->where('name', $role)->where('context', RoleContext::Partner->value)->exists()) {
            $this->seed(RolesSeeder::class);
        }

        $user = User::factory()->withMfa()->create(['type' => UserType::Partner, ...$attributes]);
        (new PartnerUser)->forceFill([
            'partner_id' => $partner->id,
            'user_id' => $user->id,
            'role_id' => PartnerRoles::find($role)->id,
        ])->save();

        return $user;
    }

    /**
     * Signs in as a partner account holding $role at $partner (partnerUser()), and
     * makes the partner panel current with $partner as the tenant (S4.04).
     */
    protected function asPartnerUser(Partner $partner, string $role = PartnerRoles::OWNER): User
    {
        $user = $this->partnerUser($partner, $role);
        $this->actingAs($user);
        Filament::setCurrentPanel(Filament::getPanel('partner'));
        Filament::setTenant($partner);

        return $user;
    }

    /**
     * A requirement set made straight in the database (S4.08), with one requirement
     * per entry of $requirements (Requirement attributes; a blocking text question
     * in the business group unless they say otherwise; sort follows the list when
     * not given). $appliesTo lists may be partial: missing lists are empty (any).
     *
     * @param  list<array<string, mixed>>  $requirements
     * @param  array<string, list<string>>  $appliesTo
     */
    protected function requirementSet(array $requirements, array $appliesTo = [], int $priority = 100): RequirementSet
    {
        $set = RequirementSet::factory()->create([
            'applies_to' => [...['types' => [], 'tiers' => [], 'categories' => [], 'states' => []], ...$appliesTo],
            'priority' => $priority,
        ]);
        foreach ($requirements as $i => $attributes) {
            Requirement::factory()->create(['requirement_set_id' => $set->id, 'sort' => $i, ...$attributes]);
        }

        return $set->refresh();
    }

    /**
     * Marks one checklist task of a partner as passed (S5.12: the blocking "Your first deal" task, like M4 did for
     * brand and locations), for tests that send a partner for review through the default sets.
     */
    protected function markTaskDone(Partner $partner, string $key): void
    {
        PartnerRequirement::query()->withoutGlobalScopes()->where('partner_id', $partner->id)->where('requirement_key', $key)
            ->update(['status' => RequirementStatus::Passed->value]);
    }

    /**
     * Registers a checklist task handler for each of $types (every type when null) whose URL is
     * /tasks/{key}, so tasks get a URL and can block before the real handlers exist (S4.10).
     *
     * @param  list<RequirementType>|null  $types
     */
    protected function handleEveryTask(?array $types = null): void
    {
        $handler = new class implements TaskHandler
        {
            public function url(Partner $partner, ResolvedRequirement $requirement): string
            {
                return '/tasks/'.$requirement->key;
            }

            public function refresh(Partner $partner, PartnerRequirement $row): void {}
        };
        foreach ($types ?? RequirementType::cases() as $type) {
            $this->app->make(TaskHandlers::class)->register($type, $handler);
        }
    }

    /**
     * An active organisation tree, made through CreateOrganisation: federation → union → council → branch,
     * plus a sibling union with its own branch. All in Lagos (LA).
     *
     * @return array{federation: Organisation, union: Organisation, council: Organisation, branch: Organisation, other_union: Organisation, other_branch: Organisation}
     */
    protected function organisationTree(): array
    {
        $make = function (OrganisationType $type, string $name, ?Organisation $parent = null): Organisation {
            $org = $this->app->make(CreateOrganisation::class)
                ->handle('system', new OrganisationData(type: $type, name: $name, parent: $parent, state: 'LA'));
            // Active unions have accepted the union agreement (S2.11); UnionAgreementTest undoes it.
            $org->forceFill(['status' => OrganisationStatus::Active] + ($type === OrganisationType::Union
                ? ['agreement_version' => 'draft-1', 'agreement_accepted_at' => now()]
                : []))->save();

            return $org;
        };

        $federation = $make(OrganisationType::Federation, 'Nigeria Labour Congress');
        $union = $make(OrganisationType::Union, 'Medical and Health Workers Union', $federation);
        $council = $make(OrganisationType::Council, 'Lagos State Council', $union);
        $branch = $make(OrganisationType::Branch, 'LASUTH Branch', $council);
        $otherUnion = $make(OrganisationType::Union, 'Nigeria Union of Teachers', $federation);
        $otherBranch = $make(OrganisationType::Branch, 'Ikeja Branch', $otherUnion);

        return [
            'federation' => $federation,
            'union' => $union,
            'council' => $council,
            'branch' => $branch,
            'other_union' => $otherUnion,
            'other_branch' => $otherBranch,
        ];
    }

    /**
     * A member-type user with a `members` row in $branch (any organisation: a branch, or a
     * union with no branches), with the given status. Without $branch, the LASUTH branch of
     * organisationTree() (made once per test). Each call makes a new user with its own phone.
     *
     * @param  array<string, mixed>  $attributes  members columns
     */
    protected function joinedMember(string $status = 'verified', ?Organisation $branch = null, array $attributes = []): Member
    {
        $branch ??= $this->joinBranch ??= $this->organisationTree()['branch'];
        $status = MemberStatus::from($status);

        $user = $this->member(['phone_e164' => sprintf('+23480355%05d', ++$this->joinPhones), 'name' => fake()->name()]);
        $confirmed = in_array($status, [MemberStatus::Verified, MemberStatus::Retired, MemberStatus::Lapsed], true);

        return Member::factory()->create([
            'user_id' => $user->id,
            'organisation_id' => $branch->id,
            'union_id' => $branch->union()?->id,
            'status' => $status,
            'verified_at' => $confirmed ? now() : null,
            'verified_method' => $confirmed ? 'list_match' : null,
            ...$attributes,
        ]);
    }

    /**
     * joinedMember(), then signed in as that member through asMember().
     */
    protected function asJoinedMember(string $status = 'verified', ?Organisation $branch = null): Member
    {
        $member = $this->joinedMember($status, $branch);
        $this->asMember($member->user()->firstOrFail());

        return $member;
    }

    /**
     * A processed member list for $org with rows made directly (no file): each row is
     * [staff number, surname, first name?, branch?, retired?]. Active lists get effective_at now.
     *
     * @param  list<array{0: string, 1: string, 2?: ?string, 3?: ?string, 4?: bool}>  $rows
     */
    protected function memberList(Organisation $org, array $rows, string $status = 'active'): MemberList
    {
        $union = $org->union() ?? $org;
        $list = MemberList::factory()->create([
            'organisation_id' => $org->id,
            'status' => $status,
            'row_count' => count($rows),
            'valid_count' => count($rows),
            'processed_at' => now(),
            'effective_at' => $status === 'active' ? now() : null,
        ]);

        foreach (array_values($rows) as $i => $row) {
            $firstName = isset($row[2]) ? PersonName::normalise($row[2]) : '';
            $branch = isset($row[3]) ? PersonName::normalise($row[3]) : '';
            MemberListRow::factory()->create([
                'member_list_id' => $list->id,
                'organisation_id' => $org->id,
                'row_number' => $i + 2,
                'staff_no_hash' => StaffNumber::hash($row[0], $union),
                'surname_norm' => PersonName::normalise($row[1]),
                'first_name_norm' => $firstName === '' ? null : $firstName,
                'branch_ref' => $branch === '' ? null : $branch,
                'retired' => $row[4] ?? false,
                'raw' => ['staff_no' => $row[0], 'surname' => $row[1]],
            ]);
        }

        return $list;
    }

    /**
     * A real image made with gd (black, the given size) as an upload: jpeg, png, webp or gif.
     */
    /**
     * A fresh fake identity-check driver (S4.14), bound so the check manager returns it; tests set
     * answers with respond() and read calls(). The default driver setting is already `fake`.
     */
    protected function fakeChecks(): FakeCheckDriver
    {
        $fake = new FakeCheckDriver;
        $this->app->instance(FakeCheckDriver::class, $fake);
        $this->app->make(CheckManager::class)->forgetDrivers();

        return $fake;
    }

    /**
     * A partner document upload (S4.12): a minimal valid PDF padded with comment lines to
     * about $kb kilobytes, or a 1200 × 1600 photo made with gd (`jpeg`, `png` or `webp`).
     * The client name is a fixed made-up one that tests check is never stored.
     */
    protected function documentUpload(string $type = 'pdf', int $kb = 200): UploadedFile
    {
        if ($type !== 'pdf') {
            return UploadedFile::fake()->image('Ngozi licence scan.'.($type === 'jpeg' ? 'jpg' : $type), 1200, 1600);
        }

        $pdf = "%PDF-1.4\n1 0 obj\n<< /Type /Catalog /Pages 2 0 R >>\nendobj\n2 0 obj\n<< /Type /Pages /Kids [] /Count 0 >>\nendobj\n";
        while (strlen($pdf) < $kb * 1024 - 64) {
            $pdf .= '% '.str_repeat('0', 60)."\n";
        }
        $pdf .= "trailer\n<< /Root 1 0 R >>\n%%EOF\n";

        return UploadedFile::fake()->createWithContent('Ngozi licence scan.pdf', $pdf);
    }

    protected function payslipUpload(string $type = 'jpeg', int $width = 1200, int $height = 1600): UploadedFile
    {
        $extension = $type === 'jpeg' ? 'jpg' : $type;

        return UploadedFile::fake()->image('payslip.'.$extension, $width, $height);
    }
}
