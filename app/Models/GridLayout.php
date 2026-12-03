<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A named arrangement of the homepage rows, kept from Portfolio → Project grid. */
class GridLayout extends Model
{
    protected $fillable = ['name', 'tiles'];

    protected $casts = ['tiles' => 'array'];
}
