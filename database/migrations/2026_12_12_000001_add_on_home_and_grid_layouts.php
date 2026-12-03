<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Project Grid tools: a project can stay published yet sit out of the
 * homepage rows (`on_home`), and whole arrangements can be kept under a name
 * and brought back with one click (`grid_layouts`).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->boolean('on_home')->default(true);
        });

        Schema::create('grid_layouts', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80);
            // [{id, size, x, y, cover, on_home}], first tile first
            $table->json('tiles');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('grid_layouts');
        Schema::table('projects', function (Blueprint $table) {
            $table->dropColumn('on_home');
        });
    }
};
