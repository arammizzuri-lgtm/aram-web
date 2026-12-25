<?php

namespace App\Filament\Pages;

use App\Models\Task;
use App\Support\DashboardRange;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\ToggleButtons;
use Filament\Pages\Dashboard as BaseDashboard;
use Filament\Pages\Dashboard\Concerns\HasFiltersForm;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Contracts\View\View;

/**
 * Home: what waits for the studio and what happened lately, then how the
 * website does. The website's part has one period (filtersForm), which every
 * figure, chart and table in it follows.
 */
class Dashboard extends BaseDashboard
{
    use HasFiltersForm;

    protected static ?string $title = 'Home';

    protected string $view = 'filament.pages.dashboard';

    /** The greeting, in the place of a title. */
    public function getHeader(): ?View
    {
        $now = now(Task::TZ);

        return view('filament.pages.dashboard-head', [
            'hello' => 'Good '.match (true) {
                $now->hour < 12 => 'morning', $now->hour < 18 => 'afternoon', default => 'evening',
            }.', '.str((string) auth()->user()?->name)->before(' '),
            'date' => $now->format('l j F Y'),
        ]);
    }

    public function filtersForm(Schema $schema): Schema
    {
        $custom = fn (Get $get) => $get('range') === DashboardRange::CUSTOM;

        return $schema->columns(1)->components([
            ToggleButtons::make('range')->label('Period')->hiddenLabel()
                ->options(DashboardRange::options())->default(DashboardRange::defaultValue())
                ->grouped()->live(),
            DatePicker::make('startDate')->label('From')->visible($custom)->live(),
            DatePicker::make('endDate')->label('To')->visible($custom)->live(),
        ]);
    }
}
