<?php

namespace App\Models\Concerns;

/**
 * Eloquent works out how a column reads again at every reading, and one profit reads the same ones a hundred times:
 * that was half of the time of a page. Here the answer is kept for as long as the stored value is the same.
 */
trait RemembersValues
{
    /** @var array<string, array{0: mixed, 1: scalar}> column => what is stored, and what it reads as */
    private array $values = [];

    public function getAttributeValue($key)
    {
        $stored = $this->attributes[$key] ?? null;

        if ($stored !== null && isset($this->values[$key]) && $this->values[$key][0] === $stored) {
            return $this->values[$key][1];
        }

        $value = parent::getAttributeValue($key);

        // a date is an object that can be changed, and an accessor may read other columns too
        if (is_scalar($value) && ! $this->hasAnyGetMutator($key)) {
            $this->values[$key] = [$stored, $value];
        }

        return $value;
    }
}
