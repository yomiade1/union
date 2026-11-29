{{-- Staff and partner sign-in (DESIGN.md §4): a centred card on paper. --}}
@include('layouts.partials.head')
<body>
    <a class="skip" href="#main">{{ __('core.ui.skip') }}</a>
    <x-announcement />
    <div class="l-auth">
        <main id="main" class="auth-card stack s-lg" tabindex="-1" data-help="@yield('help', 'core.layout.auth')">
            <p class="row"><span class="mark" aria-hidden="true">{{ mb_substr((string) brand('short_name'), 0, 1) }}</span><b>{{ brand('name') }}</b></p>
            @yield('content')
        </main>
    </div>
    @livewireScripts
</body>
</html>
