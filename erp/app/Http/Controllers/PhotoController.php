<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Support\ItemPhoto;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** A photo of an item. Its name changes when the photo does, so a browser may keep it for good. */
class PhotoController extends Controller
{
    /** A photo for a good of a price list. */
    public function good(Request $request, Product $product): JsonResponse
    {
        try {
            $product->update(['photo_path' => ItemPhoto::store($request->file('photo') ?? throw new InvalidArgumentException('Choose a photo'))]);
        } catch (InvalidArgumentException $refused) {
            return response()->json(['message' => $refused->getMessage()], 422);
        }

        return response()->json([]);
    }

    public function __invoke(string $size, string $name): StreamedResponse
    {
        $path = ItemPhoto::path($size, $name) ?? abort(404);

        return ItemPhoto::disk()->response($path, headers: ['Cache-Control' => 'private, max-age=31536000, immutable', 'X-Content-Type-Options' => 'nosniff']);
    }
}
