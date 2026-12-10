<x-filament-panels::page>
    <p class="text-sm text-gray-600 dark:text-gray-300">{{ __('partners.admin.requirements.history_lead') }}</p>

    @forelse ($this->revisions() as $revision)
        <x-filament::section>
            <x-slot name="heading">
                {{ __('partners.admin.requirements.version_n', ['version' => $revision['version']]) }}
            </x-slot>
            <x-slot name="description">
                {{ __('partners.admin.requirements.changed', ['name' => $revision['by'], 'date' => $revision['at']]) }}
            </x-slot>

            <dl class="grid gap-x-6 gap-y-2 text-sm sm:grid-cols-[max-content_1fr]">
                <dt class="font-medium text-gray-950 dark:text-white">{{ __('partners.admin.requirements.name') }}</dt>
                <dd class="text-gray-700 dark:text-gray-200">{{ $revision['name'] }}</dd>
                <dt class="font-medium text-gray-950 dark:text-white">{{ __('partners.admin.requirements.applies_to') }}</dt>
                <dd class="text-gray-700 dark:text-gray-200">{{ $revision['applies'] }}</dd>
                <dt class="font-medium text-gray-950 dark:text-white">{{ __('partners.admin.requirements.status') }}</dt>
                <dd class="text-gray-700 dark:text-gray-200">{{ __('partners.admin.requirements.'.($revision['active'] ? 'is_active' : 'is_inactive')) }}</dd>
            </dl>

            <h3 class="mt-4 text-sm font-semibold text-gray-950 dark:text-white">{{ __('partners.admin.requirements.requirements') }}</h3>
            @if ($revision['requirements'] === [])
                <p class="mt-1 text-sm text-gray-600 dark:text-gray-300">{{ __('partners.admin.requirements.none') }}</p>
            @else
                <ul class="mt-2 divide-y divide-gray-200 text-sm dark:divide-white/10">
                    @foreach ($revision['requirements'] as $requirement)
                        <li class="py-2">
                            <span class="font-medium text-gray-950 dark:text-white">{{ $requirement['label'] }}</span>
                            <span class="block text-gray-600 dark:text-gray-300">
                                {{ $requirement['group'] }} · {{ $requirement['type'] }} · {{ __('partners.admin.requirements.'.($requirement['blocking'] ? 'needed' : 'optional')) }}
                            </span>
                        </li>
                    @endforeach
                </ul>
            @endif

            <h3 class="mt-4 text-sm font-semibold text-gray-950 dark:text-white">{{ __('partners.admin.review_items.title') }}</h3>
            @if ($revision['review_items'] === [])
                <p class="mt-1 text-sm text-gray-600 dark:text-gray-300">{{ __('partners.admin.review_items.none') }}</p>
            @else
                <ul class="mt-2 divide-y divide-gray-200 text-sm dark:divide-white/10">
                    @foreach ($revision['review_items'] as $label)
                        <li class="py-2 text-gray-950 dark:text-white">{{ $label }}</li>
                    @endforeach
                </ul>
            @endif
        </x-filament::section>
    @empty
        <x-filament::section>
            <p class="text-sm text-gray-600 dark:text-gray-300">{{ __('partners.admin.requirements.no_history') }}</p>
        </x-filament::section>
    @endforelse
</x-filament-panels::page>
