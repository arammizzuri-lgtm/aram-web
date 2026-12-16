<?php

namespace App\Filament\Pages;

use App\Models\SiteSetting;
use App\Support\Translator;
use BackedEnum;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Concerns\HasUnsavedDataChangesAlert;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\HtmlString;
use UnitEnum;

/** Whether saving fills in the empty languages, and the Claude key it translates with (App\Support\Translator). */
class TranslationSettings extends Page
{
    use HasUnsavedDataChangesAlert;

    protected string $view = 'filament.pages.read-aloud';   // the same plain form-and-save page

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedLanguage;

    protected static string|UnitEnum|null $navigationGroup = 'Website settings';

    protected static ?int $navigationSort = 5;

    protected static ?string $navigationLabel = 'Translation';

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
            Section::make('Fill in the other languages on save')
                ->description('Write a project, essay, landmark, job, partner, testimonial’s name and role, client, category, drawing or greeting in English (or only in Kurdish) and press Save: the empty Kurdish, Arabic or English fields are translated and filled in. Fields that already have text are never changed, so a translation you correct stays as you wrote it. Clients’ and partners’ own quotes are not translated: they are their words. Read the translations over before publishing.')
                ->schema([
                    Toggle::make('enabled')->label('Translate the empty languages when I save')->default(true),
                    TextInput::make('api_key')->label('Claude API key')
                        ->password()->revealable()
                        ->placeholder(Translator::hasKey() ? '•••••••• saved — leave empty to keep' : 'sk-ant-…')
                        ->helperText(new HtmlString('From <a href="https://platform.claude.com/settings/keys" target="_blank" rel="noopener" style="text-decoration:underline">platform.claude.com → API keys</a>. Stored encrypted; never sent to the website’s visitors. A save costs about a cent or less; a long landmark text a few cents.')),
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
        Notification::make()->success()->title('Translation settings saved')
            ->body(Translator::hasKey() ? null : 'Add a Claude API key to start translating.')->send();
    }
}
