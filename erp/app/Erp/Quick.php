<?php

namespace App\Erp;

use App\Filament\Actions\RecordDeletion;
use App\Models\Deal;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Notifications\Notification;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Support\Enums\Width;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Js;
use InvalidArgumentException;
use Livewire\Attributes\On;
use Livewire\Component;
use RuntimeException;
use Throwable;

use function Livewire\store;

/**
 * Every pop-up of the ERP, on every page. A button opens one with the browser
 * event "quick" ({name, arguments}); after a save it sends "erp-changed", and
 * whichever page is open refreshes itself.
 */
class Quick extends Component implements HasActions, HasSchemas
{
    use InteractsWithActions, InteractsWithSchemas;
    use PopUps\Buying, PopUps\ClientPayments, PopUps\Costs, PopUps\Deliveries, PopUps\Goods, PopUps\Orders, PopUps\Papers, PopUps\People, PopUps\Problems, PopUps\Services, PopUps\Settings;

    #[On('quick')]
    public function open(string $name, array $arguments = []): void
    {
        $this->mountAction($name, $arguments);
    }

    /**
     * One pop-up. What its button does gets what was typed, the order and what the button sent
     * along, and answers with the words of the notice. When it refuses, the reason shows and the
     * pop-up stays open.
     *
     * @param  Closure(array, ?Deal, array): (string|Notification|null)  $does
     */
    protected function popUp(string $name, Closure $does): Action
    {
        return Action::make($name)->modalWidth(Width::Large)->modalSubmitActionLabel('Save')
            ->action(function (Action $action, array $data, array $arguments) use ($does): void {
                try {
                    // the order comes first: a second press, or the other device, waits until this one is done
                    $says = DB::transaction(fn () => $does($data, isset($arguments['deal']) ? Deal::locked((int) $arguments['deal']) : null, $arguments));
                } catch (InvalidArgumentException|RuntimeException $refused) {
                    self::isForTheOwner($refused) || throw $refused;
                    Notification::make()->danger()->title($refused->getMessage())->seconds(10)->send();
                    $action->halt();
                }

                // one that leads to another page doesn't draw this one again: what it shows may be deleted
                store($this)->has('redirect') || $this->dispatch('erp-changed');
                // a notice with Undo stays longer: time to see a mistake
                is_string($says) ? Notification::make()->success()->title($says)->send() : $says?->seconds(15)->send();
            });
    }

    /** A second button in the pop-up of something that is already saved. */
    private static function deleteButton(Action $action, bool $saved): array
    {
        return $saved ? [$action->makeModalSubmitAction('delete', ['delete' => true])->label('Delete')->color('danger')->link()] : [];
    }

    private function remove(Model $record, string $called): Notification
    {
        $record->delete();

        return Notification::make()->success()->title("{$called} deleted")->actions([RecordDeletion::undo($record)->color('gray')]);
    }

    /** The button in a notice that takes back what a press just did: the same pop-up, with "back". */
    public static function undo(string $name, array $arguments): Action
    {
        return Action::make('undo')->label('Undo')->button()->color('gray')->dispatch('quick', ['name' => $name, 'arguments' => ['back' => true] + $arguments])->close();
    }

    /** What stands in the boxes of the open pop-up right now, not checked yet. */
    private function typed(): array
    {
        return Arr::last($this->mountedActions)['data'] ?? [];
    }

    /**
     * Does it, looks at the result and takes it back: so what a pop-up says beforehand is exactly
     * what saving does. Null while something typed is not right yet.
     *
     * @template T
     *
     * @param  Closure(): T  $does
     * @return T|null
     */
    private function tryOut(Closure $does): mixed
    {
        DB::beginTransaction();

        try {
            return $does();
        } catch (InvalidArgumentException|RuntimeException $refused) {
            return self::isForTheOwner($refused) ? null : throw $refused;
        } finally {
            DB::rollBack();
        }
    }

    /** What a button does on a press to open a pop-up. @param  array<string, mixed>  $arguments */
    public static function opens(string $name, array $arguments = []): string
    {
        return "\$dispatch('quick', ".Js::from(['name' => $name, 'arguments' => (object) $arguments]).')';
    }

    /** The writers refuse in plain words with exactly these two; what extends them (a failed query) is not for reading. */
    public static function isForTheOwner(Throwable $refused): bool
    {
        return in_array($refused::class, [InvalidArgumentException::class, RuntimeException::class], true);
    }

    public function render(): View
    {
        return view('erp.quick');
    }
}
