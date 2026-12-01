<?php

declare(strict_types=1);

namespace Modules\Identity\Models;

use App\Support\Phone\PhoneNumber;
use Database\Factories\UserFactory;
use Filament\Auth\MultiFactor\App\Concerns\InteractsWithAppAuthentication;
use Filament\Auth\MultiFactor\App\Concerns\InteractsWithAppAuthenticationRecovery;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthentication;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthenticationRecovery;
use Filament\Facades\Filament;
use Filament\Models\Contracts\FilamentUser;
use Filament\Models\Contracts\HasName;
use Filament\Models\Contracts\HasTenants;
use Filament\Panel;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Modules\Identity\Enums\UserStatus;
use Modules\Identity\Enums\UserType;
use Modules\Identity\Support\PanelTenants;
use Modules\Orgs\Models\Organisation;
use Modules\Orgs\Support\OrgAccess;
use Spatie\Permission\Traits\HasRoles;

/**
 * Everyone who signs in (docs/DATA-MODEL.md, Identity). `ulid` is the only key shown outside the app.
 *
 * @property int $id
 * @property string $ulid
 * @property UserType $type
 * @property string|null $name
 * @property string|null $email
 * @property Carbon|null $email_verified_at
 * @property string|null $password
 * @property string|null $phone_e164
 * @property string|null $phone_hash
 * @property string $locale
 * @property string|null $theme auto, light or dark; null = not chosen (theme.default_mode)
 * @property UserStatus $status
 * @property Carbon|null $last_seen_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'email', 'locale'])]
#[Hidden(['password', 'remember_token', 'app_pin_hash', 'app_authentication_secret', 'app_authentication_recovery_codes'])]
#[UseFactory(UserFactory::class)]
final class User extends Authenticatable implements FilamentUser, HasAppAuthentication, HasAppAuthenticationRecovery, HasName, HasTenants, MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory;

    use HasRoles;
    use HasUlids;
    use InteractsWithAppAuthentication;
    use InteractsWithAppAuthenticationRecovery;
    use Notifiable;
    use SoftDeletes;

    /** spatie/laravel-permission checks the web guard. */
    protected string $guard_name = 'web';

    /**
     * @return list<string>
     */
    public function uniqueIds(): array
    {
        return ['ulid'];
    }

    public function getRouteKeyName(): string
    {
        return 'ulid';
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return match ($panel->getId()) {
            'admin' => $this->isActiveStaff() && $this->can('core.admin.access'),
            'union' => $this->type === UserType::Union && $this->status === UserStatus::Active,
            'partner' => $this->type === UserType::Partner && $this->status === UserStatus::Active,
            default => false,
        };
    }

    /**
     * Union portal organisations: those the person belongs to and can use (OrgAccess).
     * Any other panel asks the TenantDirectory its module registered (PanelTenants).
     *
     * @return Collection<int, covariant Model>
     */
    public function getTenants(Panel $panel): Collection
    {
        if ($panel->getId() === 'union') {
            return $this->type === UserType::Union ? OrgAccess::organisationsFor($this) : new Collection;
        }

        return PanelTenants::for($panel->getId())?->tenantsFor($this) ?? new Collection;
    }

    /**
     * Checked on every portal request. Union portal: membership, usable and
     * orgs.portal.access there. Other panels: their TenantDirectory.
     */
    public function canAccessTenant(Model $tenant): bool
    {
        if ($tenant instanceof Organisation) {
            return OrgAccess::canEnter($this, $tenant);
        }

        $panelId = Filament::getCurrentPanel()?->getId();

        return $panelId !== null && $panelId !== 'union'
            && (PanelTenants::for($panelId)?->canEnter($this, $tenant) ?? false);
    }

    public function isActiveStaff(): bool
    {
        return $this->type === UserType::Staff && $this->status === UserStatus::Active;
    }

    public function getFilamentName(): string
    {
        return (string) $this->name;
    }

    /**
     * No broadcast channel: there is no websocket server, and the panel's broadcast
     * listener is an @script block that the CSP-safe build cannot run (ADR-014).
     */
    public function receivesBroadcastNotificationsOn(mixed $notification = null): null
    {
        return null;
    }

    /**
     * The member's phone number, or null when none is set.
     */
    public function phone(): ?PhoneNumber
    {
        return $this->phone_e164 === null ? null : PhoneNumber::fromE164($this->phone_e164);
    }

    /**
     * Sets phone_e164 and phone_hash together. Neither is mass assignable.
     */
    public function setPhone(PhoneNumber $phone): void
    {
        $this->phone_e164 = $phone->e164();
        $this->phone_hash = $phone->hash();
    }

    /**
     * Finds by phone_hash, never by the number itself.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function wherePhone(Builder $query, PhoneNumber $phone): void
    {
        $query->where('phone_hash', $phone->hash());
    }

    /**
     * The E.164 number for the sms notification channel.
     */
    public function routeNotificationForSms(): ?string
    {
        return $this->phone_e164;
    }

    public function getAppAuthenticationHolderName(): string
    {
        return (string) $this->email;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => UserType::class,
            'status' => UserStatus::class,
            'email_verified_at' => 'datetime',
            'last_seen_at' => 'datetime',
            'password' => 'hashed',
            'app_authentication_secret' => 'encrypted',
            'app_authentication_recovery_codes' => 'encrypted:array',
        ];
    }
}
