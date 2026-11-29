{{-- Theme page preview. Styles: .tp* in resources/css/filament/admin/theme.css. --}}
<section class="tp-wrap" aria-labelledby="theme-preview-title">
    <div>
        <h2 id="theme-preview-title" class="text-base font-semibold">{{ __('core.panels.theme.preview') }}</h2>
        <p class="text-sm text-gray-500 dark:text-gray-400">{{ __('core.panels.theme.preview_hint') }}</p>
    </div>

    @foreach (['light' => $light, 'dark' => $dark] as $mode => $style)
        <div @class(['tp', 'tp-dark' => $mode === 'dark']) style="{{ $style }}" role="group" aria-label="{{ __('core.panels.theme.'.$mode) }}">
            <p class="tp-meta">{{ __('core.panels.theme.'.$mode) }}</p>
            <div class="tp-btns">
                <span class="tp-btn tp-btn-primary">{{ __('core.panels.theme.sample_button') }}</span>
                <span class="tp-btn tp-btn-accent">{{ __('core.panels.theme.sample_accent') }}</span>
                <span class="tp-btn tp-btn-outline">{{ __('core.panels.theme.sample_outline') }}</span>
            </div>
            <div class="tp-deal">
                <span class="tp-stub"><b>15%</b><span>{{ __('core.panels.theme.sample_off') }}</span></span>
                <span><b>{{ __('core.panels.theme.sample_deal') }}</b><span class="tp-meta">{{ __('core.panels.theme.sample_deal_meta') }}</span></span>
            </div>
            <div class="tp-card">
                <div class="tp-card-top"><span class="tp-mark" aria-hidden="true">{{ mb_substr((string) brand('short_name'), 0, 1) }}</span>{{ brand('name') }}</div>
                <p class="tp-card-body">{{ __('core.panels.theme.sample_name') }}</p>
            </div>
            <p class="tp-text">{{ __('core.panels.theme.sample_text') }} <a href="#theme-preview-title">{{ __('core.panels.theme.sample_link') }}</a> <span class="tp-save">{{ __('core.panels.theme.sample_saving') }}</span></p>
        </div>
    @endforeach

    <div class="tp-ratios" aria-label="{{ __('core.panels.theme.contrast') }}" role="list">
        @foreach ($ratios as $row)
            <p role="listitem">
                {{ __('core.panels.theme.pair', ['colour' => $row['label'], 'other' => $row['other'], 'ratio' => number_format($row['ratio'], 2)]) }}.
                <strong>{{ $row['pass'] ? __('core.panels.theme.pass', ['needs' => '4.5']) : __('core.panels.theme.fail', ['needs' => '4.5']) }}</strong>
            </p>
        @endforeach
    </div>
</section>
