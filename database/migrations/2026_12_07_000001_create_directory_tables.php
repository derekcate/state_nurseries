<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('states', function (Blueprint $table) {
            $table->char('code', 2)->primary();
            $table->string('name', 64);
            $table->string('slug', 64)->unique();
            $table->string('status', 32);           // App\Enums\StateStatus
            $table->text('status_note')->nullable();
            $table->string('status_url', 2048)->nullable();
            $table->timestamps();
        });

        Schema::create('nurseries', function (Blueprint $table) {
            $table->id();
            $table->char('state_code', 2);
            $table->foreign('state_code')->references('code')->on('states');
            $table->string('slug', 128)->unique();
            $table->string('name');
            $table->string('operator');
            $table->string('operator_type', 32);    // App\Enums\OperatorType
            $table->string('sales_mode', 32);       // App\Enums\SalesMode
            $table->string('store_url', 2048)->nullable();
            $table->string('info_url', 2048)->nullable();
            $table->string('phone', 32)->nullable();
            $table->string('email')->nullable();
            $table->text('eligibility')->nullable();
            $table->boolean('sells_out_of_state')->nullable();
            $table->boolean('ships')->nullable();
            $table->boolean('conservation_only')->nullable();
            $table->string('min_order', 64)->nullable();
            $table->string('ordering_season')->nullable();
            $table->text('notes')->nullable();
            $table->date('last_verified')->nullable();
            $table->timestamps();
        });

        // Extra states a nursery serves (Maryland's nursery also serves Delaware).
        Schema::create('nursery_state', function (Blueprint $table) {
            $table->foreignId('nursery_id')->constrained()->cascadeOnDelete();
            $table->char('state_code', 2);
            $table->foreign('state_code')->references('code')->on('states');
            $table->primary(['nursery_id', 'state_code']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('nursery_state');
        Schema::dropIfExists('nurseries');
        Schema::dropIfExists('states');
    }
};
