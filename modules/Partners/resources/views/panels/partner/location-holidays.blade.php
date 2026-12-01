{{-- A location's holiday hours (S4.19): one row per date with its hours and a Remove button. --}}
<div class="fi-partner-checklist">
    @if ($entries === [])
        <p class="text-sm text-gray-600 dark:text-gray-300">{{ __('partners.locations.holiday_empty') }}</p>
    @else
        <ul class="divide-y divide-gray-950/5 dark:divide-white/10">
            @foreach ($entries as $entry)
                <li class="flex flex-wrap items-center justify-between gap-3 py-3" wire:key="holiday-{{ $entry['date'] }}">
                    <span>
                        <span class="block font-medium text-gray-950 dark:text-white">{{ $entry['label'] }}</span>
                        <span class="block text-sm text-gray-600 dark:text-gray-300">{{ $entry['hours'] }}</span>
                    </span>
                    <x-filament::button color="gray" size="sm" class="min-h-11"
                        wire:click="removeHoliday('{{ $entry['date'] }}')"
                        :aria-label="__('partners.locations.holiday_remove_label', ['date' => $entry['label']])">
                        {{ __('partners.locations.holiday_remove') }}
                    </x-filament::button>
                </li>
            @endforeach
        </ul>
    @endif
</div>
