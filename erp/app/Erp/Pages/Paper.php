<?php

namespace App\Erp\Pages;

use App\Erp\OrderSheet;
use App\Erp\Page;
use App\Erp\Quick;
use App\Models\CustomerInvoice;
use App\Models\CustomerInvoiceVersion;
use App\Models\Deal;
use App\Models\Quotation;
use App\Services\Deals\InvoiceWriter;
use App\Services\Deals\PaperSheet;
use App\Services\Deals\QuotationWriter;
use App\Support\Kurdistan;
use App\Support\Money;
use App\Support\PaperWords;
use App\Support\Pricing;
use App\Support\Typed;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Panel;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Js;
use Livewire\Attributes\Locked;

/** An invoice or a price offer as the client gets it. erp.js ("erpPaper") sends, saves and prints it. */
class Paper extends Page
{
    protected string $view = 'erp.pages.paper';

    #[Locked]
    public string $kind;

    #[Locked]
    public int $paperId;

    /** The one before it was updated. It is only looked at. */
    #[Locked]
    public ?int $version = null;

    public static function getRoutePath(Panel $panel): string
    {
        return '/orders/{deal}/{kind}/{paper}';
    }

    public static function at(CustomerInvoice|Quotation $paper, ?int $version = null): string
    {
        return self::getUrl(['deal' => $paper->deal_id, 'kind' => PaperSheet::kind($paper), 'paper' => $paper->id]
            + ($version === null ? [] : ['version' => $version]), panel: 'new');
    }

    public function mount(Deal $deal, string $kind, string $paper): void
    {
        [$this->kind, $this->paperId, $this->version] = [$kind, (int) $paper, request()->integer('version') ?: null];

        abort_unless($this->paper()->deal_id === $deal->id, 404);
    }

    private function paper(): CustomerInvoice|Quotation
    {
        return PaperSheet::find($this->kind, $this->paperId);
    }

    public function back(): array
    {
        $deal = $this->paper()->deal;

        return ['label' => implode(', ', array_filter([$deal->customer?->name, $deal->number])), 'url' => Order::getUrl(['deal' => $deal->id], panel: 'new')];
    }

    public function getTitle(): string
    {
        return PaperSheet::of($this->paper(), $this->version)['name'];
    }

    public function getSubheading(): string
    {
        $paper = $this->paper();
        $state = PaperSheet::state($paper);

        return self::cash($this->version === null ? $paper->total : $this->before($paper)->total, $paper).match (true) {
            $this->version !== null => '',
            $state === 'sent' => ', sent '.self::day($paper->sent_at),
            default => ", {$state}",
        };
    }

    protected function getHeaderActions(): array
    {
        $out = fn (string $what, ?string $kind = null) => "\$dispatch('erp-paper', ".Js::from([$what, $kind]).')';
        $is = fn (string ...$states) => fn (): bool => $this->version === null && in_array($this->paper()->status, $states, true);
        $opens = fn (string $name, string $what, bool $back = false) => Quick::opens($name, ['deal' => $this->paper()->deal_id, $what => $this->paperId] + ($back ? ['back' => true] : [])).'; close()';

        return [
            Action::make('sendPdf')->label('Send PDF')->color('gray')->alpineClickHandler($out('send', 'pdf')),
            Action::make('sendPicture')->label('Send picture')->color('gray')->alpineClickHandler($out('send', 'picture')),
            Action::make('print')->label('Print')->color('gray')->alpineClickHandler($out('print')),
            ActionGroup::make([
                Action::make('savePdf')->label('Save the PDF')->icon(Heroicon::OutlinedArrowDownTray)->alpineClickHandler($out('save', 'pdf').'; close()'),
                Action::make('savePicture')->label('Save the picture')->icon(Heroicon::OutlinedPhoto)->alpineClickHandler($out('save', 'picture').'; close()'),
                ...($this->kind === 'offer' ? [
                    Action::make('accepted')->label('They said yes')->icon(Heroicon::OutlinedHandThumbUp)->visible($is('draft', 'sent'))->alpineClickHandler($opens('accepted', 'offer')),
                    Action::make('notAccepted')->label('They did not say yes')->icon(Heroicon::OutlinedArrowUturnLeft)->visible($is('approved'))->alpineClickHandler($opens('accepted', 'offer', back: true)),
                ] : [
                    Action::make('withdraw')->label('Withdraw this invoice')->icon(Heroicon::OutlinedNoSymbol)->visible($is('draft', 'issued'))->alpineClickHandler($opens('withdraw', 'invoice')),
                    Action::make('putBack')->label('Make it count again')->icon(Heroicon::OutlinedArrowUturnLeft)->visible($is('cancelled'))->alpineClickHandler($opens('withdraw', 'invoice', back: true)),
                ]),
            ])->label('More for this paper')->icon(Heroicon::EllipsisHorizontal)->color('gray')->iconButton()->extraAttributes(['class' => 'am-more']),
        ];
    }

