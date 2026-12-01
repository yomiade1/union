{{--
    CAC task (S4.16, PTR-03): type and number, "Look up"; what the lookup
    found with "This is right" / "Something is wrong"; the correction inputs;
    the note when not found or when the task fell back to an upload.
--}}
@php($input = 'block min-h-11 w-full rounded-lg border-0 bg-white px-3 text-base text-gray-950 ring-1 ring-gray-950/10 focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-600 dark:bg-white/5 dark:text-white dark:ring-white/20')

@if ($check['onFile'] !== null)
    <p class="text-gray-700 dark:text-gray-200">{{ __('partners.cac.on_file', ['number' => $check['onFile']]) }}</p>
@endif

@if ($check['awaiting'] && $check['found'] !== null)
    <x-filament::section>
        <div class="grid gap-4">
            <div>
                <h2 class="text-base font-semibold text-gray-950 dark:text-white">{{ __('partners.cac.found_title') }}</h2>
                <p class="text-sm text-gray-700 dark:text-gray-200">{{ __('partners.cac.found_lead') }}</p>
            </div>
            <dl class="grid gap-3">
                <div>
                    <dt class="text-sm font-medium text-gray-950 dark:text-white">{{ __('partners.cac.legal_name') }}</dt>
                    <dd class="text-gray-700 dark:text-gray-200">{{ $check['found']['legal_name'] ?? __('partners.cac.none') }}</dd>
                </div>
                <div>
                    <dt class="text-sm font-medium text-gray-950 dark:text-white">{{ __('partners.cac.registered_on') }}</dt>
                    <dd class="text-gray-700 dark:text-gray-200">{{ $check['found']['registered_on'] ?? __('partners.cac.none') }}</dd>
                </div>
                <div>
                    <dt class="text-sm font-medium text-gray-950 dark:text-white">{{ __('partners.cac.address') }}</dt>
                    <dd class="text-gray-700 dark:text-gray-200">{{ $check['found']['address'] ?? __('partners.cac.none') }}</dd>
                </div>
                <div>
                    <dt class="text-sm font-medium text-gray-950 dark:text-white">{{ __('partners.cac.directors') }}</dt>
                    @forelse ($check['found']['directors'] as $director)
                        <dd class="text-gray-700 dark:text-gray-200">{{ $director }}</dd>
                    @empty
                        <dd class="text-gray-700 dark:text-gray-200">{{ __('partners.cac.none') }}</dd>
                    @endforelse
                </div>
            </dl>

            @if ($editable && ! $correcting)
                <div class="flex flex-wrap gap-3">
                    <x-filament::button wire:click="confirmLookup" class="min-h-11">{{ __('partners.cac.confirm') }}</x-filament::button>
                    <x-filament::button wire:click="startCorrection" color="gray" class="min-h-11">{{ __('partners.cac.correct') }}</x-filament::button>
                </div>
            @endif

            @if ($editable && $correcting)
                <form wire:submit="confirmCorrection" class="grid gap-4" novalidate>
                    <div>
                        <h3 class="text-base font-semibold text-gray-950 dark:text-white">{{ __('partners.cac.correct_title') }}</h3>
                        <p class="text-sm text-gray-700 dark:text-gray-200">{{ __('partners.cac.correct_lead') }}</p>
                    </div>
                    @foreach ([['correctLegalName', 'legal_name', 'text', 'organization'], ['correctAddress', 'address', 'text', 'street-address'], ['correctRegisteredOn', 'registered_on', 'date', 'off']] as [$name, $label, $kind, $auto])
                        <div class="grid gap-2">
                            <label for="{{ $name }}" class="text-sm font-medium text-gray-950 dark:text-white">{{ __('partners.cac.'.$label) }}</label>
                            @error($name)
                                <p id="{{ $name }}-error" class="text-sm font-medium text-danger-700 dark:text-danger-400">{{ $message }}</p>
                            @enderror
                            <input id="{{ $name }}" type="{{ $kind }}" wire:model="{{ $name }}" autocomplete="{{ $auto }}"
                                @error($name) aria-invalid="true" aria-describedby="{{ $name }}-error" @enderror
                                class="{{ $input }}">
                        </div>
                    @endforeach
                    <div class="flex flex-wrap gap-3">
                        <x-filament::button type="submit" class="min-h-11">{{ __('partners.cac.save_correction') }}</x-filament::button>
                        <x-filament::button wire:click="cancelCorrection" color="gray" class="min-h-11">{{ __('partners.cac.cancel') }}</x-filament::button>
                    </div>
                </form>
            @endif
        </div>
    </x-filament::section>
@endif

@if ($editable)
    @if ($check['fallback'])
        <h2 class="text-base font-semibold text-gray-950 dark:text-white">{{ __('partners.checks.try_again') }}</h2>
    @endif
    <form wire:submit="lookUp" class="grid gap-6 rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10" novalidate>
        <fieldset class="grid gap-2">
            <legend class="mb-2 text-sm font-medium text-gray-950 dark:text-white">{{ __('partners.cac.type') }}</legend>
            @foreach ($check['types'] as $type)
                <label class="flex min-h-11 items-center gap-3 text-gray-950 dark:text-white">
                    <input type="radio" name="cacType" value="{{ $type['value'] }}" wire:model="cacType" class="h-5 w-5 text-primary-600 focus-visible:ring-2 focus-visible:ring-primary-600">
                    {{ $type['label'] }}
                </label>
            @endforeach
        </fieldset>
        <div class="grid gap-2">
            <label for="cacNumber" class="text-sm font-medium text-gray-950 dark:text-white">{{ __('partners.cac.number') }}</label>
            <p id="cacNumber-hint" class="text-sm text-gray-600 dark:text-gray-300">{{ __('partners.cac.number_hint') }}</p>
            @error('cacNumber')
                <p id="cacNumber-error" class="text-sm font-medium text-danger-700 dark:text-danger-400">{{ $message }}</p>
            @enderror
            <input id="cacNumber" type="text" wire:model="cacNumber" autocomplete="off" spellcheck="false" maxlength="20"
                aria-describedby="cacNumber-hint @error('cacNumber') cacNumber-error @enderror"
                @error('cacNumber') aria-invalid="true" @enderror
                class="{{ $input }} max-w-xs uppercase">
        </div>
        <div class="flex flex-wrap gap-3">
            <x-filament::button type="submit" class="min-h-11">{{ $check['onFile'] !== null || $check['awaiting'] ? __('partners.cac.look_up_again') : __('partners.cac.look_up') }}</x-filament::button>
            @if ($check['canUpload'])
                <x-filament::button wire:click="useUpload" color="gray" class="min-h-11">{{ __('partners.checks.use_upload') }}</x-filament::button>
            @endif
        </div>
    </form>
@endif
