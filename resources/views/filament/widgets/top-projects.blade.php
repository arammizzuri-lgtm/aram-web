{{-- App\Filament\Widgets\TopProjects --}}
<div role="region" class="aram-card am-card-wide" aria-label="Most viewed projects">
    <div class="aram-card__head">
        <h3 class="aram-card__title">Most viewed projects</h3>
    </div>
    @if ($rows)
        <div>
            <table class="aram-stat-table aram-stat-table--stack">
                <thead>
                    <tr>
                        <th>Project</th>
                        <th class="is-bar" aria-hidden="true"></th>
                        <th class="is-num" title="Opened in the homepage popup + visits to its own page">Views</th>
                        <th class="is-num" title="Hearts: visitors who kept it in their Saved list">Saved</th>
                        <th class="is-num" title="Sent on by visitors: on WhatsApp, the phone's share menu, or a copied link">Shared</th>
                        <th class="is-num">WhatsApp</th>
                        <th class="is-num">Enquiries</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($rows as $r)
                        <tr>
                            <td>
                                <a class="aram-stat-table__name" {{ \Filament\Support\generate_href_html(\App\Filament\Resources\Projects\ProjectResource::getUrl('edit', ['record' => $r['project']])) }}>{{ $r['project']->name }}</a>
                                <span class="aram-stat-table__sub">{{ $r['opens'] }} in the popup, {{ $r['pages'] }} on its page</span>
                            </td>
                            <td class="is-bar" aria-hidden="true"><span class="aram-bar"><span style="width: {{ round($r['views'] / $max * 100) }}%"></span></span></td>
                            <td class="is-num" data-l="Views">{{ number_format($r['views']) }}</td>
                            <td class="is-num" data-l="Saved">{{ $r['saves'] ?: '–' }}</td>
                            <td class="is-num" data-l="Shared">{{ $r['shares'] ?: '–' }}</td>
                            <td class="is-num" data-l="WhatsApp">{{ $r['whatsapp'] ?: '–' }}</td>
                            <td class="is-num" data-l="Enquiries">{{ $r['enquiries'] ?: '–' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @else
        <p class="aram-msg__empty">No project was opened in this period. Openings in the homepage popup and visits to project pages are counted.</p>
    @endif
</div>
