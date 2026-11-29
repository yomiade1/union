<?php

declare(strict_types=1);

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Modules\Core\Audit\Audit;
use Modules\Core\Audit\AuditEntry;
use Modules\Identity\Models\User;

it('records the action with the actor label', function () {
    $entry = app(Audit::class)->by('installer')->record('core.setting.updated', after: ['value' => 'x']);

    expect($entry)->toBeInstanceOf(AuditEntry::class)
        ->and($entry->action)->toBe('core.setting.updated')
        ->and($entry->actor_label)->toBe('installer')
        ->and($entry->actor_id)->toBeNull()
        ->and($entry->ulid)->toHaveLength(26)
        ->and($entry->after)->toBe(['value' => 'x']);
});

it('records the signed-in user as the actor', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    $entry = app(Audit::class)->record('core.setting.updated');

    expect($entry->actor_id)->toBe($user->id)
        ->and($entry->actor_label)->toBe('user');
});

it('records the subject of the change', function () {
    $user = User::factory()->create();

    $entry = app(Audit::class)->record('core.user.updated', $user, ['name' => 'A'], ['name' => 'B']);

    expect($entry->subject_type)->toBe($user->getMorphClass())
        ->and($entry->subject_id)->toBe((string) $user->id);
});

it('masks password in after', function () {
    $entry = app(Audit::class)->record('core.user.updated', after: [
        'password' => 'hunter2',
        'nested' => ['api_key' => 'k-123'],
        'colour' => 'blue',
        'note' => 'private',
    ], meta: ['sensitive' => ['note']]);

    // jsonb keeps its own key order, so compare without order.
    expect($entry->after)->toEqual([
        'password' => '••••',
        'nested' => ['api_key' => '••••'],
        'colour' => 'blue',
        'note' => '••••',
    ])->and($entry->meta)->not->toHaveKey('sensitive');
});

it('stores only changed keys when before and after are given', function () {
    $entry = app(Audit::class)->record(
        'core.setting.updated',
        before: ['name' => 'Old', 'code' => 'ABC', 'limit' => 5],
        after: ['name' => 'New', 'code' => 'ABC', 'limit' => 5, 'extra' => true],
    );

    expect($entry->before)->toBe(['name' => 'Old'])
        ->and($entry->after)->toBe(['name' => 'New', 'extra' => true]);
});

it('links the hash chain', function () {
    $audit = app(Audit::class);
    $first = $audit->record('core.setting.updated', after: ['n' => 1]);
    $second = $audit->record('core.setting.updated', after: ['n' => 2]);
    $third = $audit->record('core.setting.updated', after: ['n' => 3]);

    expect($first->prev_hash)->toBe(str_repeat('0', 64))
        ->and($second->prev_hash)->toBe($first->hash)
        ->and($third->prev_hash)->toBe($second->hash)
        ->and($third->hash)->toMatch('/^[0-9a-f]{64}$/');
});

it('passes audit:verify', function () {
    $audit = app(Audit::class);
    $audit->record('core.setting.updated', after: ['name' => 'Ọ̀jà ₦', 'list' => [3, 1, 2], 'empty' => []]);
    $audit->by('scheduler')->record('core.module.disabled', meta: ['reason' => 'test', 'ratio' => 1.5]);

    $this->artisan('audit:verify')->expectsOutput('OK 2 rows')->assertExitCode(0);
});

it('fails audit:verify when a row was changed', function () {
    $audit = app(Audit::class);
    $audit->record('core.setting.updated', after: ['n' => 1]);
    $changed = $audit->record('core.setting.updated', after: ['n' => 2]);

    DB::statement('ALTER TABLE audit_logs DISABLE TRIGGER audit_logs_append_only');
    DB::table('audit_logs')->where('id', $changed->id)->update(['after' => json_encode(['n' => 3])]);
    DB::statement('ALTER TABLE audit_logs ENABLE TRIGGER audit_logs_append_only');

    $this->artisan('audit:verify')->expectsOutput("Broken at id {$changed->id}")->assertExitCode(1);
});

it('refuses an update through SQL', function () {
    $entry = app(Audit::class)->record('core.setting.updated');

    expect(fn () => DB::update('UPDATE audit_logs SET action = ? WHERE id = ?', ['core.setting.changed', $entry->id]))
        ->toThrow(QueryException::class, 'audit_logs is append-only');
});

it('refuses a delete without the purge flag', function () {
    $entry = app(Audit::class)->record('core.setting.updated');

    expect(fn () => DB::delete('DELETE FROM audit_logs WHERE id = ?', [$entry->id]))
        ->toThrow(QueryException::class, 'audit_logs is append-only');
});

it('allows a delete with the purge flag', function () {
    $entry = app(Audit::class)->record('core.setting.updated');

    DB::transaction(function () use ($entry): void {
        DB::statement("SET LOCAL app.audit_purge = 'on'");
        DB::delete('DELETE FROM audit_logs WHERE id = ?', [$entry->id]);
    });

    expect(AuditEntry::query()->count())->toBe(0);
});

it('leaves no audit row when the outer transaction rolls back', function () {
    try {
        DB::transaction(function (): void {
            app(Audit::class)->record('core.setting.updated', after: ['n' => 1]);

            throw new RuntimeException('change failed');
        });
    } catch (RuntimeException) {
        // expected
    }

    expect(AuditEntry::query()->count())->toBe(0);
});

it('refuses an action name that is not module.subject.verb', function () {
    app(Audit::class)->record('Setting updated');
})->throws(InvalidArgumentException::class);
