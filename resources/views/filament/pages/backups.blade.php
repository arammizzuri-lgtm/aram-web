@php
    use App\Support\DatabaseBackup;
    $snapshots = DatabaseBackup::files();
@endphp
<x-filament-panels::page>
    <div class="am-two">
        @foreach ([
            ['The database', 'All the words and records: projects, enquiries, client rooms, settings. A small file, quick to take before a big change.', 'Download the database', route('filament.studio-aks-panel.backup-fresh'), true],
            ['Everything', 'The database and every photograph and file, in one zip. Keep one on your computer or a drive, away from this server.', 'Download everything', route('filament.studio-aks-panel.backup-everything'), false],
        ] as [$name, $what, $button, $url, $first])
            <div class="aram-card am-offer">
                <h2 class="aram-card__title">{{ $name }}</h2>
                <p class="aram-card__note">{{ $what }}</p>
                <a href="{{ $url }}" @class(['am-btn', 'am-btn--gold' => $first])>{{ \Filament\Support\generate_icon_html(\Filament\Support\Icons\Heroicon::OutlinedArrowDownTray) }}{{ $button }}</a>
            </div>
        @endforeach
    </div>

    <div class="aram-card">
        <div class="aram-card__head">
            <div>
                <h2 class="aram-card__title">Kept on the server</h2>
                <p class="aram-card__note">A copy of the database before each update of the website; the last {{ DatabaseBackup::KEEP }} are kept.</p>
            </div>
        </div>
        @if ($snapshots === [])
            <p class="aram-msg__empty">None yet. The first one is taken at the next update.</p>
        @else
            <table class="aram-stat-table">
                <thead><tr><th>Taken</th><th class="is-num">Size</th><th></th></tr></thead>
                <tbody>
                    @foreach ($snapshots as $s)
                        <tr>
                            <td>
                                <b class="aram-stat-table__name">{{ \Illuminate\Support\Carbon::createFromTimestamp($s['time'])->setTimezone(\App\Models\Task::TZ)->format('j M Y, H:i') }}</b>
                                <span class="aram-stat-table__sub">{{ $s['label'] === 'deploy' ? 'before an update' : $s['label'] }}</span>
                            </td>
                            <td class="is-num">{{ number_format($s['size'] / 1024) }} KB</td>
                            <td class="is-num"><a class="aram-card__link" href="{{ route('filament.studio-aks-panel.backup-download', $s['name']) }}">Download</a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
        <details class="aram-card__foot">
            <summary>Putting a copy back</summary>
            <ol>
                <li>Download the copy you want to go back to.</li>
                <li>In cPanel, open File Manager and go to <code>aram-web/database</code>.</li>
                <li>Rename <code>database.sqlite</code> to <code>database-old.sqlite</code>, and keep it until you are sure.</li>
                <li>Upload the copy there and rename it to <code>database.sqlite</code>.</li>
            </ol>
            <p>The ERP’s own database is copied the same way, into <code>erp/storage/app/private/backups</code>.</p>
        </details>
    </div>
</x-filament-panels::page>
