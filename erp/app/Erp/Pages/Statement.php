<?php

namespace App\Erp\Pages;

use App\Models\Customer;
use App\Services\Customers\CustomerAccount;
use App\Services\Customers\Statement as StatementOf;
use App\Support\PaperWords;
use Filament\Panel;
use Livewire\Attributes\Locked;

/** The statement of a client. It is always of today and kept nowhere. */
class Statement extends Sheet
{
    #[Locked]
    public int $clientId;

    #[Locked]
    public string $writtenIn;

    public static function getRoutePath(Panel $panel): string
    {
        return '/clients/{customer}/statement';
    }

    public function mount(Customer $customer): void
    {
        [$this->clientId, $this->writtenIn] = [$customer->id, $customer->document_language === 'ckb' ? 'ckb' : 'en'];
    }

    protected function client(): Customer
    {
        return Customer::query()->findOrFail($this->clientId);
    }

    public function back(): array
    {
        return ['label' => $this->client()->name, 'url' => Client::getUrl(['customer' => $this->clientId], panel: 'new')];
    }

    public function getSubheading(): string
    {
        $client = $this->client();

        return CustomerAccount::sentence($client->name, app(CustomerAccount::class)->owes($client));
    }

    /** Only here: the papers of the client keep theirs. */
    public function language(string $language): void
    {
        abort_unless(in_array($language, ['en', 'ckb'], true), 404);

        $this->writtenIn = $language;
    }

    public function sent(): void {}

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $client = $this->client();
        $sheet = StatementOf::of($client, $this->writtenIn);
        $words = [PaperWords::get('hello', $this->writtenIn), $sheet['title'], ...array_map(fn (array $due) => implode(': ', $due), $sheet['dues'])];

        return [
            'name' => $sheet['name'],
            'address' => route('filament.new.statement', [$this->clientId, 'l' => $this->writtenIn], false),
            'key' => md5(json_encode($sheet)),
            'language' => $this->writtenIn,
            'photos' => null,
            'client' => $client->name,
            'chat' => $client->chat(implode("\n", $words)),
            'link' => $this->link(),
            'changed' => null,
            'replaced' => null,
            'older' => [],
        ];
    }
}
