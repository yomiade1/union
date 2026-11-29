@php
    $colour = ['ok' => 'success', 'warning' => 'warning', 'failed' => 'danger'][$worst] ?? 'gray';
@endphp
<x-filament-widgets::widget>
    <x-filament::section :heading="__('core.panels.dashboard.system_status')">
        <div data-help="core.admin.dashboard" class="fi-sc-text">
            <p>
                <x-filament::badge :color="$colour">{{ __('core.health.statuses.'.$worst) }}</x-filament::badge>
                {{ __('core.panels.dashboard.system_status_'.$worst) }}
            </p>
            @if ($failing !== [])
                <ul>
                    @foreach ($failing as $check)
                        <li><strong>{{ $check['label'] }}:</strong> {{ $check['message'] }}</li>
                    @endforeach
                </ul>
            @endif
            <p><x-filament::link :href="$healthUrl">{{ __('core.panels.dashboard.system_status_open') }}</x-filament::link></p>
        </div>
    </x-filament::section>
</x-filament-widgets::widget>
