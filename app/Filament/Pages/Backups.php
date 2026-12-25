<?php

namespace App\Filament\Pages;

use Filament\Pages\Page;

/**
 * Settings → Backups: download the database as it is now, everything with the
 * photographs, or the database as it was before one of the last deploys (those
 * copies are taken by .cpanel.yml through `php artisan backup:db`).
 */
class Backups extends Page
{
    protected string $view = 'filament.pages.backups';

    protected static ?string $title = 'Backups';
}
