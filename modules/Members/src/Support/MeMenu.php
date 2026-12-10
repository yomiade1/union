<?php

declare(strict_types=1);

namespace Modules\Members\Support;

use Illuminate\Support\Facades\App;
use Modules\Identity\Models\Device;
use Modules\Identity\Models\User;
use Modules\Members\Actions\AddFamilyMember;
use Modules\Members\Actions\AttachReferral;
use Modules\Members\Contracts\DealsSurface;
use Modules\Members\Enums\MemberStanding;
use Modules\Members\Models\Dependant;

/**
 * The rows of the Me screen (prototype meBody), in the prototype's order. Each
 * slice adds its own rows: account `card` (S3.17), `family` (S3.18), `invite`
 * (S3.19); settings `messages` and `data` (S3.20) around `security` and `language`.
 */
final class MeMenu
{
    /**
     * @return array{account: list<MenuRow>, settings: list<MenuRow>}
     */
    public static function for(User $user): array
    {
        $account = [];
        $member = MemberAccess::member($user);
        if (MemberAccess::standing($user) === MemberStanding::Verified && $member !== null) {
            $account[] = new MenuRow('card', 'idcard', (string) __('members.me.card'), $member->member_no, route('members.card'));
            // Family members (S3.18): only while the union allows them.
            $max = AddFamilyMember::max($member);
            if ($max > 0) {
                $count = Dependant::query()->where('member_id', $member->id)->live()->count();
                $account[] = new MenuRow('family', 'users', (string) __('members.family.title'),
                    (string) __('members.family.meta', ['count' => $count, 'max' => $max]), route('members.family'));
            }
            // Referrals (S3.19, MEM-07): only while they are on.
            if (AttachReferral::enabled()) {
                $account[] = new MenuRow('invite', 'gift', (string) __('members.invite.screen'),
                    (string) __('members.invite.meta', ['amount' => money(AttachReferral::reward())->format()]), route('members.invite'));
            }
        }

        // Saved deals and the rest (DealsSurface, S5.10).
        array_push($account, ...app(DealsSurface::class)->meRows($user));

        $devices = Device::query()->where('user_id', $user->id)->whereNull('signed_out_at')->count();

        $settings = [
            // Privacy (S3.20): message choices first, Your data after security.
            new MenuRow('messages', 'bell', (string) __('members.me.messages'), (string) __('members.me.messages_meta'), route('members.consents')),
            new MenuRow('security', 'lock', (string) __('identity.devices.title'),
                trans_choice('identity.devices.count', $devices, ['count' => $devices]), route('identity.security')),
            new MenuRow('data', 'eye', (string) __('members.me.data'), (string) __('members.me.data_meta'), route('members.privacy')),
            new MenuRow('language', 'globe', (string) __('members.me.language'),
                (string) __('core.locales.'.App::getLocale()), route('members.welcome')),
        ];

        return ['account' => $account, 'settings' => $settings];
    }
}
