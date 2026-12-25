{{-- App\Filament\Widgets\TrafficSources --}}
<div role="region" class="aram-card" aria-label="Where visitors come from">
    <div class="aram-card__head">
        <h3 class="aram-card__title">Where visitors come from</h3>
    </div>
    @if ($rows)
        <table class="aram-stat-table">
            <thead>
                <tr>
                    <th>Source</th>
                    <th class="is-num">Visitors</th>
                    <th class="is-num" title="WhatsApp buttons pressed by visitors who came from here">Chats</th>
                    <th class="is-num" title="Enquiries sent by visitors who came from here">Enquiries</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($rows as $r)
                    <tr>
                        <td>
                            <span class="aram-stat-table__name">{{ $r['label'] }}</span>
                            <span class="aram-bar" aria-hidden="true"><span style="width: {{ round($r['visitors'] / $max * 100) }}%"></span></span>
                        </td>
                        <td class="is-num">{{ number_format($r['visitors']) }}</td>
                        <td class="is-num">{{ $r['whatsapp'] ?: '–' }}</td>
                        <td class="is-num">{{ $r['enquiries'] ?: '–' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        <details class="aram-card__foot">
            <summary>Why so many are “Direct / unknown”</summary>
            WhatsApp and most phone apps open links without saying where they came from. A link that ends in <code>?utm_source=whatsapp</code> (or instagram…) is always counted correctly.
        </details>
    @else
        <p class="aram-msg__empty">No visits in this period.</p>
    @endif
</div>
