{{-- One setup checklist task (S4.11): every input saves when the person leaves it. --}}
<x-filament-panels::page>
    <div class="fi-partner-checklist grid max-w-2xl gap-6">
        <p class="pc-meta">
            <x-filament::icon icon="heroicon-o-clock" class="h-5 w-5" />
            {{ trans_choice('partners.checklist.about', $minutes, ['minutes' => $minutes]) }}
        </p>

        <p class="sr-only" role="status" aria-live="polite">{{ $announcement }}</p>

        @unless ($editable || ($document['open'] ?? false))
            <x-filament::callout color="info" :heading="__('partners.task.read_only')" />
        @endunless

        @if ($pending !== [])
            <div role="status">
                <x-filament::callout color="info" :heading="__('partners.changes.sent_heading')">
                    <x-slot name="footer">
                        <ul class="grid gap-1">
                            @foreach ($pending as $line)
                                <li class="[overflow-wrap:anywhere]">{{ $line }}</li>
                            @endforeach
                        </ul>
                        <div class="mt-3">
                            <x-filament::button color="gray" wire:click="withdrawChange">{{ __('partners.changes.withdraw') }}</x-filament::button>
                        </div>
                    </x-slot>
                </x-filament::callout>
            </div>
        @endif

        @if ($fixed !== [])
            <dl class="grid gap-4">
                @foreach ($fixed as $item)
                    <div>
                        <dt class="text-sm font-medium text-gray-950 dark:text-white">{{ $item['label'] }}</dt>
                        <dd class="text-base text-gray-700 dark:text-gray-200">{{ $item['value'] ?? __('partners.task.not_added') }}</dd>
                        <dd class="text-sm">
                            @if ($item['url'] !== null)
                                <x-filament::link :href="$item['url']">{{ $item['change'] }}</x-filament::link>
                            @else
                                {{ $item['change'] }}
                            @endif
                        </dd>
                    </div>
                @endforeach
            </dl>
        @endif

        @if ($trainingUrl !== null)
            <p>
                <a href="{{ $trainingUrl }}" target="_blank" rel="noopener noreferrer" class="pc-link">{{ __('partners.task.read_link', ['title' => $this->getTitle()]) }}<span class="sr-only"> {{ __('partners.task.new_tab') }}</span></a>
            </p>
        @endif

        @if ($check !== null)
            @if ($check['note'] !== null)
                <div role="status">
                    <x-filament::callout :color="$check['fallback'] ? 'info' : 'warning'" :heading="$check['note']" />
                </div>
            @endif
            @if ($document !== null)
                <section class="grid gap-4" aria-labelledby="upload-title">
                    <h2 id="upload-title" class="text-base font-semibold text-gray-950 dark:text-white">{{ __('partners.checks.upload_title') }}</h2>
                    @include('partners::panels.partner.tasks.document', ['document' => $document])
                </section>
            @endif
            @include('partners::panels.partner.tasks.'.$check['kind'], ['check' => $check])
        @elseif ($document !== null)
            @include('partners::panels.partner.tasks.document', ['document' => $document])
        @else
            <form wire:submit="save" class="grid gap-6">
                {{ $this->form }}

                @if ($editable)
                    <div>
                        <x-filament::button type="submit">{{ __('partners.task.save') }}</x-filament::button>
                    </div>
                @endif
            </form>
        @endif

        <p><a href="{{ $backUrl }}" class="pc-link">{{ __('partners.task.back') }}</a></p>
    </div>
</x-filament-panels::page>
