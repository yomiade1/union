<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Core\Actions\UpdateSetting;
use Modules\Core\Audit\AuditEntry;

beforeEach(function () {
    Route::middleware(['web', 'admin-ip'])->get('/_test/admin', fn () => 'admin');
});

function allowAdminIps(array $list): void
{
    app(UpdateSetting::class)->handle('system', 'core.security.admin_ip_allowlist', $list);
}

function fromIp(string $ip): array
{
    return ['REMOTE_ADDR' => $ip];
}

it('lets everyone through when the list is empty', function () {
    $this->withServerVariables(fromIp('203.0.113.9'))->get('/_test/admin')->assertOk();
});

it('lets a listed address through', function () {
    allowAdminIps(['198.51.100.7']);

    $this->withServerVariables(fromIp('198.51.100.7'))->get('/_test/admin')->assertOk();
});

it('refuses and audits any other address', function () {
    allowAdminIps(['198.51.100.7']);

    $this->withServerVariables(fromIp('203.0.113.9'))->get('/_test/admin')->assertForbidden();

    $entry = AuditEntry::query()->where('action', 'core.admin_access.blocked')->sole();
    expect($entry->ip)->toBe('203.0.113.9');
});

it('matches CIDR ranges', function () {
    allowAdminIps(['10.20.0.0/16']);

    $this->withServerVariables(fromIp('10.20.30.40'))->get('/_test/admin')->assertOk();
    $this->withServerVariables(fromIp('10.21.0.1'))->get('/_test/admin')->assertForbidden();
});
