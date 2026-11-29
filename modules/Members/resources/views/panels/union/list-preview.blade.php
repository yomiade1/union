{{--
    The first rows of an uploaded list, for column mapping. Cells are escaped.
    $headers: column labels; $rows: list of rows.
--}}
<div class="overflow-x-auto rounded-xl bg-white shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10" tabindex="0" role="region" aria-labelledby="list-preview-caption">
    <table class="w-full divide-y divide-gray-200 text-start text-sm dark:divide-white/5">
        <caption id="list-preview-caption" class="p-4 text-start text-base font-semibold text-gray-950 dark:text-white">{{ __('members.lists.preview') }}</caption>
        <thead>
            <tr>
                @foreach ($headers as $header)
                    <th scope="col" class="whitespace-nowrap px-4 py-2 text-start font-semibold text-gray-950 dark:text-white">{{ $header }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody class="divide-y divide-gray-200 dark:divide-white/5">
            @forelse ($rows as $row)
                <tr>
                    @foreach ($headers as $index => $header)
                        <td class="whitespace-nowrap px-4 py-2 text-gray-700 dark:text-gray-200">{{ $row[$index] ?? '' }}</td>
                    @endforeach
                </tr>
            @empty
                <tr>
                    <td colspan="{{ max(count($headers), 1) }}" class="px-4 py-2 text-gray-600 dark:text-gray-300">{{ __('members.lists.preview_empty') }}</td>
                </tr>
            @endforelse
        </tbody>
    </table>
</div>
