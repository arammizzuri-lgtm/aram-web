<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Services\Customers\Statement;
use App\Services\Deals\PaperSheet;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/** What a client gets, by itself. */
class PaperController extends Controller
{
    /** An invoice or a price offer. With ?version=1 the one before it was updated. */
    public function paper(Request $request, string $kind, int $paper): View
    {
        return view('erp.paper', PaperSheet::of(PaperSheet::find($kind, $paper), $request->integer('version') ?: null));
    }

    public function statement(Request $request, int $customer): View
    {
        return view('erp.paper', Statement::of(Customer::query()->findOrFail($customer), $request->query('l') === 'ckb' ? 'ckb' : 'en'));
    }
}
