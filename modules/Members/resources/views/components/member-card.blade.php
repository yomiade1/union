{{--
    The member card (prototype memberCard()): brand mark and name, "Confirmed member" or
    "Retired member", the person's name, union · branch, member ID and valid-until date.
    size `full` (Card tab): no QR inside, it sits in its own box below (cardBody).
    size `mini` (done screen): the small QR inside the card (qrmini).
--}}
@props(['card', 'qr' => null, 'size' => 'full'])
<div {{ $attributes->class(['mcard']) }}>
    <div class="mcard-top">
        <span class="mark" aria-hidden="true">{{ mb_substr((string) brand('short_name'), 0, 1) }}</span>
        <span class="grow">{{ brand('name') }}</span>
        <x-ui.badge variant="success" icon="check">{{ $card->retired ? __('members.card.retired') : __('members.card.confirmed') }}</x-ui.badge>
    </div>
    <p class="mcard-name">{{ $card->name }}</p>
    <p>{{ $card->place() }}</p>
    <div class="mcard-grid">
        <div class="stack s-sm">
            <p><span class="lbl">{{ __('members.card.member_id') }}</span><span class="mono strong">{{ $card->memberNo ?? '—' }}</span></p>
            <p><span class="lbl">{{ __('members.card.valid_until') }}</span><span class="strong">{{ $card->validUntil }}</span></p>
        </div>
        @if ($size === 'mini' && $qr !== null)
            <div class="qrmini">{{ $qr }}</div>
        @endif
    </div>
</div>
