{{--
    Bulk location import, step 3 (S4.21): totals, the first rows with what
    saving does to each, and plain forms to save or discard.
--}}
<x-filament-panels::page>
    @if ($preview === null)
        <div class="rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10" role="alert">
            <p class="text-gray-950 dark:text-white">{{ __('partners.locations.import.errors.gone') }}</p>
            <a href="{{ $restart }}" class="mt-4 inline-flex min-h-11 items-center font-semibold text-primary-700 underline dark:text-primary-400">{{ __('partners.locations.import.restart') }}</a>
        </div>
    @else
        @if ($saveErrors->isNotEmpty() || $overLimit)
            <div class="rounded-xl bg-white p-6 shadow-sm ring-2 ring-danger-600 dark:bg-gray-900" role="alert" tabindex="-1" autofocus data-error-summary>
                <p class="font-medium text-danger-700 dark:text-danger-400">{{ $saveErrors->first() ?: __('partners.locations.import.errors.max', ['max' => number_format($max)]) }}</p>
            </div>
        @endif

        <div class="rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
            <p class="text-lg font-semibold text-gray-950 dark:text-white">{{ implode(' · ', [
                trans_choice('partners.locations.import.totals.new', $preview->totals['new'], ['count' => $preview->totals['new']]),
                trans_choice('partners.locations.import.totals.update', $preview->totals['update'], ['count' => $preview->totals['update']]),
                trans_choice('partners.locations.import.totals.duplicate', $preview->totals['duplicate'], ['count' => $preview->totals['duplicate']]),
                trans_choice('partners.locations.import.totals.problem', $preview->totals['problem'], ['count' => $preview->totals['problem']]),
            ]) }}</p>
            <p class="mt-1 text-sm text-gray-600 dark:text-gray-300">{{ __('partners.locations.import.skipped_note') }}</p>

            <div class="mt-6 flex flex-wrap items-center gap-3">
                @if ($preview->saving() > 0)
                    <form method="post" action="{{ $save }}">
                        @csrf
                        <button type="submit" class="fi-btn fi-color-primary fi-btn-color-primary fi-size-md fi-btn-size-md inline-flex min-h-11 items-center justify-center gap-1.5 rounded-lg bg-primary-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-primary-500 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-500/50 dark:bg-primary-500 dark:hover:bg-primary-400">
                            {{ trans_choice('partners.locations.import.save_button', $preview->saving(), ['count' => number_format($preview->saving())]) }}
                        </button>
                    </form>
                @else
                    <p class="text-sm font-medium text-gray-950 dark:text-white">{{ __('partners.locations.import.nothing') }}</p>
                @endif
                <a href="{{ $mapUrl }}" class="inline-flex min-h-11 items-center rounded-lg px-1 text-sm font-semibold text-primary-700 underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-600 dark:text-primary-400">{{ __('partners.locations.import.change_columns') }}</a>
                <form method="post" action="{{ $discard }}">
                    @csrf
                    <button type="submit" class="inline-flex min-h-11 items-center rounded-lg px-1 text-sm font-semibold text-danger-700 underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-600 dark:text-danger-400">
                        {{ __('partners.locations.import.discard_button') }}
                    </button>
                </form>
            </div>
        </div>

        <div class="overflow-x-auto rounded-xl bg-white shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10" tabindex="0" role="region" aria-labelledby="import-preview-caption">
            <table class="w-full divide-y divide-gray-200 text-start text-sm dark:divide-white/5">
                <caption id="import-preview-caption" class="p-4 text-start text-sm text-gray-600 dark:text-gray-300">
                    {{ __('partners.locations.import.showing', ['count' => number_format(count($preview->rows)), 'total' => number_format($preview->total)]) }}
                </caption>
                <thead>
                    <tr>
                        <th scope="col" class="px-4 py-2 text-start font-semibold text-gray-950 dark:text-white">{{ __('partners.locations.import.row') }}</th>
                        <th scope="col" class="px-4 py-2 text-start font-semibold text-gray-950 dark:text-white">{{ __('partners.locations.name') }}</th>
                        <th scope="col" class="px-4 py-2 text-start font-semibold text-gray-950 dark:text-white">{{ __('partners.locations.state') }}</th>
                        <th scope="col" class="px-4 py-2 text-start font-semibold text-gray-950 dark:text-white">{{ __('partners.locations.import.result') }}</th>
                        <th scope="col" class="px-4 py-2 text-start font-semibold text-gray-950 dark:text-white">{{ __('partners.locations.import.problem') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200 dark:divide-white/5">
                    @foreach ($preview->rows as $number => $result)
                        <tr>
                            <td class="whitespace-nowrap px-4 py-2 text-gray-700 dark:text-gray-200">{{ $number }}</td>
                            <td class="px-4 py-2 text-gray-950 dark:text-white">{{ $result->name !== '' ? $result->name : '—' }}</td>
                            <td class="whitespace-nowrap px-4 py-2 text-gray-700 dark:text-gray-200">{{ $result->state !== null ? \Modules\Orgs\Support\NigerianStates::name($result->state) : '—' }}</td>
                            <td class="whitespace-nowrap px-4 py-2">
                                <x-filament::badge :color="$result->outcome->colour()">
                                    {{ $result->outcome->label() }}
                                </x-filament::badge>
                            </td>
                            <td class="px-4 py-2 text-gray-700 dark:text-gray-200">{{ implode(' ', array_map(fn ($problem) => $problem->label(), $result->problems)) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</x-filament-panels::page>
