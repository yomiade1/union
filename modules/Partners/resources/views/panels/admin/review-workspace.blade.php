{{--
    The reviewer workspace (S5.04, PARTNERS §5 Stage 5): one screen with the
    partner's details, flags, checks, tasks, bank account, agreement, first
    deals, the review checklist (saved on change) and history.
--}}
@php($card = 'rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10')
@php($h2 = 'text-base font-semibold text-gray-950 dark:text-white')
@php($muted = 'text-sm text-gray-600 dark:text-gray-300')
@php($link = 'fi-link inline-flex min-h-11 items-center font-medium text-primary-700 underline dark:text-primary-400')
<div class="fi-partner-review grid gap-6">
    <section class="{{ $card }}" aria-labelledby="review-round">
        <h2 id="review-round" class="sr-only">{{ __('partners.admin.review.round_title') }}</h2>
        <p class="flex flex-wrap items-center gap-2">
            <x-filament::badge color="info">{{ $review['status'] }}</x-filament::badge>
            <span class="text-gray-950 dark:text-white">{{ __('partners.admin.review.round', ['round' => $review['round']]) }}</span>
            <x-filament::badge :color="$review['overdue'] ? 'danger' : 'gray'">{{ $review['due'] }}</x-filament::badge>
            <span class="{{ $muted }}">{{ __('partners.admin.review.reviewer', ['name' => $review['reviewer']]) }}</span>
        </p>
        @if ($review['firstApproval'] !== null && $review['open'])
            <p class="mt-2 font-medium text-gray-950 dark:text-white">{{ __('partners.admin.review.waiting_second', ['name' => $review['firstApproval']]) }}</p>
        @endif
        @if ($review['open'] && ! $mayWork)
            <p class="mt-2 {{ $muted }}">{{ __('partners.admin.review.not_yours') }}</p>
        @endif
    </section>

    <section class="{{ $card }}" aria-labelledby="review-details">
        <h2 id="review-details" class="{{ $h2 }}">{{ __('partners.admin.partners.details') }}</h2>
        <dl class="mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($details as $row)
                <div class="min-w-0">
                    <dt class="{{ $muted }}">{{ $row['label'] }}</dt>
                    <dd class="mt-1 break-words font-medium text-gray-950 dark:text-white">{{ $row['value'] }}</dd>
                </div>
            @endforeach
        </dl>
    </section>

    <section class="{{ $card }}" aria-labelledby="review-flags">
        <h2 id="review-flags" class="{{ $h2 }}">{{ __('partners.admin.partners.flags') }}</h2>
        @if ($flags === [])
            <p class="mt-2 {{ $muted }}">{{ __('partners.admin.partners.no_flags') }}</p>
        @else
            <ul class="mt-2 grid gap-2">
                @foreach ($flags as $flag)
                    <li class="flex flex-wrap items-center gap-2">
                        <x-filament::badge color="warning">{{ $flag['label'] }}</x-filament::badge>
                        <span class="{{ $muted }}">{{ $flag['at'] }}</span>
                        @if ($flag['detail'] !== '')
                            <span class="text-sm text-gray-700 dark:text-gray-200">{{ $flag['detail'] }}</span>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif
    </section>

    <section class="{{ $card }}" aria-labelledby="review-checks">
        <h2 id="review-checks" class="{{ $h2 }}">{{ __('partners.admin.partners.checks') }}</h2>
        @if ($checks === [])
            <p class="mt-2 {{ $muted }}">{{ __('partners.admin.partners.no_checks') }}</p>
        @else
            <ul class="mt-2 divide-y divide-gray-950/5 dark:divide-white/10">
                @foreach ($checks as $check)
                    <li class="py-3">
                        <p class="font-medium text-gray-950 dark:text-white">{{ $check['type'] }} · {{ $check['status'] }}</p>
                        <p class="{{ $muted }}">{{ __('partners.admin.partners.check_line', ['score' => $check['score'], 'date' => $check['date']]) }}</p>
                        @if ($check['details'] !== [])
                            <ul class="mt-1 list-disc ps-5 text-sm text-gray-700 dark:text-gray-200">
                                @foreach ($check['details'] as $line)
                                    <li class="break-words">{{ $line }}</li>
                                @endforeach
                            </ul>
                        @endif
                    </li>
                @endforeach
            </ul>
            @unless ($seesChecks)
                <p class="mt-2 {{ $muted }}">{{ __('partners.admin.partners.checks_hidden') }}</p>
            @endunless
        @endif
    </section>

    <section class="{{ $card }}" aria-labelledby="review-tasks">
        <h2 id="review-tasks" class="{{ $h2 }}">{{ __('partners.admin.review.tasks') }}</h2>
        @if ($tasks === [])
            <p class="mt-2 {{ $muted }}">{{ __('partners.admin.partners.no_tasks') }}</p>
        @else
            <ul class="mt-2 divide-y divide-gray-950/5 dark:divide-white/10">
                @foreach ($tasks as $task)
                    <li class="flex flex-wrap items-start justify-between gap-3 py-3">
                        <div class="min-w-0 grow">
                            <p class="font-semibold text-gray-950 dark:text-white">{{ $task['label'] }}</p>
                            <p class="mt-1 flex flex-wrap items-center gap-2">
                                <x-filament::badge :color="$task['done'] ? 'success' : 'gray'">{{ $task['status'] }}</x-filament::badge>
                                @if ($task['document'] !== null)
                                    <a class="{{ $link }}" href="{{ $task['document'] }}">{{ __('partners.admin.partners.download') }}<span class="sr-only">: {{ $task['label'] }}</span></a>
                                @endif
                            </p>
                            @if ($task['note'] !== null)
                                <p class="mt-1 text-sm text-gray-700 dark:text-gray-200">{{ $task['note'] }}</p>
                            @endif
                        </div>
                        @if ($task['decide'])
                            <div class="flex shrink-0 flex-wrap gap-2">
                                {{ ($this->passTaskAction)(['key' => $task['key']]) }}
                                {{ ($this->failTaskAction)(['key' => $task['key']]) }}
                            </div>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif
    </section>

    <section class="{{ $card }}" aria-labelledby="review-bank">
        <h2 id="review-bank" class="{{ $h2 }}">{{ __('partners.admin.review.bank') }}</h2>
        @if ($bank === null)
            <p class="mt-2 {{ $muted }}">{{ __('partners.admin.review.no_bank') }}</p>
        @else
            <p class="mt-2 text-gray-950 dark:text-white">{{ __('partners.admin.review.bank_line', ['bank' => $bank['bank'], 'last4' => $bank['last4'], 'score' => $bank['score']]) }}</p>
            <p class="mt-1 flex flex-wrap items-center gap-2">
                <x-filament::badge color="gray">{{ $bank['status'] }}</x-filament::badge>
                @if ($bank['letter'] !== null)
                    <a class="{{ $link }}" href="{{ $bank['letter'] }}">{{ __('partners.admin.review.letter') }}</a>
                @endif
            </p>
            @if ($bank['decide'])
                <div class="mt-2 flex flex-wrap gap-2">
                    {{ ($this->passTaskAction)(['key' => $bank['key']]) }}
                    {{ ($this->failTaskAction)(['key' => $bank['key']]) }}
                </div>
            @endif
        @endif
    </section>

    <section class="{{ $card }}" aria-labelledby="review-agreement">
        <h2 id="review-agreement" class="{{ $h2 }}">{{ __('partners.admin.review.agreement') }}</h2>
        @if ($signatures === [])
            <p class="mt-2 {{ $muted }}">{{ __('partners.admin.partners.no_signatures') }}</p>
        @else
            <ul class="mt-2 grid gap-2">
                @foreach ($signatures as $signature)
                    <li class="text-gray-950 dark:text-white">{{ __('partners.admin.partners.signature', ['version' => $signature['version'], 'name' => $signature['name'], 'date' => $signature['date']]) }}</li>
                @endforeach
            </ul>
        @endif
    </section>

    <section class="{{ $card }}" aria-labelledby="review-deals">
        <h2 id="review-deals" class="{{ $h2 }}">{{ __('partners.admin.review.deals') }}</h2>
        @if ($deals === null)
            <p class="mt-2 {{ $muted }}">{{ __('partners.admin.review.no_deals') }}</p>
        @else
            <div class="mt-2">{{ $deals }}</div>
        @endif
    </section>

    <section class="{{ $card }}" aria-labelledby="review-checklist">
        <h2 id="review-checklist" class="{{ $h2 }}">{{ __('partners.admin.review.checklist') }}</h2>
        @if ($items === [])
            <p class="mt-2 {{ $muted }}">{{ __('partners.admin.review_items.none') }}</p>
        @else
            <ul class="mt-2 divide-y divide-gray-950/5 dark:divide-white/10">
                @foreach ($items as $item)
                    <li class="py-3" wire:key="item-{{ $item['key'] }}">
                        <fieldset @disabled(! $mayWork)>
                            <legend class="font-semibold text-gray-950 dark:text-white">{{ $item['label'] }}</legend>
                            @if ($item['help'] !== '')
                                <p class="mt-1 {{ $muted }}">{{ $item['help'] }}</p>
                            @endif
                            <div class="mt-2 flex flex-wrap gap-4">
                                @foreach (['pass' => __('partners.admin.review.pass'), 'fail' => __('partners.admin.review.fail')] as $value => $text)
                                    <label class="inline-flex min-h-11 items-center gap-2 text-gray-950 dark:text-white">
                                        <input type="radio" class="fi-radio-input" name="answer-{{ $item['key'] }}" value="{{ $value }}" wire:model.live="answers.{{ $item['key'] }}.result">
                                        {{ $text }}
                                    </label>
                                @endforeach
                            </div>
                            <label class="mt-2 block text-sm font-medium text-gray-950 dark:text-white" for="note-{{ $item['key'] }}">{{ __('partners.admin.review.note') }}</label>
                            <textarea id="note-{{ $item['key'] }}" rows="2" maxlength="500" class="fi-input mt-1 block w-full rounded-lg border-gray-300 dark:border-white/10 dark:bg-white/5"
                                wire:model.blur="answers.{{ $item['key'] }}.note" aria-describedby="note-hint-{{ $item['key'] }}"></textarea>
                            <p id="note-hint-{{ $item['key'] }}" class="mt-1 {{ $muted }}">{{ __('partners.admin.review.note_hint') }}</p>
                            @error('answers.'.$item['key'].'.note')
                                <p class="mt-1 text-sm text-danger-600 dark:text-danger-400" role="alert">{{ $message }}</p>
                            @enderror
                        </fieldset>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>

    <section class="{{ $card }}" aria-labelledby="review-history">
        <h2 id="review-history" class="{{ $h2 }}">{{ __('partners.admin.review.history') }}</h2>
        @if ($history === [])
            <p class="mt-2 {{ $muted }}">{{ __('partners.admin.review.no_history') }}</p>
        @else
            <ul class="mt-2 grid gap-2">
                @foreach ($history as $round)
                    <li class="text-gray-950 dark:text-white">
                        {{ __('partners.admin.review.history_line', ['round' => $round['round'], 'decision' => $round['decision'], 'date' => $round['date'], 'name' => $round['reviewer']]) }}
                        @if ($round['reason'] !== null)
                            <span class="{{ $muted }}">· {{ $round['reason'] }}</span>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif
        <h3 class="mt-4 text-sm font-semibold text-gray-950 dark:text-white">{{ __('partners.admin.review.activity') }}</h3>
        <ul class="mt-2 grid gap-1 text-sm">
            @foreach ($activity as $entry)
                <li><span class="text-gray-950 dark:text-white">{{ $entry['action'] }}</span> <span class="{{ $muted }}">{{ $entry['date'] }}</span></li>
            @endforeach
        </ul>
    </section>
</div>
