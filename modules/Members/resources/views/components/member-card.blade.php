{{--
    The member card (prototype memberCard()): brand mark and name, "Confirmed member",
    the person's name, union · branch, member ID and valid-until date. The QR arrives in S3.14.
--}}
@props(['member', 'user'])
@php
    $union = $member->union;
    $organisation = $member->organisation;
    $place = $organisation !== null && $union !== null && $organisation->id !== $union->id
        ? $union->name.' · '.$organisation->name
        : (string) ($union?->name ?? $organisation?->name);
    $validUntil = $member->recheck_due_at?->setTimezone(\Modules\Identity\Notifications\NewDeviceNotice::TIMEZONE)->locale(app()->getLocale())->translatedFormat('j M Y');
@endphp
<div {{ $attributes->class(['mcard']) }}>
    <div class="mcard-top">
        <span class="mark" aria-hidden="true">{{ mb_substr((string) brand('short_name'), 0, 1) }}</span>
        <span class="grow">{{ brand('name') }}</span>
        <x-ui.badge variant="success" icon="check">{{ __('members.card.confirmed') }}</x-ui.badge>
    </div>
    <p class="mcard-name">{{ $user->name }}</p>
    <p>{{ $place }}</p>
    <div class="mcard-grid">
        <div class="stack s-sm">
            <p><span class="lbl">{{ __('members.card.member_id') }}</span><span class="mono strong">{{ $member->member_no ?? '—' }}</span></p>
            @if ($validUntil !== null)
                <p><span class="lbl">{{ __('members.card.valid_until') }}</span><span class="strong">{{ $validUntil }}</span></p>
            @endif
        </div>
    </div>
</div>
