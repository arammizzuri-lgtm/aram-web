<?php

namespace App\Filament\Forms;

use Filament\Schemas\Schema;
use Illuminate\Contracts\Support\Htmlable;

/** An item of a Builder or a Repeater that is still closed: all of Filament's item, but a waiting line in place of its fields. */
final class ClosedItem implements Htmlable
{
    public function __construct(public readonly Schema $item, private readonly string $html) {}

    public function __call(string $method, array $arguments): mixed
    {
        return $this->item->{$method}(...$arguments);
    }

    public function toHtml(): string
    {
        return $this->html;
    }
}
