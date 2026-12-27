<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** "Later" on a line of Home. */
class ReminderSnooze extends Model
{
    public $timestamps = false;

    protected $fillable = ['key', 'until'];

    protected function casts(): array
    {
        return ['until' => 'datetime'];
    }
}
