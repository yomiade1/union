{{--
    Bottom sheet on phones, centred modal on wider screens: a native <dialog>.
    Open it with any element that has data-sheet-open="<id>". Focus stays inside,
    Esc closes it and focus returns to the opener.
--}}
@props(['id', 'title'])
<dialog {{ $attributes->class(['sheet'])->merge(['id' => $id, 'aria-labelledby' => $id.'-title']) }} x-data="sheet" x-on:close="closed">
    <div class="sheet-head">
        <h2 class="h2" id="{{ $id }}-title">{{ $title }}</h2>
        <x-ui.icon-button icon="x" :label="__('core.ui.sheet.close')" x-on:click="close" />
    </div>
    {{ $slot }}
</dialog>
