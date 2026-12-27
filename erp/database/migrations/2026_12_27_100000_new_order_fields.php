<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What the new order page writes down, beside what is there.
 *
 * Only plain columns and new tables. A linked column on an existing table makes
 * SQLite copy that table, and doing so inside a transaction emptied the tables
 * hanging on it. Every addition looks first, so a run that stopped halfway can
 * simply be run again.
 */
return new class extends Migration
{
    /** What every list asks for: the invoices and deliveries of an order, and what is paid on an invoice. */
    private const INDEXES = ['customer_invoices' => 'deal_id', 'consignment_deal' => 'deal_id', 'customer_payment_allocations' => 'customer_invoice_id'];

    /** @return array<string, array<string, Closure(Blueprint): mixed>> */
    private function columns(): array
    {
        return [
            'deal_lines' => [
                'source_url' => fn (Blueprint $t) => $t->string('source_url', 2048)->nullable(),
                'ready_days' => fn (Blueprint $t) => $t->unsignedSmallInteger('ready_days')->nullable(),
                'bought_at' => fn (Blueprint $t) => $t->date('bought_at')->nullable(),
                'in_china_at' => fn (Blueprint $t) => $t->date('in_china_at')->nullable(),
                'handed_over_at' => fn (Blueprint $t) => $t->date('handed_over_at')->nullable(),
                'consignment_id' => fn (Blueprint $t) => $t->unsignedBigInteger('consignment_id')->nullable()->index(),
                'split_from_id' => fn (Blueprint $t) => $t->unsignedBigInteger('split_from_id')->nullable()->index(),
                // "sent again" for this item: the client does not pay for it and it is on no paper
                'resent_for_id' => fn (Blueprint $t) => $t->unsignedBigInteger('resent_for_id')->nullable()->index(),
                // a cost of 0 that was typed, not one that is missing
                'costs_nothing' => fn (Blueprint $t) => $t->boolean('costs_nothing')->default(false),
                'deleted_at' => fn (Blueprint $t) => $t->softDeletes(),
            ],
            'deals' => [
                'commission_percent' => fn (Blueprint $t) => $t->decimal('commission_percent', 8, 4)->nullable(),
                'commission_hidden' => fn (Blueprint $t) => $t->boolean('commission_hidden')->default(false),
                'client_discount_percent' => fn (Blueprint $t) => $t->decimal('client_discount_percent', 8, 4)->nullable(),
                // when it was last found finished: true for as long as nothing of the order is written after it
                'finished_at' => fn (Blueprint $t) => $t->timestamp('finished_at')->nullable(),
            ],
            'consignments' => [
                'arranged_by' => fn (Blueprint $t) => $t->string('arranged_by', 10)->default('me'),
                'cargo_name' => fn (Blueprint $t) => $t->string('cargo_name')->nullable(),
                'is_real_cost' => fn (Blueprint $t) => $t->boolean('is_real_cost')->default(false),
                'expected_days' => fn (Blueprint $t) => $t->unsignedSmallInteger('expected_days')->nullable(),
            ],
            'customer_invoices' => [
                'version' => fn (Blueprint $t) => $t->unsignedInteger('version')->default(1),
                'sent_at' => fn (Blueprint $t) => $t->timestamp('sent_at')->nullable(),
                'updated_on' => fn (Blueprint $t) => $t->date('updated_on')->nullable(),
                'show_photos' => fn (Blueprint $t) => $t->boolean('show_photos')->default(true),
            ],
            'quotations' => [
                'show_photos' => fn (Blueprint $t) => $t->boolean('show_photos')->default(true),
            ],
            'customer_invoice_lines' => [
                'deal_charge_id' => fn (Blueprint $t) => $t->unsignedBigInteger('deal_charge_id')->nullable()->index(),
                'photo_path' => fn (Blueprint $t) => $t->string('photo_path')->nullable(),
            ],
            'customer_payments' => [
                'deal_id' => fn (Blueprint $t) => $t->unsignedBigInteger('deal_id')->nullable()->index(),
            ],
        ];
    }

    /** @return array<string, Closure(Blueprint): void> */
    private function tables(): array
    {
        return [
            // what the client pays beside the items: delivery, handling, other
            'deal_charges' => function (Blueprint $t): void {
                $t->id();
                $t->foreignId('deal_id')->constrained()->cascadeOnDelete();
                $t->unsignedBigInteger('consignment_id')->nullable()->index();
                $t->string('kind', 20)->default('delivery');
                $t->string('label')->nullable(); // empty: it names itself
                $t->string('label_ku')->nullable();
                $t->string('method', 30)->default('typed');
                $t->decimal('method_value', 18, 4)->nullable();
                $t->decimal('method_quantity', 18, 4)->nullable();
                $t->decimal('amount', 18, 4)->default(0);
                $t->decimal('amount_base', 18, 4)->default(0);
                $t->timestamps();
                $t->softDeletes();
            },
            // money given back because something was wrong
            'deal_adjustments' => function (Blueprint $t): void {
                $t->id();
                $t->foreignId('deal_id')->constrained()->cascadeOnDelete();
                $t->unsignedBigInteger('deal_line_id')->nullable()->index();
                $t->unsignedBigInteger('deal_purchase_id')->nullable()->index();
                $t->string('side', 10);
                $t->decimal('amount', 18, 4);
                $t->char('currency', 3);
                $t->string('reason')->nullable();
                $t->date('happened_on');
                $t->timestamps();
                $t->softDeletes();
            },
            // an invoice as it was before it was updated
            'customer_invoice_versions' => function (Blueprint $t): void {
                $t->id();
                $t->foreignId('customer_invoice_id')->constrained()->cascadeOnDelete();
                $t->unsignedInteger('version');
                $t->json('snapshot');
                $t->decimal('total', 18, 4);
                $t->timestamp('created_at')->nullable();
                $t->unique(['customer_invoice_id', 'version']);
            },
            // "Later" on Home
            'reminder_snoozes' => function (Blueprint $t): void {
                $t->id();
                $t->string('key')->unique();
                $t->timestamp('until');
            },
        ];
    }

    public function up(): void
    {
        foreach ($this->columns() as $table => $columns) {
            foreach ($columns as $name => $add) {
                if (! Schema::hasColumn($table, $name)) {
                    Schema::table($table, $add);
                }
            }
        }

        foreach ($this->tables() as $table => $create) {
            if (! Schema::hasTable($table)) {
                Schema::create($table, $create);
            }
        }

        foreach (self::INDEXES as $table => $column) {
            if (! Schema::hasIndex($table, [$column])) {
                Schema::table($table, fn (Blueprint $t) => $t->index($column));
            }
        }
    }

    public function down(): void
    {
        foreach (self::INDEXES as $table => $column) {
            Schema::table($table, fn (Blueprint $t) => $t->dropIndex([$column]));
        }

        foreach (array_keys($this->tables()) as $table) {
            Schema::dropIfExists($table);
        }

        foreach ($this->columns() as $table => $columns) {
            foreach (array_keys($columns) as $name) {
                Schema::table($table, function (Blueprint $t) use ($table, $name): void {
                    if (Schema::hasIndex($table, [$name])) {
                        $t->dropIndex([$name]);
                    }
                    $t->dropColumn($name);
                });
            }
        }
    }
};
