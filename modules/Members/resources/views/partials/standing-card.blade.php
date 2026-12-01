{{-- Home (S3.17): what the person's standing asks of them, when it asks something. --}}
@php
    use Modules\Members\Enums\MemberStanding;

    [$text, $link, $route, $icon, $variant] = match (true) {
        $standing === MemberStanding::Pending => ['members.home.pending', 'members.home.pending_link', 'members.join.pending', 'clock', 'info'],
        $standing === MemberStanding::Rejected => ['members.home.rejected', 'members.home.rejected_link', 'members.join.rejected', 'alert', 'danger'],
        $standing === MemberStanding::Lapsed => ['members.home.lapsed', 'members.home.lapsed_link', 'members.join.prove', 'alert', 'danger'],
        $rechecking => ['members.card.rechecking', null, null, 'clock', 'info'],
        default => [null, null, null, null, null],
    };
@endphp
@if ($text !== null)
    <div class="card row">
        <x-ui.tile :icon="$icon" :variant="$variant" />
        <div class="grow stack s-xs">
            <p class="strong">{{ __($text) }}</p>
            @if ($link !== null)
                <a class="linkrow" href="{{ route($route) }}">{{ __($link) }}<x-ui.icon name="chev-r" size="sm" /></a>
            @endif
        </div>
    </div>
@endif
