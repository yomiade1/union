<x-filament-panels::page>
    @if ($live)
        @include('partners::panels.partner.live')
    @endif
    @if ($checklist->total() === 0)
        <x-filament::section>
            <p class="text-base text-gray-600 dark:text-gray-300">{{ __('partners.home.empty') }}</p>
        </x-filament::section>
    @else
        @include('partners::panels.partner.checklist')
    @endif
</x-filament-panels::page>
