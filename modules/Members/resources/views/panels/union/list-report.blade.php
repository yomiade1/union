{{--
    Problem rows of a member list report: row numbers and problem names only, never cell values.
    $problems: list of {row, label}; $total: problems counted in the whole file.
--}}
<div class="rounded-xl bg-white p-4 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
    <h2 class="text-base font-semibold text-gray-950 dark:text-white">{{ __('members.lists.problems_title') }}</h2>
    @if ($problems === [])
        <p class="mt-2 text-sm text-gray-700 dark:text-gray-200">{{ __('members.lists.problems_none') }}</p>
    @else
        @if ($total > count($problems))
            <p class="mt-2 text-sm text-gray-700 dark:text-gray-200">{{ __('members.lists.problems_first', ['count' => count($problems)]) }}</p>
        @endif
        <ul class="mt-2 divide-y divide-gray-200 text-sm dark:divide-white/5">
            @foreach ($problems as $problem)
                <li class="py-2 text-gray-700 dark:text-gray-200">{{ __('members.lists.problem_row', ['row' => $problem['row'], 'problem' => $problem['label']]) }}</li>
            @endforeach
        </ul>
    @endif
</div>
