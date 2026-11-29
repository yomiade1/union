<div data-help="core.settings.history">
    @if ($revisions === [])
        <p>{{ __('core.panels.settings.history_empty') }}</p>
    @else
        <ol>
            @foreach ($revisions as $revision)
                <li class="fi-setting-revision">
                    <span>{{ $revision['label'] }}</span>
                    <x-filament::button size="sm" color="gray" wire:click="revertSetting({{ $revision['id'] }})">
                        {{ __('core.panels.settings.revert') }}
                    </x-filament::button>
                </li>
            @endforeach
        </ol>
    @endif
</div>
