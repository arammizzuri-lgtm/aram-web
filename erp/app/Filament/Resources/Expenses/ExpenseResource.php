<?php

namespace App\Filament\Resources\Expenses;

use App\Filament\Actions\RecordDeletion;
use App\Filament\Concerns\KeepsDeletedRecords;
use App\Filament\Resources\Deals\DealResource;
use App\Filament\Resources\Expenses\Pages\ManageExpenses;
use App\Models\Deal;
use App\Models\Expense;
use BackedEnum;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class ExpenseResource extends Resource
{
    use KeepsDeletedRecords;

    protected static ?string $model = Expense::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    protected static string|UnitEnum|null $navigationGroup = 'Finance';

    protected static ?int $navigationSort = 1;

    protected static ?string $recordTitleAttribute = 'description';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()
                ->columns(2)
                ->schema([
                    Select::make('expense_category_id')
                        ->label('Category')
                        ->relationship('category', 'name')
                        ->searchable()
                        ->preload()
                        ->required()
                        ->live(),

                    DatePicker::make('expense_date')->label('Date')->default(now())->required(),

                    TextInput::make('description')->required()->maxLength(255)->columnSpanFull(),

                    TextInput::make('amount')->numeric()->required(),

                    Select::make('currency')
                        ->options(['USD' => 'USD', 'IQD' => 'IQD', 'CNY' => 'CNY'])
                        ->default('USD')
                        ->required()
                        ->live()
                        ->afterStateUpdated(fn (?string $state, Set $set) => $set('exchange_rate', match ($state) {
                            'IQD' => Deal::lastRate('iqd_usd_rate'),
                            'CNY' => Deal::lastRate('rmb_usd_rate'),
                            default => null,
                        })),

                    TextInput::make('exchange_rate')
                        ->label(fn (Get $get) => $get('currency').' per 1 USD')
                        ->numeric()
                        ->step('0.000001')
                        ->rule('gt:1')
                        ->helperText('The rate on the day you paid.')
                        ->visible(fn (Get $get) => $get('currency') !== 'USD')
                        ->required(),

                    Select::make('payment_method')
                        ->options([
                            'cash' => 'Cash',
                            'bank_transfer' => 'Bank transfer',
                            'cheque' => 'Cheque',
                            'card' => 'Card',
                        ])
                        ->default('cash'),

                    Select::make('status')
                        ->options(['draft' => 'Draft', 'approved' => 'Approved', 'paid' => 'Paid'])
                        ->default('paid')
                        ->required(),
                ]),

            Section::make('Charge to a deal')
                ->description(
                    'A cost incurred for one customer\'s order belongs on that order, so it '
                    .'shows against the profit it reduced. Leave this empty for general '
                    .'overhead like rent or phone bills.'
                )
                ->schema([
                    Select::make('deal_id')
                        ->label('Deal')
                        // Closed ones too: a bill can arrive after the deal was closed.
                        ->options(fn () => Deal::query()
                            ->with('customer')
                            ->orderByDesc('id')
                            ->get()
                            ->mapWithKeys(fn (Deal $deal) => [
                                $deal->id => $deal->number.' — '.$deal->customer?->name,
                            ]))
                        ->searchable()
                        ->placeholder('General overhead — not tied to a deal'),
                ]),

            Section::make('Reference')
                ->columns(2)
                ->collapsed()
                ->schema([
                    TextInput::make('vendor_name')->label('Paid to')->maxLength(255),
                    TextInput::make('reference')->label('Document reference')->maxLength(255),
                    Textarea::make('notes')->rows(2)->columnSpanFull(),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['category', 'deal']))
            ->emptyStateHeading('No expenses recorded')
            ->emptyStateDescription(
                'Costs that are not goods — inspection, samples, bank charges. Charge one to a deal and it comes off that deal\'s profit.'
            )
            ->emptyStateIcon('heroicon-o-receipt-percent')
            ->columns([
                TextColumn::make('expense_date')->label('Date')->date('d M Y')->sortable(),

                TextColumn::make('description')
                    ->weight('medium')
                    ->description(fn (Expense $record) => $record->vendor_name)
                    ->searchable()
                    ->wrap(),

                TextColumn::make('category.name')->label('Category')->badge()->color('gray')->sortable(),

                TextColumn::make('deal.number')
                    ->label('Deal')
                    ->placeholder('Overhead')
                    ->badge()
                    ->color('info')
                    // Asked of the resource: a written-out path is wrong the
                    // moment the panel moves, and this one was wrong already —
                    // a deal is opened at /edit, and /deals/{id} is no route.
                    ->url(fn (Expense $record) => $record->deal_id
                        ? DealResource::getUrl('edit', ['record' => $record->deal_id])
                        : null),

                TextColumn::make('base_amount')->label('Amount')->money('USD')->alignEnd()->sortable()->summarize(
                    Sum::make()->money('USD')->label('Total')
                ),

                TextColumn::make('status')
                    ->badge()
                    ->color(fn (string $state) => match ($state) {
                        'paid' => 'success',
                        'approved' => 'info',
                        default => 'gray',
                    }),
            ])
            ->defaultSort('expense_date', 'desc')
            ->filters([
                SelectFilter::make('expense_category_id')
                    ->label('Category')
                    ->relationship('category', 'name')
                    ->multiple()
                    ->preload(),

                SelectFilter::make('status')->options([
                    'draft' => 'Draft', 'approved' => 'Approved', 'paid' => 'Paid',
                ]),

                RecordDeletion::filter(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageExpenses::route('/'),
        ];
    }
}
