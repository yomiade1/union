{{--
    Shared <head> for every layout: locale, theme mode, built assets, then the
    owner's theme (ThemeCss) after the stylesheet so it wins.
--}}
@php
    $theme = app(\Modules\Core\Theme\ThemeCss::class);
    $themeCss = $theme->render();
@endphp
<!DOCTYPE html>
<html lang="{{ \Modules\Core\Http\Middleware\SetLocale::htmlLang() }}" data-theme="{{ $theme->mode(request()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>@hasSection('title')@yield('title') · @endif{{ brand('name') }}</title>
    <link rel="manifest" href="/manifest.webmanifest">
    <meta name="theme-color" content="{{ \Modules\Core\Theme\AppIcon::primary() }}">
    <link rel="icon" href="/app-icon.svg" type="image/svg+xml">
    @if (\Modules\Core\Theme\AppIcon::hasLogo())
        <link rel="apple-touch-icon" href="/app-icon-192.png">
    @endif
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @if ($themeCss !== '')
        <style nonce="{{ csp_nonce() }}">{!! $themeCss !!}</style>
    @endif
    @livewireStyles
    @stack('head')
</head>
