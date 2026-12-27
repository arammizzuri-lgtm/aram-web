<?php

namespace Tests\Feature\NewErp\Concerns;

use App\Erp\Quick;
use Filament\Facades\Filament;
use Illuminate\Support\Arr;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

/** Opens a pop-up with the same event the buttons send, types in it and presses its button. */
trait PressesPopUps
{
    protected function open(string $name, array $arguments = []): Testable
    {
        Filament::setCurrentPanel('new');
        Filament::bootCurrentPanel();

        return Livewire::test(Quick::class)->dispatch('quick', name: $name, arguments: $arguments);
    }

    protected function press(string $name, array $arguments = [], array $typed = []): Testable
    {
        $page = $this->open($name, $arguments);

        if ($page->instance()->mountedActions !== []) {
            // Filament's test tool leaves old ticks standing under a shorter list: empty the lists first
            $lists = array_map(fn () => [], array_filter($typed, is_array(...)));
            $lists === [] || $page->fillForm($lists);
            $typed === [] || $page->fillForm($typed);
            $page->callMountedAction();
            $page->instance()->mountedActions === [] || $page->assertHasNoFormErrors();
        }

        // one that leads to another page doesn't draw this one again: what it shows may be deleted
        return isset($page->effects['redirect']) ? $page->assertNotDispatched('erp-changed') : $page->assertDispatched('erp-changed');
    }

    /** Presses Undo in the notice that was shown last, which said this. (assertNotified would take the notice away.) */
    protected function pressUndo(?string $said = null): Testable
    {
        ['title' => $title, 'duration' => $stays, 'actions' => [$undo]] = Arr::last(session('filament.claimed_notifications'));
        $this->assertSame($said ?? $title, $title);
        $this->assertSame([15000, 'quick'], [$stays, $undo['event']], 'time to see a mistake and to press Undo');

        return $this->press($undo['eventData']['name'], $undo['eventData']['arguments']);
    }

    /** The pop-up said no in plain words, and stays open with what was typed. */
    protected function assertRefused(Testable $page, string $words): void
    {
        $page->callMountedAction()->assertNotDispatched('erp-changed');
        ['title' => $said, 'duration' => $stays] = Arr::last(session('filament.claimed_notifications'));
        $this->assertSame([$words, 10000], [$said, $stays], 'the reason, and time to read it');
        $this->assertNotSame([], $page->instance()->mountedActions);
    }

    protected function assertAsksNothing(Testable $page): void
    {
        $this->assertSame([], $page->instance()->mountedActions);
    }
}
