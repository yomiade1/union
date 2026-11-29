{{--
    A vertical timeline. `items`: list of ['state' => done|now|todo, 'title' => ..., 'meta' => ...].
    `numbered` draws "how it works" steps with numbers instead of states.
--}}
@props(['items', 'numbered' => false])
<ol {{ $attributes->class(['steps', 'nums' => $numbered]) }}>
    @foreach ($items as $i => $item)
        @php $state = in_array($item['state'] ?? 'todo', ['done', 'now', 'todo'], true) ? ($item['state'] ?? 'todo') : 'todo'; @endphp
        <li @class([$state => ! $numbered])>
            <span class="dotm" aria-hidden="true">@if ($numbered){{ $loop->iteration }}@elseif ($state === 'done')<x-ui.icon name="check" size="sm" />@endif</span>
            <div>
                <span class="strong">{{ $item['title'] }}</span>@unless ($numbered)<span class="sr"> ({{ __('core.ui.steps.'.$state) }})</span>@endunless
                @if (! empty($item['meta']))<p class="small muted">{{ $item['meta'] }}</p>@endif
            </div>
        </li>
    @endforeach
</ol>
