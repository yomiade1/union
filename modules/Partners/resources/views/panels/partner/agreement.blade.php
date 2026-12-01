{{--
    Partner agreement (S4.23, PTR-06): the version in force, then an upcoming
    version with what changed. Each shows the summary before the full terms,
    and its own native signing form while it is not signed.
--}}
<x-filament-panels::page>
    <div class="fi-partner-checklist grid max-w-3xl gap-6">
        @if ($problems->isNotEmpty())
            <div class="rounded-xl bg-white p-6 shadow-sm ring-2 ring-danger-600 dark:bg-gray-900" role="alert" aria-labelledby="agreement-errors-title" tabindex="-1" autofocus data-error-summary>
                <h2 id="agreement-errors-title" class="text-base font-semibold text-gray-950 dark:text-white">{{ __('core.ui.error_summary.title') }}</h2>
                <ul class="mt-2 list-disc ps-5">
                    @foreach ($problems->all() as $message)
                        <li class="font-medium text-danger-700 dark:text-danger-400">{{ $message }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        @if ($current === null && $upcoming === null)
            <div role="status">
                <x-filament::callout color="info" :heading="__('partners.agreement.none')" />
            </div>
        @endif

        @if ($current !== null)
            <p class="text-gray-700 dark:text-gray-200">{{ __('partners.agreement.version', ['version' => $current['version'], 'date' => $current['date']]) }}</p>
            @include('partners::panels.partner.partials.agreement-version', ['agreement' => $current])
        @endif

        @if ($upcoming !== null)
            <section class="grid gap-4" aria-labelledby="agreement-upcoming">
                <div role="status">
                    <x-filament::callout color="info" :heading="__($current === null ? 'partners.agreement.first' : 'partners.agreement.upcoming', ['date' => $upcoming['date']])" />
                </div>
                <h2 id="agreement-upcoming" class="text-lg font-semibold text-gray-950 dark:text-white">{{ __('partners.agreement.version_upcoming', ['version' => $upcoming['version'], 'date' => $upcoming['date']]) }}</h2>
                @if ($upcoming['changes'] !== null)
                    <div class="fi-agreement-text rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
                        <h3 class="text-base font-semibold text-gray-950 dark:text-white">{{ __('partners.agreement.changes') }}</h3>
                        <div class="mt-2 text-gray-700 dark:text-gray-200">{{ $upcoming['changes'] }}</div>
                    </div>
                @endif
                @include('partners::panels.partner.partials.agreement-version', ['agreement' => $upcoming])
            </section>
        @endif
    </div>
</x-filament-panels::page>
