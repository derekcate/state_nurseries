<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // The date a person last checked the catalog. imported_at only says when
    // the CSV was loaded, which happens on every deploy.
    public function up(): void
    {
        Schema::table('offerings', function (Blueprint $table) {
            $table->date('checked_on')->nullable()->after('source_url');
        });
    }

    public function down(): void
    {
        Schema::table('offerings', function (Blueprint $table) {
            $table->dropColumn('checked_on');
        });
    }
};
