{{--
    Top-level screens: brand mark, messages (with unread count) and help.
    Pushed screens (`back` set): back, the screen title as the h1, and help.
    Help is in the same place on every screen.
--}}
@props(['title' => null, 'back' => null, 'messages' => null, 'unread' => 0, 'help' => null])
<header {{ $attributes->class(['topbar', 'has-back' => $back !== null]) }} data-help="core.ui.top_bar">
    @if ($back !== null)
        <x-ui.icon-button icon="chev-l" :href="$back" :label="__('core.ui.top_bar.back')" />
        <h1 class="tt" tabindex="-1">{{ $title }}</h1>
    @else
        <span class="mark" aria-hidden="true">{{ mb_substr((string) brand('short_name'), 0, 1) }}</span>
        <div class="who"><b>{{ brand('name') }}</b></div>
        @if ($messages !== null)
            <x-ui.icon-button icon="bell" :href="$messages" :count="$unread > 0 ? $unread : null"
                :label="$unread > 0 ? trans_choice('core.ui.top_bar.messages_unread', $unread, ['count' => $unread]) : __('core.ui.top_bar.messages')" />
        @endif
    @endif
    @if ($help !== null)
        <x-ui.icon-button icon="help" :href="$help" :label="__('core.ui.top_bar.help')" />
    @endif
</header>
