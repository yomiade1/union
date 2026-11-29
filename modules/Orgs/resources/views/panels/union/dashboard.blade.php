<x-filament-panels::page>
    {{ $this->content }}

    @if ($this->showsEmptyState())
        <div class="fi-section rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
            <p class="text-base text-gray-600 dark:text-gray-300">{{ __('orgs.union.dashboard.empty_members') }}</p>
        </div>
    @endif
</x-filament-panels::page>
