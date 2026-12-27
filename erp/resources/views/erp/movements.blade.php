{{-- The table of a statement: what happened, day by day, and what was left after it. Two currencies stand one under the other. --}}
@use('App\Support\PaperWords')
<table>
    <colgroup><col class="is-day"><col><col class="is-amount"><col class="is-amount"><col class="is-amount"></colgroup>
    @if ($parts)
        <thead><tr>
            <th colspan="2">{{ PaperWords::get('day', $language) }}</th>
            <th class="is-number">{{ PaperWords::get('invoice', $language) }}</th>
            <th class="is-number">{{ PaperWords::get('paid', $language) }}</th>
            <th class="is-number">{{ PaperWords::get('left', $language) }}</th>
        </tr></thead>
    @endif
    <tbody>
        @forelse ($parts as $part)
            @if ($part['title'])<tr><td class="part" colspan="5">{{ $part['title'] }}</td></tr>@endif
            @foreach ($part['rows'] as $row)
                <tr>
                    <td>{{ $row['day'] }}</td>
                    <td><p class="name">{{ $row['what'] }}</p>@if ($row['more'])<p class="more">{{ $row['more'] }}</p>@endif</td>
                    <td class="is-number">{{ $row['invoice'] }}</td>
                    <td class="is-number">{{ $row['paid'] }}</td>
                    <td class="is-number">{{ $row['left'] }}</td>
                </tr>
            @endforeach
        @empty
            <tr><td colspan="5">{{ PaperWords::get('no_movements', $language) }}</td></tr>
        @endforelse
    </tbody>
</table>
