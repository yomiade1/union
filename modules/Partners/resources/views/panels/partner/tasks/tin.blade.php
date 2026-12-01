{{--
    Tax number task (S4.16, PTR-03): the number shown masked once saved, the
    name result in words, and the form; a legal name is needed first.
--}}
@php($input = 'block min-h-11 w-full max-w-xs rounded-lg border-0 bg-white px-3 text-base text-gray-950 ring-1 ring-gray-950/10 focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-600 dark:bg-white/5 dark:text-white dark:ring-white/20')

@if ($check['onFile'] !== null)
    <div class="grid gap-1">
        <p class="text-gray-700 dark:text-gray-200">{{ __('partners.tin.on_file', ['number' => $check['onFile']]) }}</p>
        @if ($check['result'] !== null)
            <p>
                <x-filament::badge :color="match ($check['result']) { 'match' => 'success', 'close' => 'warning', default => 'danger' }">{{ __('partners.tin.result.'.$check['result']) }}</x-filament::badge>
            </p>
        @endif
    </div>
@endif

@if ($check['needsLegalName'])
    <x-filament::section>
        <p class="text-gray-950 dark:text-white">{{ __('partners.tin.legal_name_first') }}</p>
        @if ($check['legalNameUrl'] !== null)
            <p class="mt-2"><a class="pc-link" href="{{ $check['legalNameUrl'] }}">{{ __('partners.tin.add_legal_name') }}</a></p>
        @endif
    </x-filament::section>
@elseif ($editable)
    @if ($check['fallback'])
        <h2 class="text-base font-semibold text-gray-950 dark:text-white">{{ __('partners.checks.try_again') }}</h2>
    @endif
    <form wire:submit="checkTin" class="grid gap-6 rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10" novalidate>
        <div class="grid gap-2">
            <label for="tin" class="text-sm font-medium text-gray-950 dark:text-white">{{ __('partners.tin.number') }}</label>
            <p id="tin-hint" class="text-sm text-gray-600 dark:text-gray-300">{{ __('partners.tin.hint') }}</p>
            @error('tin')
                <p id="tin-error" class="text-sm font-medium text-danger-700 dark:text-danger-400">{{ $message }}</p>
            @enderror
            <input id="tin" type="text" inputmode="numeric" wire:model="tin" autocomplete="off" maxlength="20"
                aria-describedby="tin-hint @error('tin') tin-error @enderror"
                @error('tin') aria-invalid="true" @enderror
                class="{{ $input }}">
        </div>
        <div class="flex flex-wrap gap-3">
            <x-filament::button type="submit" class="min-h-11">{{ $check['onFile'] !== null ? __('partners.tin.check_again') : __('partners.tin.check') }}</x-filament::button>
            @if ($check['canUpload'])
                <x-filament::button wire:click="useUpload" color="gray" class="min-h-11">{{ __('partners.checks.use_upload') }}</x-filament::button>
            @endif
        </div>
    </form>
@endif
