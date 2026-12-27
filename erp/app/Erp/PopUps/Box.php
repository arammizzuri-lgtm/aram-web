<?php

namespace App\Erp\PopUps;

use App\Models\Customer;
use App\Models\Deal;
use App\Models\Supplier;
use App\Support\Kurdistan;
use App\Support\Typed;
use Closure;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ToggleButtons;
use Filament\Schemas\Components\FusedGroup;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Support\Str;
use InvalidArgumentException;

/** The boxes that come back in many pop-ups. */
final class Box
{
    /** A number the way people type it: "1,300", "35.25" or "٣٥". */
    public static function number(string $name, bool $minus = false): TextInput
    {
        return TextInput::make($name)->inputMode('decimal')->autocomplete(false)
            ->rule(fn (): Closure => function (string $attribute, mixed $typed, Closure $fail) use ($minus): void {
                try {
                    $minus ? Typed::number($typed) : Typed::amount($typed);
                } catch (InvalidArgumentException $refused) {
                    $fail($refused->getMessage());
                }
            })
            ->dehydrateStateUsing(fn (mixed $state): ?string => Typed::number($state));
    }

    /**
     * An amount and its currency in one box.
     *
     * @param  array<string, string>|Closure  $currencies
     */
    public static function money(string $name, array|Closure $currencies, string $unit = 'currency', bool $required = true, bool $live = false, ?Closure $switched = null): FusedGroup
    {
        return FusedGroup::make([
            self::number($name)->label('Amount')->hiddenLabel()->required($required)->validationAttribute('amount')->columnSpan(['default' => 2])->live(condition: $live),
            Select::make($unit)->label('Currency')->hiddenLabel()->options($currencies)->selectablePlaceholder(false)->required()->markAsRequired(false)->live(condition: $live)->afterStateUpdated($switched),
        ])->label('Amount')->columns(['default' => 3]);
    }

    public static function day(string $name = 'date'): DatePicker
    {
        return DatePicker::make($name)->label('Date')->default(fn () => Kurdistan::today()->toDateString())->required()->markAsRequired(false);
    }

    /** @param  array<string, string>  $ways */
    public static function how(array $ways): ToggleButtons
    {
        return ToggleButtons::make('method')->label('How')->options($ways)->inline()->required()->markAsRequired(false);
    }

    public static function note(): TextInput
    {
        return TextInput::make('notes')->label('Note')->maxLength(500)->placeholder('Only you see it');
    }

    /** A sentence that follows what is typed; nothing while there is nothing to say. */
    public static function says(Closure $words): Text
    {
        return Text::make($words)->extraAttributes(['class' => 'erp-says'])->hidden(fn (Text $component) => blank($component->evaluate($words)));
    }

    /** Pick a client, or type a name the ERP doesn't know yet. */
    public static function client(string $name = 'client'): Select
    {
        return self::pick($name, Customer::class, 'client')->label('Client');
    }

    public static function supplier(string $name = 'supplier'): Select
    {
        return self::pick($name, Supplier::class, 'supplier')->label('Supplier');
    }

    /** @param  class-string<Customer>|class-string<Supplier>  $of */
    private static function pick(string $name, string $of, string $called): Select
    {
        return self::orNew(Select::make($name)->placeholder("Type the {$called}'s name"), $called,
            fn (string $typed) => $of::foundBy($typed)->orderBy('name')->limit(50)->pluck('name', 'id')->all(), fn (mixed $value) => $of::query()->find($value)?->name);
    }

    /**
     * A list to pick from, where a name it doesn't have can be typed: that comes as "new:" and the name.
     *
     * @param  Closure(string, Get): array<int, string>  $names  those with what was typed in them
     * @param  Closure(mixed): ?string  $name  of the one that is picked
     */
    public static function orNew(Select $select, string $called, Closure $names, Closure $name): Select
    {
        return $select->searchable()->native(false)
            ->options(fn (Get $get): array => $names('', $get))
            ->getSearchResultsUsing(function (string $search, Get $get) use ($names, $called): array {
                $typed = Str::squish($search);
                $known = array_any($found = $names($typed, $get), fn (string $name) => mb_strtolower($name) === mb_strtolower($typed));

                return $found + ($known || $typed === '' ? [] : ["new:{$typed}" => "Add “{$typed}” as a new {$called}"]);
            })
            ->getOptionLabelUsing(fn (mixed $value) => Str::startsWith((string) $value, 'new:') ? Str::after($value, 'new:') : $name($value));
    }

    public static function pickedClient(mixed $picked): Customer
    {
        return self::picked($picked, Customer::class);
    }

    public static function pickedSupplier(mixed $picked): Supplier
    {
        return self::picked($picked, Supplier::class);
    }

    /** @param  class-string<Customer>|class-string<Supplier>  $of */
    private static function picked(mixed $picked, string $of): Customer|Supplier
    {
        return Str::startsWith((string) $picked, 'new:') ? $of::named(Str::after($picked, 'new:')) : $of::query()->findOrFail($picked);
    }

    /** One order, found by its client, number or items. */
    public static function order(string $name = 'order'): Select
    {
        $orders = fn (string $typed = '') => Deal::foundBy($typed)->whereNot('status', 'cancelled')->with('customer')->latest('deal_date')->latest('id')->limit(30)->get()
            ->mapWithKeys(fn (Deal $deal) => [$deal->id => self::orderName($deal, client: true)])->all();

        return Select::make($name)->searchable()->native(false)
            ->options(fn (): array => $orders())
            ->getSearchResultsUsing(fn (string $search): array => $orders($search))
            ->getOptionLabelUsing(fn (mixed $value) => ($deal = Deal::with('customer')->find($value)) ? self::orderName($deal, client: true) : null);
    }

    public static function orderName(Deal $deal, bool $client = false): string
    {
        return ($client ? ($deal->customer?->name ?? 'Client deleted').', ' : '').$deal->number.($deal->deal_date ? ", {$deal->deal_date->format('j M')}" : '');
    }
}
