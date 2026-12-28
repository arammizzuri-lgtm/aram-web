<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** What the app of the cargo company says about a batch: when it arrives, customs, and how big each order's part is. Plain empty columns, and it looks first. */
return new class extends Migration
{
    private const COLUMNS = ['consignments' => ['due_at', 'customs_at'], 'consignment_deal' => ['cartons', 'kg', 'cbm']];

    public function up(): void
    {
        foreach (self::COLUMNS as $table => $columns) {
            foreach ($columns as $column) {
                Schema::hasColumn($table, $column) || Schema::table($table, fn (Blueprint $t) => match ($column) {
                    'due_at', 'customs_at' => $t->date($column)->nullable(),
                    'cartons' => $t->unsignedInteger($column)->nullable(),
                    'kg', 'cbm' => $t->decimal($column, 14, 4)->nullable(),
                });
            }
        }
    }

    public function down(): void
    {
        foreach (self::COLUMNS as $table => $columns) {
            Schema::table($table, fn (Blueprint $t) => $t->dropColumn($columns));
        }
    }
};
