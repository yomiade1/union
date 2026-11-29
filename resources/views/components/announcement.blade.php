{{-- The owner's announcement banner. Text is escaped. --}}
<div class="announcement announcement--{{ $level }}" role="{{ $level === 'danger' ? 'alert' : 'status' }}" data-help="core.announcement.banner">
    {{ $text }}
</div>
