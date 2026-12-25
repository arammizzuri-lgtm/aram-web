<?php

namespace App\Filament\Resources\Essays\Pages;

use App\Filament\Resources\Essays\EssayResource;
use App\Models\Essay;
use App\Models\Subscriber;
use App\Support\JournalReaders;
use Filament\Notifications\Notification;
use Illuminate\Support\Carbon;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Icons\Heroicon;

class EditEssay extends EditRecord
{
    use \App\Filament\Concerns\DrawsOpenSections;
    use \App\Filament\Concerns\ShowsTranslations;

    protected static string $resource = EssayResource::class;

    protected function getHeaderActions(): array
    {
        return [
            // the page as it is saved now, published or not — a signed link, good for a day
            Action::make('preview')->label('Preview')->icon(Heroicon::OutlinedEye)->color('gray')
                ->url(fn (Essay $record) => $record->previewUrl(), shouldOpenInNewTab: true),
            Action::make('open')->label('Open page')->icon(Heroicon::OutlinedArrowTopRightOnSquare)->color('gray')
                ->url(fn (Essay $record) => $record->url('en'), shouldOpenInNewTab: true)
                ->visible(fn (Essay $record) => $record->is_published),
            // the essay to every journal reader, each in their own language (Journal → Readers)
            Action::make('mailReaders')->label('Send to readers')->icon(Heroicon::OutlinedEnvelope)->color('gray')
                ->visible(fn (Essay $record) => $record->is_published)
                ->requiresConfirmation()
                ->modalHeading('Send this essay to the journal readers?')
                ->modalDescription(function (Essay $record) {
                    $n = Subscriber::count();
                    $text = "It goes to {$n} ".($n === 1 ? 'reader' : 'readers').', each in their own language, with its picture, title, summary and a link.';
                    if ($at = ((array) $record->extras)['mailed_at'] ?? null) {
                        $text .= ' It was already sent on '.Carbon::parse($at)->timezone('Asia/Baghdad')->format('j M Y, H:i').': sending again e-mails everyone twice.';
                    }

                    return $text;
                })
                ->modalSubmitActionLabel('Send')
                ->action(function (Essay $record) {
                    ['sent' => $sent, 'failed' => $failed] = JournalReaders::sendEssay($record);
                    $failed
                        ? Notification::make()->warning()->title("Sent to {$sent}; {$failed} could not be sent")->body('Check the mailbox under Settings → E-mail alerts.')->send()
                        : Notification::make()->success()->title("Sent to {$sent} ".($sent === 1 ? 'reader' : 'readers'))->send();
                }),
            DeleteAction::make(),
        ];
    }
}
