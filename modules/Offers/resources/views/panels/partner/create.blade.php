{{-- "Create a deal" (S5.12): choose a template to start from. --}}
<x-filament-panels::page>
    <form wire:submit="create" class="grid max-w-2xl gap-6">
        {{ $this->form }}
        <div>
            <x-filament::button type="submit">{{ __('offers.builder.start') }}</x-filament::button>
        </div>
    </form>
</x-filament-panels::page>
