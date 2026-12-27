<?php

namespace App\Services\Import;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** The file of a supplier while one looks at it: read once, private, and gone after a day. */
final class PriceListFile
{
    public const FOLDER = 'price-list-files';

    /** @return string what it is called from now on */
    public static function keep(UploadedFile $file): string
    {
        $sheets = app(SheetReader::class)->sheets($file->getRealPath());
        foreach (self::disk()->files(self::FOLDER) as $old) {
            self::disk()->lastModified($old) < time() - 86400 && self::disk()->delete($old);
        }
        $name = Str::random(40);
        self::disk()->putFileAs(self::FOLDER, $file, $name);
        self::disk()->put(self::FOLDER."/{$name}.json", json_encode(['name' => mb_substr($file->getClientOriginalName(), 0, 255), 'sheets' => $sheets], JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE));

        return $name;
    }

    /** @return ?array{name: string, sheets: list<array{name: string, rows: list<list<string>>, more: bool, money: array<int, string>, photos: array<int, string>}>} */
    public static function read(?string $name): ?array
    {
        return preg_match('/^[A-Za-z0-9]{40}$/', (string) $name) ? json_decode((string) self::disk()->get(self::FOLDER."/{$name}.json"), true) : null;
    }

    public static function book(string $name): Workbook
    {
        return new Workbook(self::disk()->path(self::FOLDER."/{$name}"));
    }

    private static function disk(): Filesystem
    {
        return Storage::disk('local');
    }
}
