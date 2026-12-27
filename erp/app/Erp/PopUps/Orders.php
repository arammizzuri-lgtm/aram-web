<?php

namespace App\Erp\PopUps;

use App\Erp\Pages\Order;
use App\Erp\Pages\Orders as OrdersPage;
use App\Models\Deal;
use App\Models\DealLine;
use App\Models\DealPurchase;
use App\Services\Deals\Finished;
use App\Services\Deals\OrderWriter;
use App\Support\Money;
use App\Support\Typed;
use Filament\Actions\Action;
use Filament\Forms\Components\ToggleButtons;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\UnorderedList;
use InvalidArgumentException;

/** New order, its client, date and rates, splitting an item, and how an order ends. */
trait Orders
{
    protected function orderAction(): Action
    {
        return $this->popUp('order', function (array $data): string {
            $deal = app(OrderWriter::class)->create(Box::pickedClient($data['client']));
            $this->redirect(Order::getUrl(['deal' => $deal->id], panel: 'new'), navigate: true);

            return "Order {$deal->number} started";
        })
            ->modalHeading('New order')
            ->modalSubmitActionLabel('Start the order')
            ->fillForm(fn (array $arguments) => ['client' => $arguments['client'] ?? null])
            ->schema([Box::client()->required()]);
    }

    protected function detailsAction(): Action
    {
        return $this->popUp('details', function (array $data, Deal $deal): string {
            app(OrderWriter::class)->save($deal, [
                'customer_id' => Box::pickedClient($data['client'])->id, 'deal_date' => $data['date'], 'sell_currency' => $data['currency'],
                'rmb_usd_rate' => $data['rmb_usd_rate'], 'iqd_usd_rate' => $data['iqd_usd_rate'],
            ]);

            return 'Saved';
        })
            ->modalHeading('Client, date and rates')
            ->fillForm(function (array $arguments): array {
                $deal = Deal::findOrFail($arguments['deal']);

                return ['client' => $deal->customer_id, 'date' => $deal->deal_date?->toDateString(), 'currency' => $deal->sell_currency === 'IQD' ? 'IQD' : 'USD',
                    'rmb_usd_rate' => (float) $deal->rmb_usd_rate ? Typed::shown($deal->rmb_usd_rate) : null,
                    'iqd_usd_rate' => (float) $deal->iqd_usd_rate ? Typed::shown($deal->iqd_usd_rate) : null];
            })
            ->schema([
                Box::client()->required(),
                Grid::make(['default' => 2])->schema([
                    Box::day(),
                    ToggleButtons::make('currency')->label('The client pays in')->options(['USD' => 'Dollars', 'IQD' => 'Dinars'])->grouped()->required(),
                    Box::number('rmb_usd_rate')->label('Yuan for $1')->prefix('¥'),
                    Box::number('iqd_usd_rate')->label('Dinars for $1')->suffix('IQD'),
                ]),
            ]);
    }

    protected function splitAction(): Action
    {
        return $this->popUp('split', function (array $data, Deal $deal, array $arguments): string {
            app(OrderWriter::class)->split($deal->lines()->findOrFail($arguments['line']), $data['quantity']);

            return 'Split. On the paper it stays one line';
        })
            ->modalHeading(fn (array $arguments) => 'Split '.DealLine::findOrFail($arguments['line'])->label())
            ->modalDescription('When a part has another supplier or goes with another delivery. On the paper it stays one line.')
            ->modalSubmitActionLabel('Split')
            ->schema(fn (array $arguments) => [
                Box::number('quantity')->label('How many go on their own line?')->required()
                    ->suffix(fn () => 'of '.Typed::shown(($line = DealLine::findOrFail($arguments['line']))->quantity)." {$line->unit}"),
            ]);
    }

    protected function joinAction(): Action
    {
        return $this->popUp('join', function (array $data, Deal $deal, array $arguments): string {
            app(OrderWriter::class)->join($deal->lines()->findOrFail($arguments['line']));

            return 'One line again';
        });
    }

    protected function finishAction(): Action
    {
        $open = fn (array $arguments) => Finished::open(Deal::findOrFail($arguments['deal']));

        return $this->popUp('finish', function (array $data, Deal $deal): string {
            app(OrderWriter::class)->finish($deal);

            return 'Order finished';
        })
            ->modalHidden(fn (array $arguments) => $open($arguments) === [])
            ->modalHeading('Finish this order?')
            ->modalDescription('Home stops reminding you of it. Money that is still owed stays under Money. This is still open:')
            ->modalSubmitActionLabel('Finish it')
            ->schema(fn (array $arguments) => [UnorderedList::make(array_map(Text::make(...), $open($arguments)))]);
    }

    protected function cancelAction(): Action
    {
        return $this->popUp('cancel', function (array $data, Deal $deal): string {
            app(OrderWriter::class)->cancel($deal, array_map(fn (?string $amount) => ['amount' => $amount], $data['back'] ?? []));

            return 'Order cancelled';
        })
            ->modalHeading('Cancel this order?')
            ->modalDescription(function (array $arguments): string {
                $deal = Deal::with(['customer', 'invoices', 'payments'])->findOrFail($arguments['deal']);

                return implode(' ', array_filter([
                    $deal->invoices->contains('status', '!=', 'cancelled') ? 'Its invoices are withdrawn.' : null,
                    $deal->payments->isEmpty() ? null : "What {$deal->customer?->name} paid stays as their credit.",
                    'You can open it again later.',
                ]));
            })
            ->modalSubmitActionLabel('Cancel the order')->modalCancelActionLabel('Keep it')->color('danger')
            ->schema(fn (array $arguments) => DealPurchase::query()->where('deal_id', $arguments['deal'])->with(['supplier', 'payments'])->get()
                ->filter(fn (DealPurchase $purchase) => (float) $purchase->payments->sum('amount') > 0)
                ->map(fn (DealPurchase $purchase) => Box::number("back.{$purchase->id}")
                    ->label("{$purchase->supplier?->name} gave back")
                    ->prefix(['CNY' => '¥', 'USD' => '$'][$purchase->currency] ?? $purchase->currency)
                    ->helperText('You paid '.Money::of($purchase->payments->sum('amount'), $purchase->currency)->short().'. Leave it empty if nothing came back.'))
                ->all());
    }

    protected function reopenAction(): Action
    {
        return $this->popUp('reopen', function (array $data, Deal $deal): string {
            app(OrderWriter::class)->reopen($deal);

            return 'Order open again';
        });
    }

    protected function deleteOrderAction(): Action
    {
        return $this->popUp('deleteOrder', function (array $data, Deal $deal): Notification {
            if ($deal->invoices()->exists() || $deal->payments()->exists()) {
                throw new InvalidArgumentException('There is an invoice or a payment on it. Cancel the order instead');
            }
            $this->redirect(OrdersPage::getUrl(panel: 'new'), navigate: true);

            return $this->remove($deal, "Order {$deal->number}");
        })
            ->modalHeading('Delete this order?')
            ->modalDescription('For an order that was a mistake. You can undo it right after.')
            ->modalSubmitActionLabel('Delete the order')->color('danger');
    }
}
