<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** What the owner charges for without an order, what a charge costs them, and the profit they want in a year. Plain empty columns, and it looks first. */
return new class extends Migration
{
    private const COLUMNS = ['deals' => 'is_service', 'deal_charges' => 'expense_id', 'companies' => 'profit_goal'];

    public function up(): void
    {
        foreach (self::COLUMNS as $table => $column) {
            Schema::hasColumn($table, $column) || Schema::table($table, fn (Blueprint $t) => match ($column) {
                'is_service' => $t->boolean($column)->nullable(),
                'expense_id' => $t->unsignedBigInteger($column)->nullable(),
                'profit_goal' => $t->decimal($column, 18, 4)->nullable(),
            });
        }
    }

    public function down(): void
    {
        foreach (self::COLUMNS as $table => $column) {
            Schema::table($table, fn (Blueprint $t) => $t->dropColumn($column));
        }
    }
};
