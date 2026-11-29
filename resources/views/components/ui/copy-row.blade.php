{{-- A value in monospace with a Copy button. `label` names what is copied ("account number"). --}}
@props(['value', 'label'])
<div {{ $attributes->class(['copyrow']) }} x-data="copyRow" data-copy="{{ __('core.ui.copy.copy') }}" data-copied="{{ __('core.ui.copy.copied') }}">
    <span class="mono" x-ref="value">{{ $value }}</span>
    <button type="button" class="btn btn-outline btn-sm" aria-label="{{ __('core.ui.copy.copy_what', ['what' => $label]) }}" x-on:click="copy"><x-ui.icon name="copy" size="sm" /><span x-text="label">{{ __('core.ui.copy.copy') }}</span></button>
    <span class="sr" role="status" x-text="status"></span>
</div>
