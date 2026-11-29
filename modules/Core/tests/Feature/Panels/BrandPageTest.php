<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Modules\Core\Audit\AuditEntry;
use Modules\Core\Panels\Admin\Pages\BrandPage;

it('needs core.brand.manage', function () {
    $this->asStaff(['core.settings.view', 'core.settings.manage']);
    $this->get('/admin/brand')->assertForbidden();

    $this->asStaff(['core.brand.manage']);
    $this->get('/admin/brand')->assertOk()->assertSee('Code for member IDs');
});

it('shows a saved name in the panel header and the sign-in page title on the next request', function () {
    $this->asStaff(['core.brand.manage']);

    Livewire::test(BrandPage::class)
        ->fillForm(['brand__name' => 'Union Deals'])
        ->call('save')
        ->assertHasNoFormErrors();

    $this->get('/admin')->assertOk()->assertSee('Union Deals');

    auth()->logout();
    $html = (string) $this->get('/admin/login')->assertOk()->getContent();
    preg_match('/<title>(.*?)<\/title>/s', $html, $title);
    expect(preg_replace('/\s+/', ' ', trim($title[1])))->toBe('Sign in - Union Deals');
});

it('audits the change', function () {
    $this->asStaff(['core.brand.manage']);

    Livewire::test(BrandPage::class)->fillForm(['brand__name' => 'Union Deals'])->call('save');

    $entry = AuditEntry::query()->where('action', 'core.setting.updated')->sole();
    expect($entry->meta['key'])->toBe('brand.name')
        ->and($entry->after['value'])->toBe('Union Deals');
});

it('restores the old name from the history', function () {
    $this->asStaff(['core.brand.manage']);

    Livewire::test(BrandPage::class)->fillForm(['brand__name' => 'Union Deals'])->call('save');
    Livewire::test(BrandPage::class)->fillForm(['brand__name' => 'Worker Perks'])->call('save');
    expect(brand('name'))->toBe('Worker Perks');

    $first = (int) DB::table('setting_revisions')->where('version', 1)->value('id');
    Livewire::test(BrandPage::class)->call('revertSetting', $first)->assertFormSet(['brand__name' => 'Union Deals']);

    expect(brand('name'))->toBe('Union Deals');
});
