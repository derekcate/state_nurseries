<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Filled by import:species from data/usda_plants.csv (usda:fetch). */
    public function up(): void
    {
        Schema::table('species', function (Blueprint $table) {
            $table->string('usda_native', 40)->nullable()->after('usda_symbol');   // "L48:N HI:I"
            $table->string('usda_growth', 100)->nullable()->after('usda_native');  // "Shrub; Tree"
            $table->string('usda_states', 160)->nullable()->after('usda_growth');  // "AL AR GA"
        });
    }

    public function down(): void
    {
        Schema::table('species', function (Blueprint $table) {
            $table->dropColumn(['usda_native', 'usda_growth', 'usda_states']);
        });
    }
};
