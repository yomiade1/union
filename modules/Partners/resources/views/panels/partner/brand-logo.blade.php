{{--
    A brand's logo (S4.18, ADR-033, ADR-041): the current logo at 128 px with an
    empty alt (the name is beside it), or the initials tile, and a native
    multipart form posted to partners.brands.logo. No Livewire or JavaScript.
--}}
@php($problems = $problems ?? new \Illuminate\Support\MessageBag)
<x-filament::section :heading="__('partners.brands.logo')">
    <div class="fi-partner-checklist grid gap-6">
        @if ($problems->has('logo'))
            <div class="rounded-xl bg-white p-4 ring-2 ring-danger-600 dark:bg-gray-900" role="alert" aria-labelledby="logo-errors-title" tabindex="-1" autofocus data-error-summary>
                <h2 id="logo-errors-title" class="text-base font-semibold text-gray-950 dark:text-white">{{ __('core.ui.error_summary.title') }}</h2>
                <p class="mt-1"><a class="font-medium text-danger-700 underline dark:text-danger-400" href="#logo">{{ $problems->first('logo') }}</a></p>
            </div>
        @endif

        <div class="flex flex-wrap items-center gap-4">
            @if ($url !== null)
                <img src="{{ $url }}" alt="" width="128" height="128" class="fi-partner-brand-logo">
            @else
                <span class="fi-partner-brand-tile fi-partner-brand-tile-lg" aria-hidden="true">{{ $initials }}</span>
            @endif
            <p class="text-base font-semibold text-gray-950 dark:text-white">{{ $name }}</p>
        </div>

        <form method="post" action="{{ $action }}" enctype="multipart/form-data" class="grid gap-4" novalidate>
            @csrf
            <div class="grid gap-2">
                <label for="logo" class="text-sm font-medium text-gray-950 dark:text-white">{{ __('partners.brands.choose_logo') }}</label>
                <p id="logo-hint" class="text-sm text-gray-600 dark:text-gray-300">{{ __('partners.brands.logo_hint', ['mb' => $mb]) }}</p>
                @if ($problems->has('logo'))
                    <p id="logo-error" class="text-sm font-medium text-danger-700 dark:text-danger-400">{{ $problems->first('logo') }}</p>
                @endif
                <input id="logo" name="logo" type="file" accept="{{ $accept }}" required
                    aria-describedby="logo-hint{{ $problems->has('logo') ? ' logo-error' : '' }}"
                    @if ($problems->has('logo')) aria-invalid="true" @endif
                    class="block min-h-11 w-full rounded-lg text-sm text-gray-950 ring-1 ring-gray-950/10 file:me-4 file:min-h-11 file:rounded-s-lg file:border-0 file:bg-gray-100 file:px-4 file:font-medium file:text-gray-950 focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-600 dark:text-white dark:ring-white/20 dark:file:bg-white/10 dark:file:text-white">
            </div>
            <div>
                <x-filament::button type="submit" class="min-h-11">{{ __('partners.brands.upload_logo') }}</x-filament::button>
            </div>
        </form>
    </div>
</x-filament::section>
