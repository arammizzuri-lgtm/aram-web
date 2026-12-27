<?php

namespace App\Support;

use App\Models\Customer;
use App\Models\CustomerInvoiceLine;
use App\Models\DealLine;
use App\Models\QuotationLine;
use GdImage;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;

/** The photos of items: private files, each in two sizes. The signed-in owner opens all of them, a client only their own. */
final class ItemPhoto
{
    private const FOLDER = 'deal-photos';

    /** The longest side in pixels. "small" is for lists and is made the first time it is asked for. */
    public const SIZES = ['small' => 320, 'full' => 1600];

    /** The browser has made it small already; this is for the one that could not. */
    public static function store(UploadedFile $file): string
    {
        if (! $file->isValid()) {
            throw new InvalidArgumentException('This photo is too big');
        }

        return self::keep($file->getContent());
    }

    /** @param  string  $file  what is in it */
    public static function keep(string $file): string
    {
        $photo = self::sized($file, self::SIZES['full'])
            ?? throw new InvalidArgumentException('This is not a photo. Use JPG, PNG or WebP');
        $path = self::FOLDER.'/'.Str::random(40).'.jpg';
        self::disk()->put($path, $photo);

        return $path;
    }

    public static function url(?string $path, string $size = 'small'): ?string
    {
        return blank($path) ? null : route('filament.new.photo', [$size, basename($path)], false);
    }

    /** Is it on an order or a paper of this client? */
    public static function isOf(Customer $client, string $name): bool
    {
        $path = self::FOLDER.'/'.$name;

        return DealLine::withTrashed()->where('photo_path', $path)->whereHas('deal', fn ($deal) => $deal->whereBelongsTo($client))->exists()
            || CustomerInvoiceLine::query()->where('photo_path', $path)->whereHas('invoice', fn ($invoice) => $invoice->whereBelongsTo($client))->exists()
            || QuotationLine::query()->where('photo_path', $path)->whereHas('quotation.deal', fn ($deal) => $deal->whereBelongsTo($client))->exists();
    }

    /** Where the file of this size is, or null when there is no such photo. */
    public static function path(string $size, string $name): ?string
    {
        $full = self::FOLDER.'/'.$name;
        if (! self::disk()->exists($full)) {
            return null;
        }
        $small = self::FOLDER."/small/{$name}.jpg";
        if ($size === 'full' || self::disk()->exists($small)) {
            return $size === 'full' ? $full : $small;
        }
        $made = self::sized(self::disk()->get($full), self::SIZES['small']);

        return $made !== null && self::disk()->put($small, $made) ? $small : $full;
    }

    public static function disk(): Filesystem
    {
        return Storage::disk(config('filament.default_filesystem_disk', config('filesystems.default')));
    }

    /** As a JPEG no longer than this on either side, on white where it was see-through. Null when it is no picture. */
    private static function sized(string $file, int $longest): ?string
    {
        // shortcut: 40 megapixels is what the server's memory holds; the browser sends far less
        [$width, $height] = @getimagesizefromstring($file) ?: [0, 0];
        $photo = $width * $height > 0 && $width * $height <= 40_000_000 ? @imagecreatefromstring($file) : false;
        if ($photo === false) {
            return null;
        }
        $by = min(1, $longest / max($width, $height));
        $sheet = imagecreatetruecolor(max(1, (int) round($width * $by)), max(1, (int) round($height * $by)));
        imagefill($sheet, 0, 0, imagecolorallocate($sheet, 255, 255, 255));
        imagecopyresampled($sheet, $photo, 0, 0, 0, 0, imagesx($sheet), imagesy($sheet), $width, $height);
        ob_start();
        imagejpeg(self::upright($sheet, $file), null, 85);

        return ob_get_clean();
    }

    /** A phone writes into the file how to turn the photo, and leaves it lying. A JPEG made here has lost that note. */
    private static function upright(GdImage $sheet, string $file): GdImage
    {
        if (! function_exists('exif_read_data')) {
            return $sheet;
        }
        $stream = fopen('php://temp', 'r+b');
        fwrite($stream, $file);
        rewind($stream);
        $turn = @exif_read_data($stream)['Orientation'] ?? 1;

        $sheet = match ($turn) {
            3, 4 => imagerotate($sheet, 180, 0),
            5, 6 => imagerotate($sheet, -90, 0),
            7, 8 => imagerotate($sheet, 90, 0),
            default => $sheet,
        };
        if (in_array($turn, [2, 4, 5, 7], true)) {
            imageflip($sheet, IMG_FLIP_HORIZONTAL);
        }

        return $sheet;
    }
}
