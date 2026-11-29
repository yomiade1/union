<?php

declare(strict_types=1);

use App\Support\Settings\InvalidSettingValue;
use App\Support\Settings\SettingLocked;
use App\Support\Settings\SettingsRepository;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Modules\Core\Actions\RevertSetting;
use Modules\Core\Actions\UpdateSetting;
use Modules\Core\Audit\AuditEntry;
use Modules\Core\Events\SettingChanged;
use Modules\Identity\Models\User;
use Tests\Fixtures\Settings\FakeScope;

beforeEach(function () {
    $this->useSettingsModules('settings');
    $this->union = new FakeScope('union', 7);
});

function updateSetting(): UpdateSetting
{
    return app(UpdateSetting::class);
}

it('saves, versions and writes a revision', function () {
    updateSetting()->handle('system', 'demo.limit', 9);
    updateSetting()->handle('system', 'demo.limit', '11');

    $row = DB::table('settings')->where('key', 'demo.limit')->first();

    expect($row->scope_type)->toBe('platform')
        ->and($row->scope_id)->toBeNull()
        ->and(json_decode($row->value, true))->toBe(11)
        ->and($row->version)->toBe(2)
        ->and(DB::table('setting_revisions')->where('setting_id', $row->id)->orderBy('version')->pluck('version')->all())->toBe([1, 2])
        ->and(app(SettingsRepository::class)->get('demo.limit'))->toBe(11);
});

it('writes an audit entry with the sensitive value masked', function () {
    updateSetting()->handle('installer', 'demo.api_token', 'tok-plain-value');

    $entry = AuditEntry::query()->where('action', 'core.setting.updated')->sole();

    expect($entry->actor_label)->toBe('installer')
        ->and($entry->after['value'])->toBe('••••')
        ->and($entry->meta['key'])->toBe('demo.api_token')
        ->and(json_encode([$entry->before, $entry->after, $entry->meta]))->not->toContain('tok-plain-value');
});

it('throws on an invalid value and saves nothing', function () {
    try {
        updateSetting()->handle('system', 'demo.limit', 99);
        $this->fail('Expected InvalidSettingValue.');
    } catch (InvalidSettingValue $e) {
        expect($e->messages)->not->toBeEmpty();
    }

    expect(DB::table('settings')->count())->toBe(0)
        ->and(DB::table('setting_revisions')->count())->toBe(0)
        ->and(AuditEntry::query()->count())->toBe(0);
});

it('throws for a scope the definition does not allow', function () {
    updateSetting()->handle('system', 'demo.platform_only', 2, $this->union);
})->throws(InvalidArgumentException::class, 'cannot be set');

it('throws when an ancestor has locked the setting', function () {
    updateSetting()->handle('system', 'demo.limit', 9, lock: true);

    updateSetting()->handle('system', 'demo.limit', 12, $this->union);
})->throws(SettingLocked::class);

it('refuses actors that are not allowed', function (User|string $actor) {
    updateSetting()->handle($actor, 'demo.limit', 9);
})->with([
    'unknown label' => 'someone',
    'user without the permission' => fn () => User::factory()->create(),
])->throws(AuthorizationException::class);

it('busts the cache after an update', function () {
    $repository = app(SettingsRepository::class);
    expect($repository->get('demo.limit', $this->union))->toBe(5);

    updateSetting()->handle('system', 'demo.limit', 8);
    expect($repository->get('demo.limit', $this->union))->toBe(8);

    updateSetting()->handle('system', 'demo.limit', 13, $this->union);
    expect($repository->get('demo.limit', $this->union))->toBe(13)
        ->and($repository->get('demo.limit'))->toBe(8);
});

it('dispatches SettingChanged after the transaction commits', function () {
    Event::fake([SettingChanged::class]);

    DB::transaction(function () {
        updateSetting()->handle('system', 'demo.limit', 9, $this->union);
        Event::assertNotDispatched(SettingChanged::class);
    });

    Event::assertDispatched(SettingChanged::class, fn (SettingChanged $event): bool => $event->key === 'demo.limit'
        && $event->scopeType === 'union' && $event->scopeId === 7);
});

it('reverts to an earlier value', function () {
    updateSetting()->handle('system', 'demo.limit', 9);
    $first = DB::table('setting_revisions')->value('id');
    updateSetting()->handle('system', 'demo.limit', 15);

    app(RevertSetting::class)->handle('system', (int) $first);

    expect(app(SettingsRepository::class)->get('demo.limit'))->toBe(9)
        ->and(DB::table('settings')->where('key', 'demo.limit')->value('version'))->toBe(3);
});
