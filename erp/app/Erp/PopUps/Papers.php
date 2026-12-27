<?php

namespace App\Erp\PopUps;

use App\Erp\Pages\Paper as PaperPage;
use App\Models\Deal;
use App\Models\DealCharge;
use App\Models\DealLine;
use App\Services\Deals\InvoiceWriter;
use App\Services\Deals\QuotationWriter;
use App\Support\Pricing;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Text;
use Illuminate\Support\Collection;

/** What the client gets: invoices and price offers. One press, a question only when there is one, and the paper opens. */
trait Papers
{
    /** The goods. With a charge (its id, or "all"): what is not billed yet, on an invoice of its own. */
    protected function invoiceAction(): Action
    {
        return $this->paper('invoice', 'Make the invoice', function (array $data, Deal $deal, array $arguments): string {
            $writer = app(InvoiceWriter::class);
            $invoice = match ($charge = $arguments['charge'] ?? null) {
                null => $writer->make($deal, $data['charges'] ?? []),
                default => $writer->makeForCharges($deal, $charge === 'all' ? InvoiceWriter::unbilled($deal)->modelKeys() : [$charge]),
            };
            $this->redirect(PaperPage::at($invoice), navigate: true);

            return "Invoice {$invoice->number} made";
        });
    }

    protected function offerAction(): Action
    {
        return $this->paper('offer', 'Make the price offer', function (array $data, Deal $deal): string {
            $offer = app(QuotationWriter::class)->build($deal, $data['charges'] ?? []);
            $this->redirect(PaperPage::at($offer), navigate: true);

            return "Price offer {$offer->number} made";
        });
    }

    protected function updateInvoiceAction(): Action
    {
        return $this->popUp('updateInvoice', function (array $data, Deal $deal, array $arguments): string {
            $invoice = app(InvoiceWriter::class)->update($deal->invoices()->findOrFail($arguments['invoice']));
            $invoice->status === 'cancelled' || $this->redirect(PaperPage::at($invoice), navigate: true);

            return "Invoice {$invoice->number} ".match (true) {
                $invoice->status === 'cancelled' => 'withdrawn, nothing is left on it',
                $invoice->version > 1 => 'updated, the old one is kept',
                default => 'updated',
            };
        })->modalHidden();
    }

    /** An invoice that is not valid after all, and back. {invoice, back?} */
    protected function withdrawAction(): Action
    {
        return $this->popUp('withdraw', function (array $data, Deal $deal, array $arguments): string|Notification {
            $invoice = $deal->invoices()->findOrFail($arguments['invoice']);
            if ($arguments['back'] ?? false) {
                app(InvoiceWriter::class)->putBack($invoice);

                return "Invoice {$invoice->number} counts again";
            }
            app(InvoiceWriter::class)->withdraw($invoice);

            return Notification::make()->success()->title("Invoice {$invoice->number} withdrawn")->actions([self::undo('withdraw', $arguments)]);
        })->modalHidden();
    }

    /** The cost of a billed delivery changed, and its price would follow: it stays what the invoice says. */
    protected function leaveAsBilledAction(): Action
    {
        return $this->popUp('leaveAsBilled', function (array $data, Deal $deal, array $arguments): string {
            foreach (app(InvoiceWriter::class)->movedCharges($deal->invoices()->findOrFail($arguments['invoice'])) as $charge => $billed) {
                DealCharge::findOrFail($charge)->keepAs($billed);
            }

            return 'The price stays as billed';
        })->modalHidden();
    }

    /** "They said yes", and back when it was pressed by mistake. */
    protected function acceptedAction(): Action
    {
        return $this->popUp('accepted', function (array $data, Deal $deal, array $arguments): string|Notification {
            $offer = $deal->quotations()->findOrFail($arguments['offer']);
            if ($arguments['back'] ?? false) {
                app(QuotationWriter::class)->takeBack($offer);

                return 'The offer is open again';
            }
            app(QuotationWriter::class)->approve($offer, $client = $deal->customer->name ?? 'The client');

            return Notification::make()->success()->title("{$client} accepted the offer")->actions([self::undo('accepted', $arguments)]);
        })->modalHidden();
    }

    /** @param  Closure(array, Deal, array): string  $makes */
    private function paper(string $name, string $heading, Closure $makes): Action
    {
        /** @return array{free: Collection<int, string>, charges: Collection<int, string>} */
        $asks = fn (array $about): array => once(function () use ($name, $about): array {
            $deal = Deal::with(['lines', 'charges.consignment.lines', 'invoices.lines'])->findOrFail($about['deal']);
            $charges = $name === 'offer' ? $deal->charges->filter(fn (DealCharge $charge) => (float) $charge->amount !== 0.0) : InvoiceWriter::unbilled($deal);

            return isset($about['charge']) ? ['free' => collect(), 'charges' => collect()] : [
                'free' => $deal->lines->whereNull('resent_for_id')->filter(fn (DealLine $line) => ! (float) $line->unit_price)->mapWithKeys(fn (DealLine $line) => [$line->id => $line->label()]),
                'charges' => $charges->mapWithKeys(fn (DealCharge $charge) => [$charge->id => $charge->name().', '.Pricing::cash($charge->money($deal->sell_currency))->short()]),
            ];
        });
        $free = fn (array $about): Collection => $asks($about)['free'];
        $charges = fn (array $about): Collection => $asks($about)['charges'];

        return $this->popUp($name, function (array $data, Deal $deal, array $arguments) use ($makes, $free): ?string {
            if ($arguments['show'] ?? false) {
                $this->dispatch('erp-show', items: $free($arguments)->keys()->all());

                return null;
            }

            return $makes($data, $deal, $arguments);
        })
            ->modalHidden(fn (array $arguments) => $free($arguments)->isEmpty() && $charges($arguments)->isEmpty())
            ->modalHeading($heading)
            ->modalSubmitActionLabel(fn (array $arguments) => $free($arguments)->isEmpty() ? $heading : 'Make it anyway')
            ->extraModalFooterActions(fn (Action $action, array $arguments) => $free($arguments)->isEmpty() ? []
                : [$action->makeModalSubmitAction('show', ['show' => true])->label($free($arguments)->count() > 1 ? 'Show them' : 'Show it')])
            // a delivery mostly gets its own invoice later, but an offer says what everything will cost
            ->fillForm(fn (array $arguments) => ['charges' => $name === 'offer' ? $charges($arguments)->keys()->all() : []])
            ->schema(fn (array $arguments) => [
                Text::make(($count = $free($arguments)->count()) > 3 ? "{$count} items have no price. On the paper they cost nothing."
                    : $free($arguments)->join(', ', ' and ').($count > 1 ? ' have no price. On the paper they cost nothing.' : ' has no price. On the paper it costs nothing.'))
                    ->color('warning')->extraAttributes(['class' => 'erp-says'])->visible($count > 0),
                CheckboxList::make('charges')->label('Put the delivery on it too')->options($charges($arguments)->all())->visible($charges($arguments)->isNotEmpty())
                    ->dehydrateStateUsing(fn (?array $state) => array_map(intval(...), $state ?? [])),
            ]);
    }
}
