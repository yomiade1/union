{{--
    Shared <head> for every layout: locale, theme mode, built assets, then the
    owner's theme (ThemeCss) after the stylesheet so it wins.
--}}
@php
    $locale = str_replace('_', '-', app()->getLocale());
    $theme = app(\Modules\Core\Theme\ThemeCss::class);
    $themeCss = $theme->render();
@endphp
<!DOCTYPE html>
<html lang="{{ $locale === 'en' ? 'en-NG' : $locale }}" data-theme="{{ $theme->mode(request()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>@hasSection('title')@yield('title') · @endif{{ brand('name') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @if ($themeCss !== '')
        <style nonce="{{ csp_nonce() }}">{!! $themeCss !!}</style>
    @endif
    @livewireStyles
    @stack('head')
</head>
