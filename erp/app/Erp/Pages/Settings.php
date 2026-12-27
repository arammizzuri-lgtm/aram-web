<?php

namespace App\Erp\Pages;

use App\Erp\Page;
use App\Models\Company;
use App\Models\ExpenseCategory;
use App\Services\Currency\LastRate;
use App\Support\Kurdistan;
use App\Support\Typed;
use Filament\Facades\Filament;
use Illuminate\Support\Carbon;

/** Behind the gear: what is the same for every order. A press opens the pop-up that changes it. */
class Settings extends Page
{
    protected static ?string $title = 'Settings';

    protected string $view = 'erp.pages.settings';

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        return [
            'from' => Company::sender(),
            'rates' => [$this->rate('IQD', '1 $ in dinars'), $this->rate('CNY', '1 $ in yuan')],
            'kinds' => ExpenseCategory::query()->ofTheBusiness()->where('is_active', true)->orderBy('sort_order')->orderBy('id')->get()
                ->map(fn (ExpenseCategory $kind) => ['key' => $kind->id, 'name' => $kind->name, 'says' => '', 'amount' => '', 'opens' => ['kind', ['kind' => $kind->id]]])->all(),
            'signIn' => [['key' => 'sign-in', 'name' => auth()->user()->email, 'says' => 'Change the e-mail or the password', 'amount' => '', 'url' => Filament::getProfileUrl()]],
        ];
    }

    /** @return array<string, mixed> */
    private function rate(string $currency, string $name): array
    {
        $rates = app(LastRate::class);
        $last = $rates->of($currency);
        $typed = $rates->typed($currency);

        return [
            'key' => $currency, 'name' => $name, 'opens' => ['rate', ['currency' => $currency]],
            'says' => $typed === null ? '' : 'Last typed '.(($day = Kurdistan::dayOf(Carbon::parse($typed->created_at))) === 'today' ? $day : "on {$day}"),
            // as many decimals as were typed: a rate is no price
            'amount' => $last === null ? '' : ($currency === 'CNY' ? '¥'.Typed::shown($last) : Typed::shown($last).' IQD'),
        ];
    }
}
