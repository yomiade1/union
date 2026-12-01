{{--
    One partner agreement version on the Agreement page (S4.23): who signed
    it, the plain summary, the full terms in a native details element (works
    without JavaScript) and, when not signed, the signing form or who can sign.
--}}
@php($input = 'block min-h-11 w-full max-w-md rounded-lg border-0 bg-white px-3 text-base text-gray-950 ring-1 ring-gray-950/10 focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-600 dark:bg-white/5 dark:text-white dark:ring-white/20')
@php($mine = $problems->isNotEmpty() && $oldAgreement === $agreement['ulid'])
@php($id = 'v'.$agreement['ulid'])
<div class="grid gap-4">
    @if ($agreement['signed'] !== null)
        <div role="status">
            <x-filament::callout color="success" :heading="$agreement['signed']['line']">
                @if (is_string($agreement['signed']['copy']))
                    <x-slot name="description">
                        <a class="fi-link font-medium text-primary-700 underline dark:text-primary-400" href="{{ $agreement['signed']['copy'] }}" download>{{ __('partners.agreement.download') }}</a>
                    </x-slot>
                @elseif ($agreement['signed']['copy'] === false)
                    <x-slot name="description">{{ __('partners.agreement.copy_pending') }}</x-slot>
                @endif
            </x-filament::callout>
        </div>
    @endif

    <section class="fi-agreement-text rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10" aria-labelledby="{{ $id }}-short">
        <h2 id="{{ $id }}-short" class="text-base font-semibold text-gray-950 dark:text-white">{{ __('partners.agreement.short') }}</h2>
        <div class="mt-2 text-gray-700 dark:text-gray-200">{{ $agreement['summary'] }}</div>
        <details class="mt-4">
            <summary class="pc-link inline-flex min-h-11 cursor-pointer items-center font-semibold text-primary-700 underline dark:text-primary-400">{{ __('partners.agreement.full') }}</summary>
            <div class="mt-2 text-gray-700 dark:text-gray-200">{{ $agreement['body'] }}</div>
        </details>
    </section>

    @if ($agreement['signed'] === null)
        @if ($canSign)
            <form method="post" action="{{ $signUrl }}" class="grid gap-6 rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10" aria-labelledby="{{ $id }}-sign" novalidate>
                @csrf
                <input type="hidden" name="agreement" value="{{ $agreement['ulid'] }}">
                <h2 id="{{ $id }}-sign" class="text-base font-semibold text-gray-950 dark:text-white">{{ __('partners.agreement.sign_version', ['version' => $agreement['version']]) }}</h2>
                @if ($mine && $problems->has('agreement'))
                    <p class="text-sm font-medium text-danger-700 dark:text-danger-400">{{ $problems->first('agreement') }}</p>
                @endif
                <div class="grid gap-2">
                    <label for="{{ $id }}-name" class="text-sm font-medium text-gray-950 dark:text-white">{{ __('partners.agreement.name') }}</label>
                    @if ($mine && $problems->has('signed_name'))
                        <p id="{{ $id }}-name-error" class="text-sm font-medium text-danger-700 dark:text-danger-400">{{ $problems->first('signed_name') }}</p>
                    @endif
                    <input id="{{ $id }}-name" name="signed_name" type="text" maxlength="150" required autocomplete="name"
                        value="{{ $mine ? $oldName : '' }}"
                        @if ($mine && $problems->has('signed_name')) aria-invalid="true" aria-describedby="{{ $id }}-name-error" @endif
                        class="{{ $input }}">
                </div>
                <div class="grid gap-2">
                    @if ($mine && $problems->has('agreed'))
                        <p id="{{ $id }}-agreed-error" class="text-sm font-medium text-danger-700 dark:text-danger-400">{{ $problems->first('agreed') }}</p>
                    @endif
                    <label for="{{ $id }}-agreed" class="flex min-h-11 items-center gap-3 text-gray-950 dark:text-white">
                        <input id="{{ $id }}-agreed" name="agreed" type="checkbox" value="1" required
                            @if ($mine && $problems->has('agreed')) aria-invalid="true" aria-describedby="{{ $id }}-agreed-error" @endif
                            class="h-5 w-5 rounded border-gray-400 text-primary-600 focus-visible:ring-2 focus-visible:ring-primary-600 dark:border-white/30 dark:bg-white/5">
                        <span>{{ __('partners.agreement.confirm', ['business' => $business]) }}</span>
                    </label>
                </div>
                <div>
                    <x-filament::button type="submit" class="min-h-11">{{ __('partners.agreement.button') }}</x-filament::button>
                </div>
            </form>
        @else
            <p class="text-gray-700 dark:text-gray-200">{{ __('partners.agreement.owner_only', ['business' => $business]) }}</p>
        @endif
    @endif
</div>
