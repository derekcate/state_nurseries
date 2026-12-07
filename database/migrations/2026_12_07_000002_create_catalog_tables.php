<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('species', function (Blueprint $table) {
            $table->id();
            $table->string('scientific_name')->unique();
            $table->string('common_name');
            $table->string('slug')->unique();
            $table->string('usda_symbol', 16)->nullable()->unique();  // e.g. PITA, from USDA PLANTS
            $table->string('plant_type', 32);       // App\Enums\PlantType
            $table->timestamps();
        });

        // Not unique on name: "red cedar" is both Juniperus virginiana and Thuja plicata.
        Schema::create('species_aliases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('species_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('name_normalized')->index();
            $table->string('kind', 32);             // App\Enums\AliasKind
            $table->timestamps();
            $table->unique(['species_id', 'name_normalized']);
        });

        Schema::create('import_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('nursery_id')->constrained()->cascadeOnDelete();
            $table->string('source_type', 32);      // App\Enums\SourceType
            $table->dateTime('started_at');
            $table->dateTime('finished_at')->nullable();
            $table->unsignedInteger('rows_seen')->default(0);
            $table->unsignedInteger('rows_matched')->default(0);
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('offerings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('nursery_id')->constrained()->cascadeOnDelete();
            $table->foreignId('species_id')->constrained();
            $table->string('season', 9);            // '2026-27'
            $table->string('stock_type', 32);       // App\Enums\StockType
            // Empty string rather than NULL, so the unique key below also catches
            // duplicates that have no size (NULLs never count as equal).
            $table->string('size_or_age', 100)->default('');
            $table->unsignedInteger('bundle_size')->nullable();
            $table->decimal('price', 12, 2)->nullable();
            $table->string('price_unit', 16)->nullable();  // App\Enums\PriceUnit
            $table->boolean('in_stock')->nullable();
            $table->string('raw_name');
            $table->string('source_url', 2048)->nullable();
            $table->dateTime('imported_at');
            $table->foreignId('import_run_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
            $table->unique(['nursery_id', 'season', 'raw_name', 'stock_type', 'size_or_age'], 'offerings_natural_key');
            $table->index(['species_id', 'season']);
        });

        Schema::create('unmatched_names', function (Blueprint $table) {
            $table->id();
            $table->foreignId('nursery_id')->constrained()->cascadeOnDelete();
            $table->string('raw_name');
            $table->dateTime('first_seen');
            $table->foreignId('resolved_species_id')->nullable()->constrained('species')->nullOnDelete();
            $table->timestamps();
            $table->unique(['nursery_id', 'raw_name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('unmatched_names');
        Schema::dropIfExists('offerings');
        Schema::dropIfExists('import_runs');
        Schema::dropIfExists('species_aliases');
        Schema::dropIfExists('species');
    }
};
