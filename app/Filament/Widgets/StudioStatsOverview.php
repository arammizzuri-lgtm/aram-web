<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\ContactMessages\ContactMessageResource;
use App\Models\ContactMessage;
use App\Models\PageView;
use App\Support\DashboardRange;
use App\Support\Insights;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\Widget;
use Illuminate\Support\Carbon;

/** The website's figures for the period, each beside the same number of days before it. */
class StudioStatsOverview extends Widget
{
    use InteractsWithPageFilters;

    protected string $view = 'filament.widgets.figures';

    protected ?string $placeholderHeight = '9.125rem';

    protected function getViewData(): array
    {
        [$start, $end] = DashboardRange::resolve($this->pageFilters);
        $before = DashboardRange::before($this->pageFilters);
        $now = $this->figures($start, $end);
        $was = $before ? $this->figures(...$before) : [];

        $unread = ContactMessage::query()->where('is_read', false)->count();
        $sent = Insights::estimates($start, $end)['sent'];
        $notes = [
            'Visitors' => 'people, counted once a day',
            'Page views' => 'pages opened',
            'WhatsApp taps' => 'chats started from the site',   // every WhatsApp button, on any page (engage.js)
            'Enquiries' => $unread ? "{$unread} not read yet" : 'all read',
            'Estimates' => "{$sent} sent with an enquiry",      // "What will your house cost?" worked out
        ];

        return [
            'figures' => collect($now)->map(fn (int $n, string $label) => [
                'label' => $label, 'value' => $n, 'note' => $notes[$label], 'change' => self::change($n, $was[$label] ?? null),
                'url' => $label === 'Enquiries' ? ContactMessageResource::getUrl() : null,
            ])->values(),
            'compared' => $before && array_filter($was) ? 'Compared with the '.(($days = DashboardRange::days($start, $end)) > 1 ? $days.' days' : 'day').' before.' : null,
        ];
    }

    /** @return array<string, int> */
    private function figures(Carbon $start, Carbon $end): array
    {
        return [
            'Visitors' => PageView::visitorsBetween($start, $end),
            'Page views' => PageView::pageViewsBetween($start, $end),
            'WhatsApp taps' => Insights::whatsappTaps($start, $end),
            'Enquiries' => ContactMessage::query()->whereBetween('created_at', [$start, $end])->count(),
            'Estimates' => Insights::estimates($start, $end)['run'],
        ];
    }

    /** "+12%", or "+3" where a percentage of so few would say too much; null with nothing to compare or no change. */
    public static function change(int $now, ?int $was): ?string
    {
        if (! $was || $now === $was) {
            return null;
        }

        return sprintf('%+d', $was < 10 ? $now - $was : round(($now - $was) / $was * 100)).($was < 10 ? '' : '%');
    }
}
