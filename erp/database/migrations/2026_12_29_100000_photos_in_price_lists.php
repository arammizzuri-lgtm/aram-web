<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A photo for each good of a price list: picked in an order, it comes along. A plain empty column, and it looks first. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('products', 'photo_path')) {
            Schema::table('products', fn (Blueprint $t) => $t->string('photo_path')->nullable());
        }
    }

    public function down(): void
    {
        Schema::table('products', fn (Blueprint $t) => $t->dropColumn('photo_path'));
    }
};
