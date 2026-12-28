<?php

namespace App\Erp\Pages;

use App\Erp\Page;
use App\Erp\Quick;
use App\Models\Consignment;
use App\Services\Shipping\ConsignmentWriter;
use App\Support\Kurdistan;
use App\Support\Pricing;
use Filament\Actions\Action;

/** Every delivery where it is now: three columns, one press to the next one. */
class Deliveries extends Page
{
    private const WITH = ['deals.customer', 'lines'];

    protected static ?string $title = 'Deliveries';

    protected string $view = 'erp.pages.deliveries';

    /** How many of those handed over are shown. */
    public int $many = 10;

    public function more(): void
    {
        $this->many += 25;
    }

    protected function getHeaderActions(): array
    {
        return [Action::make('delivery')->label('New delivery')->color('gray')->alpineClickHandler(Quick::opens('delivery'))];
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        // what is due first stands first
        $open = Consignment::query()->with(self::WITH)->whereNot('status', 'delivered')->orderBy('id')->get()
            ->sortBy(fn (Consignment $delivery) => $delivery->dueOrder());
        $done = Consignment::query()->where('status', 'delivered');

        return [
            'columns' => collect(['awaiting' => 'Collecting in China', 'in_transfer' => 'On the way', 'arrived' => 'Arrived'])
                ->map(fn (string $name, string $status) => ['name' => $name, 'cards' => $open->where('status', $status)->map(self::card(...))->values()->all()])->values()->all(),
            'done' => (clone $done)->with(self::WITH)->orderByDesc('delivered_at')->orderByDesc('id')->limit($this->many)->get()->map(self::card(...))->all(),
            'doneCount' => $done->count(),
        ];
    }

    /** @return array<string, mixed> */
    private static function card(Consignment $delivery): array
    {
        $own = $delivery->arranged_by === 'client';
        $clients = $delivery->deals->map(fn ($deal) => $deal->customer->name ?? 'Client deleted')->unique()->values();
        [$orders, $items] = [$delivery->deals->count(), $delivery->lines->count()];
        $arrived = in_array($delivery->status, ['arrived', 'delivered'], true);
        $toDivide = $orders > 1 ? app(ConsignmentWriter::class)->leftToDivide($delivery) : null;

        $next = match (true) {
            $orders === 0 || $delivery->status === 'delivered' => null,
            $own => ['delivered', 'Given to their cargo'],
            default => ['awaiting' => ['in_transfer', 'It left China'], 'in_transfer' => ['arrived', 'It arrived'], 'arrived' => ['delivered', 'Handed over']][$delivery->status],
        };

        return [
            'id' => $delivery->id,
            'url' => Delivery::getUrl(['delivery' => $delivery->id]),
            'name' => $delivery->name(),
            'clients' => $clients->count() > 3 ? "{$clients[0]}, {$clients[1]} and ".($clients->count() - 2).' others' : $clients->implode(', '),
            'goods' => $orders === 0 ? 'Nothing on it yet' : "{$orders} ".($orders === 1 ? 'order' : 'orders').", {$items} ".($items === 1 ? 'item' : 'items'),
            'days' => $delivery->days(),
            'gone' => $delivery->wayGone(),
            'late' => $delivery->isLate(),
            'when' => Kurdistan::day($delivery->delivered_at),
            'missing' => match (true) {
                $own => null,
                $toDivide?->isPositive() => Pricing::cash($toDivide)->short().' to divide',
                $arrived && $orders > 0 && ! $delivery->is_real_cost => 'Real cost missing',
                default => null,
            },
            'customs' => $delivery->step() === 'customs',
            'next' => $next[1] ?? null,
            'press' => $next ? Quick::moves($delivery, $next[0]) : null,
            'update' => $delivery->status === 'in_transfer' ? Quick::opens('cargo', ['delivery' => $delivery->id]) : null,
        ];
    }
}
