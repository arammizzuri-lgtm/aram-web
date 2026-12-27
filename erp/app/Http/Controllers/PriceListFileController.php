<?php

namespace App\Http\Controllers;

use App\Models\Supplier;
use App\Services\Import\PriceListFile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

/** Takes the Excel file of a supplier; the page then shows what is in it. */
class PriceListFileController extends Controller
{
    public function __invoke(Request $request, Supplier $supplier): JsonResponse
    {
        try {
            $file = $request->file('file') ?? throw new InvalidArgumentException('Choose a file');
            $file->isValid() || throw new InvalidArgumentException('This file is too big');

            return response()->json(['file' => PriceListFile::keep($file)]);
        } catch (InvalidArgumentException $refused) {
            return response()->json(['message' => $refused->getMessage()], 422);
        }
    }
}
