<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A state's conservation-district tree sales (one statewide link and a
     * note), and link checks for that link: a check now belongs to a nursery
     * or to a state.
     */
    public function up(): void
    {
        Schema::table('states', function (Blueprint $table) {
            $table->string('district_sales_url', 2048)->nullable();
            $table->text('district_sales_note')->nullable();
        });

        Schema::table('link_checks', function (Blueprint $table) {
            $table->foreignId('nursery_id')->nullable()->change();
            $table->string('state_code', 2)->nullable()->after('nursery_id');
            $table->foreign('state_code')->references('code')->on('states')->cascadeOnDelete();
            $table->unique(['state_code', 'kind']);
        });
    }

    public function down(): void
    {
        Schema::table('link_checks', function (Blueprint $table) {
            $table->dropForeign(['state_code']);
            $table->dropUnique(['state_code', 'kind']);
            $table->dropColumn('state_code');
        });

        Schema::table('states', function (Blueprint $table) {
            $table->dropColumn(['district_sales_url', 'district_sales_note']);
        });
    }
};
