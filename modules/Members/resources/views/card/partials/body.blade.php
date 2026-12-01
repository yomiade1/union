{{-- Prototype cardBody(): the full card, the QR box with the card number, and the offline note. --}}
<x-members::member-card :card="$card" size="full" />
@if ($qr !== null)
    <div class="card stack center">
        <div class="qrbox">{{ $qr }}</div>
        <p class="mono strong">{{ $card->cardNoGrouped() }}</p>
        <p class="small muted">{{ __('members.card.show') }}</p>
    </div>
@endif
<p class="trust"><x-ui.icon name="wifi-off" size="sm" /><span>{{ __('members.card.offline') }}</span></p>
