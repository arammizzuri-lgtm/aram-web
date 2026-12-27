<?php

namespace App\Http\Controllers;

use App\Support\ItemPhoto;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** A photo of an item. Its name changes when the photo does, so a browser may keep it for good. */
class PhotoController extends Controller
{
    public function __invoke(string $size, string $name): StreamedResponse
    {
        $path = ItemPhoto::path($size, $name) ?? abort(404);

        return ItemPhoto::disk()->response($path, headers: ['Cache-Control' => 'private, max-age=31536000, immutable', 'X-Content-Type-Options' => 'nosniff']);
    }
}
