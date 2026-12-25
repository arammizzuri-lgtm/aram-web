<?php

namespace App\Filament\Resources\ContactMessages\Tables;

use App\Enums\LeadStatus;
use App\Models\ContactMessage;
use App\Support\Enquiry;
use App\Support\TrafficSource;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\SelectColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ContactMessagesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with('project'))
            ->columns([
                // On a phone: who, their number and when; a tap opens the rest. An envelope until it is opened.
                TextColumn::make('name')->searchable()->sortable()->wrap()->weight(FontWeight::SemiBold)
                    ->icon(fn (ContactMessage $r) => $r->is_read ? null : Heroicon::Envelope)->iconColor('warning')
                    ->tooltip(fn (ContactMessage $r) => $r->is_read ? null : 'Not opened yet')
                    ->description(fn (ContactMessage $r) => str_replace(' ', "\u{A0}", $r->phone ?: (string) $r->email)),
                // changed right here, without opening the enquiry
                SelectColumn::make('status')->options(LeadStatus::class)->selectablePlaceholder(false)
                    ->sortable()->width('10rem')->visibleFrom('md'),
                TextColumn::make('project_type')->label('Type')
                    ->formatStateUsing(fn (ContactMessage $r) => $r->typeLabel())->placeholder('—')->visibleFrom('md'),
                TextColumn::make('city')->placeholder('—')->toggleable()->visibleFrom('xl'),
                TextColumn::make('budget')->formatStateUsing(fn (ContactMessage $r) => $r->budgetLabel())
                    ->placeholder('—')->toggleable()->visibleFrom('xl'),
                TextColumn::make('timeline')->formatStateUsing(fn (ContactMessage $r) => $r->timelineLabel())
                    ->placeholder('—')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('project.name')->label('About project')->placeholder('—')
                    ->limit(28)->toggleable()->visibleFrom('xl'),
                TextColumn::make('source')->label('Came from')->placeholder('—')
                    ->formatStateUsing(fn (?string $state) => TrafficSource::label($state))->toggleable()->visibleFrom('xl'),
                TextColumn::make('message')->limit(50)->wrap()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('created_at')->label('Received')->since()->sortable()
                    ->dateTimeTooltip('j M Y, H:i', 'Asia/Baghdad'),
            ])
            ->filters([
                SelectFilter::make('project_type')->label('Type')
                    ->options(fn () => Enquiry::englishOptions(Enquiry::types())),
                SelectFilter::make('budget')->options(Enquiry::englishOptions(Enquiry::budgets())),
                SelectFilter::make('source')->label('Came from')->options(TrafficSource::labels()),
                SelectFilter::make('timeline')->options(Enquiry::englishOptions(Enquiry::timelines())),
                TernaryFilter::make('is_read')->label('Opened'),
            ])
            ->recordActions([
                ActionGroup::make([
                    EditAction::make()->label('Open')->icon(Heroicon::OutlinedInbox),
                    Action::make('whatsapp')->label('WhatsApp')->icon(Heroicon::OutlinedChatBubbleLeftRight)
                        ->visible(fn (ContactMessage $r) => filled($r->whatsappUrl()))
                        ->url(fn (ContactMessage $r) => $r->whatsappUrl(), shouldOpenInNewTab: true),
                    DeleteAction::make(),
                ]),
            ])
            ->emptyStateHeading('No enquiries here')
            ->emptyStateDescription('What people send from the contact form and the cost estimator arrives here.')
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
