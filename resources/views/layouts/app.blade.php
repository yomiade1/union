{{-- Member app (DESIGN.md §4): max 480 px, top bar, then the five-tab bar (section `tab-bar`). --}}
@include('layouts.partials.head')
<body>
    <a class="skip" href="#main">{{ __('core.ui.skip') }}</a>
    <div class="l-app">
        <x-announcement />
        <x-ui.offline-bar />
        @yield('top-bar')
        <main id="main" class="pad stack s-lg" tabindex="-1" data-help="@yield('help', 'core.layout.app')">
            @yield('content')
        </main>
        @yield('tab-bar')
    </div>
    <x-ui.toast :message="session('toast')" />
    @livewireScripts
</body>
</html>
