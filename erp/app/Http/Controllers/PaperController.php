<?php

namespace App\Http\Controllers;

use App\Services\Deals\PaperSheet;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/** An invoice or a price offer by itself, as the client gets it. With ?version=1 the one before it was updated. */
class PaperController extends Controller
{
    public function __invoke(Request $request, string $kind, int $paper): View
    {
        return view('erp.paper', PaperSheet::of(PaperSheet::find($kind, $paper), $request->integer('version') ?: null));
    }
}
