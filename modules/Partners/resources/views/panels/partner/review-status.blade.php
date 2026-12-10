{{--
    The review status card on the partner portal home (S5.05, PARTNERS §5
    Stage 5): while sent or in review, the due date and what we check; after a
    rejection, the reason, the message and when the business can start again;
    after a request for changes, what to change (S5.06).
--}}
@if ($inReview)
    <x-filament::section class="mb-6">
        <div class="grid gap-2" data-help="partners.portal.review_status">
            <p class="text-base font-semibold text-gray-950 dark:text-white">{{ trans_choice('partners.review.submitted', $days, ['days' => $days]) }}</p>
            @if ($reviewDue !== null)
                <p class="text-base text-gray-700 dark:text-gray-200">{{ __('partners.review.due', ['date' => $reviewDue]) }}</p>
            @endif
            @if ($checking !== [])
                <h2 class="mt-2 font-semibold text-gray-950 dark:text-white">{{ __('partners.review.checking') }}</h2>
                <ul class="list-disc ps-5 text-gray-700 dark:text-gray-200">
                    @foreach ($checking as $label)
                        <li>{{ $label }}</li>
                    @endforeach
                </ul>
            @endif
            @if (is_string($supportEmail) && $supportEmail !== '')
                <p><a class="pc-link" href="mailto:{{ $supportEmail }}">{{ __('partners.review.ask') }}</a></p>
            @endif
        </div>
    </x-filament::section>
@elseif ($rejected !== null)
    <x-filament::section class="mb-6">
        <div class="grid gap-2" data-help="partners.portal.review_status">
            <h2 class="text-base font-semibold text-gray-950 dark:text-white">{{ __('partners.review.rejected_title') }}</h2>
            <p class="text-gray-700 dark:text-gray-200">{{ __('partners.review.rejected_reason', ['reason' => $rejected['reason']]) }}</p>
            @if ($rejected['message'] !== '')
                <p class="whitespace-pre-line text-gray-700 dark:text-gray-200">{{ $rejected['message'] }}</p>
            @endif
            @if ($rejected['open'])
                @if ($canManage)
                    <div><x-filament::button wire:click="startAgain">{{ __('partners.review.start_again') }}</x-filament::button></div>
                @endif
            @else
                <p class="text-gray-700 dark:text-gray-200">{{ __('partners.review.start_again_on', ['date' => $rejected['date']]) }}</p>
            @endif
            @error('partner')
                <p class="text-sm font-medium text-danger-600 dark:text-danger-400" role="alert">{{ $message }}</p>
            @enderror
            @if (is_string($supportEmail) && $supportEmail !== '')
                <p><a class="pc-link" href="mailto:{{ $supportEmail }}">{{ __('partners.review.ask') }}</a></p>
            @endif
        </div>
    </x-filament::section>
@elseif ($changes !== [])
    <x-filament::section class="mb-6">
        <div class="grid gap-2" data-help="partners.portal.review_status">
            <h2 class="text-base font-semibold text-gray-950 dark:text-white">{{ __('partners.review.changes') }}</h2>
            <ul class="list-disc ps-5 text-gray-700 dark:text-gray-200">
                @foreach ($changes as $change)
                    <li><span class="font-medium text-gray-950 dark:text-white">{{ $change['label'] }}</span>: {{ $change['note'] }}</li>
                @endforeach
            </ul>
            @if ($changesMessage !== null)
                <p class="whitespace-pre-line text-gray-700 dark:text-gray-200">{{ $changesMessage }}</p>
            @endif
            <p class="text-gray-700 dark:text-gray-200">{{ __('partners.review.changes_then_send') }}</p>
            @if (is_string($supportEmail) && $supportEmail !== '')
                <p><a class="pc-link" href="mailto:{{ $supportEmail }}">{{ __('partners.review.ask') }}</a></p>
            @endif
        </div>
    </x-filament::section>
@endif
