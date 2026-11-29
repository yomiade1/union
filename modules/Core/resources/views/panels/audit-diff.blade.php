<div data-help="core.audit.diff">
    @if ($rows === [])
        <p>{{ __('core.panels.audit.no_changes') }}</p>
    @else
        <table class="fi-audit-diff">
            <thead>
                <tr>
                    <th scope="col">{{ __('core.panels.audit.field') }}</th>
                    <th scope="col">{{ __('core.panels.audit.before') }}</th>
                    <th scope="col">{{ __('core.panels.audit.after') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($rows as $row)
                    <tr>
                        <th scope="row">{{ $row['field'] }}</th>
                        <td>{{ $row['before'] }}</td>
                        <td>{{ $row['after'] }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
    @if ($details !== '')
        <h3>{{ __('core.panels.audit.details') }}</h3>
        <pre>{{ $details }}</pre>
    @endif
</div>
