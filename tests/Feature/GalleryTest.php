<?php

declare(strict_types=1);

it('sends guests to the staff sign-in', function () {
    $this->get('/admin/ui')->assertRedirect('/admin/login');
});

it('needs core.ui.view', function () {
    $this->actingAs($this->staff(['core.admin.access']));
    $this->get('/admin/ui')->assertForbidden();
});

it('renders every component', function () {
    $this->actingAs($this->staff(['core.admin.access', 'core.ui.view']));

    $html = (string) $this->get('/admin/ui')->assertOk()->getContent();

    $markers = [
        'class="btn btn-primary"', 'class="btn btn-accent"', 'class="btn btn-outline"', 'class="btn btn-ghost"', 'class="btn btn-danger"',
        'btn-sm', 'aria-busy="true"', 'class="btn-why"', 'class="iconbtn"', 'aria-pressed="true"',
        'class="field', 'class="field has-err"', 'data-error-summary', 'class="input"', 'class="textarea"', 'class="select"',
        'class="check"', 'type="radio"', 'role="switch"', 'class="opt"', 'role="radiogroup"', 'class="search"',
        'class="card', 'class="list"', 'class="li"', 'class="tile', 'class="avatar"', 'class="badge badge-success"',
        'class="chip"', 'class="banner banner-info"', 'class="banner banner-danger"', 'class="trust"', 'class="empty"',
        'class="skel', 'class="num"', 'class="save num"', 'class="stepper"', 'class="steps"', 'class="steps nums"',
        'role="progressbar"', 'class="kv"', 'x-data="copyRow"', '<dialog', 'class="toasts"', 'class="topbar"',
        'class="tabbar"', 'class="offline"', 'x-data="themeToggle"', 'class="table"', 'data-help="core.admin.ui"',
    ];
    foreach ($markers as $marker) {
        expect($html)->toContain($marker);
    }
});

it('shows the contrast table passing in light and dark', function () {
    $this->actingAs($this->staff(['core.admin.access', 'core.ui.view']));

    $html = (string) $this->get('/admin/ui')->assertOk()->getContent();

    expect(preg_match_all('#>\s*Pass\s*</span>#', $html))->toBe(38)
        ->and(preg_match_all('#>\s*Fail\s*</span>#', $html))->toBe(0);
});

it('contains the special letters of each language', function () {
    $this->actingAs($this->staff(['core.admin.access', 'core.ui.view']));

    $this->get('/admin/ui')->assertOk()
        ->assertSee('lang="en-NG"', false)->assertSee('₦')
        ->assertSee('lang="pcm"', false)
        ->assertSee('lang="ha"', false)->assertSee('ɓ')->assertSee('ɗ')->assertSee('ƙ')->assertSee('ƴ')
        ->assertSee('lang="yo"', false)->assertSee('ẹ')->assertSee('ọ')->assertSee('ṣ')
        ->assertSee('lang="ig"', false)->assertSee('ị')->assertSee('ụ')->assertSee('ṅ');
});
