{{--
    An agreement version as partners will read it (S4.22): status and dates,
    then per language the summary, the full terms and "what changed". The text
    is rendered by AgreementText (escaped, then paragraphs, lists and headings).
--}}
<div class="grid gap-6">
    <dl class="grid gap-4 rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-950/5 sm:grid-cols-3 dark:bg-gray-900 dark:ring-white/10">
        <div>
            <dt class="text-sm text-gray-600 dark:text-gray-300">{{ __('partners.agreements.status') }}</dt>
            <dd class="mt-1"><x-filament::badge :color="\Modules\Partners\Panels\Admin\Resources\AgreementResource::statusColour($status)">{{ __('partners.agreements.statuses.'.$status) }}</x-filament::badge></dd>
        </div>
        <div>
            <dt class="text-sm text-gray-600 dark:text-gray-300">{{ __('partners.agreements.effective') }}</dt>
            <dd class="mt-1 font-medium text-gray-950 dark:text-white">{{ $effective }}</dd>
        </div>
        <div>
            <dt class="text-sm text-gray-600 dark:text-gray-300">{{ __('partners.agreements.requires_resign') }}</dt>
            <dd class="mt-1 font-medium text-gray-950 dark:text-white">{{ $agreement->requires_resign ? __('partners.agreements.yes') : __('partners.agreements.no') }}</dd>
        </div>
    </dl>

    @foreach ($languages as $locale => $text)
        <section class="fi-agreement-text rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10" lang="{{ $locale }}" aria-labelledby="agreement-{{ $locale }}">
            <h2 id="agreement-{{ $locale }}" class="text-lg font-semibold text-gray-950 dark:text-white">{{ $text['name'] }}</h2>
            @if ((string) $text['changes'] !== '')
                <h3 class="mt-4 font-semibold text-gray-950 dark:text-white">{{ __('partners.agreements.changes') }}</h3>
                <div class="mt-2 text-gray-700 dark:text-gray-200">{{ $text['changes'] }}</div>
            @endif
            <h3 class="mt-4 font-semibold text-gray-950 dark:text-white">{{ __('partners.agreements.summary') }}</h3>
            <div class="mt-2 text-gray-700 dark:text-gray-200">{{ $text['summary'] }}</div>
            <h3 class="mt-4 font-semibold text-gray-950 dark:text-white">{{ __('partners.agreements.body') }}</h3>
            <div class="mt-2 text-gray-700 dark:text-gray-200">{{ $text['body'] }}</div>
        </section>
    @endforeach
</div>
