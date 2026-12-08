<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What the review page needs to show about a held catalog name. The rows are
 * rebuilt by every import:offerings, so existing rows just get empty values.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('unmatched_names', function (Blueprint $table) {
            $table->string('season', 9)->nullable()->after('raw_name');
            $table->string('scientific_name')->nullable()->after('season');
            $table->string('source_url', 2048)->nullable()->after('scientific_name');
        });
    }

    public function down(): void
    {
        Schema::table('unmatched_names', function (Blueprint $table) {
            $table->dropColumn(['season', 'scientific_name', 'source_url']);
        });
    }
};
