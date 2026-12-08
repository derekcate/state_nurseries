<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Bulk seedling prices can have three decimals (Georgia: $0.078 each). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('offerings', function (Blueprint $table) {
            $table->decimal('price', 12, 3)->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('offerings', function (Blueprint $table) {
            $table->decimal('price', 12, 2)->nullable()->change();
        });
    }
};
