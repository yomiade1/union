<?php

declare(strict_types=1);

namespace Modules\Partners\Actions;

use App\Support\Security\Hasher;
use App\Support\Security\Mask;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;
use Modules\Identity\Enums\RoleContext;
use Modules\Identity\Enums\UserStatus;
use Modules\Identity\Enums\UserType;
use Modules\Identity\Models\User;
use Modules\Identity\Support\Roles;
use Modules\Partners\Enums\AccessRequestStatus;
use Modules\Partners\Enums\PartnerUserStatus;
use Modules\Partners\Models\Partner;
use Modules\Partners\Models\PartnerAccessRequest;
use Modules\Partners\Notifications\PartnerAccessRequested;
use Modules\Partners\Panels\Partner\Pages\TeamRequests;
use Modules\Partners\Scopes\PartnerScope;

/**
 * "Join your team's account" (S4.07): asks a partner's owners (people holding
 * partners.team.manage there) to add someone. No account is made. A pending
 * request for the same email is returned as it is; one that has expired is
 * opened again from today and the owners are told again. Owners get the
 * person's name and masked email, and a link to Team requests.
 */
final readonly class RequestPartnerAccess
{
    public function __construct(private ConnectionInterface $db) {}

    public function handle(Partner $partner, string $name, string $email): PartnerAccessRequest
    {
        $email = mb_strtolower(trim($email));
        $hash = Hasher::hash($email, PartnerAccessRequest::EMAIL_PURPOSE);

        [$request, $tell] = $this->db->transaction(function () use ($partner, $name, $email, $hash): array {
            $existing = PartnerAccessRequest::query()->withoutGlobalScope(PartnerScope::class)
                ->where('partner_id', $partner->id)
                ->where('email_hash', $hash)
                ->where('status', AccessRequestStatus::Pending->value)
                ->lockForUpdate()
                ->first();

            if ($existing !== null && ! $existing->isExpired()) {
                return [$existing, false];
            }

            $request = $existing ?? (new PartnerAccessRequest)->forceFill([
                'partner_id' => $partner->id,
                'email_hash' => $hash,
                'status' => AccessRequestStatus::Pending,
            ]);
            $request->forceFill(['name' => trim($name), 'email' => $email, 'created_at' => Carbon::now()])->save();

            return [$request, true];
        });

        if ($tell) {
            Notification::send($this->owners($partner), new PartnerAccessRequested(
                $partner->ulid,
                $partner->trading_name,
                $request->name,
                Mask::email($email),
                TeamRequests::getUrl(panel: 'partner', tenant: $partner),
            ));
        }

        return $request;
    }

    /**
     * Active partner accounts holding partners.team.manage at the partner.
     *
     * @return Collection<int, User>
     */
    private function owners(Partner $partner): Collection
    {
        return User::query()
            ->where('type', UserType::Partner)
            ->where('status', UserStatus::Active)
            ->whereIn('id', fn ($query) => $query->select('partner_user.user_id')->from('partner_user')
                ->join('roles', 'roles.id', '=', 'partner_user.role_id')
                ->join('role_has_permissions', 'role_has_permissions.role_id', '=', 'roles.id')
                ->join('permissions', 'permissions.id', '=', 'role_has_permissions.permission_id')
                ->where('partner_user.partner_id', $partner->id)
                ->where('partner_user.status', PartnerUserStatus::Active->value)
                ->where('roles.context', RoleContext::Partner->value)
                ->where('permissions.guard_name', Roles::GUARD)
                ->where('permissions.name', AddPartnerUser::TEAM_MANAGE))
            ->get()
            ->toBase();
    }
}