    public function language(string $language): void
    {
        abort_unless($this->version === null && in_array($language, ['en', 'ckb'], true), 404);

        $this->paper()->update(['language' => $language]);
    }

    public function photos(bool $shown): void
    {
        abort_unless($this->version === null, 404);

        $this->paper()->update(['show_photos' => $shown]);
    }

    /** It went out: shared, saved or printed. */
    public function sent(): void
    {
        $paper = $this->paper();

        match (true) {
            $this->version !== null => null,
            $paper instanceof Quotation => app(QuotationWriter::class)->sent($paper),
            default => app(InvoiceWriter::class)->sent($paper),
        };
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $paper = $this->paper();
        $sheet = PaperSheet::of($paper, $this->version);
        $invoice = $paper instanceof CustomerInvoice ? $paper : null;

        return [
            'name' => $sheet['name'],
            'address' => route('filament.new.paper', [$this->kind, $this->paperId] + array_filter(['version' => $this->version]), false),
            // the frame is a new one as soon as anything on the paper is different
            'key' => md5(json_encode($sheet)),
            'language' => $sheet['language'],
            'photos' => $sheet['hasPhotos'] ? $sheet['photos'] : null,
            'client' => $paper->deal->customer?->name ?? 'the client',
            'chat' => self::chat($paper, $sheet),
            'changed' => $this->version === null && $invoice !== null && app(InvoiceWriter::class)->differs($invoice) ? OrderSheet::changed($invoice) : null,
            'deal' => $paper->deal_id,
            'replaced' => $this->version === null ? null : ['on' => self::day($this->before($paper)->created_at), 'by' => self::at($paper)],
            'older' => $invoice === null ? [] : $invoice->versions()->whereNot('version', $this->version)->orderByDesc('version')->get()->map(fn (CustomerInvoiceVersion $old) => [
                'key' => $old->id,
                'name' => CarbonImmutable::parse($old->snapshot['invoice']['updated_on'] ?? $old->snapshot['invoice']['invoice_date'])->format('j M Y'),
                'says' => null,
                'amount' => self::cash($old->total, $paper),
                'url' => self::at($paper, $old->version),
            ])->all(),
        ];
    }

    private function before(CustomerInvoice|Quotation $paper): CustomerInvoiceVersion
    {
        return $paper->versions()->where('version', $this->version)->firstOrFail();
    }

    /** WhatsApp with the client's chat open and the words ready. Without a number it asks who it is for. */
    private static function chat(CustomerInvoice|Quotation $paper, array $sheet): string
    {
        $client = $paper->deal->customer;
        $words = PaperWords::get('hello', $sheet['language'])."\n{$sheet['title']} {$sheet['number']}\n{$sheet['due'][0]}: {$sheet['due'][1]}";

        return 'https://wa.me/'.Typed::international($client?->whatsapp ?: $client?->phone).'?text='.rawurlencode(preg_replace('/[\x{2066}-\x{2069}]/u', '', $words));
    }

    /** "today", or the day. What is stored is the hour in the app's zone. */
    private static function day(CarbonInterface $time): string
    {
        $day = $time->timezone('Asia/Baghdad');

        return $day->toDateString() === Kurdistan::today()->toDateString() ? 'today' : $day->format('j M Y');
    }

    private static function cash(string $amount, CustomerInvoice|Quotation $paper): string
    {
        return Pricing::cash(Money::of($amount, $paper->currency))->short();
    }
}
