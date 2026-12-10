@extends('layouts.site')

@section('title', __('core.gallery.title'))
@section('help', 'core.admin.ui')

@php
    $s = fn (string $key): string => __('core.gallery.samples.'.$key);
    $tabs = [
        ['key' => 'home', 'label' => $s('home'), 'href' => '#tabs', 'icon' => 'home'],
        ['key' => 'deals', 'label' => $s('deals'), 'href' => '#tabs', 'icon' => 'tag'],
        ['key' => 'card', 'label' => $s('card_tab'), 'href' => '#tabs', 'icon' => 'qr'],
        ['key' => 'wallet', 'label' => $s('wallet'), 'href' => '#tabs', 'icon' => 'wallet'],
        ['key' => 'me', 'label' => $s('me'), 'href' => '#tabs', 'icon' => 'user'],
    ];
@endphp

@section('header-actions')
    <x-ui.segmented name="theme" :label="__('core.gallery.theme')" x-data="themeToggle" x-on:change="pick"
        :options="['light' => __('core.gallery.light'), 'dark' => __('core.gallery.dark')]"
        :selected="app(\Modules\Core\Theme\ThemeCss::class)->mode(request()) === 'dark' ? 'dark' : 'light'" />
@endsection

@section('content')
    <div class="doc stack s-lg">
        <div class="stack s-sm">
            <h1 class="display" tabindex="-1">{{ __('core.gallery.title') }}</h1>
            <p class="lead">{{ __('core.gallery.lead') }}</p>
        </div>

        <h2 class="h2">{{ __('core.gallery.colour') }}</h2>
        <div class="swatches">
            @foreach ($swatches as $name => $hex)
                <div class="sw"><i style="--sw:var(--color-{{ $name }})" class="sw-fill"></i><div><b>{{ '--color-'.$name }}</b><span class="mono">{{ $hex }}</span></div></div>
            @endforeach
        </div>

        <h2 class="h2">{{ __('core.gallery.contrast') }}</h2>
        <div class="grid2">
            @foreach (['light' => $light, 'dark' => $dark] as $mode => $rows)
                <div class="table-wrap" role="region" aria-label="{{ __('core.gallery.contrast') }}, {{ __('core.gallery.'.$mode) }}" tabindex="0">
                    <table class="table">
                        <caption class="sr">{{ __('core.gallery.contrast') }}, {{ __('core.gallery.'.$mode) }}</caption>
                        <thead><tr><th scope="col">{{ __('core.gallery.foreground') }}</th><th scope="col">{{ __('core.gallery.background') }}</th><th scope="col">{{ __('core.gallery.ratio') }}</th><th scope="col">{{ __('core.gallery.needs') }}</th><th scope="col">{{ __('core.gallery.result') }}</th></tr></thead>
                        <tbody>
                            @foreach ($rows as $row)
                                <tr>
                                    <th scope="row" class="mono nowrap">{{ $row['fg'] }}</th>
                                    <td class="mono nowrap">{{ $row['bg'] }}</td>
                                    <td class="num">{{ number_format($row['ratio'], 2) }}</td>
                                    <td class="num">{{ rtrim(rtrim(number_format($row['needs'], 1), '0'), '.') }}:1</td>
                                    <td>
                                        @if ($row['pass'])
                                            <x-ui.badge variant="success" icon="check">{{ __('core.gallery.pass') }}</x-ui.badge>
                                        @else
                                            <x-ui.badge variant="danger" icon="alert">{{ __('core.gallery.fail') }}</x-ui.badge>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endforeach
        </div>

        <h2 class="h2">{{ __('core.gallery.type') }}</h2>
        <x-ui.card>
            <div class="stack">
                <p class="display num"><span class="hl">{{ $s('display') }}</span></p>
                <p class="h1">{{ $s('h1') }}</p>
                <p class="h2">{{ $s('h2') }}</p>
                <p class="h3">{{ $s('h3') }}</p>
                <p>{{ $s('body') }}</p>
                <p class="small muted">{{ $s('small') }}</p>
                <x-ui.stepper :current="1" :total="3" />
                <p class="code mono num">482 913</p>
            </div>
        </x-ui.card>
        <h3 class="h3">{{ __('core.gallery.languages') }}</h3>
        <x-ui.card>
            <div class="stack s-sm">
                @foreach (['en', 'pcm', 'ha', 'yo', 'ig'] as $language)
                    <p lang="{{ \Modules\Core\Http\Middleware\SetLocale::htmlLang($language) }}">{{ __('core.gallery.specimen.'.$language) }}</p>
                @endforeach
            </div>
        </x-ui.card>

        <h2 class="h2">{{ __('core.gallery.buttons') }}</h2>
        <div class="demo">
            <div class="stack s-sm">
                <x-ui.button>{{ $s('pay') }}</x-ui.button>
                <x-ui.button variant="accent">{{ $s('join') }}</x-ui.button>
                <x-ui.button variant="outline">{{ $s('share') }}</x-ui.button>
            </div>
            <div class="stack s-sm">
                <x-ui.button variant="ghost">{{ $s('whatsapp') }}</x-ui.button>
                <x-ui.button variant="danger">{{ $s('delete') }}</x-ui.button>
                <x-ui.button :disabled="true" :why="$s('review_why')">{{ $s('review') }}</x-ui.button>
                <x-ui.button :loading="true">{{ $s('sending') }}</x-ui.button>
            </div>
            <div class="row wrap">
                <x-ui.button size="sm">{{ $s('small_button') }}</x-ui.button>
                <x-ui.button size="sm" variant="outline">{{ $s('small_button') }}</x-ui.button>
                <x-ui.icon-button icon="help" :label="__('core.ui.top_bar.help')" />
                <x-ui.icon-button icon="bookmark" :label="$s('save_deal')" :pressed="true" />
                <x-ui.icon-button icon="bookmark" :label="$s('save_deal')" :pressed="false" />
            </div>
        </div>

        <h2 class="h2">{{ __('core.gallery.fields') }}</h2>
        <div class="demo">
            <div class="stack">
                <x-ui.field id="g-phone" :label="$s('phone')" :hint="$s('phone_hint')">
                    <x-ui.input type="tel" value="0803 412 7756" autocomplete="off" />
                </x-ui.field>
                <x-ui.field id="g-branch" :label="$s('branch')">
                    <x-ui.select :options="['ikeja' => $s('branch_ikeja'), 'agege' => $s('branch_agege')]" selected="ikeja" />
                </x-ui.field>
                <x-ui.field id="g-note" :label="$s('note')" :optional="true">
                    <x-ui.textarea rows="3" />
                </x-ui.field>
            </div>
            <div class="stack">
                <x-ui.error-summary :errors="['g-phone-bad' => $s('phone_error')]" :focus="false" />
                <x-ui.field id="g-phone-bad" :label="$s('phone')" :error="$s('phone_error')">
                    <x-ui.input type="tel" value="0803" autocomplete="off" />
                </x-ui.field>
                <x-ui.search id="g-search" :label="$s('search')" />
            </div>
        </div>

        <h2 class="h2">{{ __('core.gallery.choices') }}</h2>
        <div class="demo">
            <div class="stack s-sm">
                <x-ui.segmented name="g-seg" :label="$s('data')" :options="['data' => $s('data'), 'airtime' => $s('airtime')]" />
                <x-ui.option name="g-pay" value="bank" :title="$s('bank')" :meta="$s('bank_meta')" :checked="true" />
                <x-ui.option name="g-pay" value="card" :title="$s('card')">
                    <x-slot:trail><x-ui.money :kobo="168000" /></x-slot:trail>
                </x-ui.option>
            </div>
            <div class="stack s-sm">
                <x-ui.checkbox id="g-news" :label="$s('news')" :hint="$s('news_hint')" :checked="true" />
                <x-ui.checkbox id="g-news-off" :label="$s('news')" />
                <x-ui.radio id="g-sms" name="g-channel" value="sms" :label="$s('radio_sms')" :checked="true" />
                <x-ui.radio id="g-wa" name="g-channel" value="whatsapp" :label="$s('radio_whatsapp')" />
                <x-ui.toggle id="g-saver" :label="$s('data_saver')" :checked="true" />
                <x-ui.toggle id="g-saver-off" :label="$s('data_saver')" />
                <x-ui.toggle id="g-saver-disabled" :label="$s('data_saver')" disabled />
            </div>
        </div>

        <h2 class="h2">{{ __('core.gallery.labels') }}</h2>
        <div class="demo">
            <div class="stack s-sm">
                <p class="row wrap">
                    <x-ui.badge variant="success" icon="check">{{ $s('confirmed') }}</x-ui.badge>
                    <x-ui.badge variant="accent">{{ $s('group_buy') }}</x-ui.badge>
                    <x-ui.badge variant="info">{{ $s('open') }}</x-ui.badge>
                    <x-ui.badge variant="warning">{{ $s('needed') }}</x-ui.badge>
                    <x-ui.badge variant="danger" icon="alert">{{ $s('late') }}</x-ui.badge>
                    <x-ui.badge>{{ $s('optional') }}</x-ui.badge>
                </p>
                <div class="row wrap" role="group" aria-label="{{ $s('deals') }}">
                    <x-ui.chip :pressed="true">{{ $s('all') }}</x-ui.chip>
                    <x-ui.chip>{{ $s('medicine') }}</x-ui.chip>
                    <x-ui.chip>{{ $s('food') }}</x-ui.chip>
                </div>
                <x-ui.progress :value="312" :max="400" :label="$s('joined')" :text="$s('joined_words')" />
                <x-ui.progress :value="312" :max="400" :label="$s('joined')" :text="$s('joined_words')" :accent="true" />
            </div>
            <div class="stack s-sm">
                <x-ui.banner variant="info">{{ $s('banner_info') }}</x-ui.banner>
                <x-ui.banner variant="success" :dismissible="true">{{ $s('banner_success') }}</x-ui.banner>
                <x-ui.trust-note>{{ $s('trust') }}</x-ui.trust-note>
                <x-ui.trust-note icon="shield">{{ $s('trust_shield') }}</x-ui.trust-note>
            </div>
            <div class="stack s-sm">
                <x-ui.banner variant="warning">{{ $s('banner_warning') }}</x-ui.banner>
                <x-ui.banner variant="danger">{{ $s('banner_danger') }}</x-ui.banner>
            </div>
        </div>

        <h2 class="h2">{{ __('core.gallery.lists') }}</h2>
        <div class="demo">
            <x-ui.list>
                <x-ui.list-item :title="$s('deal')" :meta="$s('deal_meta')" href="#g-list">
                    <x-slot:lead><x-ui.tile icon="tag" variant="accent" /></x-slot:lead>
                </x-ui.list-item>
                <x-ui.list-item :title="$s('receipt')" :meta="$s('receipt_meta')" :unread="true">
                    <x-slot:lead><x-ui.tile icon="phone" /></x-slot:lead>
                    <x-slot:trail><span><b><x-ui.money :kobo="-168000" /></b><x-ui.saving :kobo="32000" class="small" /></span></x-slot:trail>
                </x-ui.list-item>
                <x-ui.list-item :title="$s('member')" :meta="$s('confirmed')">
                    <x-slot:lead><x-ui.avatar :name="$s('member')" /></x-slot:lead>
                    <x-slot:trail><x-ui.badge variant="success" icon="check">{{ $s('confirmed') }}</x-ui.badge></x-slot:trail>
                </x-ui.list-item>
            </x-ui.list>
            <x-ui.card :title="$s('card_title')">
                <p class="muted">{{ $s('card_body') }}</p>
                <p class="row wrap"><x-ui.tile icon="wallet" /><x-ui.tile icon="users" variant="info" /><x-ui.tile icon="check" variant="success" /><x-ui.tile icon="alert" variant="danger" /><x-ui.tile icon="tag" variant="accent" size="lg" /></p>
            </x-ui.card>
        </div>

        <h2 class="h2">{{ __('core.gallery.money') }}</h2>
        <p class="row wrap"><x-ui.money :kobo="168000" class="h2" /><x-ui.money :kobo="200000" :strike="true" /><x-ui.saving :kobo="32000" /></p>

        <h2 class="h2">{{ __('core.gallery.steps') }}</h2>
        <div class="demo">
            <x-ui.steps :items="[
                ['state' => 'done', 'title' => $s('step_1')],
                ['state' => 'now', 'title' => $s('step_2'), 'meta' => $s('step_2_meta')],
                ['state' => 'todo', 'title' => $s('step_3')],
            ]" />
            <x-ui.steps :numbered="true" :items="[['title' => $s('how_1')], ['title' => $s('how_2')], ['title' => $s('how_3')]]" />
            <div class="stack">
                <x-ui.card><x-ui.key-value :items="[$s('ends') => $s('ends_value'), $s('use') => $s('use_value')]" /></x-ui.card>
                <x-ui.copy-row :value="$s('account')" :label="$s('account_label')" />
                <x-ui.stepper :current="2" :total="3" />
            </div>
        </div>

        <h2 class="h2">{{ __('core.gallery.feedback') }}</h2>
        <div class="demo">
            <x-ui.card><x-ui.skeleton :lines="3" /></x-ui.card>
            <x-ui.card>
                <x-ui.empty-state icon="bookmark">
                    {{ $s('empty') }}
                    <x-slot:action><x-ui.button variant="outline" size="sm" href="#g-list">{{ $s('browse') }}</x-ui.button></x-slot:action>
                </x-ui.empty-state>
            </x-ui.card>
            <div class="stack s-sm">
                <div class="offline" role="presentation"><x-ui.icon name="wifi-off" size="sm" /><span>{{ __('core.ui.offline') }}</span></div>
                <x-ui.button variant="outline" data-sheet-open="g-sheet">{{ $s('sheet_open') }}</x-ui.button>
                <p class="toast">{{ $s('toast') }}</p>
            </div>
        </div>
        <x-ui.sheet id="g-sheet" :title="$s('sheet_title')">
            <p>{{ $s('sheet_body') }}</p>
        </x-ui.sheet>

        <h2 class="h2" id="tabs">{{ __('core.gallery.chrome') }}</h2>
        <div class="demo">
            <div class="card" style="--pad:1rem">
                <x-ui.top-bar messages="#tabs" :unread="2" help="#tabs" />
                <x-ui.top-bar :title="$s('screen')" back="#tabs" help="#tabs" />
                <x-ui.tab-bar :items="$tabs" current="home" />
            </div>
            <div class="card" style="--pad:1rem">
                <x-ui.tab-bar :items="$tabs" current="card" />
            </div>
        </div>

        <h2 class="h2">{{ __('core.gallery.deals') }}</h2>
        <div class="demo stack s-md">
            <p class="row"><x-ui.stub :big="$s('stub_big')" :unit="$s('stub_off')" /><x-ui.stub :big="$s('stub_price')" :unit="$s('stub_price_unit')" /><x-ui.logo :initials="$s('initials')" :hue="2" /></p>
            <x-ui.ticket><x-slot:top><p class="display num">{{ $s('stub_saving') }}</p></x-slot:top><p>{{ $s('deal') }}</p></x-ui.ticket>
            <x-ui.coupon code="000 000" :seconds="600" :total="900" name="Ada" ending="0000" />
            <x-ui.countdown :seconds="90" :total="900" :label="__('core.ui.coupon.new_code_in')" />
            <x-ui.result :ok="true" :title="$s('confirmed')" />
            <x-ui.result :ok="false" :title="$s('deal')" />
        </div>

        <h2 class="h2">{{ __('core.gallery.preview') }}</h2>
        <div class="demo">
            <section class="ticket" aria-label="{{ $s('deal') }}">
                <div class="ticket-top"><p class="display">15%</p><p class="strong">{{ $s('deal') }}</p></div>
                <div class="ticket-body"><x-ui.button>{{ $s('pay') }}</x-ui.button></div>
            </section>
            <div class="mcard">
                <div class="mcard-top"><span class="mark" aria-hidden="true">{{ mb_substr((string) brand('short_name'), 0, 1) }}</span><span class="grow">{{ brand('name') }}</span><x-ui.badge>{{ $s('confirmed') }}</x-ui.badge></div>
                <p class="mcard-name">{{ $s('member') }}</p>
            </div>
        </div>
    </div>
@endsection
