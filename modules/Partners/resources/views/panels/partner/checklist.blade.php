{{-- The setup checklist (S4.11, prototype "Partner portal: Home: setup checklist"). --}}
@php
    $done = $checklist->done();
    $total = $checklist->total();
    $minutesLeft = $checklist->minutesLeft();
    $blocking = $checklist->blockingLeft();
    $percent = $total > 0 ? (int) round($done / $total * 100) : 0;
@endphp
<div class="fi-partner-checklist" data-help="partners.portal.checklist">
    @if ($inReview)
        <x-filament::section class="mb-6">
            <div class="grid gap-1">
                <p class="text-base font-semibold text-gray-950 dark:text-white">{{ trans_choice('partners.review.submitted', $days, ['days' => $days]) }}</p>
                @if ($reviewDue !== null)
                    <p class="text-base text-gray-700 dark:text-gray-200">{{ __('partners.review.due', ['date' => $reviewDue]) }}</p>
                @endif
            </div>
        </x-filament::section>
    @elseif ($editable)
        <p class="pc-lead">{{ __('partners.checklist.save_note') }}</p>
    @endif

    <div class="pc-grid">
        <div class="grid gap-6">
            <x-filament::section>
                <div class="grid gap-2">
                    <div class="flex flex-wrap items-baseline justify-between gap-2">
                        <p class="font-semibold text-gray-950 dark:text-white">{{ __('partners.checklist.progress', ['done' => $done, 'total' => $total]) }}</p>
                        <p class="text-sm text-gray-600 dark:text-gray-300">{{ trans_choice('partners.checklist.minutes_left', $minutesLeft, ['minutes' => $minutesLeft]) }}</p>
                    </div>
                    <div class="pc-progress" role="progressbar" aria-label="{{ __('partners.checklist.progress_label') }}" aria-valuemin="0" aria-valuemax="{{ $total }}" aria-valuenow="{{ $done }}" aria-valuetext="{{ __('partners.checklist.progress', ['done' => $done, 'total' => $total]) }}"><span style="width: {{ $percent }}%"></span></div>
                </div>
            </x-filament::section>

            @foreach ($checklist->groups as $group)
                <section class="grid gap-2" aria-labelledby="group-{{ $group->group->value }}">
                    <h2 id="group-{{ $group->group->value }}" class="text-lg font-semibold text-gray-950 dark:text-white">{{ $group->label }}</h2>
                    <ul class="pc-list">
                        @foreach ($group->tasks as $task)
                            @include('partners::panels.partner.partials.task-row', ['task' => $task])
                        @endforeach
                    </ul>
                </section>
            @endforeach
        </div>

        <aside class="grid content-start gap-6">
            @if ($editable)
                <x-filament::section>
                    <div class="grid gap-3">
                        <h2 class="text-lg font-semibold text-gray-950 dark:text-white">{{ __('partners.checklist.send_title') }}</h2>
                        @if ($blocking !== [])
                            <p class="text-gray-700 dark:text-gray-200">{{ trans_choice('partners.checklist.left', count($blocking), ['count' => count($blocking), 'tasks' => implode(', ', array_map(fn ($t) => $t->label, $blocking))]) }}</p>
                        @else
                            <p class="text-gray-700 dark:text-gray-200">{{ __('partners.checklist.ready') }}</p>
                        @endif

                        @if (! $canManage)
                            <p class="text-sm text-gray-600 dark:text-gray-300">{{ __('partners.checklist.no_permission') }}</p>
                        @elseif ($checklist->canSubmit())
                            <div>
                                <x-filament::button wire:click="submit">{{ __('partners.checklist.send') }}</x-filament::button>
                            </div>
                        @else
                            <div>
                                <button type="button" class="pc-button-off" aria-disabled="true" aria-describedby="send-why">{{ __('partners.checklist.send') }}</button>
                            </div>
                            <p class="text-sm text-gray-600 dark:text-gray-300" id="send-why">{{ trans_choice('partners.checklist.send_why', $days, ['days' => $days]) }}</p>
                        @endif

                        @error('checklist')
                            <p class="text-sm font-medium text-danger-600 dark:text-danger-400" role="alert">{{ $message }}</p>
                        @enderror
                    </div>
                </x-filament::section>
            @endif

            <x-filament::section>
                <div class="grid gap-2">
                    <h2 class="text-lg font-semibold text-gray-950 dark:text-white">{{ __('partners.checklist.help_title') }}</h2>
                    <p class="text-gray-700 dark:text-gray-200">{{ __('partners.checklist.help') }}</p>
                    @if (is_string($supportEmail) && $supportEmail !== '')
                        <p><a class="pc-link" href="mailto:{{ $supportEmail }}">{{ __('partners.checklist.help_email', ['email' => $supportEmail]) }}</a></p>
                    @endif
                </div>
            </x-filament::section>
        </aside>
    </div>
</div>
