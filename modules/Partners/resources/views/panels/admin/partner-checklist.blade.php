{{--
    One partner for staff (S4.24, PARTNERS §14): details, flags, the setup
    checklist with Waive on waivable tasks, documents, identity checks,
    agreement signatures and the team. The agreement task is the partner's own.
--}}
@php($card = 'rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10')
@php($h2 = 'text-base font-semibold text-gray-950 dark:text-white')
@php($muted = 'text-sm text-gray-600 dark:text-gray-300')
@php($link = 'fi-link inline-flex min-h-11 items-center font-medium text-primary-700 underline dark:text-primary-400')
<div class="fi-partner-admin grid gap-6">
    <section class="{{ $card }}" aria-labelledby="partner-details">
        <h2 id="partner-details" class="{{ $h2 }}">{{ __('partners.admin.partners.details') }}</h2>
        <dl class="mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($details as $row)
                <div class="min-w-0">
                    <dt class="{{ $muted }}">{{ $row['label'] }}</dt>
                    <dd class="mt-1 break-words font-medium text-gray-950 dark:text-white">{{ $row['value'] }}</dd>
                </div>
            @endforeach
        </dl>
    </section>

    <section class="{{ $card }}" aria-labelledby="partner-flags">
        <h2 id="partner-flags" class="{{ $h2 }}">{{ __('partners.admin.partners.flags') }}</h2>
        @if ($flags === [])
            <p class="mt-2 {{ $muted }}">{{ __('partners.admin.partners.no_flags') }}</p>
        @else
            <ul class="mt-2 grid gap-2">
                @foreach ($flags as $flag)
                    <li class="flex flex-wrap items-center gap-2">
                        <x-filament::badge color="warning">{{ $flag['label'] }}</x-filament::badge>
                        <span class="{{ $muted }}">{{ $flag['at'] }}</span>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>

    <section class="{{ $card }}" aria-labelledby="partner-checklist">
        <h2 id="partner-checklist" class="{{ $h2 }}">{{ __('partners.admin.partners.checklist') }}</h2>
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
                                @if ($task['due'] !== null)
                                    <span class="{{ $muted }}">{{ __('partners.admin.partners.due', ['date' => $task['due']]) }}</span>
                                @endif
                                @if ($task['earlyReview'] !== null)
                                    <span class="{{ $muted }}">{{ __('partners.admin.partners.early_review', ['date' => $task['earlyReview']]) }}</span>
                                @endif
                            </p>
                            @if ($task['byStaff'])
                                <p class="mt-1 {{ $muted }}">{{ __('partners.admin.partners.by_staff') }}</p>
                            @endif
                            @if ($task['note'] !== null)
                                <p class="mt-1 text-sm text-gray-700 dark:text-gray-200">{{ $task['note'] }}</p>
                            @endif
                            @if ($task['partnersOwn'])
                                <p class="mt-1 {{ $muted }}">{{ __('partners.admin.partners.partners_own') }}</p>
                            @endif
                        </div>
                        @if ($task['waive'])
                            <div class="shrink-0">{{ ($this->waiveAction)(['key' => $task['key']]) }}</div>
                        @endif
                        @if ($task['reset'])
                            <div class="shrink-0">{{ ($this->resetCheckAction)(['key' => $task['key']]) }}</div>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif
    </section>

    <section class="{{ $card }}" aria-labelledby="partner-documents">
        <h2 id="partner-documents" class="{{ $h2 }}">{{ __('partners.admin.partners.documents') }}</h2>
        @if ($documents === [])
            <p class="mt-2 {{ $muted }}">{{ __('partners.admin.partners.no_documents') }}</p>
        @else
            <ul class="mt-2 grid gap-2">
                @foreach ($documents as $document)
                    <li class="flex flex-wrap items-center gap-x-3">
                        <span class="font-medium text-gray-950 dark:text-white">{{ $document['label'] }}</span>
                        @if ($document['expires'] !== null)
                            <span class="{{ $muted }}">{{ __('partners.admin.partners.expires', ['date' => $document['expires']]) }}</span>
                        @endif
                        @if ($document['url'] !== null)
                            <a class="{{ $link }}" href="{{ $document['url'] }}">{{ __('partners.admin.partners.download') }}<span class="sr-only">: {{ $document['label'] }}</span></a>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif
    </section>

    <section class="{{ $card }}" aria-labelledby="partner-checks">
        <h2 id="partner-checks" class="{{ $h2 }}">{{ __('partners.admin.partners.checks') }}</h2>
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

    <section class="{{ $card }}" aria-labelledby="partner-signatures">
        <h2 id="partner-signatures" class="{{ $h2 }}">{{ __('partners.admin.partners.signatures') }}</h2>
        @if ($signatures === [])
            <p class="mt-2 {{ $muted }}">{{ __('partners.admin.partners.no_signatures') }}</p>
        @else
            <ul class="mt-2 grid gap-2">
                @foreach ($signatures as $signature)
                    <li class="flex flex-wrap items-center gap-x-3">
                        <span class="text-gray-950 dark:text-white">{{ __('partners.admin.partners.signature', ['version' => $signature['version'], 'name' => $signature['name'], 'date' => $signature['date']]) }}</span>
                        @if ($signature['url'] !== null)
                            <a class="{{ $link }}" href="{{ $signature['url'] }}">{{ __('partners.admin.partners.signed_copy') }}<span class="sr-only">: {{ $signature['version'] }}</span></a>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif
    </section>

    <section class="{{ $card }}" aria-labelledby="partner-team">
        <h2 id="partner-team" class="{{ $h2 }}">{{ __('partners.admin.partners.team') }}</h2>
        @if ($team === [])
            <p class="mt-2 {{ $muted }}">{{ __('partners.admin.partners.no_team') }}</p>
        @else
            <ul class="mt-2 grid gap-2">
                @foreach ($team as $person)
                    <li class="flex flex-wrap items-center gap-x-3">
                        <span class="font-medium text-gray-950 dark:text-white">{{ $person['name'] }}</span>
                        <span class="text-gray-700 dark:text-gray-200">{{ $person['role'] }}</span>
                        <span class="{{ $muted }}">{{ $person['email'] }} · {{ $person['status'] }}</span>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
</div>
