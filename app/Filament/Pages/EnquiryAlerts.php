<?php

namespace App\Filament\Pages;

use App\Models\SiteSetting;
use App\Support\StudioMail;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Concerns\HasUnsavedDataChangesAlert;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Settings → E-mail alerts: what is e-mailed to the studio, where, and the mailbox that sends it.
 *
 * Kept here rather than in .env because this host has no shell and caches
 * its configuration on deploy — see App\Support\StudioMail. The "Send a test
 * e-mail" button answers the only question that matters right away: does it
 * actually arrive?
 */
class EnquiryAlerts extends Page
{
    use HasUnsavedDataChangesAlert;   // leaving with changes not saved asks first

    protected string $view = 'filament.pages.settings';

    protected static ?string $title = 'E-mail alerts';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public function mount(): void
    {
        $this->form->fill([
            'enabled' => StudioMail::enabled(),
            'weekly' => \App\Support\WeeklyReport::enabled(),
            'morning' => \App\Support\MorningTasks::enabled(),
            'to' => setting(StudioMail::TO),
            'host' => setting(StudioMail::HOST),
            'port' => setting(StudioMail::PORT) ?: '465',
            'username' => setting(StudioMail::USERNAME),
            'password' => '',
            'from' => setting(StudioMail::FROM),
        ]);
    }

    public function form(Schema $schema): Schema
    {
        $hasPassword = filled(setting(StudioMail::PASSWORD));

        return $schema->statePath('data')->components([
            Section::make('What you are sent')->schema([
                Toggle::make('enabled')->label('Every enquiry, as it arrives')->default(true)
                    ->helperText('With buttons to reply, WhatsApp or call the person who wrote.'),
                Toggle::make('weekly')->label('The week on the website, every Sunday morning')->default(true)
                    ->helperText('Visitors and how they found you, the projects viewed most and every enquiry, beside the week before.'),
                Toggle::make('morning')->label('Today’s tasks, every morning from 08:00')->default(true)
                    ->helperText('What is late and what is due today. Nothing is sent on a day with nothing to do.'),
                TextInput::make('to')->label('Send them to')
                    ->placeholder(setting('contact_email_new', 'Info@arammizuri.com'))
                    ->helperText('One address, or several with commas between them. While it is empty, they go to the e-mail shown on the website.'),
            ]),

            Section::make('The mailbox that sends them')
                ->description('Make one for the website in cPanel → Email Accounts, then copy its details from Connect Devices → Outgoing Server. Until this is filled in, the server’s own mail is used.')
                ->columns(2)
                ->schema([
                    // the server's name — an e-mail address here was the common mistake
                    TextInput::make('host')->label('Outgoing server')->placeholder('mail.arammizuri.com')
                        ->rule('regex:/^\s*[A-Za-z0-9.-]+\.[A-Za-z]{2,}\s*$/')
                        ->validationMessages(['regex' => 'This is the server’s name, like mail.arammizuri.com. The e-mail address goes in Mailbox.'])
                        ->dehydrateStateUsing(fn ($state) => strtolower(trim((string) $state))),
                    Select::make('port')->label('Port')
                        ->options(['465' => '465, SSL/TLS (recommended)', '587' => '587, STARTTLS'])
                        ->native(false)->default('465')->selectablePlaceholder(false),
                    // with a server set, the mailbox and its password are needed too, or nothing is sent
                    TextInput::make('username')->label('Mailbox')->email()
                        ->placeholder('website@arammizuri.com')
                        ->requiredWith('host')
                        ->validationMessages(['required_with' => 'The mailbox’s address is needed with the server; without it nothing is sent.']),
                    TextInput::make('password')->label('Its password')
                        ->password()->revealable()
                        ->placeholder($hasPassword ? 'Saved. Leave empty to keep it.' : '')
                        ->helperText('Stored encrypted.')
                        ->required(fn (Get $get) => filled($get('host')) && ! $hasPassword)
                        ->validationMessages(['required' => 'The mailbox’s password is needed the first time.']),
                    TextInput::make('from')->label('Shown as the sender')->email()
                        ->placeholder('The mailbox’s own address')
                        ->columnSpanFull(),
                ]),
        ]);
    }

    public function save(): void
    {
        $state = $this->form->getState();

        SiteSetting::put(StudioMail::ENABLED, ! empty($state['enabled']) ? '1' : '0', 'alerts');
        SiteSetting::put(\App\Support\WeeklyReport::ENABLED, ! empty($state['weekly']) ? '1' : '0', 'alerts');
        SiteSetting::put(\App\Support\MorningTasks::ENABLED, ! empty($state['morning']) ? '1' : '0', 'alerts');
        foreach (['to' => StudioMail::TO, 'host' => StudioMail::HOST, 'port' => StudioMail::PORT,
            'username' => StudioMail::USERNAME, 'from' => StudioMail::FROM] as $field => $key) {
            SiteSetting::put($key, trim((string) ($state[$field] ?? '')), 'alerts');
        }
        if (filled($state['password'] ?? null)) {
            StudioMail::storePassword($state['password']);
        }
        SiteSetting::flushCache();

        $this->form->fill(array_merge($state, ['password' => '']));
        $this->rememberData();   // saved: nothing left to warn about
        Notification::make()->success()->title('Saved')->send();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('weeklyNow')
                ->label('Send last week’s report')
                ->icon(Heroicon::OutlinedChartBar)
                ->color('gray')
                ->requiresConfirmation()
                ->modalDescription(fn () => 'Last week, Sunday to Saturday, goes to '
                    .(implode(', ', StudioMail::recipients()) ?: 'nobody: there is no valid address').'.')
                ->action(function () {
                    [$start, $end] = \App\Support\WeeklyReport::lastWeek();
                    $error = \App\Support\WeeklyReport::send($start, $end);
                    $error === null
                        ? Notification::make()->success()->title('Weekly report sent')->body('Check the inbox of: '.implode(', ', StudioMail::recipients()))->send()
                        : Notification::make()->danger()->title('The report could not be sent')->body($error)->persistent()->send();
                }),
            Action::make('test')
                ->label('Send a test e-mail')
                ->icon(Heroicon::OutlinedPaperAirplane)
                ->color('gray')
                ->requiresConfirmation()
                ->modalDescription(fn () => 'With the settings as they were last saved, to '
                    .(implode(', ', StudioMail::recipients()) ?: 'nobody: there is no valid address').'.')
                ->action(function () {
                    $error = StudioMail::send(new class extends Mailable
                    {
                        public function envelope(): Envelope
                        {
                            return new Envelope(subject: 'Test — enquiry alerts from your website');
                        }

                        public function content(): Content
                        {
                            return new Content(htmlString: '<p style="font-family:Arial,sans-serif">This is a test from the website. '
                                .'If you are reading it, new enquiries will reach you here.</p>');
                        }
                    });

                    $error === null
                        ? Notification::make()->success()->title('Test e-mail sent')
                            ->body('Check the inbox (and the spam folder) of: '.implode(', ', StudioMail::recipients()))->send()
                        : Notification::make()->danger()->title('The test e-mail could not be sent')
                            ->body($error)->persistent()->send();
                }),
        ];
    }
}
