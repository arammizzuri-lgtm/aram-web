<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One private page for each client: its link, its PIN, since when it is switched on, and when they last looked.
 *
 * Plain empty columns, and each looks first: a run that stopped halfway can simply be run again.
 */
return new class extends Migration
{
    /** @return array<string, Closure(Blueprint): mixed> */
    private function columns(): array
    {
        return [
            'page_token' => fn (Blueprint $t) => $t->string('page_token', 40)->nullable(),
            // encrypted, so it is much longer than four digits
            'page_pin' => fn (Blueprint $t) => $t->text('page_pin')->nullable(),
            'page_opened_at' => fn (Blueprint $t) => $t->timestamp('page_opened_at')->nullable(),
            'page_seen_at' => fn (Blueprint $t) => $t->timestamp('page_seen_at')->nullable(),
        ];
    }

    public function up(): void
    {
        foreach ($this->columns() as $name => $add) {
            if (! Schema::hasColumn('customers', $name)) {
                Schema::table('customers', $add);
            }
        }

        if (! Schema::hasIndex('customers', ['page_token'])) {
            Schema::table('customers', fn (Blueprint $t) => $t->unique('page_token'));
        }
    }

    public function down(): void
    {
        Schema::table('customers', fn (Blueprint $t) => $t->dropUnique(['page_token']));

        foreach (array_keys($this->columns()) as $name) {
            Schema::table('customers', fn (Blueprint $t) => $t->dropColumn($name));
        }
    }
};
