{{--
    Bulk location import, step 2 (S4.21): the first rows of the file (escaped)
    and a native select per location detail, posted as a plain form to
    partners.locations.import.map.
--}}
<x-filament-panels::page>
    @if ($gone)
        <div class="rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10" role="alert">
            <p class="text-gray-950 dark:text-white">{{ __('partners.locations.import.errors.gone') }}</p>
            <a href="{{ $restart }}" class="mt-4 inline-flex min-h-11 items-center font-semibold text-primary-700 underline dark:text-primary-400">{{ __('partners.locations.import.restart') }}</a>
        </div>
    @else
        @if ($mapErrors->isNotEmpty())
            <div class="rounded-xl bg-white p-6 shadow-sm ring-2 ring-danger-600 dark:bg-gray-900" role="alert" aria-labelledby="map-errors-title" tabindex="-1" autofocus data-error-summary>
                <h2 id="map-errors-title" class="text-base font-semibold text-gray-950 dark:text-white">{{ __('core.ui.error_summary.title') }}</h2>
                <ul class="mt-2 list-disc ps-5">
                    @foreach ($mapErrors->keys() as $field)
                        <li><a class="font-medium text-danger-700 underline dark:text-danger-400" href="#column-{{ $field }}">{{ $mapErrors->first($field) }}</a></li>
                    @endforeach
                </ul>
            </div>
        @endif

        <div class="overflow-x-auto rounded-xl bg-white shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10" tabindex="0" role="region" aria-labelledby="import-rows-caption">
            <table class="w-full divide-y divide-gray-200 text-start text-sm dark:divide-white/5">
                <caption id="import-rows-caption" class="p-4 text-start text-base font-semibold text-gray-950 dark:text-white">{{ __('partners.locations.import.first_rows') }}</caption>
                <thead>
                    <tr>
                        @foreach ($columns as $label)
                            <th scope="col" class="whitespace-nowrap px-4 py-2 text-start font-semibold text-gray-950 dark:text-white">{{ $label }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200 dark:divide-white/5">
                    @foreach ($rows as $row)
                        <tr>
                            @foreach ($columns as $index => $label)
                                <td class="whitespace-nowrap px-4 py-2 text-gray-700 dark:text-gray-200">{{ $row[$index] ?? '' }}</td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <form method="post" action="{{ $action }}" class="rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10" novalidate>
            @csrf
            <h2 class="text-base font-semibold text-gray-950 dark:text-white">{{ __('partners.locations.import.columns_title') }}</h2>
            <p class="mt-1 text-sm text-gray-600 dark:text-gray-300">{{ __('partners.locations.import.columns_intro') }}</p>
            <div class="mt-6 grid gap-6 sm:grid-cols-2">
                @foreach ($fields as $field)
                    @php($key = $field->value)
                    <div class="grid gap-2">
                        <label for="column-{{ $key }}" class="text-sm font-medium text-gray-950 dark:text-white">
                            {{ $field->label() }}@unless ($field->required()) <span class="font-normal text-gray-600 dark:text-gray-300">{{ __('partners.locations.import.optional') }}</span>@endunless
                        </label>
                        @if ($mapErrors->has($key))
                            <p id="column-{{ $key }}-error" class="text-sm font-medium text-danger-700 dark:text-danger-400">{{ $mapErrors->first($key) }}</p>
                        @endif
                        <select id="column-{{ $key }}" name="columns[{{ $key }}]"
                            @if ($field->required()) required @endif
                            @if ($mapErrors->has($key)) aria-invalid="true" aria-describedby="column-{{ $key }}-error" @endif
                            class="block min-h-11 w-full rounded-lg border-none bg-white px-3 text-sm text-gray-950 ring-1 ring-gray-950/10 focus-visible:ring-2 focus-visible:ring-primary-600 dark:bg-white/5 dark:text-white dark:ring-white/20">
                            <option value="">{{ __('partners.locations.import.column_none') }}</option>
                            @foreach ($columns as $index => $label)
                                <option value="{{ $index }}" @selected($selected[$key] === (string) $index)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                @endforeach
            </div>
            <div class="mt-6">
                <button type="submit" class="fi-btn fi-color-primary fi-btn-color-primary fi-size-md fi-btn-size-md inline-flex min-h-11 items-center justify-center gap-1.5 rounded-lg bg-primary-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-primary-500 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-500/50 dark:bg-primary-500 dark:hover:bg-primary-400">
                    {{ __('partners.locations.import.check_button') }}
                </button>
            </div>
        </form>

        <form method="post" action="{{ $discard }}">
            @csrf
            <button type="submit" class="inline-flex min-h-11 items-center rounded-lg px-1 text-sm font-semibold text-danger-700 underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-600 dark:text-danger-400">
                {{ __('partners.locations.import.discard_button') }}
            </button>
        </form>
    @endif
</x-filament-panels::page>
