<?php

namespace App\Erp;

use App\Erp\Pages\Settings;
use Filament\Auth\Pages\EditProfile;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Contracts\View\View;

/** The e-mail and the password to sign in with. Filament's own page, as "My account" in the website's admin. */
class Account extends EditProfile
{
    protected static ?string $title = 'Your sign-in';

    public function defaultForm(Schema $schema): Schema
    {
        return parent::defaultForm($schema)->inlineLabel(false);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Who signs in')->columns(2)->schema([
                $this->getNameFormComponent(),
                $this->getEmailFormComponent(),
            ]),
            Section::make('Password')->description('Empty, it stays as it is. A new one, or a new e-mail address, asks for the one you have now, and signs out every other phone and computer.')->columns(2)->schema([
                $this->getPasswordFormComponent(),
                $this->getPasswordConfirmationFormComponent(),
                $this->getCurrentPasswordFormComponent(),
            ]),
        ]);
    }

    public function getHeader(): View
    {
        return view('erp.shell.page-head', [
            'title' => self::$title, 'place' => null, 'tabs' => [], 'facts' => null, 'subheading' => null, 'actions' => [],
            'back' => ['label' => 'Settings', 'url' => Settings::getUrl(panel: 'new')],
        ]);
    }
}
