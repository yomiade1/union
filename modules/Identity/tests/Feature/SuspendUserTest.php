<?php

declare(strict_types=1);

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Modules\Core\Audit\AuditEntry;
use Modules\Identity\Actions\SuspendUser;
use Modules\Identity\Enums\UserStatus;

it('suspends a user, deletes their sessions and audits it', function () {
    $actor = $this->staff(['identity.staff.manage']);
    $user = $this->staff(['core.admin.access']);
    DB::table('sessions')->insert(['id' => 'abc', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);

    app(SuspendUser::class)->handle($actor, $user);

    expect($user->refresh()->status)->toBe(UserStatus::Suspended)
        ->and(DB::table('sessions')->where('user_id', $user->id)->count())->toBe(0)
        ->and(AuditEntry::query()->where('action', 'identity.user.suspended')->count())->toBe(1);

    $this->actingAs($user)->get('/admin')->assertForbidden();
});

it('needs identity.staff.manage and cannot suspend yourself', function () {
    $actor = $this->staff(['identity.staff.manage']);

    app(SuspendUser::class)->handle($actor, $actor);
})->throws(AuthorizationException::class);
