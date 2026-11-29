{{-- "You save ₦320" on the highlighter: the only inline use of yellow in text. --}}
@props(['kobo'])
<span {{ $attributes->class(['save', 'num']) }}>{{ __('core.ui.saving.you_save', ['amount' => money((int) $kobo)->format()]) }}</span>
