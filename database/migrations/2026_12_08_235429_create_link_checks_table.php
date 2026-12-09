<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The latest result of links:check for each nursery's store and info links. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('link_checks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('nursery_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 16);                     // 'store' or 'info'
            $table->string('url', 2048);                    // the address that was checked
            $table->string('outcome', 16);                  // App\Enums\LinkOutcome
            $table->unsignedSmallInteger('status')->nullable();
            $table->string('final_url', 2048)->nullable();  // where a redirect led
            $table->string('detail', 500)->nullable();
            $table->unsignedInteger('failures')->default(0); // broken this many checks in a row
            $table->dateTime('checked_at');
            $table->timestamps();
            $table->unique(['nursery_id', 'kind']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('link_checks');
    }
};
