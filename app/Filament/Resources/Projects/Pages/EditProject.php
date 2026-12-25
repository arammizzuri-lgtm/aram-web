<?php

namespace App\Filament\Resources\Projects\Pages;

use App\Filament\Resources\Projects\ProjectResource;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Icons\Heroicon;

class EditProject extends EditRecord
{
    use \App\Filament\Concerns\DrawsOpenSections;
    use \App\Filament\Concerns\ShowsTranslations;

    protected static string $resource = ProjectResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('viewPage')
                ->label('View page')
                ->icon(Heroicon::OutlinedArrowTopRightOnSquare)
                ->color('gray')
                ->url(fn (): ?string => $this->record->hasPage() ? $this->record->pageUrl() : null, shouldOpenInNewTab: true)
                ->visible(fn (): bool => $this->record->hasPage()),
            // the poster for the building site's fence, with the QR code to this page
            Action::make('siteBoard')
                ->label('Site board')
                ->icon(Heroicon::OutlinedQrCode)
                ->color(fn (): string => $this->record->statusClass() === 'build' ? 'primary' : 'gray')
                ->url(fn (): string => route('filament.studio-aks-panel.project-board', $this->record), shouldOpenInNewTab: true)
                ->visible(fn (): bool => $this->record->hasPage()),
            DeleteAction::make(),
            RestoreAction::make(),
            ForceDeleteAction::make(),
        ];
    }

    /** Its page, its building progress and its tasks, as tabs across the top. */
    public function hasCombinedRelationManagerTabsWithContent(): bool
    {
        return true;
    }

    public function getContentTabLabel(): ?string
    {
        return 'Project page';
    }

    public function getContentTabIcon(): Heroicon
    {
        return Heroicon::OutlinedBuildingOffice2;
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        return ProjectResource::splitImages($data);
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        return ProjectResource::mergeImages($data);
    }
}
