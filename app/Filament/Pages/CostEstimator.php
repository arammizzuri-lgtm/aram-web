<?php

namespace App\Filament\Pages;

use App\Models\SiteSetting;
use App\Support\CostEstimate;
use Filament\Actions\Action;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Pages\Concerns\HasUnsavedDataChangesAlert;
use Filament\Pages\Page;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

/**
 * Settings → Cost estimator: the rates behind "What will your house cost?"
 * (/estimate). Every figure the visitor sees comes from here, through
 * App\Support\CostEstimate. Amounts in US dollars.
 */
class CostEstimator extends Page
{
    use HasUnsavedDataChangesAlert;   // leaving with changes not saved asks first

    protected string $view = 'filament.pages.settings';

    protected static ?string $title = 'Cost estimator';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public function mount(): void
    {
        $values = [];
        foreach (array_keys(CostEstimate::DEFAULTS) as $key) {
            $values[$key] = CostEstimate::get($key);
        }
        $values['enabled'] = CostEstimate::enabled();
        $this->form->fill($values);
    }

    public function form(Schema $schema): Schema
    {
        $usd = fn (string $name, string $label) => TextInput::make($name)->label($label)
            ->numeric()->minValue(0)->prefix('$')->required();

        $levels = [];
        foreach (CostEstimate::LEVELS as $level) {
            array_push($levels,
                TextInput::make($level.'_en')->label('Finish (English)')->required()->maxLength(40),
                TextInput::make($level.'_ku')->label('Finish (Kurdish)')->maxLength(40)
                    ->extraInputAttributes(['dir' => 'rtl', 'lang' => 'ckb']),
                $usd($level.'_low', 'From, per m²'),
                $usd($level.'_high', 'To, per m²'),
                $usd($level.'_bath', 'Each bathroom')->columnSpan(['default' => 2, 'lg' => 1]),
            );
        }

        return $schema->statePath('data')->components([
            Section::make('What will your house cost?')
                ->description('The page where visitors work out a price. They see ranges, never a quote.')
                ->columns(['default' => 1, 'md' => 3])
                ->schema([
                    Toggle::make('enabled')->label('Live on the website')->default(true)
                        ->helperText('When it is off, the page, its band on the homepage and its links are gone.')->columnSpanFull(),
                    TextInput::make('coverage')->label('Plot covered by each floor')->numeric()->minValue(10)->maxValue(100)
                        ->suffix('%')->required()
                        ->helperText('Built area is the plot × this × the floors, unless the visitor gives their own.'),
                    TextInput::make('max_floors')->label('Most floors offered')->numeric()->minValue(1)->maxValue(12)->required(),
                    TextInput::make('iqd_rate')->label('Dinars to the dollar')->numeric()->minValue(0)->suffix('IQD')->required()
                        ->helperText('For the dinars under each range; 0 leaves them out.'),
                ]),

            Section::make('Building, by finish')
                ->description('US dollars for each m² built, from the least to the most. Bathrooms are added on top, each.')
                ->schema([Grid::make(['default' => 2, 'lg' => 5])->schema($levels)->extraAttributes(['class' => 'am-rows am-rows--5'])]),

            Grid::make(['default' => 1, 'lg' => 2])->schema([
                Section::make('Extras')->description('A basement is as large as the ground floor.')->columns(2)->schema([
                    $usd('basement_low', 'Basement, from per m²'),
                    $usd('basement_high', 'Basement, to per m²'),
                    $usd('pool_low', 'Swimming pool, from'),
                    $usd('pool_high', 'Swimming pool, to'),
                ]),

                Section::make('Your design fee')->columns(2)->schema([
                    Radio::make('fee_basis')->hiddenLabel()->options([
                        'percent' => 'A share of the building cost',
                        'per_m2' => 'A rate for each m² built, basement included',
                    ])->required()->live()->columnSpanFull(),
                    TextInput::make('fee_low')->label('From')->numeric()->minValue(0)->required()
                        ->prefix(fn (Get $get) => $get('fee_basis') === 'per_m2' ? '$' : null)
                        ->suffix(fn (Get $get) => $get('fee_basis') === 'per_m2' ? '/ m²' : '%'),
                    TextInput::make('fee_high')->label('To')->numeric()->minValue(0)->required()
                        ->prefix(fn (Get $get) => $get('fee_basis') === 'per_m2' ? '$' : null)
                        ->suffix(fn (Get $get) => $get('fee_basis') === 'per_m2' ? '/ m²' : '%'),
                ]),
            ]),

            Section::make('What a visitor would see')
                ->description('At the saved rates, for a 600 m² plot with 2 floors, a basement, 4 bedrooms and 3 bathrooms in the middle finish.')
                ->schema([
                    TextEntry::make('example')->hiddenLabel()->state(fn () => self::example()),
                ]),
        ]);
    }

    private static function example(): string
    {
        $e = CostEstimate::calculate(CostEstimate::inputs([
            'plot' => 600, 'floors' => 2, 'basement' => true, 'bedrooms' => 4, 'bathrooms' => 3, 'finish' => 'premium',
        ]));

        return number_format($e['built']).' m² built → '.CostEstimate::usdRange($e['construction']).' to build, '
            .CostEstimate::usdRange($e['fee']).' design fee'
            .(($iqd = CostEstimate::iqdRange($e['construction'], $e['iqd_rate'], 'en')) ? ' ('.$iqd.' to build)' : '');
    }

    public function save(): void
    {
        $state = $this->form->getState();

        foreach (array_keys(CostEstimate::DEFAULTS) as $key) {
            $value = $key === 'enabled' ? (! empty($state['enabled']) ? '1' : '0') : trim((string) ($state[$key] ?? ''));
            SiteSetting::put(CostEstimate::PREFIX.$key, $value, 'estimate');
        }
        SiteSetting::flushCache();

        $this->rememberData();   // saved: nothing left to warn about
        Notification::make()->success()->title('Saved')->send();
    }

    /** Look at the page as visitors will. */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('view')->label('View page')
                ->icon(Heroicon::OutlinedArrowTopRightOnSquare)->color('gray')
                ->url(site_url('/estimate', 'en'), shouldOpenInNewTab: true),
        ];
    }
}
