<?php

declare(strict_types=1);

use Illuminate\Auth\Events\Login;
use Modules\Members\Events\AccountDeleted;
use Modules\Members\Events\MemberLapsed;
use Modules\Members\Events\MemberRejected;
use Modules\Members\Events\MemberVerified;
use Modules\Members\Jobs\AnonymiseDeletedAccounts;
use Modules\Members\Jobs\LapseOverdueRechecks;
use Modules\Members\Jobs\RecheckDueMembers;
use Modules\Members\Jobs\RemindListReupload;
use Modules\Members\Jobs\WarnAndRemoveInactiveAccounts;
use Modules\Members\Listeners\ClaimFamilyInviteOnSignIn;
use Modules\Members\Listeners\ConfirmReferral;
use Modules\Members\Listeners\EndFamilyAccess;
use Modules\Members\Listeners\VoidReferrals;
use Modules\Members\MembersServiceProvider;
use Modules\Members\Panels\Admin\Resources\DataRequestResource;
use Modules\Members\Panels\Union\Resources\ApprovalResource;
use Modules\Members\Panels\Union\Resources\MemberListResource;
use Modules\Members\Panels\Union\Resources\MemberResource;
use Modules\Members\Panels\Union\Widgets\MembershipStats;
use Modules\Members\Settings\Schema;

return [
    'name' => 'Members',
    'label' => 'members.module.label',
    'version' => '0.1.0',
    'requires' => ['Core', 'Identity', 'Messaging', 'Orgs'],
    // The member app shell: welcome, the five tabs (M3 fills them).
    'can_disable' => false,
    'providers' => [MembersServiceProvider::class],
    'routes' => ['web' => 'routes/web.php', 'union' => 'routes/union.php'],
    'panels' => [
        'admin' => [DataRequestResource::class],
        'union' => [MemberResource::class, MemberListResource::class, ApprovalResource::class],
    ],
    'widgets' => ['union' => [MembershipStats::class]],
    'settings' => Schema::class,
    'permissions' => [
        'members.settings.manage',
        'members.data_requests.manage',
        'members.members.view',
        'members.approvals.manage',
        'members.lists.manage',
    ],
    // Permissions an organisation role (Union admin, Branch admin) may hold (ADR-028).
    'org_permissions' => [
        'members.members.view',
        'members.approvals.manage',
        'members.lists.manage',
        'members.settings.manage',
    ],
    'notifications' => [
        'members.union_suggested', 'members.list.processed', 'members.list.reupload_due',
        'members.verified', 'members.rejected', 'members.recheck_due', 'members.lapsed',
        'members.family.invited', 'members.family.removed', 'members.data_export.ready', 'members.data_request.answered',
        'members.inactive_warning',
    ],
    // Family members (S3.18): claimed at sign-in, ended when the member stops being confirmed. Referrals (S3.19):
    // confirmed with the member, voided when the referrer lapses. Account deletion (S3.21) ends both.
    'events' => [
        Login::class => [ClaimFamilyInviteOnSignIn::class],
        MemberVerified::class => [ConfirmReferral::class],
        MemberRejected::class => [EndFamilyAccess::class],
        MemberLapsed::class => [EndFamilyAccess::class, VoidReferrals::class],
        AccountDeleted::class => [EndFamilyAccess::class, VoidReferrals::class],
    ],
    'schedule' => [
        ['job' => RemindListReupload::class, 'cron' => '40 7 * * *', 'timezone' => 'Africa/Lagos'],
        // Re-checks (S3.16): yearly checks first, then the card stops where the grace days have passed.
        ['job' => RecheckDueMembers::class, 'cron' => '20 3 * * *', 'timezone' => 'Africa/Lagos'],
        ['job' => LapseOverdueRechecks::class, 'cron' => '50 3 * * *', 'timezone' => 'Africa/Lagos'],
        // Privacy (S3.21, ADR-036): deleted accounts anonymised, then inactive accounts warned or removed.
        ['job' => AnonymiseDeletedAccounts::class, 'cron' => '10 4 * * *', 'timezone' => 'Africa/Lagos'],
        ['job' => WarnAndRemoveInactiveAccounts::class, 'cron' => '40 4 * * *', 'timezone' => 'Africa/Lagos'],
    ],
    'help_keys' => [
        'members.welcome', 'members.home', 'members.deals', 'members.card', 'members.wallet', 'members.me',
        'members.join.union', 'members.join.prove', 'members.join.payslip', 'members.join.consent',
        'members.join.pending', 'members.join.rejected', 'members.join.done', 'members.contact', 'members.family', 'members.invite',
        'members.me.messages', 'members.privacy', 'members.privacy.who', 'members.privacy.correct', 'members.privacy.delete', 'members.confirm',
        'members.admin.data_requests',
        'members.union.members', 'members.union.lists', 'members.union.lists.upload', 'members.union.lists.map',
        'members.union.lists.report', 'members.union.approvals', 'members.union.approvals.review',
    ],
];
