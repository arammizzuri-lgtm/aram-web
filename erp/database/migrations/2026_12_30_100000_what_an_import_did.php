<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** What a file changed in a price list, so that it can be taken back. A plain empty column, and it looks first. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('price_list_imports', 'undo')) {
            Schema::table('price_list_imports', fn (Blueprint $t) => $t->json('undo')->nullable());
        }
    }

    public function down(): void
    {
        Schema::table('price_list_imports', fn (Blueprint $t) => $t->dropColumn('undo'));
    }
};
