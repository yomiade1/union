{{--
    One change request after going live (S5.07, PARTNERS §11): what the
    business asked to change, now and asked for, or the new location.
--}}
@php($card = 'rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10')
@php($muted = 'text-sm text-gray-600 dark:text-gray-300')
<div class="grid gap-6">
    <section class="{{ $card }}" aria-labelledby="change-status">
        <h2 id="change-status" class="sr-only">{{ __('partners.admin.changes.columns.status') }}</h2>
        <p class="flex flex-wrap items-center gap-2">
            <x-filament::badge :color="$colour">{{ $status }}</x-filament::badge>
            <span class="{{ $muted }}">{{ $askedBy }} · {{ $askedOn }}</span>
        </p>
        @if ($decided !== null)
            <p class="mt-2 text-gray-950 dark:text-white">{{ $decided }}</p>
        @endif
        @if ($note !== null)
            <p class="mt-2 {{ $muted }}">{{ __('partners.admin.changes.decline_note', ['note' => $note]) }}</p>
        @endif
    </section>

    <section class="{{ $card }}" aria-labelledby="change-what">
        @if ($location !== null)
            <h2 id="change-what" class="text-base font-semibold text-gray-950 dark:text-white">{{ __('partners.changes.new_location', ['state' => $location['state']]) }}</h2>
            <dl class="mt-4 grid gap-4 sm:grid-cols-2">
                <div>
                    <dt class="{{ $muted }}">{{ __('partners.admin.changes.location') }}</dt>
                    <dd class="text-gray-950 dark:text-white">{{ $location['name'] }}</dd>
                    <dd class="{{ $muted }}">{{ $location['address'] }}</dd>
                    @if ($location['lga'] !== null)
                        <dd class="{{ $muted }}">{{ $location['lga'] }}, {{ $location['state'] }}</dd>
                    @endif
                </div>
            </dl>
        @else
            <h2 id="change-what" class="text-base font-semibold text-gray-950 dark:text-white">{{ __('partners.admin.changes.columns.what') }}</h2>
            <div class="mt-4 overflow-x-auto">
                <table class="w-full text-start text-sm">
                    <thead>
                        <tr class="text-gray-600 dark:text-gray-300">
                            <th scope="col" class="py-2 pe-4 text-start font-medium">{{ __('partners.admin.changes.field') }}</th>
                            <th scope="col" class="py-2 pe-4 text-start font-medium">{{ __('partners.admin.changes.before') }}</th>
                            <th scope="col" class="py-2 text-start font-medium">{{ __('partners.admin.changes.after') }}</th>
                        </tr>
                    </thead>
                    <tbody class="text-gray-950 dark:text-white">
                        @foreach ($rows as $row)
                            <tr class="border-t border-gray-200 dark:border-white/10">
                                <th scope="row" class="py-2 pe-4 text-start font-medium">{{ $row['label'] }}</th>
                                <td class="py-2 pe-4 [overflow-wrap:anywhere]">{{ $row['before'] }}</td>
                                <td class="py-2 [overflow-wrap:anywhere]">{{ $row['after'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>
</div>
