<?php

namespace App\Filament\Auth;

use Filament\Auth\Pages\EditProfile;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Alignment;

/** My account: the name and e-mail you sign in with, and the password, set out like every other form here. */
class Account extends EditProfile
{
    protected static ?string $title = 'My account';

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
            Section::make('Password')->description('Empty, it stays as it is. A new one, or a new e-mail address, asks for the one you have now.')->columns(2)->schema([
                $this->getPasswordFormComponent(),
                $this->getPasswordConfirmationFormComponent(),
                $this->getCurrentPasswordFormComponent(),
            ]),
        ]);
    }

    public function getFormActionsAlignment(): string|Alignment
    {
        return Alignment::End;
    }
}
