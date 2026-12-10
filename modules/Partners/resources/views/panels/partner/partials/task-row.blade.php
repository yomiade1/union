{{-- One checklist task, as the prototype's task() row. --}}
<li @class(['task', 'is-done' => $task->done])>
    <span class="dotm" aria-hidden="true">
        @if ($task->done)
            <x-filament::icon icon="heroicon-m-check" class="h-4 w-4" />
        @endif
    </span>
    <div class="min-w-0 grow">
        <p class="font-semibold text-gray-950 dark:text-white">{{ $task->label }}<span class="sr-only"> {{ $task->done ? __('partners.checklist.done') : __('partners.checklist.to_do') }}</span></p>
        @if ($task->needsChange())
            <p class="mt-1"><x-filament::badge color="danger">{{ __('partners.review.needs_change') }}</x-filament::badge></p>
            <p class="text-sm font-medium text-gray-950 dark:text-white">{{ __('partners.review.change_note', ['note' => $task->changeNote]) }}</p>
        @endif
        @if ($task->why !== '')
            <p class="text-sm text-gray-600 dark:text-gray-300">{{ $task->why }}</p>
        @endif
        @if ($task->byStaff && $task->status !== \Modules\Partners\Enums\RequirementStatus::Waived)
            <p class="text-sm text-gray-700 dark:text-gray-200">{{ __('partners.checklist.by_staff') }}</p>
        @endif
        @if ($task->note !== null && ! $task->needsChange())
            <p class="text-sm text-gray-700 dark:text-gray-200">{{ $task->status === \Modules\Partners\Enums\RequirementStatus::Waived ? __('partners.checklist.waived', ['note' => $task->note]) : $task->note }}</p>
        @endif
        @unless ($task->done)
            <p class="pc-meta mt-1 text-sm">
                <span class="inline-flex items-center gap-1 text-gray-600 dark:text-gray-300">
                    <x-filament::icon icon="heroicon-o-clock" class="h-4 w-4" />
                    {{ trans_choice('partners.checklist.about', $task->minutes, ['minutes' => $task->minutes]) }}
                </span>
                <x-filament::badge :color="$task->blocking ? 'warning' : 'gray'">{{ $task->blocking ? __('partners.checklist.needed') : __('partners.checklist.optional') }}</x-filament::badge>
                @if ($task->expiredOn() !== null)
                    <x-filament::badge color="danger">{{ __('partners.checklist.expired_on', ['date' => $task->expiredOn()->format('j M Y')]) }}</x-filament::badge>
                @endif
                @if ($task->dueAt !== null)
                    <x-filament::badge color="info">{{ __('partners.checklist.due', ['date' => $task->dueAt->setTimezone($lagos)->format('j M Y')]) }}</x-filament::badge>
                @endif
            </p>
        @endunless
    </div>
    @if ($actions)
        <div class="shrink-0">
            @if (! $task->handled)
                <span class="text-sm text-gray-600 dark:text-gray-300">{{ __('partners.checklist.not_handled') }}</span>
            @elseif ($task->url === null)
                <span class="text-sm text-gray-600 dark:text-gray-300">{{ __('partners.checklist.not_ready') }}</span>
            @elseif ($task->done)
                <a class="pc-link pc-action" href="{{ $task->url }}">{{ __('partners.checklist.change') }}<span class="sr-only">: {{ $task->label }}</span></a>
            @else
                <x-filament::button tag="a" :href="$task->url" color="gray" size="sm">{{ __('partners.checklist.start') }}<span class="sr-only">: {{ $task->label }}</span></x-filament::button>
            @endif
        </div>
    @endif
</li>
