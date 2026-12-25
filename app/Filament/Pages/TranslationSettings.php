<?php

namespace App\Filament\Pages;

use App\Models\SiteSetting;
use App\Support\Translator;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Concerns\HasUnsavedDataChangesAlert;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\HtmlString;

/** Whether saving fills in the empty languages, and the Claude key it translates with (App\Support\Translator). */
class TranslationSettings extends Page
{
    use HasUnsavedDataChangesAlert;

    protected string $view = 'filament.pages.settings';

    protected static ?string $title = 'Translation';

    protected static ?string $slug = 'translation';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public function mount(): void
    {
        $this->form->fill(['enabled' => Translator::enabled(), 'api_key' => '']);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            Section::make('The other languages, filled in when you save')
                ->description('Write in English, or only in Kurdish: when you save, the languages still empty are translated. What is already written is never changed, and clients’ and partners’ own words are left alone. Read a translation over before it goes live.')
                ->schema([
                    Toggle::make('enabled')->label('Translate the empty languages')->default(true),
                    TextInput::make('api_key')->label('Claude API key')
                        ->password()->revealable()
                        ->placeholder(Translator::hasKey() ? 'Saved. Leave empty to keep it.' : 'sk-ant-…')
                        ->helperText(new HtmlString('From <a href="https://platform.claude.com/settings/keys" target="_blank" rel="noopener">platform.claude.com → API keys</a>. Stored encrypted. Saving costs about a cent or less; a long landmark, a few cents.')),
                ]),
        ]);
    }

    public function save(): void
    {
        $state = $this->form->getState();
        SiteSetting::put(Translator::ENABLED, ! empty($state['enabled']) ? '1' : '0', 'translate');
        if (filled($state['api_key'] ?? null)) {
            Translator::storeKey($state['api_key']);
        }
        SiteSetting::flushCache();

        $this->form->fill(array_merge($state, ['api_key' => '']));
        $this->rememberData();
        Notification::make()->success()->title('Saved')
            ->body(Translator::hasKey() ? null : 'Add a Claude API key to start translating.')->send();
    }
}
