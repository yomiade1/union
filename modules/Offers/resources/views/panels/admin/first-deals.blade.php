{{-- The partner's first deals in the reviewer workspace (S5.13): the member list rows. --}}
<div class="member-preview"><ul class="list">
    @foreach ($deals as $deal)
        <x-offers::deal-row :deal="$deal" />
    @endforeach
</ul></div>
