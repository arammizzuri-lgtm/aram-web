<?php

namespace App\Filament\Resources\VisitRequests;

use App\Filament\Resources\VisitRequests\Pages\ListVisitRequests;
use App\Models\VisitRequest;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\TimePicker;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Str;

/**
 * Visits asked for on the website (/visit). Each waits here: Confirm keeps
 * the day and time they asked for (or the one suggested, once they agree);
 * "Suggest another time" picks a new one. Either way the WhatsApp message
 * is then ready, in their language. A row opens what they wrote, in full.
 */
class VisitRequestResource extends Resource
{
    protected static ?string $model = VisitRequest::class;

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?string $modelLabel = 'visit';

    public static function table(Table $table): Table
    {
        $when = fn (VisitRequest $r) => $r->day()->format('D j M').', '.$r->time();

        return $table
            ->defaultSort('created_at', 'desc')
            ->stackedOnMobile()
            ->columns([
                TextColumn::make('name')->searchable()->wrap()->weight(FontWeight::SemiBold)->description(fn (VisitRequest $r) => str_replace(' ', "\u{A0}", (string) $r->phone)),
                TextColumn::make('kind')->label('Visit')->wrap()->formatStateUsing(fn (string $state) => VisitRequest::KINDS[$state] ?? $state)
                    ->description(fn (VisitRequest $r) => Str::limit((string) $r->about, 90) ?: null),
                TextColumn::make('wanted_on')->label('Asked for')->date('D j M')->sortable()
                    ->description(fn (VisitRequest $r) => $r->wanted_time),
                TextColumn::make('status')->badge()
                    ->formatStateUsing(fn (string $state) => ucfirst($state))
                    ->color(fn (string $state) => match ($state) {
                        VisitRequest::CONFIRMED => 'success',
                        VisitRequest::SUGGESTED => 'info',
                        default => 'warning',
                    })
                    ->description(fn (VisitRequest $r) => $r->status === VisitRequest::WAITING ? null : $when($r)),
                TextColumn::make('created_at')->label('Received')->since()->sortable()
                    ->extraHeaderAttributes(['class' => 'am-spare'])->extraCellAttributes(['class' => 'am-spare'])
                    ->dateTimeTooltip('j M Y, H:i', 'Asia/Baghdad'),
            ])
            ->recordActions([
                Action::make('confirm')->label('Confirm')->icon(Heroicon::OutlinedCheck)->color('success')
                    ->visible(fn (VisitRequest $r) => $r->status !== VisitRequest::CONFIRMED)
                    ->requiresConfirmation()
                    ->modalDescription(fn (VisitRequest $r) => $when($r).($r->status === VisitRequest::SUGGESTED ? ' — the time you suggested.' : ' — as they asked.'))
                    ->action(fn (VisitRequest $r) => self::settle($r, VisitRequest::CONFIRMED, $r->day()->toDateString(), $r->time())),
                ActionGroup::make([
                    ViewAction::make()->label('Open')->icon(Heroicon::OutlinedCalendarDays)->modalWidth('lg')
                        ->modalHeading(fn (VisitRequest $r) => $r->name)
                        ->schema([
                            TextEntry::make('about')->hiddenLabel()->extraAttributes(['dir' => 'auto', 'class' => 'am-words'])
                                ->formatStateUsing(fn (string $state) => nl2br(e($state)))->html(),
                            Grid::make(2)->schema([
                                TextEntry::make('kind')->label('Visit')->formatStateUsing(fn (string $state) => VisitRequest::KINDS[$state] ?? $state),
                                TextEntry::make('wanted_on')->label('Asked for')->state(fn (VisitRequest $r) => $r->wanted_on->format('D j M Y').', '.$r->wanted_time),
                                TextEntry::make('phone')->url(fn (VisitRequest $r) => 'tel:'.preg_replace('/[^+\d]/', '', (string) $r->phone)),
                                TextEntry::make('lang')->label('Wrote in')
                                    ->formatStateUsing(fn (string $state) => ['en' => 'English', 'ku' => 'Kurdish', 'ar' => 'Arabic'][$state] ?? $state),
                            ]),
                        ]),
                    Action::make('whatsapp')->label('WhatsApp')->icon(Heroicon::OutlinedChatBubbleLeftRight)
                        ->visible(fn (VisitRequest $r) => $r->status !== VisitRequest::WAITING && filled($r->whatsappUrl()))
                        ->url(fn (VisitRequest $r) => $r->whatsappUrl(), shouldOpenInNewTab: true),
                    Action::make('suggest')->label('Suggest another time')->icon(Heroicon::OutlinedClock)
                        ->modalSubmitActionLabel('Suggest this time')->modalWidth('md')
                        ->visible(fn (VisitRequest $r) => $r->status !== VisitRequest::CONFIRMED)
                        ->fillForm(fn (VisitRequest $r) => ['set_on' => $r->day()->toDateString(), 'set_time' => $r->time()])
                        ->schema([
                            DatePicker::make('set_on')->label('Day')->required()->minDate(now('Asia/Baghdad')->startOfDay()),
                            TimePicker::make('set_time')->label('Time')->required()->seconds(false)->format('H:i'),
                        ])
                        ->action(fn (VisitRequest $r, array $data) => self::settle($r, VisitRequest::SUGGESTED, $data['set_on'], $data['set_time'])),
                    DeleteAction::make(),
                ]),
            ])
            ->emptyStateHeading('No visits asked for')
            ->emptyStateDescription('When someone books a visit on the website, it arrives here for you to confirm or to suggest another time.');
    }

    /** Confirm it or suggest another time, then hand over the WhatsApp message. */
    private static function settle(VisitRequest $r, string $status, string $day, string $time): void
    {
        $r->update(['status' => $status, 'set_on' => $day, 'set_time' => substr($time, 0, 5)]);
        $url = $r->whatsappUrl();

        Notification::make()->success()->persistent()
            ->title($status === VisitRequest::CONFIRMED ? 'Confirmed' : 'Another time suggested')
            ->body($url ? 'Now send it to '.$r->name.' on WhatsApp — the message is ready in their language.'
                : 'Their number does not look like a phone number: call or message '.$r->phone.' yourself.')
            ->actions($url ? [Action::make('send')->label('Send on WhatsApp')->button()->url($url, shouldOpenInNewTab: true)] : [])
            ->send();
    }

    /** Visits are only asked for on the website. */
    public static function canCreate(): bool
    {
        return false;
    }

    /** How many wait for an answer. */
    public static function getNavigationBadge(): ?string
    {
        return (string) VisitRequest::query()->where('status', VisitRequest::WAITING)->count() ?: null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function getPages(): array
    {
        return [
            'index' => ListVisitRequests::route('/'),
        ];
    }
}
