{{-- What visitors did with this partner on the website, over the last 7,
     30 and 90 days: people, not clicks (each kind counted once per visitor
     per day). Robots and the studio's own signed-in visits are not counted. --}}
@php
    /** @var \App\Models\Partner $sRecord */
    $sRecord = $getRecord();
    $sPeriods = [7 => '7 days', 30 => '30 days', 90 => '90 days'];
    $sCounts = collect($sPeriods)->map(fn ($l, $days) => \App\Models\PartnerEvent::countsSince(now()->subDays($days), null, $sRecord->id)[$sRecord->id] ?? []);
    $sAny = $sCounts->flatten()->sum() > 0;
@endphp
@if (! $sAny)
    <p class="aram-card__note">Nothing yet. Numbers appear here once visitors open this partner, call, message on WhatsApp, visit their website, ask for directions or arrive from their badge.</p>
@else
    <div class="am-scroll">
        <table class="aram-stat-table">
            <thead>
                <tr>
                    <th>In the last</th>
                    @foreach ($sPeriods as $label)
                        <th class="is-num">{{ $label }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @foreach (\App\Models\PartnerEvent::TYPES as $type => $label)
                    <tr>
                        <td>{{ $label }}</td>
                        @foreach ($sPeriods as $days => $_)
                            <td class="is-num">{{ $sCounts[$days][$type] ?? 0 }}</td>
                        @endforeach
                    </tr>
                @endforeach
                <tr>
                    <td><b class="aram-stat-table__name">Reached the partner</b><span class="aram-stat-table__sub">Calls, WhatsApp, website and directions together</span></td>
                    @foreach ($sPeriods as $days => $_)
                        <td class="is-num"><b>{{ collect(\App\Models\PartnerEvent::CONTACTS)->sum(fn ($t) => $sCounts[$days][$t] ?? 0) }}</b></td>
                    @endforeach
                </tr>
            </tbody>
        </table>
    </div>
    <p class="aram-card__note" style="margin-top:.75rem">People, not clicks: each is counted once a day. Robots and your own visits are left out.</p>
@endif
