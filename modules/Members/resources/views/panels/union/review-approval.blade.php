{{--
    One open approval: who sent it and why it needs a person, the full staff number with the
    list row beside it, or the payslip photo (5-minute signed URL). The only screen with the full number.
--}}
<div class="grid gap-6">
    <div class="rounded-xl bg-white p-4 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
        <dl class="grid gap-4 text-sm sm:grid-cols-2 lg:grid-cols-4">
            <div>
                <dt class="font-medium text-gray-500 dark:text-gray-400">{{ __('members.approvals.columns.branch') }}</dt>
                <dd class="text-gray-950 dark:text-white">{{ $branch }}</dd>
            </div>
            <div>
                <dt class="font-medium text-gray-500 dark:text-gray-400">{{ __('members.approvals.columns.sent') }}</dt>
                <dd class="text-gray-950 dark:text-white">{{ $method }} · {{ $sent }}</dd>
            </div>
            <div>
                <dt class="font-medium text-gray-500 dark:text-gray-400">{{ __('members.approvals.columns.why') }}</dt>
                <dd><x-filament::badge :color="$colour" class="inline-flex">{{ $reason }}</x-filament::badge></dd>
            </div>
            @if ($staffNo !== null && $staffNo !== '')
                <div>
                    <dt class="font-medium text-gray-500 dark:text-gray-400">{{ __('members.approvals.typed') }}</dt>
                    <dd class="font-mono text-gray-950 dark:text-white">{{ $staffNo }}</dd>
                </div>
            @endif
        </dl>
    </div>

    @if ($compare !== [])
        <div class="overflow-x-auto rounded-xl bg-white shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10" role="region" aria-labelledby="compare-title" tabindex="0">
            <h2 id="compare-title" class="px-4 pt-4 text-base font-semibold text-gray-950 dark:text-white">{{ __('members.approvals.compare') }}</h2>
            <table class="mt-2 w-full text-start text-sm">
                <thead>
                    <tr class="border-b border-gray-200 dark:border-white/10">
                        <th scope="col" class="px-4 py-2 text-start font-medium text-gray-500 dark:text-gray-400"><span class="sr-only">{{ __('members.approvals.field') }}</span></th>
                        <th scope="col" class="px-4 py-2 text-start font-medium text-gray-500 dark:text-gray-400">{{ __('members.approvals.they_sent') }}</th>
                        <th scope="col" class="px-4 py-2 text-start font-medium text-gray-500 dark:text-gray-400">{{ __('members.approvals.your_list') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200 dark:divide-white/5">
                    @foreach ($compare as [$label, $sentValue, $listValue])
                        <tr>
                            <th scope="row" class="px-4 py-2 text-start font-medium text-gray-700 dark:text-gray-200">{{ $label }}</th>
                            <td class="px-4 py-2 text-gray-950 dark:text-white">{{ $sentValue }}</td>
                            <td class="px-4 py-2 text-gray-950 dark:text-white">{{ $listValue }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    @if ($photo !== null)
        <figure class="rounded-xl bg-white p-4 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
            <img src="{{ $photo }}" alt="{{ __('members.approvals.payslip_alt', ['name' => $name]) }}" class="mx-auto max-h-[80vh] w-auto rounded-lg" referrerpolicy="no-referrer">
        </figure>
    @endif
</div>
