{{-- Step-by-step tasks (DESIGN.md §4): no tab bar; back and stepper (section `flow-head`), sticky footer with the primary action (section `footer`). --}}
@include('layouts.partials.head')
<body>
    <a class="skip" href="#main">{{ __('core.ui.skip') }}</a>
    <div class="l-flow">
        <x-announcement />
        <x-ui.offline-bar />
        @hasSection('flow-head')
            <div class="flow-head stack s-md">@yield('flow-head')</div>
        @endif
        <main id="main" class="pad stack s-lg" tabindex="-1" data-help="@yield('help', 'core.layout.flow')">
            @yield('content')
        </main>
        @hasSection('footer')
            <footer class="foot">@yield('footer')</footer>
        @endif
    </div>
    <x-ui.toast :message="session('toast')" />
    @livewireScripts
</body>
</html>
