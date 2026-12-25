<?php

namespace App\Filament\Forms;

use App\Support\Translator;
use Closure;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Group;

/** What the admin's forms share, so the same thing looks and works the same in all of them. */
final class Parts
{
    private const LANGUAGES = [
        'en' => ['English', []],
        'ku' => ['Kurdish', ['dir' => 'rtl', 'lang' => 'ckb']],
        'ar' => ['Arabic', ['dir' => 'rtl', 'lang' => 'ar']],
    ];

    /**
     * One text in the site's three languages, side by side; the form's language
     * switch (shell/languages) shows one of them or all.
     *
     * @param  string  $en  its English column: name (then name_ku, name_ar) or title_en (title_ku, title_ar)
     * @param  int  $rows  0 for one line, else a box of so many
     * @param  ?Closure  $each  fn (TextInput|Textarea $field, string $lang), for what one language has of its own
     */
    public static function languages(string $en, string $label, int $rows = 0, ?string $help = null, ?int $max = null, ?Closure $each = null): Grid
    {
        $fields = [];
        foreach (Translator::columns($en) as $lang => $column) {
            [$language, $attributes] = self::LANGUAGES[$lang];
            $fields[] = $field = ($rows ? Textarea::make($column)->rows($rows)->autosize() : TextInput::make($column))
                ->label("$label ($language)")
                ->maxLength($max ?? ($rows ? null : 400))
                ->extraInputAttributes($attributes)
                ->helperText($help)
                // side by side, the same line of help is said once
                ->extraFieldWrapperAttributes($lang === 'en' ? [] : ['class' => 'am-help-again']);
            $each && $each($field, $lang);
        }

        return Grid::make(3)->columnSpanFull()->schema($fields);
    }

    /** The switch that puts a thing on the website; its list says Live or Hidden after it. */
    public static function live(string $label = 'Live on the website', string $column = 'is_published'): Toggle
    {
        return Toggle::make($column)->label($label)->default(true);
    }

    /**
     * A section's name: its kind alone in the menu that adds one, and what is in it once it is there.
     *
     * @param  Closure  $in  fn (array $state): what to say of it, in one or more pieces; the empty ones are left out
     */
    public static function kind(string $kind, Closure $in): Closure
    {
        return fn (?array $state) => implode(' · ', array_filter([$kind, ...(array) ($state === null ? [] : $in($state))]));
    }

    /** A small form: what it is about, and beside it (below, on a phone) when and where it shows. */
    public static function sides(array $main, array $side): Grid
    {
        return Grid::make(['default' => 1, 'lg' => 3])->columnSpanFull()->schema([
            Group::make($main)->columnSpan(['lg' => 2]),
            Group::make($side)->columnSpan(['lg' => 1]),
        ]);
    }
}
