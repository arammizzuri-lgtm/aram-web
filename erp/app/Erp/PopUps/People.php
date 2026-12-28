<?php

namespace App\Erp\PopUps;

use App\Erp\Pages\Client;
use App\Erp\Pages\Clients;
use App\Erp\Pages\Supplier as SupplierPage;
use App\Erp\Pages\Suppliers;
use App\Models\Customer;
use App\Models\Deal;
use App\Models\DealCharge;
use App\Models\Supplier;
use App\Services\Customers\ClientDoor;
use App\Services\Suppliers\PriceList;
use App\Support\Typed;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ToggleButtons;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Support\Str;
use InvalidArgumentException;

/** Clients and suppliers. A name is enough, the rest can come later. */
trait People
{
    /** {client?} */
    protected function clientAction(): Action
    {
        return $this->person('client', Customer::class, Clients::class, fn (int $id) => Client::getUrl(['customer' => $id], panel: 'new'), function (Customer $client): ?string {
            [$orders, $payments] = [$client->deals()->orders()->count(), $client->payments()->count()];
            $services = DealCharge::query()->where('kind', 'service')->whereRelation('deal', 'customer_id', $client->id)->count();

            return match (true) {
                $orders === 1 => 'has 1 order. Give it to another client or delete it first',
                $orders > 1 => "has {$orders} orders. Give them to another client or delete them first",
                $services > 0 => 'has '.($services === 1 ? '1 charge for a service. Delete it' : "{$services} charges for services. Delete them").' first',
                $payments === 1 => 'has 1 payment. Delete it first',
                $payments > 1 => "has {$payments} payments. Delete them first",
                default => null,
            };
        }, fn (?Customer $client) => [
            ToggleButtons::make('document_language')->label('Papers in')->options(['en' => 'English', 'ckb' => 'Kurdish'])->grouped()->live()->required()->markAsRequired(false),
            TextInput::make('name_ku')->label('Name in Kurdish')->placeholder('For the paper')->maxLength(255)->autocomplete(false)->extraInputAttributes(['dir' => 'rtl'])
                ->visible(fn (Get $get) => $get('document_language') === 'ckb'),
            ToggleButtons::make('default_currency')->label('Pays in')->options(['USD' => 'Dollars', 'IQD' => 'Dinars'])->grouped()->required()->markAsRequired(false),
            self::earlier($client, 'What they still owed you when they were added'),
        ]);
    }

    /** Their private page. {client, do: on, off or pin} */
    protected function clientPageAction(): Action
    {
        return $this->popUp('clientPage', function (array $data, ?Deal $deal, array $arguments): string|Notification {
            $client = Customer::query()->findOrFail($arguments['client']);
            $does = ($arguments['back'] ?? false) ? 'on' : $arguments['do'];
            match ($does) {
                'on' => ClientDoor::open($client),
                'off' => ClientDoor::close($client),
                'pin' => ClientDoor::newPin($client),
            };

            return match ($does) {
                'on' => 'Their page is on',
                'off' => Notification::make()->success()->title('Their page is off')->actions([self::undo('clientPage', $arguments)]),
                'pin' => 'New PIN made. Now send it to them',
            };
        })
            ->modalHidden(fn (array $arguments) => $arguments['do'] !== 'pin')
            ->modalHeading('A new PIN?')
            ->modalDescription('The old PIN stops working, also on a phone that is in already. You send them the new one.')
            ->modalSubmitActionLabel('Make a new PIN');
    }

    /** {supplier?} */
    protected function supplierAction(): Action
    {
        return $this->person('supplier', Supplier::class, Suppliers::class, fn (int $id) => SupplierPage::getUrl(['supplier' => $id], panel: 'new'), function (Supplier $supplier): ?string {
            $orders = Deal::query()->whereHas('lines', fn ($line) => $line->where('supplier_id', $supplier->id))->count();

            return match (true) {
                $orders > 0 => "is in {$orders} ".($orders === 1 ? 'order' : 'orders').'. Give its items another supplier first',
                $supplier->payments()->exists() => 'has a payment. Delete it first',
                PriceList::goods($supplier->id)->isNotEmpty() => 'has a price list. Delete its goods first',
                default => null,
            };
        }, fn (?Supplier $supplier) => [
            TextInput::make('wechat_id')->label('WeChat')->maxLength(64)->autocomplete(false),
            self::earlier($supplier, 'What you still owed them when they were added'),
        ]);
    }

    /** Only there for somebody who has one. */
    private static function earlier(Customer|Supplier|null $person, string $says): TextInput
    {
        return Box::number('opening_balance', minus: true)->label('Earlier balance')->prefix('$')->helperText($says)
            ->dehydrateStateUsing(fn (mixed $state) => Typed::number($state) ?? '0')->visible((float) $person?->opening_balance !== 0.0);
    }

    /**
     * @param  class-string<Customer|Supplier>  $of
     * @param  Closure(int): string  $page  where a new one opens
     * @param  Closure(Customer|Supplier): ?string  $hangs  why it can't be deleted
     * @param  Closure(Customer|Supplier|null): array  $boxes  what only this kind has
     */
    private function person(string $kind, string $of, string $list, Closure $page, Closure $hangs, Closure $boxes): Action
    {
        $known = fn (array $about): Customer|Supplier|null => isset($about[$kind]) ? $of::query()->findOrFail($about[$kind]) : null;

        return $this->popUp($kind, function (array $data, ?Deal $deal, array $arguments) use ($kind, $of, $list, $page, $hangs, $known): string|Notification {
            $person = $known($arguments);
            if ($arguments['delete'] ?? false) {
                if (($why = $hangs($person)) !== null) {
                    throw new InvalidArgumentException("{$person->name} {$why}");
                }
                $this->redirect($list::getUrl(panel: 'new'), navigate: true);

                return $this->remove($person, $person->name);
            }

            $name = Str::squish($data['name']);
            if ($of::query()->whereRaw('lower(name) = lower(?)', [$name])->whereKeyNot($person?->id)->exists()) {
                throw new InvalidArgumentException("There is a {$kind} with this name already");
            }
            if ($person === null) {
                $person = $of::named($name);
                $this->redirect($page($person->id), navigate: true);
            }
            $person->update(['name' => $name] + $data);

            return 'Saved';
        })
            ->modalHeading(fn (array $arguments) => $known($arguments)?->name ?? "New {$kind}")
            ->extraModalFooterActions(fn (Action $action, array $arguments) => self::deleteButton($action, isset($arguments[$kind])))
            ->fillForm(fn (array $arguments) => ($person = $known($arguments)) === null ? ['document_language' => 'en', 'default_currency' => 'USD']
                : ['opening_balance' => Typed::shown($person->opening_balance)] + $person->attributesToArray())
            ->schema(fn (array $arguments) => [
                TextInput::make('name')->label('Name')->required()->markAsRequired(false)->maxLength(255)->autocomplete(false),
                TextInput::make('phone')->label('Phone')->type('tel')->maxLength(64)->autocomplete(false),
                ...$boxes($known($arguments)),
                Box::note(),
            ]);
    }
}
