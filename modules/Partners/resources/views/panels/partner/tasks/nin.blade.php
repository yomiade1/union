{{-- NIN check task (S4.16), where a requirement set asks for one: the number is checked once and not kept. --}}

@if ($check['done'])
    <p><x-filament::badge color="success">{{ __('partners.nin.checked') }}</x-filament::badge></p>
@endif

@if ($editable)
    <form wire:submit="checkNin" class="grid gap-6 rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10" novalidate>
        <div class="grid gap-2">
            <label for="nin" class="text-sm font-medium text-gray-950 dark:text-white">{{ __('partners.nin.number') }}</label>
            <p id="nin-hint" class="text-sm text-gray-600 dark:text-gray-300">{{ __('partners.nin.hint') }}</p>
            @error('nin')
                <p id="nin-error" class="text-sm font-medium text-danger-700 dark:text-danger-400">{{ $message }}</p>
            @enderror
            <input id="nin" type="text" inputmode="numeric" wire:model="nin" autocomplete="off" maxlength="11"
                aria-describedby="nin-hint @error('nin') nin-error @enderror"
                @error('nin') aria-invalid="true" @enderror
                class="block min-h-11 w-full max-w-xs rounded-lg border-0 bg-white px-3 text-base text-gray-950 ring-1 ring-gray-950/10 focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-600 dark:bg-white/5 dark:text-white dark:ring-white/20">
        </div>
        <div class="flex flex-wrap gap-3">
            <x-filament::button type="submit" class="min-h-11">{{ __('partners.nin.check') }}</x-filament::button>
            @if ($check['canUpload'])
                <x-filament::button wire:click="useUpload" color="gray" class="min-h-11">{{ __('partners.checks.use_upload') }}</x-filament::button>
            @endif
        </div>
    </form>
@endif
