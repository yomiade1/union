{{--
    Copy of filament-panels::components.theme-switcher.index with the x-init logic
    moved to the filamentThemeSwitcher Alpine.data() component (filament/admin/csp-scope),
    because the CSP-safe Alpine build cannot parse arrow functions (ADR-014).
--}}
@php
    use Filament\Support\Icons\Heroicon;
@endphp

<div
    x-data="filamentThemeSwitcher"
    data-default-theme="{{ filament()->getDefaultThemeMode()->value }}"
    role="group"
    aria-label="{{ __('filament-panels::layout.actions.theme_switcher.label') }}"
    class="fi-theme-switcher"
>
    <x-filament-panels::theme-switcher.button
        :icon="Heroicon::Sun"
        theme="light"
    />

    <x-filament-panels::theme-switcher.button
        :icon="Heroicon::Moon"
        theme="dark"
    />

    <x-filament-panels::theme-switcher.button
        :icon="Heroicon::ComputerDesktop"
        theme="system"
    />
</div>
