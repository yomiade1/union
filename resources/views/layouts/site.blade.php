{{-- Public site, union landing pages and the help centre (DESIGN.md §4): wide content up to 1200 px. --}}
@include('layouts.partials.head')
<body>
    <a class="skip" href="#main">{{ __('core.ui.skip') }}</a>
    <div class="l-site">
        <x-announcement />
        <header class="site-head" data-help="core.layout.site_header">
            <span class="mark" aria-hidden="true">{{ mb_substr((string) brand('short_name'), 0, 1) }}</span>
            <span class="who">{{ brand('name') }}</span>
            @yield('header-actions')
        </header>
        <main id="main" class="stack s-lg" tabindex="-1" data-help="@yield('help', 'core.layout.site')">
            @yield('content')
        </main>
        <footer class="site-foot" data-help="core.layout.site_footer">
            <p>{{ brand('name') }}</p>
        </footer>
    </div>
    <x-ui.toast :message="session('toast')" />
    @livewireScripts
</body>
</html>
